<?php

use App\Models\SumberDana;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;

test('utang piutang otomatis memakai sumber dana default pengguna', function () {
    $user = createRegularUserWithBukuKas();

    $sumberDana = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'is_default' => true,
        'saldo' => 150000,
    ]);

    $utang = UtangPiutang::create([
        'user_id' => $user->id,
        'code' => 'UJI1',
        'tipe' => 'utang',
        'kepada' => 'Pihak Uji',
    ]);

    expect($utang->sumber_dana_id)->toBe($sumberDana->id)
        ->and($utang->sumberDana->id)->toBe($sumberDana->id)
        // Backfill metadata tidak boleh mengubah saldo.
        ->and($sumberDana->fresh()->saldo)->toBe(150000);
})
    ->group('models', 'utang-piutang');

test('detail utang piutang mewarisi sumber dana induk dan dapat berbeda', function () {
    $user = createRegularUserWithBukuKas();

    $utama = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'is_default' => true,
    ]);
    $lain = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
    ]);

    $utang = UtangPiutang::create([
        'user_id' => $user->id,
        'code' => 'UJI2',
        'tipe' => 'utang',
        'kepada' => 'Pihak Uji',
    ]);

    // Tanpa sumber_dana_id eksplisit -> mengikuti induk.
    $detail = UtangPiutangDetail::create([
        'utang_piutang_id' => $utang->id,
        'tipe' => 'tambah',
        'nominal' => 50000,
    ]);

    // Detail boleh memakai Sumber Dana berbeda dari induk.
    $detailLain = UtangPiutangDetail::create([
        'utang_piutang_id' => $utang->id,
        'tipe' => 'tambah',
        'nominal' => 25000,
        'sumber_dana_id' => $lain->id,
    ]);

    expect($detail->sumber_dana_id)->toBe($utama->id)
        ->and($detail->sumberDana->nama_dompet)->toBe('Cash')
        ->and($detailLain->sumber_dana_id)->toBe($lain->id)
        ->and($detailLain->sumberDana->nama_dompet)->toBe('Bank');
})
    ->group('models', 'utang-piutang');

test('sumber dana yang masih dipakai utang piutang tidak dapat dihapus permanen', function () {
    $user = createRegularUserWithBukuKas();

    $sumberDana = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'is_default' => true,
    ]);

    UtangPiutang::create([
        'user_id' => $user->id,
        'code' => 'UJI3',
        'tipe' => 'piutang',
        'kepada' => 'Pihak Uji',
    ]);

    expect(fn () => $sumberDana->forceDelete())->toThrow(Illuminate\Database\QueryException::class);

    expect(SumberDana::whereKey($sumberDana->id)->exists())->toBeTrue();
})
    ->group('models', 'utang-piutang');
