<?php

/*
|--------------------------------------------------------------------------
| Filament Test Helpers
|--------------------------------------------------------------------------
|
| Helper bersama untuk test di tests/Feature/Filament. File di direktori
| tests/Helpers di-load otomatis oleh Pest (lihat Pest\Bootstrappers\BootFiles).
|
*/

use App\Models\BukuKas;
use App\Models\User;

if (! function_exists('createRegularUserWithBukuKas')) {
    function createRegularUserWithBukuKas(): User
    {
        $user = User::factory()->create([
            'role' => 'reguler',
            'email_verified_at' => now(),
            'masa_aktif' => today()->addMonth(),
        ]);

        BukuKas::factory()->create([
            'user_id' => $user->id,
            'nama_buku' => 'Kas Test',
            'saldo' => 100000,
        ]);

        return $user;
    }
}

if (! function_exists('createPremiumUserWithBukuKas')) {
    function createPremiumUserWithBukuKas(): User
    {
        $user = User::factory()->create([
            'role' => 'user',
            'type' => 'premium',
            'email_verified_at' => now(),
            'masa_aktif' => today()->addYear(),
        ]);

        BukuKas::factory()->create([
            'user_id' => $user->id,
            'nama_buku' => 'Kas Test',
            'saldo' => 100000,
        ]);

        return $user;
    }
}

if (! function_exists('createAdminUser')) {
    function createAdminUser(): User
    {
        return User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }
}

if (! function_exists('createLaporanKolaborasiData')) {
    /**
     * Skenario laporan dengan kas kolaborasi: kas sendiri saldo 400
     * (pemasukan 500, pengeluaran 100 bulan ini) dan kas kolaborasi
     * milik pengguna lain saldo 9000 (pemasukan 9000 bulan ini),
     * dibagikan aktif kepada pengguna.
     *
     * @return array{user: User, kasSendiri: BukuKas, kasKolaborasi: BukuKas}
     */
    function createLaporanKolaborasiData(): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $kasSendiri = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 400]);
        $sumberDana = \App\Models\Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'Cash', 'saldo' => 400, 'is_default' => true]);
        $kategori = \App\Models\Kategori::create(['user_id' => $user->id, 'nama' => 'Gaji', 'tipe' => 'Pemasukan']);

        $pemilik = User::factory()->create(['role' => 'user']);
        $kasKolaborasi = BukuKas::create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Kolaborasi', 'saldo' => 9000]);
        $sumberDanaPemilik = \App\Models\Dompet::create(['user_id' => $pemilik->id, 'nama_dompet' => 'Cash Pemilik', 'saldo' => 9000, 'is_default' => true]);
        $kategoriPemilik = \App\Models\Kategori::create(['user_id' => $pemilik->id, 'nama' => 'Iuran', 'tipe' => 'Pemasukan']);
        \App\Models\ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

        // Transaksi dibuat tanpa event agar saldo kas tetap sesuai nilai awal skenario.
        \App\Models\Transaksi::withoutEvents(function () use ($user, $kasSendiri, $sumberDana, $kategori, $pemilik, $kasKolaborasi, $sumberDanaPemilik, $kategoriPemilik): void {
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kasSendiri->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategori->id, 'jenis' => 'Pemasukan', 'nominal' => 500, 'tanggal' => now(),
            ]);
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kasSendiri->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategori->id, 'jenis' => 'Pengeluaran', 'nominal' => 100, 'tanggal' => now(),
            ]);
            \App\Models\Transaksi::create([
                'user_id' => $pemilik->id, 'buku_kas_id' => $kasKolaborasi->id, 'dompet_id' => $sumberDanaPemilik->id,
                'kategori_id' => $kategoriPemilik->id, 'jenis' => 'Pemasukan', 'nominal' => 9000, 'tanggal' => now(),
            ]);
        });

        return compact('user', 'kasSendiri', 'kasKolaborasi');
    }
}

if (! function_exists('createLaporanImportTanpaSaldoData')) {
    /**
     * Skenario laporan berisi impor tanpa pembaruan saldo pada bulan berjalan:
     * transaksi biasa pemasukan 500 dan pengeluaran 100 yang memengaruhi saldo
     * (saldo kas 400), transaksi impor pemasukan 1000 kategori Bonus dan
     * pengeluaran 300 kategori Makan dengan pengaruhi_saldo false, serta
     * representasi Utang/Piutang pemasukan 7000 tanpa batch impor.
     *
     * @return array{user: User, kas: BukuKas}
     */
    function createLaporanImportTanpaSaldoData(): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $kas = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 400]);
        $sumberDana = \App\Models\Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'Cash', 'saldo' => 400, 'is_default' => true]);
        $kategoriGaji = \App\Models\Kategori::create(['user_id' => $user->id, 'nama' => 'Gaji', 'tipe' => 'Pemasukan']);
        $kategoriBonus = \App\Models\Kategori::create(['user_id' => $user->id, 'nama' => 'Bonus', 'tipe' => 'Pemasukan']);
        $kategoriMakan = \App\Models\Kategori::create(['user_id' => $user->id, 'nama' => 'Makan', 'tipe' => 'Pengeluaran']);
        $batch = \App\Models\ImportTransaksi::create([
            'user_id' => $user->id,
            'nama_file' => 'riwayat-lama.xlsx',
            'hash_file' => hash('sha256', 'riwayat-lama'),
            'jumlah_baris' => 2,
            'status' => 'berhasil',
            'pengaruhi_saldo' => false,
        ]);

        // Transaksi dibuat tanpa event agar saldo kas tetap sesuai nilai awal skenario.
        \App\Models\Transaksi::withoutEvents(function () use ($user, $kas, $sumberDana, $kategoriGaji, $kategoriBonus, $kategoriMakan, $batch): void {
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kas->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategoriGaji->id, 'jenis' => 'Pemasukan', 'nominal' => 500, 'tanggal' => now(),
            ]);
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kas->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategoriMakan->id, 'jenis' => 'Pengeluaran', 'nominal' => 100, 'tanggal' => now(),
            ]);
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kas->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategoriBonus->id, 'jenis' => 'Pemasukan', 'nominal' => 1000, 'tanggal' => now(),
                'pengaruhi_saldo' => false, 'import_transaksi_id' => $batch->id,
            ]);
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kas->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => $kategoriMakan->id, 'jenis' => 'Pengeluaran', 'nominal' => 300, 'tanggal' => now(),
                'pengaruhi_saldo' => false, 'import_transaksi_id' => $batch->id,
            ]);
            // Representasi Utang/Piutang: tanpa dampak saldo dan tanpa batch impor.
            \App\Models\Transaksi::create([
                'user_id' => $user->id, 'buku_kas_id' => $kas->id, 'dompet_id' => $sumberDana->id,
                'kategori_id' => null, 'jenis' => 'Pemasukan', 'nominal' => 7000, 'tanggal' => now(),
                'pengaruhi_saldo' => false,
            ]);
        });

        return compact('user', 'kas');
    }
}
