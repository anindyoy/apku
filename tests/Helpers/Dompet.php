<?php

/*
|--------------------------------------------------------------------------
| Dompet Test Helpers
|--------------------------------------------------------------------------
|
| Helper bersama untuk test di tests/Feature/Dompet. File di direktori
| tests/Helpers di-load otomatis oleh Pest (lihat Pest\Bootstrappers\BootFiles).
|
*/

use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\Transaksi;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use App\Models\User;

if (! function_exists('createUser')) {
    function createUser(array $atribut = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'reguler',
            'masa_aktif' => today()->addMonth(),
        ], $atribut));
    }
}

if (! function_exists('createBukuKas')) {
    function createBukuKas(User $user, string $nama = 'Kas Tujuan', int $saldo = 0, bool $isDefault = false): BukuKas
    {
        return BukuKas::create([
            'user_id' => $user->id,
            'nama_buku' => $nama,
            'saldo' => $saldo,
            'is_default' => $isDefault,
        ]);
    }
}

if (! function_exists('createDompet')) {
    function createDompet(User $user, string $nama = 'E-Wallet', int $saldo = 0, bool $isDefault = false): Dompet
    {
        return Dompet::create([
            'user_id' => $user->id,
            'nama_dompet' => $nama,
            'saldo' => $saldo,
            'is_default' => $isDefault,
        ]);
    }
}

if (! function_exists('createTransaksi')) {
    function createTransaksi(User $user, BukuKas $bukuKas, Dompet $dompet, int $nominal): Transaksi
    {
        // Dibuat tanpa event agar saldo tidak terhitung ganda pada skenario yang mengatur saldo secara manual.
        return Transaksi::withoutEvents(fn () => Transaksi::create([
            'user_id' => $user->id,
            'buku_kas_id' => $bukuKas->id,
            'dompet_id' => $dompet->id,
            'tanggal' => now(),
            'nominal' => $nominal,
            'jenis' => 'Pemasukan',
        ]));
    }
}

if (! function_exists('createDompetData')) {
    /**
     * Pengguna dengan satu buku kas utama dan dua dompet: Cash (default, saldo 100.000) dan Bank (saldo 0).
     */
    function createDompetData(array $atributUser = []): array
    {
        $user = createUser($atributUser);
        $bukuKas = createBukuKas($user, 'Kas Utama', 0, true);
        $cash = createDompet($user, 'Cash', 100000, true);
        $bank = createDompet($user, 'Bank');

        return compact('user', 'bukuKas', 'cash', 'bank');
    }
}

if (! function_exists('createExpiredDompetData')) {
    /**
     * Sama seperti createDompetData(), tetapi masa aktif pengguna sudah berakhir (dompet ketiga dan seterusnya terbatas).
     */
    function createExpiredDompetData(array $atributUser = []): array
    {
        return createDompetData(array_merge(['masa_aktif' => today()->subDay()], $atributUser));
    }
}

if (! function_exists('setMasaAktif')) {
    function setMasaAktif(User $user, $masaAktif): User
    {
        $user->update(['masa_aktif' => $masaAktif]);

        return $user->refresh();
    }
}

if (! function_exists('countTransaksi')) {
    function countTransaksi(User $user): int
    {
        return Transaksi::where('user_id', $user->id)->count();
    }
}

if (! function_exists('countTransferTransaksi')) {
    function countTransferTransaksi(User $user): int
    {
        return Transaksi::where('user_id', $user->id)->whereNotNull('transfer_code')->count();
    }
}

if (! function_exists('createUtangPiutangWithSumberDana')) {
    /**
     * Utang yang memakai $utama sebagai sumber dana utama dan $detail sebagai sumber dana pada detailnya.
     */
    function createUtangPiutangWithSumberDana(User $user, Dompet $utama, Dompet $detail): UtangPiutang
    {
        $utang = UtangPiutang::create([
            'user_id' => $user->id,
            'code' => 'UJI-HAPUS',
            'tipe' => 'utang',
            'kepada' => 'Pihak Terkait',
            'sumber_dana_id' => $utama->id,
        ]);

        UtangPiutangDetail::create([
            'utang_piutang_id' => $utang->id,
            'sumber_dana_id' => $detail->id,
            'tipe' => 'tambah',
            'nominal' => 25000,
        ]);

        return $utang;
    }
}

/**
 * Memeriksa saldo terbaru dari database, mis. expect($cash)->toHaveSaldo(100000).
 * Mengembalikan expectation yang sama sehingga bisa dirangkai dengan ->and().
 */
expect()->extend('toHaveSaldo', function (int $saldo) {
    expect($this->value->fresh()->saldo)->toBe($saldo);

    return $this;
});
