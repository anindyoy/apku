<?php

use App\Filament\Resources\TransaksiResource;
use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\BukuKas;
use App\Models\ShareBuku;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('badge kas kolaborasi tampil pada transaksi kas milik pengguna lain yang dicatat pemiliknya', function () {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);
    $transaksi = Transaksi::factory()->create([
        'user_id' => $pemilik->id,
        'buku_kas_id' => $kasKolaborasi->id,
        'jenis' => 'Pengeluaran',
        'tanggal' => now(),
    ]);

    $html = Livewire::actingAs($user)
        // Kas kolaborasi disembunyikan default; matikan sakelar agar badge dapat diuji.
        ->withQueryParams([])->test(ListTransaksis::class, ['sembunyikanKolaborasi' => false])
        ->assertCanSeeTableRecords([$transaksi])
        ->html();

    expect($html)
        ->toContain('data-kas-kolaborasi')
        ->toContain('Kas kolaborasi')
        ->toContain('Dicatat oleh: '.$pemilik->name);
});

test('badge kas kolaborasi tampil pada transaksi kas milik sendiri yang dicatat pengguna lain', function () {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $kas = BukuKas::factory()->create(['user_id' => $user->id]);
    $share = ShareBuku::factory()->create(['buku_kas_id' => $kas->id]);
    $share->delete();
    $pencatat = User::factory()->create();
    $transaksi = Transaksi::factory()->create([
        'user_id' => $pencatat->id,
        'buku_kas_id' => $kas->id,
        'jenis' => 'Pengeluaran',
        'tanggal' => now(),
    ]);

    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertCanSeeTableRecords([$transaksi])
        ->html();

    expect($html)
        ->toContain('data-kas-kolaborasi')
        ->toContain('Kas kolaborasi')
        ->toContain('Dicatat oleh: '.$pencatat->name);
});

test('badge kas kolaborasi tidak tampil pada transaksi kas pribadi pengguna yang login', function () {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $transaksi = Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $user->buku_kas()->firstOrFail()->id,
        'jenis' => 'Pengeluaran',
        'tanggal' => now(),
    ]);

    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertCanSeeTableRecords([$transaksi])
        ->html();

    expect($html)
        ->not->toContain('data-kas-kolaborasi')
        ->not->toContain('Kas kolaborasi')
        ->not->toContain('Dicatat oleh:');
});

test('transaksi yang dicatat sendiri pada kas milik pengguna lain tetap ber-badge tanpa keterangan pencatat', function () {
    Notification::fake();
    $user = createRegularUserWithBukuKas();
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);
    $transaksi = Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $kasKolaborasi->id,
        'jenis' => 'Pengeluaran',
        'tanggal' => now(),
    ]);

    $this->actingAs($user);

    expect(TransaksiResource::adalahTransaksiKasKolaborasi($transaksi))->toBeTrue()
        ->and(TransaksiResource::keteranganPencatat($transaksi))->toBeNull();
});
