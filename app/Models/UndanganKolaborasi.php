<?php

namespace App\Models;

use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

// Undangan kolaborasi kas untuk email yang belum terdaftar di APKu.
// Akses baru aktif di ShareBuku setelah penerima mendaftar dan memverifikasi email.
class UndanganKolaborasi extends Model
{
    use HasFactory;
    use Notifiable;

    protected $table = 'undangan_kolaborasi';

    protected $fillable = [
        'buku_kas_id',
        'invited_by_user_id',
        'email',
        'privilege',
        'token',
        'berlaku_mulai',
        'berlaku_sampai',
    ];

    protected function casts(): array
    {
        return [
            'berlaku_mulai' => 'datetime',
            'berlaku_sampai' => 'datetime',
        ];
    }

    // Event creating: isi token acak dan normalisasi email ke huruf kecil.
    protected static function booted(): void
    {
        static::creating(function (self $undangan): void {
            $undangan->token ??= Str::random(64);
            $undangan->email = strtolower(trim($undangan->email));
        });
    }

    public function buku_kas(): BelongsTo
    {
        return $this->belongsTo(BukuKas::class);
    }

    public function pengundang(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    // Notifikasi mail dikirim ke kolom email, bukan properti email bawaan.
    public function routeNotificationForMail(): string
    {
        return $this->email;
    }

    // Cari undangan berdasarkan token untuk alur pendaftaran.
    public static function cariByToken(string $token): ?self
    {
        return static::query()->where('token', $token)->first();
    }

    // Cari undangan aktif untuk sebuah email pada kas tertentu.
    public static function cariUntukEmail(int $bukuKasId, string $email): ?self
    {
        return static::query()
            ->where('buku_kas_id', $bukuKasId)
            ->where('email', strtolower(trim($email)))
            ->first();
    }

    // URL pendaftaran yang membawa token undangan.
    public function urlPendaftaran(): string
    {
        return route('filament.app.auth.register', ['undangan' => $this->token]);
    }
}
