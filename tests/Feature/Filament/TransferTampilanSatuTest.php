<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\PencarianTransaksi;
use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\BukuKas;
use App\Models\SumberDana;
use App\Models\Transaksi;
use Livewire\Livewire;

if (! function_exists('pasanganTransferKasUntukTampilan')) {
    /**
     * @return array{0: Transaksi, 1: Transaksi}
     */
    function pasanganTransferKasUntukTampilan($user, BukuKas $asal, BukuKas $tujuan, string $kode, string $deskripsi): array
    {
        $data = [
            'user_id' => $user->id,
            'tanggal' => now(),
            'nominal' => 50000,
            'transfer_code' => $kode,
            'tipe_transfer' => 'buku_kas',
            'deskripsi' => $deskripsi,
        ];

        $keluar = Transaksi::factory()->create($data + [
            'jenis' => 'Transfer Pengeluaran',
            'buku_kas_id' => $asal->id,
            'tujuan_buku_tabungan_id' => $tujuan->id,
        ]);
        $masuk = Transaksi::factory()->create($data + [
            'jenis' => 'Transfer Pemasukan',
            'buku_kas_id' => $tujuan->id,
            'asal_buku_tabungan_id' => $asal->id,
        ]);

        return [$keluar, $masuk];
    }
}

if (! function_exists('pasanganTransferSumberDanaUntukTampilan')) {
    /**
     * @return array{0: Transaksi, 1: Transaksi}
     */
    function pasanganTransferSumberDanaUntukTampilan($user, BukuKas $kas, SumberDana $asal, SumberDana $tujuan, string $kode, string $deskripsi): array
    {
        $data = [
            'user_id' => $user->id,
            'buku_kas_id' => $kas->id,
            'tanggal' => now(),
            'nominal' => 75000,
            'transfer_code' => $kode,
            'tipe_transfer' => 'dompet',
            'deskripsi' => $deskripsi,
        ];

        $keluar = Transaksi::factory()->create($data + [
            'jenis' => 'Transfer Pengeluaran',
            'sumber_dana_id' => $asal->id,
        ]);
        $masuk = Transaksi::factory()->create($data + [
            'jenis' => 'Transfer Pemasukan',
            'sumber_dana_id' => $tujuan->id,
        ]);

        return [$keluar, $masuk];
    }
}

test('daftar transaksi mobile menampilkan satu kartu untuk pasangan transfer', function () {
    $user = createRegularUserWithBukuKas();
    $kasAsal = $user->buku_kas()->firstOrFail();
    $kasTujuan = BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan Tampilan']);
    $dompetAsal = SumberDana::factory()->create(['user_id' => $user->id, 'nama_dompet' => 'Dana Asal Tampilan']);
    $dompetTujuan = SumberDana::factory()->create(['user_id' => $user->id]);

    [$keluarKas, $masukKas] = pasanganTransferKasUntukTampilan($user, $kasAsal, $kasTujuan, 'tampilan-kas', 'Transfer kas tampilan');
    [$keluarDompet, $masukDompet] = pasanganTransferSumberDanaUntukTampilan($user, $kasAsal, $dompetAsal, $dompetTujuan, 'tampilan-dompet', 'Transfer dana tampilan');

    $halaman = Livewire::actingAs($user)->test(ListTransaksis::class)->assertSuccessful();
    $halaman->assertCanSeeTableRecords([$keluarKas, $keluarDompet])
        ->assertCanNotSeeTableRecords([$masukKas, $masukDompet]);

    expect($halaman->instance()->getTableRecords()->total())->toBe(2)
        ->and(substr_count($halaman->html(), 'data-transaksi-mobile'))->toBe(2);

    $terfilter = Livewire::actingAs($user)
        ->withQueryParams(['filter_dompet' => (string) $dompetTujuan->id])
        ->test(ListTransaksis::class);
    $terfilter->assertCanSeeTableRecords([$masukDompet])
        ->assertCanNotSeeTableRecords([$keluarDompet]);
})->group('filament', 'transaksi', 'transfer-satu-kartu');

