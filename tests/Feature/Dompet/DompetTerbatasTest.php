<?php

use App\Models\Kategori;
use App\Services\TransaksiService;
use App\Services\TransferDompetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

test('service transaksi biasa menolak dompet terbatas dan kategori pengguna lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = createExpiredDompetData();
    $dompetKetiga = createDompet($user);
    ['user' => $userLain] = createDompetData();
    $kategoriLain = Kategori::create([
        'user_id' => $userLain->id,
        'nama' => 'Rahasia',
        'tipe' => 'Pemasukan',
    ]);
    $data = [
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $dompetKetiga->id,
        'kategori_id' => $kategoriLain->id,
        'nominal' => 10000,
    ];

    expect(fn () => app(TransaksiService::class)->buat($user, $data, 'Pemasukan'))
        ->toThrow(AuthorizationException::class);

    $data['dompet_id'] = $user->idDompetUtama();

    // Kategori pengguna lain tidak terhubung ke kas ini sehingga ditolak sebagai kesalahan validasi.
    expect(fn () => app(TransaksiService::class)->buat($user, $data, 'Pemasukan'))
        ->toThrow(ValidationException::class);

    expect(countTransaksi($user))->toBe(0)
        ->and($bukuKas)->toHaveSaldo(0)
        ->and($dompetKetiga)->toHaveSaldo(0);
});

test('service transfer buku kas menolak tujuan dompet terbatas tanpa perubahan parsial', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createExpiredDompetData();
    $bukuKasTujuan = createBukuKas($user);
    $dompetKetiga = createDompet($user);

    expect(fn () => app(TransaksiService::class)->transferBukuKas($user, $bukuKas, $bukuKasTujuan, $cash, $dompetKetiga, 40000))
        ->toThrow(AuthorizationException::class);

    expect(countTransaksi($user))->toBe(0)
        ->and($bukuKas)->toHaveSaldo(0)
        ->and($bukuKasTujuan)->toHaveSaldo(0)
        ->and($cash)->toHaveSaldo(100000)
        ->and($dompetKetiga)->toHaveSaldo(0);
});

test('pengguna tanpa masa aktif tetap dapat transfer pada dua dompet gratis', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createExpiredDompetData();

    app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 10000);

    expect($cash)->toHaveSaldo(90000)
        ->and($bank)->toHaveSaldo(10000);
});

test('dompet ketiga tidak dapat dipakai ketika masa aktif tidak valid', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createExpiredDompetData();
    $dompetKetiga = createDompet($user);

    expect(fn () => app(TransferDompetService::class)->transfer($user, $cash, $dompetKetiga, $bukuKas, 10000))
        ->toThrow(AuthorizationException::class);

    expect($bank)->toHaveSaldo(0)
        ->and($dompetKetiga)->toHaveSaldo(0);
});

test('saldo dapat ditransfer keluar dari dompet terbatas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createExpiredDompetData();
    $dompetKetiga = createDompet($user, saldo: 50000);

    app(TransferDompetService::class)->transfer($user, $dompetKetiga, $cash, $bukuKas, 20000);

    expect($dompetKetiga)->toHaveSaldo(30000)
        ->and($cash)->toHaveSaldo(120000)
        ->and($bukuKas)->toHaveSaldo(0);
});

test('dompet ketiga otomatis terbatas setelah masa aktif kedaluwarsa', function () {
    ['user' => $user, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $dompetKetiga = createDompet($user);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue();

    setMasaAktif($user, today()->subDay());

    expect($user->dapatMengelolaTransaksiPadaDompet($cash))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($bank))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeFalse();
});

test('service menolak pemindahan transaksi ke dompet terbatas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createExpiredDompetData();
    $dompetKetiga = createDompet($user);
    $transaksi = createTransaksi($user, $bukuKas, $cash, 10000);

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, [
        'dompet_id' => $dompetKetiga->id,
    ]))->toThrow(AuthorizationException::class);

    expect($transaksi->fresh()->dompet_id)->toBe($cash->id);
});

test('transaksi lama pada dompet terbatas tidak dapat diubah atau dihapus', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = createDompetData();
    $dompetKetiga = createDompet($user, saldo: 50000);
    $transaksi = createTransaksi($user, $bukuKas, $dompetKetiga, 50000);
    setMasaAktif($user, today()->subDay());

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, ['nominal' => 60000]))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(TransaksiService::class)->hapus($user, $transaksi))
        ->toThrow(AuthorizationException::class);

    expect($transaksi->fresh())->not->toBeNull()
        ->and($transaksi->fresh()->nominal)->toBe(50000)
        ->and($dompetKetiga)->toHaveSaldo(50000);
});

test('seluruh dompet otomatis dapat digunakan kembali setelah masa aktif diperpanjang', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createExpiredDompetData();
    $dompetKetiga = createDompet($user);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeFalse();

    setMasaAktif($user, today()->addMonth());
    app(TransferDompetService::class)->transfer($user, $cash, $dompetKetiga, $bukuKas, 10000);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue()
        ->and($cash)->toHaveSaldo(90000)
        ->and($dompetKetiga)->toHaveSaldo(10000);
});

test('admin tidak terkena batas jumlah dompet miliknya', function () {
    ['user' => $user, 'cash' => $cash, 'bank' => $bank] = createDompetData(['role' => 'admin', 'masa_aktif' => null]);
    $dompetKetiga = createDompet($user);

    expect($user->dapatMembuatDompet())->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($cash))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($bank))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue();
});

test('admin tidak dapat mengubah saldo dompet pengguna lain', function () {
    ['user' => $admin, 'bukuKas' => $bukuKasAdmin, 'cash' => $cashAdmin] = createDompetData(['role' => 'admin']);
    ['cash' => $cashPenggunaLain] = createDompetData();

    expect($admin->dapatMengelolaTransaksiPadaDompet($cashPenggunaLain))->toBeFalse()
        ->and(fn () => app(TransferDompetService::class)->transfer($admin, $cashAdmin, $cashPenggunaLain, $bukuKasAdmin, 10000))
        ->toThrow(AuthorizationException::class);

    expect($cashAdmin)->toHaveSaldo(100000)
        ->and($cashPenggunaLain)->toHaveSaldo(100000);
});
