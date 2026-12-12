<?php

use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use Livewire\Livewire;

test('filter dompet hanya menampilkan transaksi dompet terpilih', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $transaksiCash = createTransaksi($user, $bukuKas, $cash, 1000);
    $transaksiBank = createTransaksi($user, $bukuKas, $bank, 2000);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->set('filterDompet', (string) $cash->id)
        ->assertCanSeeTableRecords([$transaksiCash])
        ->assertCanNotSeeTableRecords([$transaksiBank]);
});

test('filter gabungan buku kas dan dompet hanya menampilkan irisan transaksi', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bukuKasKedua = createBukuKas($user, 'Kas Kedua');

    $sesuai = createTransaksi($user, $bukuKas, $cash, 1000);
    $bedaDompet = createTransaksi($user, $bukuKas, $bank, 2000);
    $bedaBuku = createTransaksi($user, $bukuKasKedua, $cash, 3000);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->set('filterDompet', (string) $cash->id)
        ->assertCanSeeTableRecords([$sesuai])
        ->assertCanNotSeeTableRecords([$bedaDompet, $bedaBuku]);
});

test('filter dompet dari query string mengabaikan dompet pengguna lain', function () {
    ['user' => $user] = createDompetData();
    ['bank' => $dompetLain] = createDompetData();

    Livewire::withQueryParams(['filter_dompet' => $dompetLain->id])
        ->actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSet('filterDompet', null);
});
