<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn (): int => Artisan::call('masa-aktif:kirim-pengingat'))
    ->name('masa-aktif:kirim-pengingat')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::call(fn (): int => Artisan::call('trial-premium:proses'))
    ->name('trial-premium:proses')
    ->dailyAt('08:15')
    ->withoutOverlapping();

Schedule::call(fn (): int => Artisan::call('harga-emas:pantau'))
    ->name('harga-emas:pantau')
    ->daily()
    ->withoutOverlapping();

Schedule::call(fn (): int => Artisan::call('telescope:prune', ['--hours' => 336]))
    ->name('telescope:prune')
    ->daily()
    ->withoutOverlapping();

// Hapus log aktivitas yang berumur lebih dari 3 bulan (90 hari).
Schedule::call(fn (): int => Artisan::call('activitylog:clean', ['--days' => 90, '--force' => true]))
    ->name('activitylog:clean')
    ->daily()
    ->withoutOverlapping();
