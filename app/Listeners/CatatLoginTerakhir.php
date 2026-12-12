<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Queue\ShouldQueue;

// Memperbarui waktu login terakhir pengguna setiap kali berhasil login.
class CatatLoginTerakhir implements ShouldQueue
{
    public function handle(Login $event): void
    {
        $event->user->forceFill(['last_login_at' => $event->user->freshTimestamp()])->save();
    }
}
