<?php

use App\Filament\Pages\Laporan;
use Livewire\Livewire;

test('laporan default hanya menghitung kas milik sendiri tanpa kas kolaborasi', function () {
    ['user' => $user, 'kasKolaborasi' => $kasKolaborasi] = createLaporanKolaborasiData();

    $komponen = Livewire::actingAs($user)->test(Laporan::class)->call('muatLaporan');
    $laporan = $komponen->instance()->dataLaporan;

    expect($komponen->instance()->tampilkanKasKolaborasi)->toBeFalse()
        ->and($laporan['saldoAwal'])->toBe(0)
        ->and($laporan['pemasukan'])->toBe(500)
        ->and($laporan['pengeluaran'])->toBe(100)
        ->and($laporan['saldoAkhir'])->toBe(400)
        ->and($laporan['transaksi'])->toHaveCount(2)
        ->and($komponen->instance()->opsiBukuKas)->not->toHaveKey($kasKolaborasi->id);
});

test('toggle kas kolaborasi aktif membuat laporan menghitung kas kolaborasi', function () {
    ['user' => $user, 'kasKolaborasi' => $kasKolaborasi] = createLaporanKolaborasiData();

    $komponen = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->set('tampilkanKasKolaborasi', true);
    $laporan = $komponen->instance()->dataLaporan;

    expect($laporan['saldoAwal'])->toBe(0)
        ->and($laporan['pemasukan'])->toBe(9500)
        ->and($laporan['pengeluaran'])->toBe(100)
        ->and($laporan['saldoAkhir'])->toBe(9400)
        ->and($laporan['transaksi'])->toHaveCount(3)
        ->and($komponen->instance()->opsiBukuKas)->toHaveKey($kasKolaborasi->id);
});

test('user yang menerima kolaborasi melihat toggle kas kolaborasi pada laporan', function () {
    ['user' => $user] = createLaporanKolaborasiData();

    $komponen = Livewire::actingAs($user)->test(Laporan::class)->call('muatLaporan');

    expect($komponen->instance()->menerimaKolaborasiKas())->toBeTrue()
        ->and($komponen->html())->toContain('toggle-kas-kolaborasi-laporan');
});

test('mematikan toggle mengembalikan pilihan kas kolaborasi ke semua kas', function () {
    ['user' => $user, 'kasKolaborasi' => $kasKolaborasi] = createLaporanKolaborasiData();

    $komponen = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->set('tampilkanKasKolaborasi', true)
        ->set('bukuKasId', (string) $kasKolaborasi->id)
        ->set('tampilkanKasKolaborasi', false);

    expect($komponen->get('bukuKasId'))->toBe('semua')
        ->and($komponen->instance()->dataLaporan['saldoAkhir'])->toBe(400);
});
