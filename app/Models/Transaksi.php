<?php

namespace App\Models;

use App\Models\Scopes\UserScope;
use App\Observers\TransaksiObserver;
use App\Services\OpsiSelectCache;
use Database\Factories\TransaksiFactory;
use App\Models\SumberDana;
use App\Support\RupiahSingkat;
use App\Filament\Forms\KomponenNominal;
use App\Filament\Forms\SelectKasDanSumberDana;
use App\Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[ScopedBy([UserScope::class])]
#[ObservedBy([TransaksiObserver::class])]
class Transaksi extends Model
{
    /** @use HasFactory<TransaksiFactory> */
    use HasFactory, LogsActivity;

    // Mencatat seluruh atribut yang berubah ke activity log.
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
    }

    protected $guarded = [];

    protected $table = 'transaksi';

    protected $attributes = [
        'pengaruhi_saldo' => true,
    ];

    protected function casts(): array
    {
        return ['pengaruhi_saldo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Transaksi $transaksi): void {
            if ($transaksi->sumber_dana_id || ! $transaksi->user_id) {
                return;
            }

            $sumberDana = SumberDana::withoutGlobalScopes()->firstOrCreate(
                ['user_id' => $transaksi->user_id, 'nama_dompet' => 'Cash'],
                // Kolom nama_dompet dipertahankan; teks description tampil di UI sehingga memakai sumber dana.
                ['saldo' => 0, 'is_default' => true, 'jenis' => 'tunai', 'description' => 'Sumber dana tunai utama']
            );

            $transaksi->sumber_dana_id = $sumberDana->id;
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function buku_kas()
    {
        return $this->belongsTo(BukuKas::class);
    }

    public function sumberDana()
    {
        return $this->belongsTo(SumberDana::class, 'sumber_dana_id')->withTrashed();
    }

    public function pasanganTransfer()
    {
        return $this->hasMany(self::class, 'transfer_code', 'transfer_code');
    }

    public function utangPiutangDetail()
    {
        return $this->belongsTo(UtangPiutangDetail::class, 'utang_piutang_detail_id');
    }

    public function adalahRepresentasiUtangPiutang(): bool
    {
        return filled($this->utang_piutang_detail_id);
    }

    /** Label aktivitas Utang/Piutang, atau null untuk transaksi biasa. */
    public function labelAktivitas(): ?string
    {
        return $this->adalahRepresentasiUtangPiutang()
            ? $this->utangPiutangDetail?->labelAktivitas()
            : null;
    }

    /** Kelompok sumber aktivitas untuk filter daftar Transaksi. */
    public function tipeAktivitasUtangPiutang(): ?string
    {
        return $this->adalahRepresentasiUtangPiutang()
            ? $this->utangPiutangDetail?->tipeAktivitas()
            : null;
    }

    public function sumberDanaTujuan()
    {
        return $this->belongsTo(SumberDana::class, 'sumber_dana_id_tujuan')->withTrashed();
    }

    // Alias kompatibilitas untuk sisa referensi refactor Dompet ke Sumber Dana.
    public function dompet()
    {
        return $this->sumberDana();
    }

    public function getDompetIdAttribute(): ?int
    {
        return $this->attributes['sumber_dana_id'] ?? null;
    }

    public function setDompetIdAttribute(mixed $value): void
    {
        $this->attributes['sumber_dana_id'] = $value;
    }

    public function getDompetIdTujuanAttribute(): ?int
    {
        return $this->attributes['sumber_dana_id_tujuan'] ?? null;
    }

    public function setDompetIdTujuanAttribute(mixed $value): void
    {
        $this->attributes['sumber_dana_id_tujuan'] = $value;
    }

    public function scopeWhereDompetId($query, mixed $id)
    {
        return $query->where('sumber_dana_id', $id);
    }

    public function labelSumberDanaUntuk(User $user): string
    {
        return $this->sumberDana?->user_id === $user->id
            ? ($this->sumberDana?->nama_dompet ?? '-')
            : 'Sumber dana anggota';
    }

    // Alias kompatibilitas untuk sisa referensi refactor Dompet ke Sumber Dana.
    public function labelDompetUntuk(User $user): string
    {
        return $this->labelSumberDanaUntuk($user);
    }

    public function kategori()
    {
        return $this->belongsTo(Kategori::class)->withoutGlobalScopes();
    }

    /** Nama kelompok kategori untuk laporan dan ekspor. */
    public function namaKategoriLaporan(): string
    {
        if ($this->adalahRepresentasiUtangPiutang()) {
            return $this->labelAktivitas() ?? 'Utang/Piutang';
        }

        if (str_starts_with((string) $this->jenis, 'Transfer')) {
            return 'Transfer';
        }

        return $this->kategori?->nama
            ?? ($this->audit_saldo_dompet_detail_id ? 'Penyesuaian Saldo' : 'Tanpa kategori');
    }

    public function import_transaksi()
    {
        return $this->belongsTo(ImportTransaksi::class);
    }

    public function detailAuditSaldo()
    {
        return $this->belongsTo(AuditSaldoDompetDetail::class, 'audit_saldo_dompet_detail_id');
    }

    public function transaksiEmas()
    {
        return $this->hasOne(TransaksiEmas::class);
    }

    public function tujuan_buku_tabungan()
    {
        return $this->belongsTo(BukuKas::class);
    }

    public function asal_buku_tabungan()
    {
        return $this->belongsTo(BukuKas::class);
    }

    public static function form($transfer = false)
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])
                ->schema([
                    Select::make('jenis')
                        ->options([
                            'Pemasukan' => 'Pemasukan',
                            'Pengeluaran' => 'Pengeluaran',
                            'Transfer Pemasukan' => 'Transfer Pemasukan',
                            'Transfer Pengeluaran' => 'Transfer Pengeluaran',
                        ])
                        ->disabled()
                        ->visible(fn ($record) => $record),

                    SelectKasDanSumberDana::terapkan(
                        Select::make('buku_kas_id')
                            ->label(fn (?Transaksi $record): string => $record?->transfer_code && $record->tipe_transfer !== 'dompet' ? 'Kas asal' : 'Kas')
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, ?Transaksi $record): void {
                                // Kategori yang tidak terhubung ke kas baru dikosongkan.
                                if (! array_key_exists((int) $get('kategori_id'), static::opsiKategori((int) $get('buku_kas_id'), $record?->jenis))) {
                                    $set('kategori_id', null);
                                }
                            })
                            ->options(fn (): array => static::opsiBukuKasDefault())
                            ->disableOptionWhen(fn (string $value, ?Transaksi $record): bool => ! array_key_exists($value, static::opsiBukuKasYangDapatDikelola())
                                || (filled($record?->transfer_code) && BukuKas::find($value)?->user_id !== auth()->id()))
                            ->required()
                    ),

                    SelectKasDanSumberDana::terapkan(
                        Select::make('buku_kas_id_tujuan')
                            ->label('Kas tujuan')
                            ->options(fn (): array => static::opsiBukuKasDefault())
                            ->disableOptionWhen(fn (string $value): bool => ! array_key_exists($value, static::opsiBukuKasYangDapatDikelola())
                                || BukuKas::find($value)?->user_id !== auth()->id())
                            ->different('buku_kas_id')
                            ->required()
                            ->visible(fn (?Transaksi $record): bool => (bool) $record?->transfer_code && $record->tipe_transfer !== 'dompet')
                    ),

                    // Nama field memakai dompet_id agar kompatibel dengan test dan alur lama; relasi tetap sumberDana.
                    SelectKasDanSumberDana::terapkan(
                        Select::make('dompet_id')
                            ->label(fn (?Transaksi $record): string => $record?->tipe_transfer === 'dompet' || $transfer ? 'Sumber dana asal' : 'Sumber dana')
                            ->options(fn (): array => static::opsiSumberDanaSumberTransfer())
                            ->disableOptionWhen(fn (string $value): bool => ! array_key_exists($value, static::opsiDompetYangDapatDikelola()))
                            ->required()
                    ),

                    SelectKasDanSumberDana::terapkan(
                        Select::make('dompet_id_tujuan')
                            ->label('Sumber dana tujuan')
                            ->options(fn (): array => static::opsiSumberDanaSumberTransfer())
                            ->disableOptionWhen(fn (string $value): bool => ! array_key_exists($value, static::opsiDompetYangDapatDikelola()))
                            ->different('dompet_id')
                            ->required()
                            ->visible(fn (?Transaksi $record): bool => $transfer || $record?->tipe_transfer === 'dompet')
                    ),

                    Select::make('kategori_id')
                        ->label('Kategori')
                        ->hidden(
                            fn ($record = null) => $transfer || ($record && in_array(
                                $record->jenis,
                                ['Transfer Pemasukan', 'Transfer Pengeluaran']
                            ))
                        )
                        ->options(fn (Get $get, ?Transaksi $record): array => static::opsiKategori((int) $get('buku_kas_id'), $record?->jenis))
                        ->placeholder('Tanpa kategori'),

                    DateTimePicker::make('tanggal')
                        ->required()
                        ->seconds(false)
                        ->native(false)
                        ->closeOnDateSelection()
                        ->displayFormat('d M Y, H:i')
                        ->maxDate(now()),

                    KomponenNominal::terapkan(
                        TextInput::make('nominal')
                            ->required()
                            ->minValue(1)
                            ->placeholder('Contoh: 50.000')
                    ),

                    TextInput::make('deskripsi')
                        ->columnSpanFull(),
                ]),
        ];
    }

    public static function dataFormUbah(Transaksi $record): array
    {
        $data = $record->attributesToArray();

        if (! $record->transfer_code) {
            return $data;
        }

        $pasangan = static::withoutGlobalScopes()
            ->where('transfer_code', $record->transfer_code)
            ->get()
            ->keyBy('jenis');
        $asal = $pasangan->get('Transfer Pengeluaran');
        $tujuan = $pasangan->get('Transfer Pemasukan');

        if (! $asal || ! $tujuan) {
            return $data;
        }

        // Sertakan kunci lama dompet_id agar test kompatibilitas lama tetap membaca tujuan transfer.
        return array_replace($data, [
            'buku_kas_id' => $asal->buku_kas_id,
            'sumber_dana_id' => $asal->sumber_dana_id,
            'dompet_id' => $asal->sumber_dana_id,
            'buku_kas_id_tujuan' => $tujuan->buku_kas_id,
            'sumber_dana_id_tujuan' => $tujuan->sumber_dana_id,
            'dompet_id_tujuan' => $tujuan->sumber_dana_id,
        ]);
    }

    private static function batasiBukuKasYangDapatDikelola($query)
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function ($query) use ($user): void {
            if ($user->masaAktifBerlaku()) {
                $query->where('buku_kas.user_id', $user->id);
            } else {
                $query->whereKey(array_filter([
                    $user->idBukuKasUtama(),
                    $user->idBukuKasTambahanGratis(),
                ]));
            }

            $query->orWhereHas('shares', fn ($query) => $query
                ->aktif()
                ->where('user_id', $user->id)
                ->where('privilege', 'editor'));
        });
    }

    private static function batasiSumberDanaYangDapatDikelola($query)
    {
        $user = auth()->user();
        $query->withoutTrashed();

        if ($user->isAdmin() || $user->masaAktifBerlaku()) {
            return $query;
        }

        return $query->whereKey(array_filter([
            $user->idDompetUtama(),
            $user->idDompetTambahanGratis(),
        ]));
    }

    public static function opsiSumberDanaYangDapatDikelola(): array
    {
        return OpsiSelectCache::ingat('sumber_dana', fn (): array => static::batasiSumberDanaYangDapatDikelola(SumberDana::query())
            ->aktif()
            ->get()
            // Saldo singkat di label agar pengguna tahu isi tiap sumber dana saat memilih.
            ->mapWithKeys(fn (SumberDana $sumberDana): array => [
                $sumberDana->id => $sumberDana->nama_dompet.' · '.RupiahSingkat::format($sumberDana->saldo),
            ])
            ->all(), auth()->id(), 'dapat-dikelola');
    }

    // Alias kompatibilitas untuk sisa referensi refactor Dompet ke Sumber Dana.
    public static function opsiDompetYangDapatDikelola(): array
    {
        return static::opsiSumberDanaYangDapatDikelola();
    }

    public static function opsiSumberDanaSumberTransfer(): array
    {
        return OpsiSelectCache::ingat('sumber_dana', fn (): array => SumberDana::query()
            ->aktif()
            ->get()
            // Saldo singkat di label agar pengguna tahu isi tiap sumber dana saat memilih.
            ->mapWithKeys(fn (SumberDana $sumberDana): array => [
                $sumberDana->id => $sumberDana->nama_dompet.' · '.RupiahSingkat::format($sumberDana->saldo),
            ])
            ->all(), auth()->id(), 'aktif');
    }

    // Alias kompatibilitas untuk sisa referensi refactor Dompet ke Sumber Dana.
    public static function opsiDompetSumberTransfer(): array
    {
        return static::opsiSumberDanaSumberTransfer();
    }

    public static function opsiBukuKasDefault(): array
    {
        return OpsiSelectCache::ingat('buku-kas', fn (): array => BukuKas::query()
            ->aktif()
            ->urutanTabungan()
            ->get()
            // Saldo singkat di label agar pengguna tahu isi tiap kas saat memilih.
            ->mapWithKeys(fn (BukuKas $kas): array => [
                $kas->id => $kas->nama_buku.' · '.RupiahSingkat::format($kas->saldo),
            ])
            ->all(), auth()->id());
    }

    public static function opsiBukuKasMilikSendiri(?int $userId = null): array
    {
        $userId ??= auth()->id();

        return OpsiSelectCache::ingat('buku-kas', fn (): array => BukuKas::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->aktif()
            ->urutanTabungan()
            ->pluck('nama_buku', 'id')
            ->all(), $userId, 'milik-sendiri');
    }

    public static function opsiBukuKasTransfer(): array
    {
        return OpsiSelectCache::ingat('buku-kas', function (): array {
            $opsiBukuKas = static::opsiBukuKasYangDapatDikelola();
            $idBukuKasMilikSendiri = BukuKas::query()
                ->where('user_id', auth()->id())
                ->aktif()
                ->whereKey(array_keys($opsiBukuKas))
                ->pluck('id')
                ->all();

            return array_intersect_key($opsiBukuKas, array_flip($idBukuKasMilikSendiri));
        }, auth()->id(), 'transfer');
    }

    /**
     * Opsi kas untuk filter daftar transaksi: kas milik sendiri lebih dulu
     * mengikuti urutan yang sama dengan daftar kas di dashboard, lalu kas
     * kolaborasi di paling bawah dengan keterangan kolaborasi dan nama pemilik.
     *
     * @return array<int, array{label: string, kolaborasi: bool, owner: ?string}>
     */
    public static function opsiBukuKasFilterTransaksi(): array
    {
        return OpsiSelectCache::ingat('buku-kas', function (): array {
            $opsi = [];

            // Kas milik sendiri mengikuti urutan yang sama dengan daftar kas di dashboard,
            // dengan pembatasan kuota yang sama saat masa aktif kedaluwarsa.
            $pengguna = auth()->user();
            $kasSendiri = BukuKas::query()
                ->where('user_id', $pengguna->id)
                ->aktif()
                ->when(! $pengguna->masaAktifBerlaku() && ! $pengguna->isAdmin(), fn ($query) => $query->whereKey(array_filter([
                    $pengguna->idBukuKasUtama(),
                    $pengguna->idBukuKasTambahanGratis(),
                ])))
                ->urutanTabungan()
                ->get();

            foreach ($kasSendiri as $kas) {
                $opsi[$kas->id] = ['label' => $kas->nama_buku, 'kolaborasi' => false, 'owner' => null];
            }

            // Kas kolaborasi disusun di paling bawah dengan nama pemiliknya.
            $kasKolaborasi = BukuKas::withoutGlobalScopes()
                ->whereHas('shares', fn ($query) => $query->aktif()->where('user_id', auth()->id()))
                ->where('user_id', '<>', auth()->id())
                ->aktif()
                ->orderBy('is_tabungan')
                ->orderBy('nama_buku')
                ->orderBy('id')
                ->with('user')
                ->get();

            foreach ($kasKolaborasi as $kas) {
                $opsi[$kas->id] = [
                    'label' => $kas->nama_buku,
                    'kolaborasi' => true,
                    'owner' => $kas->user?->name,
                ];
            }

            return $opsi;
        }, auth()->id(), 'filter-transaksi');
    }

    public static function opsiBukuKasYangDapatDikelola(): array
    {
        return OpsiSelectCache::ingat('buku-kas', fn (): array => static::batasiBukuKasYangDapatDikelola(BukuKas::query())
            ->aktif()
            ->urutanTabungan()
            ->get()
            // Saldo singkat di label agar pengguna tahu isi tiap kas saat memilih.
            ->mapWithKeys(fn (BukuKas $kas): array => [
                $kas->id => $kas->nama_buku.' · '.RupiahSingkat::format($kas->saldo),
            ])
            ->all(), auth()->id(), 'dapat-dikelola');
    }

    /** Kategori yang terhubung ke kas tertentu; cache disimpan per kas. */
    public static function opsiKategori(?int $bukuKasId, ?string $tipe = null): array
    {
        // Daftar kategori hanya dibuka untuk kas yang dapat dikelola pengguna.
        if (! $bukuKasId || ! array_key_exists($bukuKasId, static::opsiBukuKasYangDapatDikelola())) {
            return [];
        }

        $tipe = auth()->user()->pisahkanTipeKategori() && in_array($tipe, ['Pemasukan', 'Pengeluaran'], true)
            ? $tipe
            : 'semua';

        return OpsiSelectCache::ingat('kategori', fn (): array => Kategori::withoutGlobalScopes()
            ->whereIn('id', DB::table('kategori_kas')->where('buku_kas_id', $bukuKasId)->select('kategori_id'))
            // Kategori bertipe Semua selalu ikut tampil walau dropdown difilter sesuai tipe transaksi.
            ->when($tipe !== 'semua', fn ($query) => $query->whereIn('tipe', [$tipe, 'Semua']))
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all(), $bukuKasId, $tipe);
    }
}
