<?php

use App\Models\SumberDana;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use App\Services\UtangPiutangSaldoService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

function buatDataUtangPiutangSaldo(string $tipe = 'utang'): array
{
    $user = createRegularUserWithBukuKas();
    $sumberDana = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Saldo Uji',
        'is_default' => true,
        'saldo' => 100000,
    ]);
    $utangPiutang = UtangPiutang::create([
        'user_id' => $user->id,
        'sumber_dana_id' => $sumberDana->id,
        'code' => uniqid(),
        'tipe' => $tipe,
        'kepada' => 'Pihak Uji',
    ]);

    return [$user, $sumberDana, $utangPiutang];
}

test('service menerapkan empat dampak dasar utang piutang', function () {
    $service = app(UtangPiutangSaldoService::class);

    [$user, $sumberDana, $utang] = buatDataUtangPiutangSaldo('utang');
    $detail = UtangPiutangDetail::create(['utang_piutang_id' => $utang->id, 'sumber_dana_id' => $sumberDana->id, 'tipe' => 'tambah', 'nominal' => 10000]);
    $service->terapkanDetail($detail);
    expect($sumberDana->fresh()->saldo)->toBe(110000);

    $bayar = UtangPiutangDetail::create(['utang_piutang_id' => $utang->id, 'sumber_dana_id' => $sumberDana->id, 'tipe' => 'kurang', 'nominal' => 3000]);
    $service->terapkanDetail($bayar);
    expect($sumberDana->fresh()->saldo)->toBe(107000);

    [$user2, $sumberDana2, $piutang] = buatDataUtangPiutangSaldo('piutang');
    $beri = UtangPiutangDetail::create(['utang_piutang_id' => $piutang->id, 'sumber_dana_id' => $sumberDana2->id, 'tipe' => 'tambah', 'nominal' => 10000]);
    $service->terapkanDetail($beri);
    expect($sumberDana2->fresh()->saldo)->toBe(90000);

    $terima = UtangPiutangDetail::create(['utang_piutang_id' => $piutang->id, 'sumber_dana_id' => $sumberDana2->id, 'tipe' => 'kurang', 'nominal' => 3000]);
    $service->terapkanDetail($terima);
    expect($sumberDana2->fresh()->saldo)->toBe(93000);
})->group('models', 'utang-piutang-saldo');

test('service membalikkan dan memindahkan dampak saat detail diubah', function () {
    $service = app(UtangPiutangSaldoService::class);
    [$user, $lama, $utang] = buatDataUtangPiutangSaldo('utang');
    $baru = SumberDana::factory()->create(['user_id' => $user->id, 'nama_dompet' => 'Saldo Baru', 'saldo' => 50000]);
    $detail = UtangPiutangDetail::create(['utang_piutang_id' => $utang->id, 'sumber_dana_id' => $lama->id, 'tipe' => 'tambah', 'nominal' => 10000]);
    $service->terapkanDetail($detail);

    $service->ubahDetail($detail, ['nominal' => 15000, 'sumber_dana_id' => $baru->id], $user);

    expect($lama->fresh()->saldo)->toBe(100000)
        ->and($baru->fresh()->saldo)->toBe(65000);
})->group('models', 'utang-piutang-saldo');

test('service menghapus detail dan induk dengan membalikkan saldo', function () {
    $service = app(UtangPiutangSaldoService::class);
    [$user, $sumberDana, $utang] = buatDataUtangPiutangSaldo('utang');
    $detail = UtangPiutangDetail::create(['utang_piutang_id' => $utang->id, 'sumber_dana_id' => $sumberDana->id, 'tipe' => 'tambah', 'nominal' => 10000]);
    $service->terapkanDetail($detail);
    $service->hapusDetail($detail);
    expect($sumberDana->fresh()->saldo)->toBe(100000);

    $detail2 = UtangPiutangDetail::create(['utang_piutang_id' => $utang->id, 'sumber_dana_id' => $sumberDana->id, 'tipe' => 'tambah', 'nominal' => 7000]);
    $service->terapkanDetail($detail2);
    $service->hapusInduk($utang);
    expect($sumberDana->fresh()->saldo)->toBe(100000)
        ->and(UtangPiutang::withoutGlobalScopes()->find($utang->id))->toBeNull();
})->group('models', 'utang-piutang-saldo');

test('service menolak sumber dana pengguna lain atau tidak aktif', function () {
    $service = app(UtangPiutangSaldoService::class);
    [$user, $sumberDana, $utang] = buatDataUtangPiutangSaldo('utang');
    $orangLain = User::factory()->create();
    $milikOrangLain = SumberDana::factory()->create(['user_id' => $orangLain->id, 'nama_dompet' => 'Milik Orang Lain']);

    expect(fn () => $service->pastikanSumberDanaDapatDikelola($user, $utang, $milikOrangLain->id))
        ->toThrow(AuthorizationException::class);

    $sumberDana->update(['is_active' => false]);
    expect(fn () => $service->pastikanSumberDanaDapatDikelola($user, $utang, $sumberDana->id))
        ->toThrow(AuthorizationException::class);
})->group('models', 'utang-piutang-saldo');
