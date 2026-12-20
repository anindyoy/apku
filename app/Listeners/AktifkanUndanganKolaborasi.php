<?php

namespace App\Listeners;

use App\Models\ShareBuku;
use App\Models\UndanganKolaborasi;
use App\Notifications\BukuDibagikan;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

// Aktifkan akses kolaborasi dari undangan tertunda ketika penerima memverifikasi emailnya.
class AktifkanUndanganKolaborasi implements ShouldQueue
{
    public function handle(Verified $event): void
    {
        $pengguna = $event->user;

        if ($pengguna === null || $pengguna->isAdmin()) {
            return;
        }

        // Cari undangan tertunda untuk email akun yang baru terverifikasi.
        $undangan = UndanganKolaborasi::query()
            ->where('email', strtolower(trim($pengguna->email)))
            ->first();

        if ($undangan === null) {
            return;
        }

        // Hindari duplikat bila penerima ternyata sudah menjadi kolaborator kas tersebut.
        $sudahAda = ShareBuku::query()
            ->where('buku_kas_id', $undangan->buku_kas_id)
            ->where('user_id', $pengguna->id)
            ->exists();

        DB::transaction(function () use ($undangan, $pengguna, $sudahAda): void {
            if (! $sudahAda) {
                $share = ShareBuku::create([
                    'buku_kas_id' => $undangan->buku_kas_id,
                    'user_id' => $pengguna->id,
                    'invited_by_user_id' => $undangan->invited_by_user_id,
                    'privilege' => $undangan->privilege,
                    'berlaku_mulai' => $undangan->berlaku_mulai,
                    'berlaku_sampai' => $undangan->berlaku_sampai,
                ]);

                $share->user?->notify(new BukuDibagikan($share));
            }

            // Undangan selesai dipakai; hapus agar token tidak bisa dipakai ulang.
            $undangan->delete();
        });
    }
}
