<?php

use App\Services\TransaksiService;
use App\Services\TransferDompetService;
use Illuminate\Auth\Access\AuthorizationException;

test('service transfer buku kas membuat pasangan konsisten dan menjaga dompet yang sama', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createDompetData();
    $bukuKasTujuan = createBukuKas($user);

    $hasil = app(TransaksiService::class)->transferBukuKas($user, $bukuKas, $bukuKasTujuan, $cash, $cash, 40000);

    expect($hasil['keluar']->transfer_code)->toBe($hasil['masuk']->transfer_code)
        ->and($hasil['keluar']->tipe_transfer)->toBe('buku_kas')
        ->and($bukuKas)->toHaveSaldo(-40000)
        ->and($bukuKasTujuan)->toHaveSaldo(40000)
        ->and($cash)->toHaveSaldo(100000);
});

test('transfer dompet memindahkan saldo tanpa mengubah saldo buku kas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();

    $hasil = app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 125000, now(), 'Pindah ke bank');

    expect($cash)->toHaveSaldo(-25000)
        ->and($bank)->toHaveSaldo(125000)
        ->and($bukuKas)->toHaveSaldo(0)
        ->and($hasil['keluar']->transfer_code)->toBe($hasil['masuk']->transfer_code)
        ->and($hasil['keluar']->tipe_transfer)->toBe('dompet')
        ->and($hasil['masuk']->tipe_transfer)->toBe('dompet');
});

test('transfer sumber dana ditolak untuk kas nonaktif', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bukuKas->update(['is_active' => false]);

    expect(fn () => app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 10000))
        ->toThrow(AuthorizationException::class)
        ->and(countTransaksi($user))->toBe(0);
});
