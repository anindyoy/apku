<?php

namespace App\Models;

use App\Models\Concerns\MembersihkanCacheOpsiSelect;
use App\Models\Scopes\UserScope;
use App\Services\OpsiSelectCache;
use Database\Factories\BukuKasFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[ScopedBy([UserScope::class])]
class BukuKas extends Model
{
    /** @use HasFactory<BukuKasFactory> */
    use HasFactory, MembersihkanCacheOpsiSelect, LogsActivity;

    protected $table = 'buku_kas';

    protected $guarded = [];

    protected $attributes = [
        'is_active' => true,
    ];

    // Mencatat seluruh atribut yang berubah ke activity log.
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'is_tabungan' => 'boolean',
            'pernah_dikolaborasikan' => 'boolean',
            'goal' => 'integer',
            'tanggal_goal' => 'date',
        ];
    }

    /** Scope untuk menempatkan kas aktif dan kas utama lebih dulu, lalu mengurutkan tipe serta nama. */
    public function scopeUrutanTabungan(Builder $query): Builder
    {
        return $query->reorder()
            ->orderByDesc($query->qualifyColumn('is_active'))
            ->orderByDesc($query->qualifyColumn('is_default'))
            ->orderBy($query->qualifyColumn('is_tabungan'))
            ->orderBy($query->qualifyColumn('nama_buku'));
    }

    /**
     * Scope daftar kas: seluruh kas milik sendiri lebih dulu, lalu kas kolaborasi,
     * dengan urutan tabungan berlaku di dalam masing-masing kelompok.
     */
    public function scopeUrutanListKas(Builder $query, ?int $userId = null): Builder
    {
        $userId ??= auth()->id() ?? 0;

        return $query->reorder()
            ->orderByRaw(
                'CASE WHEN '.$query->qualifyColumn('user_id').' = ? THEN 0 ELSE 1 END',
                [$userId],
            )
            ->orderByDesc($query->qualifyColumn('is_active'))
            ->orderByDesc($query->qualifyColumn('is_default'))
            ->orderBy($query->qualifyColumn('is_tabungan'))
            ->orderBy($query->qualifyColumn('nama_buku'))
            ->orderBy($query->qualifyColumn('id'));
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Mendapatkan kalkulasi progres dan status tabungan. */
    public function progresTabungan(?\Carbon\CarbonInterface $hariIni = null, ?bool $isPremium = null): \App\Support\ProgresTabungan
    {
        return \App\Support\ProgresTabungan::dari($this, $hariIni, $isPremium);
    }

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderByDesc('is_default')
                ->orderByRaw("CASE WHEN nama_buku = 'Kas Utama' THEN 1 ELSE 2 END")
                ->orderBy('nama_buku');
        });

        $bersihkanKolaborator = function (BukuKas $kas): void {
            $kas->bersihkanCacheKolaborator();
        };

        static::saved($bersihkanKolaborator);
        static::deleted($bersihkanKolaborator);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transaksi()
    {
        return $this->hasMany(Transaksi::class);
    }

    public function kategori()
    {
        return $this->belongsToMany(Kategori::class, 'kategori_kas', 'buku_kas_id', 'kategori_id');
    }

    /** @return array<int, int> */
    public function idKategori(): array
    {
        return DB::table('kategori_kas')
            ->where('buku_kas_id', $this->id)
            ->pluck('kategori_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function tabunganEmas()
    {
        return $this->hasMany(TabunganEmas::class);
    }

    public function shares()
    {
        return $this->hasMany(ShareBuku::class);
    }

    public function anggota()
    {
        return $this->belongsToMany(User::class, 'share_buku')
            ->withPivot(['privilege', 'berlaku_mulai', 'berlaku_sampai', 'invited_by_user_id'])
            ->withTimestamps();
    }

    public static function getRandomBukuKas($user_id)
    {
        return self::where('user_id', $user_id)
            ->inRandomOrder();
    }

    /**
     * Opsi kas yang kategorinya dapat dikelola pengguna, terformat dengan label kas bersama jika ada.
     *
     * @return array<int, array{label: string, user_id: int}>
     */
    public static function opsiKasKelolaKategori(User $user): array
    {
        return OpsiSelectCache::ingat('buku-kas', function () use ($user): array {
            return static::query()->urutanTabungan()->with('user:id,name')->get()
                ->filter(fn (BukuKas $kas): bool => $user->dapatMengelolaKategoriPada($kas))
                ->mapWithKeys(fn (BukuKas $kas): array => [
                    $kas->id => [
                        'label' => $kas->user_id === $user->id
                            ? $kas->nama_buku
                            : $kas->nama_buku.' (kas bersama '.($kas->user?->name ?? '-').')',
                        'user_id' => $kas->user_id,
                    ],
                ])
                ->all();
        }, $user->id, 'kelola-kategori');
    }

    /** Membersihkan cache opsi kas untuk seluruh kolaborator pada kas ini. */
    public function bersihkanCacheKolaborator(): void
    {
        if (! $this->pernah_dikolaborasikan) {
            return;
        }

        $idAnggota = $this->anggota()->pluck('users.id')->all();
        foreach ($idAnggota as $userId) {
            OpsiSelectCache::bersihkan('buku-kas', (int) $userId);
        }
    }

    protected function cacheOpsiSelectEntitas(): string
    {
        return 'buku-kas';
    }
}
