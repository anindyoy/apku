<?php

namespace App\Notifications;

use App\Models\UndanganKolaborasi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Notifikasi email undangan kolaborasi kas untuk email yang belum terdaftar di APKu.
class UndanganKolaborasiMasuk extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [60, 300, 900];

    public function __construct(private readonly UndanganKolaborasi $undangan)
    {
        $this->queue = 'email';
        $this->afterCommit = true;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // Notifiable UndanganKolaborasi menyimpan email tujuan di kolom email.
    public function toMail(object $notifiable): MailMessage
    {
        $kas = $this->undangan->buku_kas;
        $pengundang = $this->undangan->pengundang?->name ?? 'Pemilik kas';
        $peran = $this->undangan->privilege === 'editor' ? 'Editor' : 'Viewer';

        return (new MailMessage)
            ->subject("Undangan kolaborasi kas {$kas->nama_buku} — APKu")
            ->greeting("Halo!")
            ->line("{$pengundang} mengundang Anda berkolaborasi pada kas \"{$kas->nama_buku}\" di APKu dengan peran {$peran}.")
            ->line('Buat akun APKu dengan email ini untuk menerima akses kas bersama tersebut.')
            ->action('Daftar & Terima Undangan', $this->undangan->urlPendaftaran())
            ->line('Tautan ini hanya berlaku untuk pendaftaran dengan email tujuan undangan.')
            ->view([
                'html' => 'emails.undangan-kolaborasi',
                'text' => 'emails.undangan-kolaborasi-text',
            ], [
                'url' => $this->undangan->urlPendaftaran(),
                'namaKas' => $kas->nama_buku,
                'namaPengundang' => $pengundang,
                'peran' => $peran,
            ]);
    }
}
