<?php

use App\Filament\Resources\ActivityLogResource;
use App\Models\BukuKas;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\UtangPiutang;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;

// Memastikan paket spatie/laravel-activitylog terpasang dan mencatat aktivitas model utama.
it('memiliki tabel activity_log setelah migrasi', function () {
    expect(Schema::hasTable('activity_log'))->toBeTrue();
});

it('mencatat aktivitas ketika model sumber dana dibuat', function () {
    $user = User::factory()->create();

    $sumberDana = SumberDana::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Dana Uji',
        'saldo' => 1000,
    ]);

    $activity = Activity::query()
        ->where('subject_type', SumberDana::class)
        ->where('subject_id', $sumberDana->id)
        ->where('description', 'created')
        ->first();

    expect($activity)->not->toBeNull();
});

it('mencatat aktivitas ketika buku kas dibuat dan diperbarui', function () {
    $user = User::factory()->create();

    $bukuKas = BukuKas::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Uji',
        'saldo' => 0,
    ]);

    $bukuKas->update(['nama_buku' => 'Kas Uji Berubah']);

    $created = Activity::query()
        ->where('subject_type', BukuKas::class)
        ->where('subject_id', $bukuKas->id)
        ->where('description', 'created')
        ->exists();

    // Aktivitas pembaruan mencatat atribut baru dan nilai lama pada kolom attribute_changes.
    $updated = Activity::query()
        ->where('subject_type', BukuKas::class)
        ->where('subject_id', $bukuKas->id)
        ->where('description', 'updated')
        ->first();

    expect($created)->toBeTrue()
        ->and($updated)->not->toBeNull()
        ->and($updated->attribute_changes['attributes']['nama_buku'] ?? null)->toBe('Kas Uji Berubah')
        ->and($updated->attribute_changes['old']['nama_buku'] ?? null)->toBe('Kas Uji');
});

it('mencatat aktivitas ketika kategori dibuat', function () {
    $user = User::factory()->create();

    $kategori = Kategori::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'nama' => 'Kategori Uji',
        'tipe' => 'Pengeluaran',
    ]);

    $ada = Activity::query()
        ->where('subject_type', Kategori::class)
        ->where('subject_id', $kategori->id)
        ->where('description', 'created')
        ->exists();

    expect($ada)->toBeTrue();
});

it('mencatat aktivitas ketika transaksi dibuat', function () {
    $user = User::factory()->create();

    $bukuKas = BukuKas::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Transaksi',
        'saldo' => 0,
    ]);

    $transaksi = Transaksi::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'tanggal' => now()->toDateString(),
        'deskripsi' => 'Transaksi uji',
        'nominal' => 5000,
        'jenis' => 'Pengeluaran',
    ]);

    $ada = Activity::query()
        ->where('subject_type', Transaksi::class)
        ->where('subject_id', $transaksi->id)
        ->where('description', 'created')
        ->exists();

    expect($ada)->toBeTrue();
});

it('halaman detail log aktivitas dapat diakses admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $bukuKas = BukuKas::withoutGlobalScopes()->create([
        'user_id' => $admin->id,
        'nama_buku' => 'Kas Detail',
        'saldo' => 0,
    ]);

    $bukuKas->update(['nama_buku' => 'Kas Detail Berubah']);

    $activity = Activity::query()
        ->where('subject_type', BukuKas::class)
        ->where('subject_id', $bukuKas->id)
        ->where('description', 'updated')
        ->first();

    $this->actingAs($admin)
        ->get(ActivityLogResource::getUrl('view', ['record' => $activity]))
        ->assertSuccessful();
});

it('mencatat aktivitas ketika utang piutang dibuat', function () {
    $user = User::factory()->create();

    $sumberDana = SumberDana::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Dana Utang',
        'saldo' => 0,
    ]);

    $utangPiutang = UtangPiutang::withoutGlobalScopes()->create([
        'user_id' => $user->id,
        'sumber_dana_id' => $sumberDana->id,
        'kepada' => 'Piutang Uji',
        'tipe' => 'piutang',
        'code' => uniqid(),
    ]);

    $ada = Activity::query()
        ->where('subject_type', UtangPiutang::class)
        ->where('subject_id', $utangPiutang->id)
        ->where('description', 'created')
        ->exists();

    expect($ada)->toBeTrue();
});
