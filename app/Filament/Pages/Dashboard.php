<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasMulaiTrialPremiumAction;
use App\Filament\Concerns\HasTambahTransaksiAction;
use App\Filament\Resources\TransaksiResource;
use App\Filament\Widgets\AdminOverview;
use App\Models\BukuKas;
use App\Models\Transaksi;
use App\Services\DashboardCache;
use App\Services\PemeriksaanKeseimbanganSaldo;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Dashboard extends BaseDashboard implements HasTable
{
    use HasMulaiTrialPremiumAction;
    use HasTambahTransaksiAction;
    use InteractsWithTable;

    public ?string $filterBukuKas = null;

    public ?string $filterDompet = null;

    // Toggle kartu kas untuk menampilkan kas kolaborasi milik pengguna lain (default nonaktif).
    public bool $tampilkanKasKolaborasi = false;

    protected static ?string $navigationLabel = 'Dashboard';

    protected string $view = 'filament.pages.dashboard';

    public const SECTIONS = [
        'kas' => 'Kas saya',
        'dompet' => 'Sumber dana saya',
        'utang' => 'Utang',
        'piutang' => 'Piutang',
        'transaksi' => '5 transaksi terakhir',
        'langganan' => 'Masa aktif langganan',
    ];

    private const SECTION_GROUPS = [
        'transaksi' => ['label' => '5 transaksi terakhir', 'sections' => ['transaksi']],
        'kas' => ['label' => 'Kas', 'sections' => ['kas']],
        'dompet' => ['label' => 'Sumber Dana', 'sections' => ['dompet']],
        'utang-piutang' => ['label' => 'Utang & Piutang', 'sections' => ['utang', 'piutang']],
        'langganan' => ['label' => 'Masa aktif langganan', 'sections' => ['langganan']],
    ];

    public function getTitle(): string|Htmlable
    {
        return auth()->user()->isAdmin() ? 'Dashboard Admin' : 'Dashboard';
    }

    public function getWidgets(): array
    {
        return auth()->user()->isAdmin() ? [AdminOverview::class] : [];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check();
    }

    public function sections(): array
    {
        $saved = DashboardCache::remember('settings', auth()->id(), fn () => auth()->user()->dashboard_settings ?? []);
        $sections = [];
        foreach ($saved as $item) {
            if (is_array($item) && isset(self::SECTIONS[$item['key'] ?? ''])) {
                $sections[$item['key']] = ['key' => $item['key'], 'visible' => (bool) ($item['visible'] ?? true)];
            }
        }
        foreach (self::SECTIONS as $key => $label) {
            $sections[$key] ??= ['key' => $key, 'visible' => true];
        }

        return array_values($sections);
    }

    public function visibleTabs(): array
    {
        $visibleSections = array_values(array_filter($this->sections(), fn ($section) => $section['visible']));
        $tabs = [];

        foreach ($visibleSections as $section) {
            foreach (self::SECTION_GROUPS as $key => $group) {
                if (! in_array($section['key'], $group['sections'], true)) {
                    continue;
                }

                $tabs[$key] ??= ['key' => $key, 'label' => $group['label'], 'sections' => []];
                $tabs[$key]['sections'][] = $section['key'];
                break;
            }
        }

        return array_values($tabs);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('aturDashboard')
                ->label('Atur dashboard')
                ->icon('heroicon-o-adjustments-horizontal')
                ->visible(fn (): bool => ! auth()->user()->isAdmin())
                ->modalHeading('Atur tampilan dashboard')
                ->modalSubmitActionLabel('Simpan pengaturan')
                ->schema([
                    Repeater::make('sections')
                        ->label('Bagian dashboard')
                        ->helperText('Geser bagian atau gunakan tombol urutan. Matikan toggle untuk menyembunyikannya.')
                        ->schema([
                            Select::make('key')->label('Bagian')->options(self::SECTIONS)->disabled()->dehydrated()->required(),
                            Toggle::make('visible')->label('Tampilkan')->default(true),
                        ])
                        ->columns(2)
                        ->addable(false)
                        ->deletable(false)
                        ->reorderableWithButtons()
                        ->itemLabel(fn (array $state): string => self::SECTIONS[$state['key'] ?? ''] ?? 'Bagian'),
                ])
                ->fillForm(fn (): array => ['sections' => $this->sections()])
                ->action(fn (array $data) => $this->saveSettings($data['sections'])),
        ];
    }

    public function tambahTransaksiAction(): Action
    {
        return $this->buatAksiTambahTransaksi()
            ->name('tambahTransaksi')
            ->label('Tambah')
            ->visible(fn (): bool => ! auth()->user()->isAdmin() && $this->memilikiBukuKasYangDapatDikelola())
            ->after(fn () => $this->resetTable());
    }

    public function saveSettings(array $sections): void
    {
        abort_if(auth()->user()->isAdmin(), 403);
        $data = Validator::make(['sections' => array_values($sections)], [
            'sections' => ['required', 'array', 'size:6'],
            'sections.*' => ['required', 'array:key,visible'],
            'sections.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys(self::SECTIONS))],
            'sections.*.visible' => ['required', 'boolean'],
        ])->validate();

        auth()->user()->forceFill(['dashboard_settings' => $data['sections']])->save();
        Notification::make()->title('Pengaturan dashboard disimpan')->success()->send();
    }

    public function sectionData(string $key): mixed
    {
        abort_if(auth()->user()->isAdmin(), 403);
        $user = auth()->user();

        if (! in_array($key, ['kas', 'dompet', 'utang', 'piutang', 'langganan'], true)) {
            return null;
        }

        return match ($key) {
            // Kas kolaborasi digabung di luar cache utama agar toggle tidak mengubah isi cache kas milik sendiri.
            'kas' => $this->dataKas($user),
            'dompet' => DashboardCache::remember($key, $user->id, fn () => $user->dompet()->get()),
            'utang', 'piutang' => $this->debtData($key),
            'langganan' => $this->langgananData($user),
            default => null,
        };
    }

    /** Apakah pengguna menerima akses kolaborasi kas milik pengguna lain. */
    public function menerimaKolaborasiKas(): bool
    {
        return auth()->user()->menerimaKolaborasiKas();
    }

    private function dataKas($user): Collection
    {
        $kas = DashboardCache::remember('kas', $user->id, fn () => $user->buku_kas()->urutanTabungan()->get());

        if (! $this->tampilkanKasKolaborasi || ! $user->menerimaKolaborasiKas()) {
            return $kas;
        }

        // Cache terpisah dengan dependensi share_buku agar perubahan kolaborasi langsung membatalkannya.
        // Relasi user di-eager load agar nama pemilik kas kolaborasi dapat ditampilkan tanpa N+1.
        $kolaborasi = DashboardCache::remember('kas-kolaborasi', $user->id, fn () => BukuKas::query()
            ->whereHas('shares', fn ($query) => $query->where('user_id', $user->id)->aktif())
            ->orderBy('is_tabungan')
            ->orderBy('nama_buku')
            ->orderBy('id')
            ->with('user')
            ->get());

        return $kas->concat($kolaborasi)->values();
    }

    public function pemeriksaanSaldo(): ?array
    {
        $user = auth()->user();
        if ($user->isAdmin() || ! $user->pemeriksaanSaldoAktif()) {
            return null;
        }

        return DashboardCache::remember('pemeriksaan-saldo', $user->id, fn () => app(PemeriksaanKeseimbanganSaldo::class)->ringkasan($user));
    }

    private function langgananData($user): array
    {
        $trial = $user->trialPremiumAktif();

        return [
            'active' => $user->masaAktifBerlaku(),
            'expires' => $user->masa_aktif?->translatedFormat('d F Y'),
            'days' => $user->masaAktifBerlaku() ? (int) today()->diffInDays($user->masa_aktif) : 0,
            // Info trial untuk banner dan CTA di Blade.
            'trial' => $trial ? [
                'sisa' => $trial->sisaHari(),
                'berakhir' => $trial->berakhir_pada?->translatedFormat('d F Y'),
            ] : null,
        ];
    }

    private function debtData(string $type): array
    {
        $query = auth()->user()->utang_piutang()->where('tipe', $type)
            ->selectRawNominalAndLastActivityDate();

        return [
            'total' => (clone $query)->get()->sum('nominal'),
            'latest' => $query->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get(),
        ];
    }

    public function getTableRecords(): Collection
    {
        return DashboardCache::remember('transaksi', auth()->id(), fn () => $this->saringDuplikatTransfer(
            $this->getFilteredSortedTableQuery()->get(),
        ));
    }

    /** Saring pasangan transfer setelah pengambilan agar batas lima baris tetap terisi. */
    private function saringDuplikatTransfer(Collection $records): Collection
    {
        $kodeKeluar = $records
            ->filter(fn (Transaksi $record): bool => $record->jenis === 'Transfer Pengeluaran' && filled($record->transfer_code))
            ->pluck('transfer_code')
            ->all();

        return $records
            ->reject(fn (Transaksi $record): bool => $record->jenis === 'Transfer Pemasukan'
                && filled($record->transfer_code)
                && in_array($record->transfer_code, $kodeKeluar, true))
            ->take(5)
            ->values();
    }

    public function table(Table $table): Table
    {
        $columns = array_filter(TransaksiResource::transactionColumns(), fn ($column): bool => ! in_array($column->getName(), ['created_at', 'updated_at'], true));
        foreach ($columns as $column) {
            $column->searchable(false)->sortable(false);
        }

        return $table
            ->query(TransaksiResource::queryDenganSaldo(Transaksi::query()
                ->where('user_id', auth()->id())
                ->when(auth()->user()->isAdmin(), fn ($query) => $query->whereRaw('1 = 0'))
                ->with(['user', 'buku_kas', 'dompet', 'kategori', 'asal_buku_tabungan', 'tujuan_buku_tabungan'])
                ->with(['sumberDanaTujuan' => fn ($query) => $query->withTrashed()])
                // Ambil lebih banyak agar deduplikasi pasangan transfer tetap menghasilkan lima baris.
                ->orderByDesc('tanggal')->orderByDesc('id')->limit(10)))
            ->stackedOnMobile()
            ->columns(array_values($columns))
            ->recordClasses(fn (Transaksi $record): string => 'transaction-record transaction-record--'.TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
            ->recordActions(TransaksiResource::transactionActions())
            ->paginated(false)
            ->recordUrl(null)
            ->recordAction('edit')
            ->emptyStateHeading('Belum ada transaksi');
    }
}
