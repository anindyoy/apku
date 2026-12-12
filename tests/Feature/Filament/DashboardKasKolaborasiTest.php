<?php

use App\Filament\Pages\Dashboard;
use App\Models\BukuKas;
use App\Models\ShareBuku;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Livewire;

test('user yang menerima kolaborasi melihat toggle kas kolaborasi pada kartu kas dashboard', function () {
    $user = User::factory()->create();
    $pemilik = User::factory()->create();
    $kas = BukuKas::factory()->create(['user_id' => $pemilik->id, 'saldo' => 50000]);
    ShareBuku::factory()->create(['buku_kas_id' => $kas->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class);

    expect($page->instance()->menerimaKolaborasiKas())->toBeTrue()
        ->and($page->html())->toContain('toggle-kas-kolaborasi');
});

test('user tanpa kolaborasi tidak melihat toggle kas kolaborasi pada kartu kas dashboard', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class);

    expect($page->instance()->menerimaKolaborasiKas())->toBeFalse()
        ->and($page->html())->not->toContain('toggle-kas-kolaborasi');
});

test('kolaborasi yang sudah berakhir atau belum berlaku tidak menampilkan toggle kas kolaborasi', function () {
    $user = User::factory()->create();
    auth()->login($user);
    $pemilik = User::factory()->create();
    $kas = BukuKas::factory()->create(['user_id' => $pemilik->id]);
    ShareBuku::factory()->create([
        'buku_kas_id' => $kas->id,
        'user_id' => $user->id,
        'berlaku_mulai' => now()->addDay(),
    ]);
    $kasSelesai = BukuKas::factory()->create(['user_id' => $pemilik->id]);
    ShareBuku::factory()->create([
        'buku_kas_id' => $kasSelesai->id,
        'user_id' => $user->id,
        'berlaku_sampai' => now()->subDay(),
    ]);

    expect(app(Dashboard::class)->menerimaKolaborasiKas())->toBeFalse();
});

test('toggle kas kolaborasi default nonaktif sehingga dashboard hanya menampilkan kas milik sendiri', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Orang Lain', 'saldo' => 900000]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class);

    expect($page->instance()->tampilkanKasKolaborasi)->toBeFalse();

    $data = $page->instance()->sectionData('kas');
    expect($data instanceof Collection)->toBeTrue()
        ->and($data->modelKeys())->toBe([$user->buku_kas()->first()->id]);
});

test('mengaktifkan toggle menampilkan kas kolaborasi milik pengguna lain pada data kartu kas', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Orang Lain', 'saldo' => 900000]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class)
        ->set('tampilkanKasKolaborasi', true);

    $data = $page->instance()->sectionData('kas');
    expect($data->modelKeys())->toBe([
        $user->buku_kas()->first()->id,
        $kasKolaborasi->id,
    ]);
});

test('kas kolaborasi milik sendiri di kas bersama tidak terhitung sebagai kas kolaborasi pihak lain', function () {
    // Kas milik sendiri yang dibagikan kepada orang lain tetap kas milik sendiri; kolaborasi hanya kas milik pengguna lain.
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $anggota = User::factory()->create();
    $kas = $user->buku_kas()->first();
    ShareBuku::factory()->create(['buku_kas_id' => $kas->id, 'user_id' => $anggota->id]);
    $pemilikLain = User::factory()->create();
    $kasLain = BukuKas::factory()->create(['user_id' => $pemilikLain->id]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasLain->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class)
        ->set('tampilkanKasKolaborasi', true);

    $data = $page->instance()->sectionData('kas');
    expect($data->modelKeys())->toBe([$kas->id, $kasLain->id])
        ->and($data->where('user_id', $user->id)->modelKeys())->toBe([$kas->id]);
});

test('total saldo kartu kas hanya menghitung kas milik sendiri meski kas kolaborasi tampil', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Orang Lain', 'saldo' => 900000]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class)
        ->set('tampilkanKasKolaborasi', true);

    expect($page->html())->toContain('Rp 100.000')
        ->and($page->html())->not->toContain('Rp 1.000.000');
});

test('kas kolaborasi pada daftar kas dashboard menampilkan keterangan kolaborasi dan nama pemiliknya', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $pemilik = User::factory()->create(['name' => 'Pemilik Kas']);
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Orang Lain', 'saldo' => 900000]);
    ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class)
        ->set('tampilkanKasKolaborasi', true);

    expect($page->html())->toContain('Kolaborasi · Pemilik Kas');
});

test('kolaborasi yang dicabut menghilangkan kas kolaborasi dari data kartu kas', function () {
    $user = User::factory()->create();
    BukuKas::factory()->create(['user_id' => $user->id, 'nama_buku' => 'Kas Saya', 'saldo' => 100000]);
    $pemilik = User::factory()->create();
    $kasKolaborasi = BukuKas::factory()->create(['user_id' => $pemilik->id, 'nama_buku' => 'Kas Orang Lain', 'saldo' => 900000]);
    $share = ShareBuku::factory()->create(['buku_kas_id' => $kasKolaborasi->id, 'user_id' => $user->id]);

    $page = Livewire::actingAs($user)->test(Dashboard::class)
        ->set('tampilkanKasKolaborasi', true);

    expect($page->instance()->sectionData('kas')->modelKeys())->toContain($kasKolaborasi->id);

    $share->delete();

    expect($page->instance()->sectionData('kas')->modelKeys())->not->toContain($kasKolaborasi->id);
});
