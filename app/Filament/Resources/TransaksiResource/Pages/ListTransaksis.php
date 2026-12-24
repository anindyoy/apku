<?php

namespace App\Filament\Resources\TransaksiResource\Pages;

use App\Filament\Concerns\HasTambahTransaksiAction;
use App\Filament\Resources\ImportTransaksiResource;
use App\Filament\Resources\TransaksiResource;
use App\Filament\Resources\TransaksiResource\Widgets\KasOverview;
use App\Models\BukuKas;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\ImportTransaksiService;
use App\Services\OpsiSelectCache;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListTransaksis extends ListRecords
{
    use ExposesTableToWidgets {
        getWidgetData as getBaseTableWidgetData;
    }
    use HasTambahTransaksiAction;

    protected static string $resource = TransaksiResource::class;

    protected static ?string $navigationLabel = 'Transaksi';

    public $list_kas = [];

    public string $filterMonth = '';

    public string|int $filterYear = '';

    public ?string $filterBukuKas = null;

    public ?string $filterDompet = null;

    public ?string $filterSumberAktivitas = null;

    // Default menyembunyikan transaksi kas kolaborasi; dapat dimatikan lewat toggle di filter.
    public bool $sembunyikanKolaborasi = true;

    public function mount(?string $filterBukuKas = null, ?string $filterSumberAktivitas = null): void
    {
        parent::mount();

        // Nilai 'semua' pada parameter URL berarti daftar tanpa batas periode (lintas bulan).
        $bulanDiminta = request()->query('filter_month', date('m'));
        $this->filterMonth = $bulanDiminta === 'semua' ? '' : (string) $bulanDiminta;
        $this->filterYear = request()->query('filter_year', date('Y'));
        $requestedBukuKas = $filterBukuKas ?? request()->query('filter_buku_kas');
        $requestedDompet = request()->query('filter_dompet');

        if (filled($requestedBukuKas) && ! BukuKas::query()->whereKey($requestedBukuKas)->exists()) {
            $this->redirect(static::getUrl());

            return;
        }

        if (filled($requestedDompet) && ! SumberDana::withTrashed()->whereKey($requestedDompet)->exists()) {
            $this->redirect(static::getUrl());

            return;
        }

        $this->filterBukuKas = filled($requestedBukuKas) ? (string) $requestedBukuKas : null;
        $this->filterDompet = filled($requestedDompet) ? (string) $requestedDompet : null;

        $sumberAktivitas = $filterSumberAktivitas ?? request()->query('filter_sumber_aktivitas');
        $this->filterSumberAktivitas = in_array($sumberAktivitas, ['biasa', 'utang', 'piutang'], true)
            ? $sumberAktivitas
            : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                View::make('filament.resources.transaksi-resource.pages.list-transaksis')
                    ->viewData(fn (): array => [
                        'filterMonth' => $this->filterMonth,
                        'filterYear' => $this->filterYear,
                        'filterBukuKas' => $this->filterBukuKas,
                        'filterDompet' => $this->filterDompet,
                        'filterSumberAktivitas' => $this->filterSumberAktivitas,
                        'sembunyikanKolaborasi' => $this->sembunyikanKolaborasi,
                        'listUrl' => static::getUrl(),
                    ]),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    public function getPreviousPeriodUrl(): string
    {
        $month = (int) $this->filterMonth - 1;
        $year = (int) $this->filterYear;

        if ($month < 1) {
            $month = 12;
            $year--;
        }

        return static::getUrl(parameters: [
            'filter_month' => str_pad($month, 2, '0', STR_PAD_LEFT),
            'filter_year' => $year,
            'filter_buku_kas' => $this->filterBukuKas,
            'filter_dompet' => $this->filterDompet,
            'filter_sumber_aktivitas' => $this->filterSumberAktivitas,
        ]);
    }

    public function getNextPeriodUrl(): string
    {
        $month = (int) $this->filterMonth + 1;
        $year = (int) $this->filterYear;

        if ($month > 12) {
            $month = 1;
            $year++;
        }

        return static::getUrl(parameters: [
            'filter_month' => str_pad($month, 2, '0', STR_PAD_LEFT),
            'filter_year' => $year,
            'filter_buku_kas' => $this->filterBukuKas,
            'filter_dompet' => $this->filterDompet,
            'filter_sumber_aktivitas' => $this->filterSumberAktivitas,
        ]);
    }

    /**
     * @return array<int, array{label: string, kolaborasi: bool, owner: ?string}>
     */
    public function getBukuKasOptions(): array
    {
        return Transaksi::opsiBukuKasFilterTransaksi();
    }

    public function getDompetOptions(): array
    {
        return OpsiSelectCache::ingat('sumber_dana', fn (): array => SumberDana::withTrashed()
            ->orderByDesc('is_default')
            ->orderBy('nama_dompet')
            ->get()
            ->mapWithKeys(fn (SumberDana $sumberDana): array => [
                $sumberDana->id => $sumberDana->nama_dompet.($sumberDana->trashed() ? ' (Dihapus)' : ''),
            ])
            ->all(), auth()->id(), 'dengan-terhapus');
    }

    protected function getTableQuery(): Builder|Relation|null
    {
        $query = parent::getTableQuery();

        if ($query && ! empty($this->filterMonth) && ! empty($this->filterYear)) {
            $query->whereMonth('tanggal', $this->filterMonth)
                ->whereYear('tanggal', $this->filterYear);
        }

        if ($query && ! empty($this->filterBukuKas)) {
            $query->where('buku_kas_id', $this->filterBukuKas)
                ->where(function (Builder $query): void {
                    $query->whereNull('tipe_transfer')
                        ->orWhere('tipe_transfer', '!=', 'dompet');
                });
        }

        if ($query && ! empty($this->filterDompet)) {
            $query->where('sumber_dana_id', $this->filterDompet);
        }

        if ($query && $this->filterSumberAktivitas === 'biasa') {
            $query->whereNull('utang_piutang_detail_id');
        }

        // Sembunyikan transaksi kas kolaborasi (kas milik orang lain yang dibagikan ke saya)
        // kecuali pengguna memilih kas kolaborasi spesifik atau mematikan toggle.
        if ($query && $this->sembunyikanKolaborasi && blank($this->filterBukuKas)) {
            $query->whereDoesntHave('buku_kas.shares', fn (Builder $query): Builder => $query->aktif()->where('user_id', auth()->id()))
                ->whereHas('buku_kas', fn (Builder $query): Builder => $query->where('user_id', auth()->id()));
        }

        if ($query && in_array($this->filterSumberAktivitas, ['utang', 'piutang'], true)) {
            $query->whereHas(
                'utangPiutangDetail.utang_piutang',
                fn (Builder $query): Builder => $query->where('tipe', $this->filterSumberAktivitas),
            );
        }

        if ($query) {
            $query->with([
                'pasanganTransfer.sumberDana',
                'pasanganTransfer.buku_kas',
                'pasanganTransfer.asal_buku_tabungan',
                'pasanganTransfer.tujuan_buku_tabungan',
            ]);
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('Riwayat Import')
                    ->visible(fn (): bool => blank($this->filterBukuKas) || $this->bukuKasTerpilihMilikSendiri())
                    ->url(ImportTransaksiResource::getUrl())
                    ->color('gray')
                    ->icon('heroicon-o-clock'),

                Action::make('Import Transaksi')
                    ->visible(fn (): bool => blank($this->filterBukuKas) || $this->bukuKasTerpilihMilikSendiri())
                    ->schema([
                        View::make('filament.resources.transaksi-resource.pages.import-template'),
                        Hidden::make('header_options'),
                        Hidden::make('pratinjau'),
                        Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->schema([
                                FileUpload::make('file')
                                    ->label('File CSV atau XLSX')
                                    ->acceptedFileTypes([
                                        'text/csv',
                                        'text/plain',
                                        'application/csv',
                                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                    ])
                                    ->maxSize(10240)
                                    ->storeFiles(false)
                                    ->live()
                                    ->required()
                                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                                        $this->siapkanPemetaanImport($state, $set);
                                    })
                                    ->columnSpanFull(),
                                Select::make('pemetaan.tanggal')
                                    ->label('Kolom tanggal')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.jenis')
                                    ->label('Kolom jenis')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.buku_kas')
                                    ->label('Kolom kas')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.dompet')
                                    ->label('Kolom sumber dana')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.kategori')
                                    ->label('Kolom kategori')
                                    ->placeholder('Tidak dipetakan')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.nominal')
                                    ->label('Kolom nominal')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                                Select::make('pemetaan.deskripsi')
                                    ->label('Kolom deskripsi')
                                    ->placeholder('Tidak dipetakan')
                                    ->options(fn (Get $get): array => $get('header_options') ?? [])
                                    ->live()
                                    ->afterStateUpdated(fn (Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], (bool) $get('buat_kategori_otomatis'), $set)),
                            ]),
                        Grid::make(['default' => 1, 'md' => 2])
                            ->schema([
                                Toggle::make('pengaruhi_saldo')
                                    ->label('Perbarui saldo kas dan sumber dana')
                                    ->helperText('Matikan saat mengimpor riwayat lama agar saldo saat ini tidak berubah.')
                                    ->default(true),
                                Toggle::make('buat_kategori_otomatis')
                                    ->label('Buat kategori yang belum tersedia')
                                    ->helperText('Kategori baru dibuat dan dihubungkan ke kas pada baris transaksinya setelah import dikonfirmasi.')
                                    ->default(false)
                                    ->live()
                                    ->afterStateUpdated(fn (bool $state, Get $get, Set $set): mixed => $this->perbaruiPratinjauImport($get('file'), $get('pemetaan') ?? [], $state, $set)),
                            ]),
                        Placeholder::make('ringkasan_import')
                            ->label('Pratinjau')
                            ->content(fn (Get $get): HtmlString => $this->formatPratinjauImport($get('pratinjau'))),
                    ])
                    ->modalWidth('5xl')
                    ->modalSubmitActionLabel('Import')
                    ->extraModalFooterActions(fn (Action $action): array => [
                        $action->makeModalSubmitAction('unduhLaporanError', arguments: ['unduh_laporan_error' => true])
                            ->label('Unduh laporan error')
                            ->color('gray')
                            ->icon('heroicon-o-document-arrow-down'),
                    ])
                    ->action(function (array $data, array $arguments) {
                        if (! ($data['file'] ?? null) instanceof TemporaryUploadedFile) {
                            throw ValidationException::withMessages(['file' => 'File import tidak tersedia. Silakan unggah ulang.']);
                        }

                        if ($arguments['unduh_laporan_error'] ?? false) {
                            $path = tempnam(sys_get_temp_dir(), 'laporan-error-import-');
                            app(ImportTransaksiService::class)->buatLaporanErrorXlsx(
                                auth()->user(), $data['file'], $path, pemetaan: $data['pemetaan'] ?? [],
                                buatKategoriOtomatis: (bool) ($data['buat_kategori_otomatis'] ?? false),
                            );

                            return response()->download($path, 'laporan-error-import-transaksi.xlsx')->deleteFileAfterSend(true);
                        }

                        $service = app(ImportTransaksiService::class);
                        $opsi = [
                            'pemetaan' => $data['pemetaan'] ?? [],
                            'buatKategoriOtomatis' => (bool) ($data['buat_kategori_otomatis'] ?? false),
                            'pengaruhiSaldo' => (bool) ($data['pengaruhi_saldo'] ?? true),
                        ];
                        $pratinjau = $service->pratinjau(auth()->user(), $data['file'], pemetaan: $opsi['pemetaan'], buatKategoriOtomatis: $opsi['buatKategoriOtomatis']);

                        if ($pratinjau['jumlah_baris'] > ImportTransaksiService::BATAS_BARIS_LANGSUNG) {
                            $service->antrekan(auth()->user(), $data['file'], ...$opsi);

                            Notification::make()
                                ->title($pratinjau['jumlah_baris'].' transaksi masuk antrean import')
                                ->body('Progres dapat dipantau pada Riwayat Import.')
                                ->info()
                                ->send();

                            return;
                        }

                        $hasil = $service->impor(auth()->user(), $data['file'], ...$opsi);

                        Notification::make()
                            ->title($hasil['jumlah_baris'].' transaksi berhasil diimpor')
                            ->body('Pemasukan Rp '.number_format($hasil['total_pemasukan'], 0, ',', '.').' · Pengeluaran Rp '.number_format($hasil['total_pengeluaran'], 0, ',', '.'))
                            ->success()
                            ->send();
                    })
                    ->color('info')
                    ->icon('heroicon-o-arrow-up-tray'),

            ])
                ->label('Import')
                ->icon('heroicon-o-ellipsis-vertical')
                ->button(),

            $this->buatAksiTambahTransaksi(),
        ];
    }

    /** @param array<string, mixed>|null $pratinjau */
    public function formatPratinjauImport(?array $pratinjau): HtmlString
    {
        if ($pratinjau === null) {
            return new HtmlString('<p>Unggah file untuk melihat hasil validasi sebelum import.</p>');
        }

        $jumlah = number_format((int) ($pratinjau['jumlah_baris'] ?? 0), 0, ',', '.');
        $pemasukan = number_format((int) ($pratinjau['total_pemasukan'] ?? 0), 0, ',', '.');
        $pengeluaran = number_format((int) ($pratinjau['total_pengeluaran'] ?? 0), 0, ',', '.');
        $errors = $pratinjau['errors'] ?? [];
        $kategoriBaru = $pratinjau['kategori_baru'] ?? [];
        $html = '<div class="space-y-2"><p><strong>'.$jumlah.'</strong> baris · Pemasukan Rp '.$pemasukan.' · Pengeluaran Rp '.$pengeluaran.'</p>';

        if ($kategoriBaru !== []) {
            $html .= '<div class="text-warning-600"><strong>Kategori yang akan dibuat:</strong><ul class="list-disc pl-5 text-sm">';

            foreach ($kategoriBaru as $jenis => $daftar) {
                foreach ($daftar as $nama) {
                    $html .= '<li>'.e($jenis.': '.$nama).'</li>';
                }
            }

            $html .= '</ul></div>';
        }

        if (($pratinjau['kategori_dihubungkan'] ?? []) !== []) {
            $html .= '<div class="text-warning-600"><strong>Kategori yang akan dihubungkan ke kas:</strong><ul class="list-disc pl-5 text-sm">';

            foreach ($pratinjau['kategori_dihubungkan'] as $keterangan) {
                $html .= '<li>'.e($keterangan).'</li>';
            }

            $html .= '</ul></div>';
        }

        if ($errors === []) {
            $html .= '<p class="text-success-600">Semua baris valid dan siap diimpor.</p>';
        } else {
            $html .= '<p class="text-danger-600"><strong>'.count($errors).' masalah ditemukan:</strong></p>';

            if (collect($errors)->contains(fn (string $error): bool => str_contains($error, 'kolom tanggal: format tanggal tidak valid'))) {
                $html .= '<p class="text-sm text-danger-600">Format tanggal yang benar: YYYY-MM-DD (contoh: 2026-09-15) atau YYYY-MM-DD HH:mm (contoh: 2026-09-15 14:30).</p>';
            }

            $html .= '<ul class="list-disc pl-5 text-sm text-danger-600">';

            foreach (array_slice($errors, 0, 20) as $error) {
                $html .= '<li>'.e($error).'</li>';
            }

            if (count($errors) > 20) {
                $html .= '<li>'.e('Masih ada '.(count($errors) - 20).' masalah lainnya.').'</li>';
            }

            $html .= '</ul>';

        }

        return new HtmlString($html.'</div>');
    }

    public function siapkanPemetaanImport(mixed $file, Set $set): void
    {
        if (! $file instanceof TemporaryUploadedFile) {
            $set('header_options', []);
            $set('pemetaan', []);
            $set('pratinjau', null);

            return;
        }

        try {
            $service = app(ImportTransaksiService::class);
            $header = $service->bacaHeader($file);
            $pemetaan = $service->sarankanPemetaan($header);
            $set('header_options', $header);
            $set('pemetaan', $pemetaan);
            $this->perbaruiPratinjauImport($file, $pemetaan, false, $set);
        } catch (ValidationException $exception) {
            $set('header_options', []);
            $set('pemetaan', []);
            $this->setErrorPratinjauImport($set, $exception);
        }
    }

    /** @param array<string, mixed> $pemetaan */
    public function perbaruiPratinjauImport(
        mixed $file,
        array $pemetaan,
        bool $buatKategoriOtomatis,
        Set $set,
    ): void {
        if (! $file instanceof TemporaryUploadedFile) {
            $set('pratinjau', null);

            return;
        }

        try {
            $hasil = app(ImportTransaksiService::class)->pratinjau(
                auth()->user(), $file, pemetaan: $pemetaan, buatKategoriOtomatis: $buatKategoriOtomatis,
            );
            $set('pratinjau', collect($hasil)->only([
                'jumlah_baris', 'total_pemasukan', 'total_pengeluaran', 'kategori_baru', 'kategori_dihubungkan', 'errors',
            ])->all());
        } catch (ValidationException $exception) {
            $this->setErrorPratinjauImport($set, $exception);
        }
    }

    private function setErrorPratinjauImport(Set $set, ValidationException $exception): void
    {
        $set('pratinjau', [
            'jumlah_baris' => 0,
            'total_pemasukan' => 0,
            'total_pengeluaran' => 0,
            'errors' => collect($exception->errors())->flatten()->all(),
        ]);
    }

    public function unduhTemplateImport(): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $path = tempnam(sys_get_temp_dir(), 'template-import-transaksi-');
        app(ImportTransaksiService::class)->buatTemplateXlsx($path, $user);

        return response()->streamDownload(function () use ($path): void {
            echo file_get_contents($path);
            @unlink($path);
        }, 'template-import-transaksi.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function getWidgetData(): array
    {
        return [
            ...$this->getBaseTableWidgetData(),
            'filterBukuKas' => $this->filterBukuKas,
            'filterDompet' => $this->filterDompet,
            'filterSumberAktivitas' => $this->filterSumberAktivitas,
        ];
    }

    public function getHeaderWidgets(): array
    {
        return filled($this->filterBukuKas) || filled($this->filterDompet) ? [KasOverview::class] : [];
    }
}
