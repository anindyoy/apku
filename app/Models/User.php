<?php

namespace App\Models;

use App\Observers\UserObserver;
use Database\Factories\UserFactory;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Jeffgreco13\FilamentBreezy\Traits\TwoFactorAuthenticatable;

// #[ObservedBy([UserObserver::class])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'hp',
        'type',
        'masa_aktif',
        'email_verified_at',
        'paket_langganan_dipilih_id',
        'tabungan_emas_aktif',
        'pemeriksaan_saldo_aktif',
        'tampilkan_hitung_uang_kas',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function canImpersonate(): bool
    {
        return app()->environment('local') && $this->isAdmin();
    }

    public function canBeImpersonated(): bool
    {
        return ! $this->isAdmin();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>CustomSeeder
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // Waktu login terakhir diperbarui oleh listener event Login.
            'last_login_at' => 'datetime',
            'masa_aktif' => 'date',
            'password' => 'hashed',
            'dashboard_settings' => 'array',
            'pisahkan_tipe_kategori' => 'boolean',
            'paket_langganan_dipilih_id' => 'integer',
            'tabungan_emas_aktif' => 'boolean',
            'pemeriksaan_saldo_aktif' => 'boolean',
            'tampilkan_hitung_uang_kas' => 'boolean',
            'hitung_tabungan_di_total' => 'boolean',
        ];
    }

    public function masaAktifBerlaku(): bool
    {
        return $this->masa_aktif !== null
            && $this->masa_aktif->startOfDay()->greaterThanOrEqualTo(today());
    }

    public function dapatMengelolaTransaksiPada(BukuKas $bukuKas): bool
    {
        if (! $bukuKas->is_active) {
            return false;
        }

        if ($this->isAdmin()) {
            return true;
        }

        if ($bukuKas->user_id === $this->id) {
            return $bukuKas->id === $this->idBukuKasUtama()
                || $bukuKas->id === $this->idBukuKasTambahanGratis()
                || $this->masaAktifBerlaku();
        }

        return $this->hakAksesPada($bukuKas) === 'editor'
            && $this->bukuKasMasihDapatDikelolaPemilik($bukuKas);
    }

    public function dapatMelihatBukuKas(BukuKas $bukuKas): bool
    {
        return $this->isAdmin() || $bukuKas->user_id === $this->id || $this->hakAksesPada($bukuKas) !== null;
    }

    public function dapatMengelolaKolaborator(BukuKas $bukuKas): bool
    {
        return ! $this->isAdmin() && $bukuKas->user_id === $this->id;
    }

    public function hakAksesPada(BukuKas $bukuKas): ?string
    {
        if ($bukuKas->user_id === $this->id) {
            return 'owner';
        }

        return ShareBuku::query()->aktif()
            ->where('buku_kas_id', $bukuKas->id)
            ->where('user_id', $this->id)
            ->value('privilege');
    }

    /** Kategori kas dikelola pemilik kas dan Editor aktif pada kas tersebut. */
    public function dapatMengelolaKategoriPada(BukuKas $bukuKas): bool
    {
        return ! $this->isAdmin()
            && in_array($this->hakAksesPada($bukuKas), ['owner', 'editor'], true);
    }

    public function dapatMengelolaKategori(Kategori $kategori): bool
    {
        if ($this->isAdmin()) {
            return false;
        }

        if ($kategori->user_id === $this->id) {
            return true;
        }

        // Editor hanya mengelola kategori yang seluruh kasnya dapat ia sunting.
        $idKas = $kategori->idKas();

        return $idKas !== [] && ShareBuku::query()->aktif()
            ->where('user_id', $this->id)
            ->where('privilege', 'editor')
            ->whereIn('buku_kas_id', $idKas)
            ->distinct()
            ->count('buku_kas_id') === count($idKas);
    }

    public function dapatMelihatKategori(Kategori $kategori): bool
    {
        if ($this->isAdmin()) {
            return false;
        }

        return $kategori->user_id === $this->id
            || ShareBuku::query()->aktif()
                ->where('user_id', $this->id)
                ->whereIn('buku_kas_id', $kategori->idKas())
                ->exists();
    }

    /** Pisah: dropdown kategori difilter sesuai tipe transaksi. Gabung: semua kategori ditampilkan.
     *  Fallback true menutup kasus atribut belum termuat (mis. model baru dibuat belum di-refresh dari database).
     */
    public function pisahkanTipeKategori(): bool
    {
        return $this->pisahkan_tipe_kategori ?? true;
    }

    /** Status aktivasi fitur tabungan emas per user (default nonaktif). */
    public function tabunganEmasAktif(): bool
    {
        return (bool) ($this->tabungan_emas_aktif ?? false);
    }

    /** Menentukan apakah saldo kas tabungan ikut dihitung pada total saldo (default aktif). */
    public function hitungTabunganDiTotal(): bool
    {
        return (bool) ($this->hitung_tabungan_di_total ?? true);
    }

    /** Apakah pengguna menerima akses kolaborasi aktif pada kas milik pengguna lain. */
    public function menerimaKolaborasiKas(): bool
    {
        return $this->isAdmin()
            ? false
            : ShareBuku::query()->aktif()
                ->where('user_id', $this->id)
                ->whereHas('buku_kas', fn ($query) => $query->where('user_id', '<>', $this->id))
                ->exists();
    }

    /** Status pemeriksaan keseimbangan saldo per pengguna (default nonaktif). */
    public function pemeriksaanSaldoAktif(): bool
    {
        return (bool) ($this->pemeriksaan_saldo_aktif ?? false);
    }

    private function bukuKasMasihDapatDikelolaPemilik(BukuKas $bukuKas): bool
    {
        $pemilik = $bukuKas->user;

        if ($pemilik->isAdmin() || $pemilik->masaAktifBerlaku()) {
            return true;
        }

        $bukuGratis = BukuKas::withoutGlobalScopes()
            ->where('user_id', $pemilik->id)
            ->where('is_active', true)
            ->reorder()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->limit(2)
            ->pluck('id');

        return $bukuGratis->contains($bukuKas->id);
    }

    public function dapatMembuatBukuKas(): bool
    {
        return $this->isAdmin()
            || $this->buku_kas()->aktif()->count() < 2
            || $this->masaAktifBerlaku();
    }

    public function idBukuKasTambahanGratis(): ?int
    {
        return $this->buku_kas()
            ->aktif()
            ->whereKeyNot($this->idBukuKasUtama())
            ->reorder()
            ->orderBy('id')
            ->value('id');
    }

    public function idBukuKasUtama(): ?int
    {
        return $this->buku_kas()
            ->aktif()
            ->reorder()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('id');
    }

    public function dapatMengelolaTransaksiPadaDompet(SumberDana $sumberDana): bool
    {
        return $this->dapatMengelolaTransaksiPadaSumberDana($sumberDana);
    }

    public function dapatMengelolaTransaksiPadaSumberDana(SumberDana $sumberDana): bool
    {
        return $sumberDana->is_active
            && $sumberDana->user_id === $this->id
            && ($this->isAdmin()
                || $sumberDana->id === $this->idDompetUtama()
                || $sumberDana->id === $this->idDompetTambahanGratis()
                || $this->masaAktifBerlaku());
    }

    public function dapatMembuatDompet(): bool
    {
        return $this->dapatMembuatSumberDana();
    }

    public function dapatMembuatSumberDana(): bool
    {
        return $this->isAdmin()
            || $this->sumberDana()->aktif()->count() < 2
            || $this->masaAktifBerlaku();
    }

    public function idDompetUtama(): ?int
    {
        return $this->idSumberDanaUtama();
    }

    public function idSumberDanaUtama(): ?int
    {
        return $this->sumberDana()
            ->aktif()
            ->reorder()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('id');
    }

    public function idDompetTambahanGratis(): ?int
    {
        return $this->idSumberDanaTambahanGratis();
    }

    public function idSumberDanaTambahanGratis(): ?int
    {
        return $this->sumberDana()
            ->aktif()
            ->whereKeyNot($this->idSumberDanaUtama())
            ->reorder()
            ->orderBy('id')
            ->value('id');
    }

    public function buku_kas()
    {
        return $this->hasMany(BukuKas::class);
    }

    public function transaksi()
    {
        return $this->hasMany(Transaksi::class);
    }

    public function auditSaldoDompet(): HasMany
    {
        return $this->hasMany(AuditSaldoDompet::class);
    }

    public function sumberDana()
    {
        return $this->hasMany(SumberDana::class);
    }

    public function dompet()
    {
        return $this->sumberDana();
    }

    public function shareBukuDiterima(): HasMany
    {
        return $this->hasMany(ShareBuku::class);
    }

    public function bukuKasDibagikan(): BelongsToMany
    {
        return $this->belongsToMany(BukuKas::class, 'share_buku')
            ->withPivot(['privilege', 'berlaku_mulai', 'berlaku_sampai', 'invited_by_user_id'])
            ->withTimestamps();
    }

    public function utang_piutang()
    {
        return $this->hasMany(UtangPiutang::class);
    }

    public function langganans(): HasMany
    {
        return $this->hasMany(Langganan::class);
    }

    // Pilihan paket dari landing page yang terbawa melewati registrasi dan onboarding.
    public function paketDipilih(): BelongsTo
    {
        return $this->belongsTo(PaketLangganan::class, 'paket_langganan_dipilih_id');
    }

    public function trialPremium(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrialPremium::class);
    }

    // Trial yang masih berstatus aktif dan belum melewati tanggal berakhir.
    public function trialPremiumAktif(): ?TrialPremium
    {
        $trial = $this->trialPremium;

        return $trial !== null && $trial->masihAktif() ? $trial : null;
    }

    public function pernahBerlanggananDisetujui(): bool
    {
        return $this->langganans()
            ->where('status', \App\Enums\StatusLangganan::Disetujui)
            ->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function scopeNotAdmin($query)
    {
        return $query->where('role', '!=', 'admin');
    }

    public function scopeAdmin($query)
    {
        return $query->where('role', 'admin');
    }

    /**
     * Kirim notifikasi verifikasi email menggunakan notifikasi dan URL verifikasi Filament.
     */
    public function sendEmailVerificationNotification(): void
    {
        $notification = app(VerifyEmail::class);
        $notification->url = Filament::getVerifyEmailUrl($this);

        $this->notify($notification);
    }
}
