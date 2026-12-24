<?php

use App\Filament\Pages\Laporan;
use Livewire\Livewire;

test('transaksi impor tanpa pembaruan saldo terhitung di ringkasan dan kategori laporan', function () {
    ['user' => $user] = createLaporanImportTanpaSaldoData();

    $laporan = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->instance()->dataLaporan;

    expect($laporan['pemasukan'])->toBe(1500)
        ->and($laporan['pengeluaran'])->toBe(400)
        ->and($laporan['akumulasi'])->toBe(1100)
        ->and(collect($laporan['kategoriPemasukan'])->pluck('nominal', 'nama')->all())
        ->toMatchArray(['Bonus' => 1000, 'Gaji' => 500])
        ->and(collect($laporan['kategoriPengeluaran'])->pluck('nominal', 'nama')->all())
        ->toMatchArray(['Makan' => 400])
        ->and(collect($laporan['rincianPemasukan'])->pluck('nominal', 'nama')->all())
        ->toMatchArray(['Bonus' => 1000, 'Gaji' => 500])
        ->and(collect($laporan['rincianPengeluaran'])->pluck('nominal', 'nama')->all())
        ->toMatchArray(['Makan' => 400]);
});

test('transaksi impor tanpa pembaruan saldo tidak mengubah saldo awal dan akhir laporan', function () {
    ['user' => $user] = createLaporanImportTanpaSaldoData();

    $laporan = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->instance()->dataLaporan;

    expect($laporan['saldoAwal'])->toBe(0)
        ->and($laporan['saldoAkhir'])->toBe(400);
});

test('representasi utang piutang tetap tidak terhitung sebagai arus kas laporan', function () {
    ['user' => $user] = createLaporanImportTanpaSaldoData();

    $laporan = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->instance()->dataLaporan;

    // Pemasukan representasi 7000 tidak ikut; yang terhitung hanya 500 + 1000.
    expect($laporan['pemasukan'])->toBe(1500)
        ->and(collect($laporan['kategoriPemasukan'])->sum('nominal'))->toBe(1500)
        ->and(collect($laporan['rincianPemasukan'])->sum('nominal'))->toBe(1500);
});

test('transaksi biasa yang memengaruhi saldo tetap terhitung seperti sebelumnya', function () {
    ['user' => $user] = createLaporanImportTanpaSaldoData();

    $laporan = Livewire::actingAs($user)->test(Laporan::class)
        ->call('muatLaporan')
        ->instance()->dataLaporan;

    expect(collect($laporan['kategoriPemasukan'])->pluck('nominal', 'nama')->all())
        ->toMatchArray(['Gaji' => 500])
        ->and($laporan['saldoAkhir'] - $laporan['saldoAwal'])->toBe(400);
});
