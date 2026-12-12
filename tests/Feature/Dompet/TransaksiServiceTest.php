<?php

use App\Models\Kategori;
use App\Services\KategoriService;
use App\Services\TransaksiService;
use Illuminate\Auth\Access\AuthorizationException;

test('service membuat transaksi biasa dan memperbarui kedua saldo secara atomik', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createDompetData();
    $kategori = Kategori::create([
        'user_id' => $user->id,
        'nama' => 'Gaji',
        'tipe' => 'Pemasukan',
    ]);
    app(KategoriService::class)->hubungkan($kategori, [$bukuKas->id]);

    $transaksi = app(TransaksiService::class)->buat($user, [
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'kategori_id' => $kategori->id,
        'tanggal' => now(),
        'nominal' => 25000,
        'deskripsi' => 'Pendapatan layanan',
    ], 'Pemasukan');

    expect($transaksi->user_id)->toBe($user->id)
        ->and($transaksi->jenis)->toBe('Pemasukan')
        ->and($bukuKas)->toHaveSaldo(25000)
        ->and($cash)->toHaveSaldo(125000);
});

test('edit transaksi biasa dapat memindahkan dampak saldo ke buku kas dan dompet lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bukuKasTujuan = createBukuKas($user);
    $transaksi = createTransaksi($user, $bukuKas, $cash, 25000);
    $bukuKas->update(['saldo' => 25000]);
    $cash->update(['saldo' => 25000]);

    app(TransaksiService::class)->ubah($user, $transaksi, [
        'buku_kas_id' => $bukuKasTujuan->id,
        'dompet_id' => $bank->id,
        'nominal' => 40000,
    ]);

    $transaksi = $transaksi->fresh();

    expect($bukuKas)->toHaveSaldo(0)
        ->and($cash)->toHaveSaldo(0)
        ->and($bukuKasTujuan)->toHaveSaldo(40000)
        ->and($bank)->toHaveSaldo(40000)
        ->and($transaksi->buku_kas_id)->toBe($bukuKasTujuan->id)
        ->and($transaksi->dompet_id)->toBe($bank->id);
});

test('edit transaksi menolak buku kas atau dompet milik pengguna lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = createDompetData();
    ['bukuKas' => $bukuKasLain, 'bank' => $dompetLain] = createDompetData();
    $transaksi = createTransaksi($user, $bukuKas, $cash, 10000);

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, [
        'buku_kas_id' => $bukuKasLain->id,
        'dompet_id' => $dompetLain->id,
    ]))->toThrow(AuthorizationException::class);

    $transaksi = $transaksi->fresh();

    expect($transaksi->buku_kas_id)->toBe($bukuKas->id)
        ->and($transaksi->dompet_id)->toBe($cash->id);
});
