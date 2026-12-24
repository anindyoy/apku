<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HidesFromAdminNavigation;
use App\Filament\Forms\SelectKasDanSumberDana;
use App\Filament\Resources\TransaksiResource;
use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\Transaksi;
use App\Services\OpsiSelectCache;
use App\Services\TransaksiService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PencarianTransaksi extends Page implements HasTable
{
    use HidesFromAdminNavigation;
    use InteractsWithTable {
        getFilteredTableQuery as protected getBaseFilteredTableQuery;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?string $navigationLabel = 'Cari Transaksi';

    protected static ?string $title = 'Pencarian Global Transaksi';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.pencarian-transaksi';

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $query = TransaksiResource::queryDenganSaldo(Transaksi::query()->with([
                    'buku_kas:id,user_id,nama_buku,is_active,is_default,pernah_dikolaborasikan',
                    'kategori:id,nama',
                    'asal_buku_tabungan:id,nama_buku',
                    'tujuan_buku_tabungan:id,nama_buku',
                    'user:id,name',
                    'dompet' => fn ($query) => $query->withTrashed(),
                    'sumberDanaTujuan' => fn ($query) => $query->withTrashed(),
                ]));

                return filled($this->getTableSearch())
                    ? $query
                    : $query->whereRaw('1 = 0');
            })
            ->searchPlaceholder('Cari deskripsi, kategori, kas, tipe, nominal, atau pengguna...')
            ->emptyStateHeading(fn (): string => filled($this->getTableSearch())
                ? 'Transaksi tidak ditemukan'
                : 'Masukkan kata pencarian')
            ->emptyStateDescription(fn (): string => filled($this->getTableSearch())
                ? 'Coba gunakan kata pencarian atau filter yang berbeda.'
                : 'Tabel akan menampilkan hasil setelah pencarian dilakukan.')
            ->emptyStateIcon('heroicon-o-magnifying-glass')
            ->stackedOnMobile()
            ->columns([
                TransaksiResource::mobileSummaryColumn(),

                IconColumn::make('jenis')
                    ->visibleFrom('md')
                    ->label('Tipe')
                    ->searchable()
                    ->getStateUsing(fn (Transaksi $record): string => $record->labelAktivitas() ?? $record->jenis)
                    ->tooltip(fn (string $state): string => $state)
                    ->icon(fn (mixed $state, Transaksi $record): string => match ($record->labelAktivitas() ?? $state) {
                        'Utang', 'Pembayaran Piutang', 'Pemasukan' => 'heroicon-o-arrow-down-on-square',
                        'Piutang', 'Pembayaran Utang', 'Pengeluaran' => 'heroicon-o-arrow-up-on-square',
                        'Transfer Pemasukan', 'Transfer Pengeluaran' => 'heroicon-o-arrow-path-rounded-square',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->color(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

                TextColumn::make('tanggal')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn ($state) => date('d M Y, H:i', strtotime($state)))
                    ->description(fn (Transaksi $record): ?string => TransaksiResource::keteranganPencatat($record))
                    ->sortable()
                    ->color(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

                TextColumn::make('buku_kas.nama_buku')
                    ->visibleFrom('md')
                    ->label('Kas')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Transaksi $record): string => 'Sumber dana: '.$record->labelDompetUntuk(auth()->user())
                        .(TransaksiResource::adalahTransaksiKasKolaborasi($record) ? ' • Kas kolaborasi' : ''))
                    ->color(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),

                TextColumn::make('kategori')
                    ->visibleFrom('md')
                    ->label('Kategori')
                    ->getStateUsing(fn (Transaksi $record): string => TransaksiResource::getKategoriLabel($record) ?? 'Tanpa kategori')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $query) use ($search): void {
                            $query
                                ->where('deskripsi', 'like', "%{$search}%")
                                ->orWhereHas('kategori', fn (Builder $query) => $query->where('nama', 'like', "%{$search}%"))
                                ->orWhereHas('asal_buku_tabungan', fn (Builder $query) => $query->where('nama_buku', 'like', "%{$search}%"))
                                ->orWhereHas('tujuan_buku_tabungan', fn (Builder $query) => $query->where('nama_buku', 'like', "%{$search}%"))
                                ->orWhereHas('user', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                                ->orWhereHas('utangPiutangDetail.utang_piutang', fn (Builder $query) => $query->where('kepada', 'like', "%{$search}%"));
                        });
                    })
                    ->description(fn (Transaksi $record): string => $record->deskripsi ? 'Deskripsi: '.$record->deskripsi : '')
                    ->color(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
                    ->wrap(),

                TextColumn::make('nominal')
                    ->visibleFrom('md')
                    ->numeric()
                    ->prefix('Rp ')
                    ->searchable()
                    ->sortable()
                    ->color(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record)),
            ])
            ->recordClasses(fn (Transaksi $record): string => 'transaction-record transaction-record--'.TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record))
            ->filters([
                SelectFilter::make('jenis')
                    ->label('Tipe transaksi')
                    ->options([
                        'Pemasukan' => 'Pemasukan',
                        'Pengeluaran' => 'Pengeluaran',
                        'Transfer Pemasukan' => 'Transfer Pemasukan',
                        'Transfer Pengeluaran' => 'Transfer Pengeluaran',
                    ]),

                SelectKasDanSumberDana::terapkanFilter(
                    SelectFilter::make('buku_kas_id')
                        ->label('Kas')
                        ->options(fn (): array => Transaksi::opsiBukuKasDefault())
                ),

                SelectKasDanSumberDana::terapkanFilter(
                    SelectFilter::make('dompet_id')
                        ->label('Sumber dana')
                        ->options(fn (): array => Transaksi::opsiSumberDanaSumberTransfer())
                ),
            ])
            ->recordUrl(null)
            ->recordAction(null)
            ->actions([
                Action::make('edit')
                    ->label('Ubah')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->modalHeading('Ubah transaksi')
                    ->modalSubmitActionLabel('Simpan')
                    ->form(Transaksi::form())
                    ->fillForm(fn (Transaksi $record): array => Transaksi::dataFormUbah($record))
                    ->hidden(fn (Transaksi $record): bool => ! $this->dapatMengelola($record))
                    ->action(fn (Transaksi $record, array $data): Transaksi => app(TransaksiService::class)->ubah(auth()->user(), $record, $data)),

                DeleteAction::make()
                    ->hidden(fn (Transaksi $record): bool => ! $this->dapatMengelola($record))
                    ->using(fn (Transaksi $record): bool => app(TransaksiService::class)->hapus(auth()->user(), $record)),
            ])
            ->defaultSort('tanggal', 'desc')
            ->paginated([10, 25, 50]);
    }

    public function getFilteredTableQuery(): ?Builder
    {
        $query = $this->getBaseFilteredTableQuery();

        return $query ? TransaksiResource::sembunyikanDuplikatTransfer($query) : null;
    }

    private function dapatMengelola(Transaksi $transaksi): bool
    {
        $user = auth()->user();

        return $user !== null
            && ! $user->isAdmin()
            && $transaksi->user_id === $user->id
            && $transaksi->buku_kas !== null
            && $user->dapatMengelolaTransaksiPada($transaksi->buku_kas)
            && $transaksi->dompet !== null
            && $user->dapatMengelolaTransaksiPadaDompet($transaksi->dompet);
    }
}
