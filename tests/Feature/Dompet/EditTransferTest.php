<?php

use App\Models\Transaksi;
use App\Services\TransaksiService;
use App\Services\TransferDompetService;
use Illuminate\Auth\Access\AuthorizationException;

test('transfer kas saat dibuat diubah dan dihapus tidak mengubah saldo sumber dana', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bukuKasTujuan = createBukuKas($user);

    $hasil = app(TransaksiService::class)->transferBukuKas($user, $bukuKas, $bukuKasTujuan, $cash, $bank, 40000);

    expect($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0);

    app(TransaksiService::class)->ubah($user, $hasil['keluar'], [
        'dompet_id' => $bank->id,
        'nominal' => 50000,
    ]);

    expect($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0);

    app(TransaksiService::class)->hapus($user, $hasil['masuk']);

    expect($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0);
});

test('edit pasangan transfer memperbarui nominal dan kedua saldo secara atomik', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $hasil = app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 25000);

    app(TransaksiService::class)->ubah($user, $hasil['keluar'], [
        'nominal' => 40000,
        'tanggal' => now()->subHour(),
        'deskripsi' => 'Transfer diperbarui',
    ]);

    $pasangan = Transaksi::where('transfer_code', $hasil['keluar']->transfer_code)->get();

    expect($pasangan)->toHaveCount(2)
        ->and($pasangan->pluck('nominal')->unique()->all())->toBe([40000])
        ->and($pasangan->pluck('deskripsi')->unique()->all())->toBe(['Transfer diperbarui'])
        ->and($cash)->toHaveSaldo(60000)
        ->and($bank)->toHaveSaldo(40000)
        ->and($bukuKas)->toHaveSaldo(0);
});

test('edit transfer kas memindahkan kas dan dompet pada kedua sisi', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $kasTujuan = createBukuKas($user);
    $kasBaru = createBukuKas($user, 'Kas Baru');
    $pasangan = app(TransaksiService::class)->transferBukuKas($user, $kasAsal, $kasTujuan, $cash, $cash, 25000);

    app(TransaksiService::class)->ubah($user, $pasangan['masuk'], [
        'buku_kas_id' => $kasTujuan->id,
        'buku_kas_id_tujuan' => $kasBaru->id,
        'dompet_id' => $bank->id,
        'nominal' => 40000,
    ]);

    $keluar = $pasangan['keluar']->fresh();
    $masuk = $pasangan['masuk']->fresh();

    expect($kasAsal)->toHaveSaldo(0)
        ->and($kasTujuan)->toHaveSaldo(-40000)
        ->and($kasBaru)->toHaveSaldo(40000)
        ->and($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0)
        ->and($keluar->buku_kas_id)->toBe($kasTujuan->id)
        ->and($keluar->tujuan_buku_tabungan_id)->toBe($kasBaru->id)
        ->and($masuk->buku_kas_id)->toBe($kasBaru->id)
        ->and($masuk->asal_buku_tabungan_id)->toBe($kasTujuan->id)
        ->and($keluar->dompet_id)->toBe($bank->id)
        ->and($masuk->dompet_id)->toBe($bank->id);
});

test('edit transfer dompet memindahkan kas serta dompet asal dan tujuan', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $kasBaru = createBukuKas($user, 'Kas Baru');
    $dompetBaru = createDompet($user);
    $pasangan = app(TransferDompetService::class)->transfer($user, $cash, $bank, $kasAsal, 25000);

    expect(Transaksi::dataFormUbah($pasangan['masuk']))->toMatchArray([
        'buku_kas_id' => $kasAsal->id,
        'dompet_id' => $cash->id,
        'dompet_id_tujuan' => $bank->id,
    ]);

    app(TransaksiService::class)->ubah($user, $pasangan['keluar'], [
        'buku_kas_id' => $kasBaru->id,
        'dompet_id' => $bank->id,
        'dompet_id_tujuan' => $dompetBaru->id,
        'nominal' => 40000,
    ]);

    $keluar = $pasangan['keluar']->fresh();
    $masuk = $pasangan['masuk']->fresh();

    expect($kasAsal)->toHaveSaldo(0)
        ->and($kasBaru)->toHaveSaldo(0)
        ->and($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(-40000)
        ->and($dompetBaru)->toHaveSaldo(40000)
        ->and($keluar->buku_kas_id)->toBe($kasBaru->id)
        ->and($masuk->buku_kas_id)->toBe($kasBaru->id)
        ->and($keluar->dompet_id)->toBe($bank->id)
        ->and($masuk->dompet_id)->toBe($dompetBaru->id);
});

test('edit transfer menolak pilihan kas atau dompet terbatas tanpa mengubah saldo', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash] = createExpiredDompetData();
    $kasTujuan = createBukuKas($user);
    $kasTerbatas = createBukuKas($user, 'Kas Terbatas');
    $dompetTerbatas = createDompet($user, 'Dompet Terbatas');
    $pasangan = app(TransaksiService::class)->transferBukuKas($user, $kasAsal, $kasTujuan, $cash, $cash, 25000);

    expect(fn () => app(TransaksiService::class)->ubah($user, $pasangan['keluar'], [
        'buku_kas_id_tujuan' => $kasTerbatas->id,
        'dompet_id' => $dompetTerbatas->id,
    ]))->toThrow(AuthorizationException::class);

    expect($kasAsal)->toHaveSaldo(-25000)
        ->and($kasTujuan)->toHaveSaldo(25000)
        ->and($kasTerbatas)->toHaveSaldo(0)
        ->and($dompetTerbatas)->toHaveSaldo(0)
        ->and($pasangan['masuk']->fresh()->buku_kas_id)->toBe($kasTujuan->id);
});

test('hapus salah satu sisi transfer menghapus pasangan dan mengembalikan seluruh saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $hasil = app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 25000);

    app(TransaksiService::class)->hapus($user, $hasil['masuk']);

    expect(Transaksi::where('transfer_code', $hasil['masuk']->transfer_code)->count())->toBe(0)
        ->and($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0)
        ->and($bukuKas)->toHaveSaldo(0);
});
