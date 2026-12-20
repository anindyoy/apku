<?php

namespace App\Services;

use App\Models\ShareBuku;
use App\Models\UndanganKolaborasi;
use App\Models\User;
use App\Notifications\UndanganKolaborasiMasuk;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

// Layanan pembuatan kolaborasi kas: kolaborator terdaftar langsung dibuat di share_buku,
// sedangkan email yang belum terdaftar disimpan sebagai undangan dan dikirim email undangan.
class BuatKolaborasiKas
{
    /**
     * Proses satu baris data form kolaborator kas.
     * Mengembalikan true bila share_buku dibuat; false bila cukup sebagai undangan.
     */
    public static function proses(array $data, string $errorKey = 'user_id'): bool
    {
        $email = $data['user_id'] ?? null;
        $kasId = (int) $data['buku_kas_id'];

        // Email belum terdaftar: simpan undangan dan kirim email.
        if ($email !== null && ! ctype_digit((string) $email)) {
            static::buatUndangan($kasId, (string) $email, $data, $errorKey);

            return false;
        }

        if ($email !== null && ShareBuku::query()->where('buku_kas_id', $kasId)->where('user_id', (int) $email)->exists()) {
            throw ValidationException::withMessages([$errorKey => 'Pengguna sudah menjadi kolaborator kas ini.']);
        }

        // Link publik untuk kas yang sama tidak boleh dibuat dua kali.
        if ($email === null && ShareBuku::query()->where('buku_kas_id', $kasId)->whereNull('user_id')->exists()) {
            throw ValidationException::withMessages([$errorKey => 'Link publik untuk kas ini sudah tersedia.']);
        }

        return true;
    }

    // Simpan undangan kolaborasi untuk email yang belum terdaftar dan kirim email undangan.
    protected static function buatUndangan(int $kasId, string $email, array $data, string $errorKey): void
    {
        $email = strtolower(trim($email));

        // Tolak email sendiri dan admin walau formatnya valid.
        if (strtolower(trim((string) auth()->user()->email)) === $email) {
            throw ValidationException::withMessages([$errorKey => 'Email sendiri tidak dapat diundang.']);
        }

        if (User::where('email', $email)->where('role', 'admin')->exists()) {
            throw ValidationException::withMessages([$errorKey => 'Email admin tidak dapat diundang.']);
        }

        if (UndanganKolaborasi::cariUntukEmail($kasId, $email) !== null) {
            throw ValidationException::withMessages([$errorKey => 'Undangan untuk email ini sudah dikirim untuk kas ini.']);
        }

        // Email terdaftar dan terverifikasi tidak boleh lewat jalur undangan.
        if (User::where('email', $email)->whereNotNull('email_verified_at')->exists()) {
            throw ValidationException::withMessages([$errorKey => 'Email terdaftar namun tidak dapat menjadi kolaborator (belum terverifikasi).']);
        }

        if (ShareBuku::query()->where('buku_kas_id', $kasId)->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            throw ValidationException::withMessages([$errorKey => 'Pengguna sudah menjadi kolaborator kas ini.']);
        }

        $undangan = UndanganKolaborasi::create([
            'buku_kas_id' => $kasId,
            'invited_by_user_id' => auth()->id(),
            'email' => $email,
            'privilege' => $data['privilege'],
            'berlaku_mulai' => $data['berlaku_mulai'] ?? null,
            'berlaku_sampai' => $data['berlaku_sampai'] ?? null,
        ]);

        $undangan->notify(new UndanganKolaborasiMasuk($undangan));

        // Notifikasi sukses undangan karena record share_buku tidak dibuat.
        Notification::make()
            ->title('Undangan terkirim')
            ->body("Undangan kolaborasi dikirim ke {$email}. Akses aktif otomatis setelah penerima mendaftar dan memverifikasi email.")
            ->success()
            ->send();
    }
}
