<?php

use App\Filament\Resources\PiutangResource\Pages\PiutangDetail;
use App\Models\User;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use Livewire\Livewire;

// ==================== PIUTANG DETAIL - TABLE ROW ACTIONS ====================
// Targets uncovered lines in PiutangDetail.php table() method
// Note: Page header actions (ubah/hapus via ActionsAction) cannot be tested
// via Livewire test helper in Filament v4 (returns Response, not Testable).

function createPiutangDetailTestData(User $user, string $kepada, int $nominal = 100000): UtangPiutang
{
    $piutang = UtangPiutang::factory()->create([
        'user_id' => $user->id,
        'kepada' => $kepada,
        'tipe' => 'piutang',
    ]);

    // Jadikan satu-satunya default agar lolos aturan dapat mengelola transaksi.
    \App\Models\SumberDana::where('user_id', $user->id)
        ->where('id', '!=', $piutang->sumber_dana_id)
        ->update(['is_default' => false]);
    $piutang->sumberDana->update(['is_default' => true]);

    // Fixture memakai saldo awal nol agar dampak detail dapat diukur langsung.
    \App\Models\SumberDana::withoutGlobalScopes()->whereKey($piutang->sumber_dana_id)->update(['saldo' => 0]);

    $detail = UtangPiutangDetail::factory()->create([
        'utang_piutang_id' => $piutang->id,
        'nominal' => $nominal,
        'tipe' => 'tambah',
        'created_at' => now(),
    ]);

    // Detail awal dianggap sudah tersinkron dengan saldo sebelum aksi diuji.
    app(\App\Services\UtangPiutangSaldoService::class)->terapkanDetail($detail);

    return $piutang;
}

// --- Table Row Action: ubah detail ---

test('piutang detail - tabel action ubah detail berhasil', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Budi Setiawan', 100000);

    $detail = UtangPiutangDetail::where('utang_piutang_id', $piutang->id)->first();

    // Posisi saldo sebelum aksi setelah detail awal tersinkron.
    $saldoSebelum = \App\Models\SumberDana::find($detail->sumber_dana_id)->saldo;

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->callTableAction('ubah', $detail, data: [
            'nominal' => 150000,
            'sumber_dana_id' => $detail->sumber_dana_id,
            'created_at' => now()->format('Y-m-d H:i:s'),
            'deskripsi' => 'Detail updated',
        ])
        ->assertHasNoTableActionErrors();

    $detail->refresh();
    $this->assertEquals(150000, $detail->nominal);
    // Piutang berkurang 50.000 karena nominal naik dari 100.000 ke 150.000.
    $this->assertEquals($saldoSebelum - 50000, \App\Models\SumberDana::find($detail->sumber_dana_id)->saldo);
})->group('piutang-detail-action');

// --- Table Row Action: delete detail (DeleteAction::make() defaults to name 'delete') ---

test('piutang detail - tabel action delete detail berhasil', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Detail Dihapus', 100000);

    $detail = UtangPiutangDetail::where('utang_piutang_id', $piutang->id)->first();
    $sumberDanaId = $detail->sumber_dana_id;

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->callTableAction('delete', $detail);

    $this->assertDatabaseMissing('utang_piutang_detail', ['id' => $detail->id]);
    // Saldo kembali ke kondisi sebelum detail awal diterapkan, yaitu nol pada fixture ini.
    $this->assertEquals(0, \App\Models\SumberDana::find($sumberDanaId)->saldo);
})->group('piutang-detail-action');

// --- Title and subheading ---

test('piutang detail - judul halaman benar', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Judul Test', 100000);

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->assertSeeText('Piutang kepada Judul Test');
})->group('piutang-detail-action');

test('piutang detail - subheading jatuh tempo muncul jika ada tempo', function () {
    $user = User::notAdmin()->inRandomOrder()->first();

    $piutang = UtangPiutang::factory()->create([
        'user_id' => $user->id,
        'kepada' => 'Dengan Tempo',
        'tipe' => 'piutang',
        'tempo' => now()->addDays(30),
    ]);

    UtangPiutangDetail::factory()->create([
        'utang_piutang_id' => $piutang->id,
        'nominal' => 100000,
        'tipe' => 'tambah',
        'created_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->assertSeeText('Jatuh tempo');
})->group('piutang-detail-action');

// --- Table Row Action: tambah detail (menambah nominal piutang) ---

test('piutang detail - tabel action tambah menambahkan detail', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Tambah Detail', 100000);

    $sumberDanaId = $piutang->sumber_dana_id;
    $saldoSebelum = \App\Models\SumberDana::find($sumberDanaId)->saldo;

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->callTableAction('tambah', data: [
            'nominal' => 50000,
            'sumber_dana_id' => $sumberDanaId,
            'deskripsi' => 'Tambah lagi',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('utang_piutang_detail', [
        'utang_piutang_id' => $piutang->id,
        'nominal' => 50000,
        'tipe' => 'tambah',
        'sumber_dana_id' => $sumberDanaId,
    ]);

    // Tambah piutang mengurangi saldo Sumber Dana.
    $this->assertEquals($saldoSebelum - 50000, \App\Models\SumberDana::find($sumberDanaId)->saldo);
})->group('piutang-detail-action');

test('piutang detail - tabel action tambah menolak tanpa sumber dana', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Tanpa Sumber Dana', 100000);

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->callTableAction('tambah', data: [
            'nominal' => 50000,
            'sumber_dana_id' => null,
            'deskripsi' => 'Tanpa sumber dana',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])
        ->assertHasTableActionErrors(['sumber_dana_id']);
})->group('piutang-detail-action');

// --- Table Row Action: kurang detail (menerima pembayaran piutang) ---

test('piutang detail - tabel action kurang mencatat pembayaran', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Terima Bayar', 200000);

    $sumberDanaId = $piutang->sumber_dana_id;
    $saldoSebelum = \App\Models\SumberDana::find($sumberDanaId)->saldo;

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->callTableAction('kurang', data: [
            'nominal' => 75000,
            'sumber_dana_id' => $sumberDanaId,
            'deskripsi' => 'Terima sebagian bayar',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ])
        ->assertHasNoTableActionErrors();

    $this->assertDatabaseHas('utang_piutang_detail', [
        'utang_piutang_id' => $piutang->id,
        'nominal' => 75000,
        'tipe' => 'kurang',
        'sumber_dana_id' => $sumberDanaId,
    ]);

    // Menerima pembayaran piutang menambah saldo Sumber Dana.
    $this->assertEquals($saldoSebelum + 75000, \App\Models\SumberDana::find($sumberDanaId)->saldo);
})->group('piutang-detail-action');

// --- Title and subheading ---

test('piutang detail - subheading tidak muncul jika tanpa tempo', function () {
    $user = User::notAdmin()->inRandomOrder()->first();
    $piutang = createPiutangDetailTestData($user, 'Tanpa Tempo', 100000);

    // Ensure no tempo
    $piutang->update(['tempo' => null]);

    Livewire::actingAs($user)
        ->test(PiutangDetail::class, ['record' => $piutang->code])
        ->assertSuccessful()
        ->assertDontSee('Jatuh tempo');
})->group('piutang-detail-action');