test('pencarian transaksi mobile menampilkan satu kartu dan mempertahankan sisi masuk saat hanya itu cocok', function () {
    $user = createRegularUserWithBukuKas();
    $kasAsal = $user->buku_kas()->firstOrFail();
    $kasTujuan = BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan Cari']);
    [$keluar, $masuk] = pasanganTransferKasUntukTampilan($user, $kasAsal, $kasTujuan, 'cari-kas', 'Transfer unik pencarian');

    $hasil = Livewire::actingAs($user)
        ->test(PencarianTransaksi::class)
        ->searchTable('Transfer unik pencarian');
    $hasil->assertCanSeeTableRecords([$keluar])->assertCanNotSeeTableRecords([$masuk]);
    expect(substr_count($hasil->html(), 'data-transaksi-mobile'))->toBe(1);

    $sisiMasuk = Livewire::actingAs($user)
        ->test(PencarianTransaksi::class)
        ->searchTable('Transfer Pemasukan');
    $sisiMasuk->assertCanSeeTableRecords([$masuk])->assertCanNotSeeTableRecords([$keluar]);
})->group('filament', 'transaksi', 'transfer-satu-kartu');

test('dashboard mobile menampilkan satu kartu untuk pasangan transfer terbaru', function () {
    $user = createRegularUserWithBukuKas();
    $kasAsal = $user->buku_kas()->firstOrFail();
    $kasTujuan = BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan Dashboard']);
    $dompetAsal = SumberDana::factory()->create(['user_id' => $user->id, 'nama_dompet' => 'Dana Asal Tampilan']);
    $dompetTujuan = SumberDana::factory()->create(['user_id' => $user->id]);

    [$keluarKas, $masukKas] = pasanganTransferKasUntukTampilan($user, $kasAsal, $kasTujuan, 'dashboard-kas', 'Transfer kas dashboard');
    [$keluarDompet, $masukDompet] = pasanganTransferSumberDanaUntukTampilan($user, $kasAsal, $dompetAsal, $dompetTujuan, 'dashboard-dompet', 'Transfer dana dashboard');

    $halaman = Livewire::actingAs($user)->test(Dashboard::class)->assertSuccessful();
    $halaman->assertCanSeeTableRecords([$keluarKas, $keluarDompet])
        ->assertCanNotSeeTableRecords([$masukKas, $masukDompet]);

    expect($halaman->instance()->getTableRecords())->toHaveCount(2)
        ->and(substr_count($halaman->html(), 'data-transaksi-mobile'))->toBe(2);
})->group('filament', 'transaksi', 'transfer-satu-kartu');

test('baris kedua kartu transfer mobile hanya menampilkan asal tujuan tanpa mengulang jenis transaksi', function () {
    $user = createRegularUserWithBukuKas();
    $kasAsal = $user->buku_kas()->firstOrFail();
    $kasTujuan = BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan Baris']);
    $dompetAsal = SumberDana::factory()->create(['user_id' => $user->id, 'nama_dompet' => 'Dana Asal Baris']);
    $dompetTujuan = SumberDana::factory()->create(['user_id' => $user->id, 'nama_dompet' => 'Dana Tujuan Baris']);

    pasanganTransferKasUntukTampilan($user, $kasAsal, $kasTujuan, 'baris-kas', 'Transfer kas baris kedua');
    pasanganTransferSumberDanaUntukTampilan($user, $kasAsal, $dompetAsal, $dompetTujuan, 'baris-dompet', 'Transfer dana baris kedua');

    $html = Livewire::actingAs($user)->test(Dashboard::class)->assertSuccessful()->html();

    expect($html)->toContain('Kas Test → Kas Tujuan Baris |')
        ->and($html)->toContain('Dana Asal Baris → Dana Tujuan Baris |')
        ->and($html)->not->toContain('Sumber dana: Cash')
        ->and($html)->not->toContain('Kas: Kas Test')
        ->and($html)->not->toContain('Transfer Kas:')
        ->and($html)->not->toContain('Transfer Sumber Dana:');
})->group('filament', 'transaksi', 'transfer-satu-kartu');
