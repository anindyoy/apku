<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HidesFromAdminNavigation;
use App\Filament\Resources\TransaksiResource\Pages;
use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Filament\Resources\TransaksiResource\Widgets\KasOverview;
use App\Models\Transaksi;
use App\Services\TransaksiService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class TransaksiResource extends Resource
{
    use HidesFromAdminNavigation;

    protected static ?string $model = Transaksi::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Transaksi';

    protected static ?string $pluralLabel = 'Transaksi';

    protected static ?string $slug = 'transaksi';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->schema(Transaksi::form());
    }

    public static function table(Table $table): Table
    {
        return $table
            // Muat relasi kas dan pencatat sekaligus agar badge kolaborasi tidak memicu query per baris.
            ->modifyQueryUsing(
                fn (Builder $query) => $query->with(['buku_kas', 'user'])
            )
            ->modifyQueryUsing(
                fn (Builder $query) => static::queryDenganSaldo($query)
            )
            ->modifyQueryUsing(
                fn (Builder $query) => static::sembunyikanDuplikatTransfer($query)
            )
            ->stackedOnMobile()
            ->searchPlaceholder('Cari deskripsi...')
            ->paginated([10, 25, 50])
            ->columns(static::transactionColumns())
            ->recordClasses(fn (Transaksi $record): string => 'transaction-record transaction-record--'.static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
            ->defaultSort('tanggal', 'desc')
            ->recordUrl(null)
            ->recordAction('edit')
            ->filters([
            ])
            ->actions(static::transactionActions());
    }

    public static function queryDenganSaldo(Builder $query): Builder
    {
        $dampakBerikutnya = static function (string $kolom): string {
            return '(SELECT COALESCE(SUM(CASE WHEN riwayat.jenis IN (\'Pemasukan\', \'Transfer Pemasukan\') THEN riwayat.nominal ELSE -riwayat.nominal END), 0)'
                .' FROM transaksi AS riwayat WHERE riwayat.'.$kolom.' = transaksi.'.$kolom
                .' AND riwayat.pengaruhi_saldo = 1'
                .' AND (riwayat.tanggal > transaksi.tanggal OR (riwayat.tanggal = transaksi.tanggal AND riwayat.id > transaksi.id)))';
        };

        return $query->select('transaksi.*')
            ->with(['utangPiutangDetail.utang_piutang'])
            ->selectRaw('(SELECT saldo FROM buku_kas WHERE buku_kas.id = transaksi.buku_kas_id) - '.$dampakBerikutnya('buku_kas_id').' AS saldo')
            // Alias tetap saldo_dompet agar riwayat saldo kompatibel dengan test dan tampilan lama.
            ->selectRaw('(SELECT saldo FROM sumber_dana WHERE sumber_dana.id = transaksi.sumber_dana_id) - '.$dampakBerikutnya('sumber_dana_id').' AS saldo_dompet');
    }

    /**
     * Sembunyikan sisi masuk dari pasangan transfer agar satu transfer hanya tampil sekali.
     * Subkueri mengikuti keseluruhan filter yang sudah diterapkan daftar; bila hanya sisi
     * masuk yang cocok, sisi masuk tetap ditampilkan sebagai wakil.
     */
    public static function sembunyikanDuplikatTransfer(Builder $query): Builder
    {
        $transferKeluar = (clone $query)
            ->select('transaksi.transfer_code')
            ->where('jenis', 'Transfer Pengeluaran')
            ->whereNotNull('transfer_code')
            ->where('transfer_code', '!=', '');

        // MariaDB menolak LIMIT pada subkueri IN, sedangkan batas halaman diterapkan kemudian.
        $transferKeluar->getQuery()->limit = null;
        $transferKeluar->getQuery()->offset = null;
        $transferKeluar->getQuery()->orders = null;

        return $query->where(function (Builder $query) use ($transferKeluar): void {
            $query->where('jenis', '!=', 'Transfer Pemasukan')
                ->orWhereNull('transfer_code')
                ->orWhere('transfer_code', '')
                ->orWhereNotIn('transfer_code', $transferKeluar);
        });
    }

    public static function transactionActions(): array
    {
        return [
            Action::make('infoAkses')
                ->label(fn (Transaksi $record): string => static::alasanTransaksiTidakDapatDikelola($record)['label'] ?? 'Informasi akses')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning')
                ->visible(fn (Transaksi $record): bool => static::alasanTransaksiTidakDapatDikelola($record) !== null)
                ->modalHeading(fn (Transaksi $record): string => static::alasanTransaksiTidakDapatDikelola($record)['label'] ?? 'Informasi akses')
                ->modalDescription(fn (Transaksi $record): string => static::alasanTransaksiTidakDapatDikelola($record)['description'] ?? '')
                ->modalIcon('heroicon-o-exclamation-triangle')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup'),

            Action::make('edit')
                ->label('Ubah')
                ->icon('heroicon-o-pencil-square')
                ->color('info')
                ->modalHeading('Ubah transaksi')
                ->modalSubmitActionLabel('Simpan')
                ->form(Transaksi::form())
                ->fillForm(fn (Transaksi $record): array => Transaksi::dataFormUbah($record))
                ->hidden(fn ($record): bool => auth()->user()->isAdmin()
                    || $record->adalahRepresentasiUtangPiutang()
                    || $record->user_id !== auth()->id()
                    || ! auth()->user()->dapatMengelolaTransaksiPada($record->buku_kas)
                    || ! auth()->user()->dapatMengelolaTransaksiPadaDompet($record->dompet))
                ->action(fn (Transaksi $record, array $data): Transaksi => app(TransaksiService::class)->ubah(auth()->user(), $record, $data)),

            DeleteAction::make()
                ->color('danger')
                ->hidden(fn ($record): bool => auth()->user()->isAdmin()
                    || $record->adalahRepresentasiUtangPiutang()
                    || $record->user_id !== auth()->id()
                    || ! auth()->user()->dapatMengelolaTransaksiPada($record->buku_kas)
                    || ! auth()->user()->dapatMengelolaTransaksiPadaDompet($record->dompet))
                ->using(fn (Transaksi $record): bool => app(TransaksiService::class)->hapus(auth()->user(), $record)),
        ];
    }

    public static function alasanTransaksiTidakDapatDikelola(Transaksi $record): ?array
    {
        $user = auth()->user();
        if ($user->isAdmin()) {
            return null;
        }
        if ($record->adalahRepresentasiUtangPiutang()) {
            return [
                'label' => 'Aktivitas Utang/Piutang',
                'description' => 'Catatan ini dibuat dari menu Utang atau Piutang. Perubahan dilakukan pada halaman detail Utang/Piutang terkait.',
            ];
        }

        if ($record->user_id !== $user->id) {
            return ['label' => 'Hanya dapat dilihat', 'description' => 'Transaksi ini dicatat oleh pengguna lain. Hanya pencatat yang memiliki hak pengelolaan kas dan sumber dana yang dapat mengubah atau menghapusnya.'];
        }
        if (! $record->buku_kas || ! $user->dapatMengelolaTransaksiPada($record->buku_kas)) {
            return $record->buku_kas?->user_id === $user->id
                ? ['label' => 'Kas tidak aktif', 'description' => 'Kas ini memiliki akses terbatas. Akun Reguler dapat mengelola kas utama dan satu kas tambahan gratis. Aktifkan atau perpanjang Premium untuk mengubah dan menghapus transaksi pada kas tambahan lainnya.']
                : ['label' => 'Akses kas terbatas', 'description' => 'Hak pengelolaan kas bersama tidak tersedia. Periksa masa akses dan peran Editor dengan pemilik kas, serta status akses kas milik pemiliknya.'];
        }
        if (! $record->dompet || ! $user->dapatMengelolaTransaksiPadaDompet($record->dompet)) {
            return ['label' => 'Sumber dana tidak aktif', 'description' => 'Sumber dana transaksi ini tidak dapat dikelola. Akun Reguler dapat mengelola sumber dana utama dan satu sumber dana tambahan gratis. Periksa kepemilikan sumber dana dan masa aktif Premium Anda.'];
        }

        return null;
    }

    public static function mobileSummaryColumn(): ViewColumn
    {
        return ViewColumn::make('ringkasan_mobile')
            ->label('Transaksi')
            ->view('filament.tables.columns.transaksi-mobile')
            ->viewData(fn ($livewire): array => [
                'filterKasAktif' => filled($livewire->filterBukuKas ?? $livewire->tableFilters['buku_kas_id']['value'] ?? null),
                'filterSumberDanaAktif' => filled($livewire->filterDompet ?? $livewire->tableFilters['dompet_id']['value'] ?? null),
            ])
            ->hiddenFrom('md');
    }

    public static function keteranganPencatat(Transaksi $record): ?string
    {
        return $record->user_id !== auth()->id() && $record->buku_kas?->pernah_dikolaborasikan
            ? 'Dicatat oleh: '.($record->user?->name ?? '-')
            : null;
    }

    /**
     * Menentukan apakah transaksi berada pada kas kolaborasi dari sudut pandang pengguna yang login.
     * Kas milik pengguna lain yang dibagikan selalu kolaborasi, siapa pun pencatatnya.
     * Pada kas milik sendiri, transaksi kolaborasi adalah yang dicatat pengguna lain
     * pada kas yang sedang atau pernah dikolaborasikan dengan akun lain.
     */
    public static function adalahTransaksiKasKolaborasi(Transaksi $record): bool
    {
        $kas = $record->buku_kas;

        if (! $kas) {
            return false;
        }

        return $kas->user_id !== auth()->id()
            || ($record->user_id !== auth()->id() && $kas->pernah_dikolaborasikan);
    }

    public static function transactionColumns(): array
    {
        return [
            static::mobileSummaryColumn(),

            IconColumn::make('jenis')
                ->visibleFrom('md')
                ->label('Tipe')
                ->getStateUsing(fn (Transaksi $record): string => $record->labelAktivitas() ?? $record->jenis)
                ->tooltip(fn ($state) => $state)
                ->icon(fn (mixed $state, Transaksi $record): string => match ($record->labelAktivitas() ?? $state) {
                    'Utang' => 'heroicon-o-arrow-down-on-square',
                    'Pembayaran Utang' => 'heroicon-o-arrow-up-on-square',
                    'Piutang' => 'heroicon-o-arrow-up-on-square',
                    'Pembayaran Piutang' => 'heroicon-o-arrow-down-on-square',
                    'Pemasukan' => 'heroicon-o-arrow-down-on-square',
                    'Pengeluaran' => 'heroicon-o-arrow-up-on-square',
                    'Transfer Pemasukan', 'Transfer Pengeluaran' => 'heroicon-o-arrow-path-rounded-square',
                    default => 'heroicon-o-question-mark-circle',
                })
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

            TextColumn::make('tanggal')
                ->visibleFrom('md')
                ->formatStateUsing(fn ($state) => new \Illuminate\Support\HtmlString(e(date('d M Y', strtotime($state))).'<br>'.e(date('H:i', strtotime($state)))))
                ->wrap()
                ->description(fn (Transaksi $record): ?string => static::keteranganPencatat($record))
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

            TextColumn::make('buku_kas.nama_buku')
                ->visibleFrom('md')
                ->label('Kas')
                ->getStateUsing(fn (Transaksi $record): string => str_starts_with($record->jenis, 'Transfer') ? '—' : ($record->buku_kas?->nama_buku ?? '—'))
                // Pembeda kas kolaborasi di bawah nama kas pada tampilan desktop.
                ->description(fn (Transaksi $record): ?string => ! str_starts_with($record->jenis, 'Transfer') && static::adalahTransaksiKasKolaborasi($record) ? 'Kas kolaborasi' : null)
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

            TextColumn::make('sumber_dana')
                ->visibleFrom('md')
                ->label('Sumber dana')
                ->getStateUsing(fn (Transaksi $record): string => $record->tipe_transfer === 'dompet' ? '—' : (str_starts_with($record->jenis, 'Transfer') ? '—' : $record->labelSumberDanaUntuk(auth()->user())))
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

            TextColumn::make('kategori')
                ->visibleFrom('md')
                ->label('Kategori / rincian')
                ->getStateUsing(fn (Transaksi $record) => static::rincianDesktop($record))
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $query) use ($search): void {
                        $query->where('deskripsi', 'like', "%{$search}%")
                            ->orWhereHas('utangPiutangDetail.utang_piutang', fn (Builder $query): Builder => $query
                                ->where('kepada', 'like', "%{$search}%")
                                ->orWhere('deskripsi', 'like', "%{$search}%"));
                    });
                })
                ->description(
                    fn ($record) => $record->deskripsi
                        ? ('Deskripsi: '.$record->deskripsi) : ''
                )
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
                ->wrap(),

            TextColumn::make('nominal')
                ->visibleFrom('md')
                ->alignEnd()
                ->formatStateUsing(fn ($state, Transaksi $record): string => match ($record->jenis) { 'Pemasukan' => '+ ', 'Pengeluaran' => '− ', default => '' }.'Rp '.number_format((float) $state, 0, ',', '.'))
                ->color(fn (Transaksi $record): string => static::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
                ->description(function (Transaksi $record, $livewire): ?string {
                    $saldo = [];

                    if (filled($livewire->filterBukuKas ?? null)) {
                        $saldo[] = 'Saldo kas: Rp '.number_format((float) $record->saldo, 0, ',', '.');
                    }

                    if (filled($livewire->filterDompet ?? null)) {
                        $saldo[] = 'Saldo sumber dana: Rp '.number_format((float) $record->saldo_dompet, 0, ',', '.');
                    }

                    return filled($saldo) ? implode(' · ', $saldo) : null;
                }),
        ];
    }

    public static function rincianDesktop(Transaksi $record): string
    {
        if (! str_starts_with($record->jenis, 'Transfer')) {
            return static::getKategoriLabel($record) ?? 'Tanpa kategori';
        }

        if ($record->tipe_transfer === 'dompet') {
            $pasangan = $record->transfer_code ? $record->pasanganTransfer : collect([$record]);
            $asal = $pasangan->firstWhere('jenis', 'Transfer Pengeluaran');
            $tujuan = $pasangan->firstWhere('jenis', 'Transfer Pemasukan');

            return ($asal?->labelSumberDanaUntuk(auth()->user()) ?? '—').' → '.($tujuan?->labelSumberDanaUntuk(auth()->user()) ?? '—');
        }

        $asal = $record->jenis === 'Transfer Pengeluaran' ? $record->buku_kas : $record->asal_buku_tabungan;
        $tujuan = $record->jenis === 'Transfer Pemasukan' ? $record->buku_kas : $record->tujuan_buku_tabungan;

        return ($asal?->nama_buku ?? '—').' → '.($tujuan?->nama_buku ?? '—');
    }

    public static function getWarnaTipeTransaksi(string $jenis, ?string $tipeTransfer = null, ?Transaksi $record = null): string
    {
        $labelAktivitas = $record?->labelAktivitas();

        if ($labelAktivitas !== null) {
            return match ($labelAktivitas) {
                'Utang' => 'info',
                'Pembayaran Utang' => 'warning',
                'Piutang' => 'danger',
                'Pembayaran Piutang' => 'success',
                default => 'gray',
            };
        }

        return match ($jenis) {
            'Pemasukan' => 'success',
            'Pengeluaran' => 'danger',
            'Transfer Pemasukan', 'Transfer Pengeluaran' => $tipeTransfer === 'dompet' ? 'warning' : 'info',
            default => 'gray',
        };
    }

    public static function getKategoriLabel(Transaksi $transaksi): ?string
    {
        if ($transaksi->adalahRepresentasiUtangPiutang()) {
            return $transaksi->labelAktivitas() ?? 'Utang/Piutang';
        }

        $label = match ($transaksi->jenis) {
            'Transfer Pemasukan' => $transaksi->tipe_transfer === 'dompet'
                ? 'Transfer masuk sumber dana'
                : 'Transfer dari '.($transaksi->asal_buku_tabungan?->nama_buku ?? '-'),
            'Transfer Pengeluaran' => $transaksi->tipe_transfer === 'dompet'
                ? 'Transfer keluar sumber dana'
                : 'Transfer ke '.($transaksi->tujuan_buku_tabungan?->nama_buku ?? '-'),
            default => $transaksi->kategori?->nama
                ?? ($transaksi->audit_saldo_dompet_detail_id ? 'Penyesuaian Saldo' : null),
        };

        return filled($label) ? Str::ucfirst($label) : null;
    }

    public static function getWidgets(): array
    {
        return [
            KasOverview::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransaksis::route('/'),
            // 'create' => Pages\CreateTransaksi::route('/create'),
            // 'edit' => Pages\EditTransaksi::route('/{record}/edit'),
        ];
    }
}
