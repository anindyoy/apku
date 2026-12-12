<?php

use App\Models\Dompet;
use App\Services\TransferDompetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

test('sumber dana nonaktif tidak dapat dihapus melalui pemindahan saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bank->update(['is_active' => false]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas))
        ->toThrow(AuthorizationException::class)
        ->and($bank->fresh()->trashed())->toBeFalse();
});

test('hapus dompet memindahkan saldo lalu mempertahankan histori dengan soft delete', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bank->update(['saldo' => 50000]);

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    $bankTerhapus = Dompet::withTrashed()->findOrFail($bank->id);

    expect($bankTerhapus->trashed())->toBeTrue()
        ->and($bankTerhapus->saldo)->toBe(0)
        ->and($cash)->toHaveSaldo(150000)
        ->and($cash->fresh()->is_default)->toBeTrue();

    $this->assertDatabaseHas('transaksi', [
        'dompet_id' => $bank->id,
        'tipe_transfer' => 'dompet',
        'jenis' => 'Transfer Pengeluaran',
    ]);
});

test('hapus dompet bersaldo negatif memindahkan kewajiban ke dompet tujuan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    $bank->update(['saldo' => -25000]);

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    $bankTerhapus = Dompet::withTrashed()->findOrFail($bank->id);

    expect($bankTerhapus->saldo)->toBe(0)
        ->and($bankTerhapus->trashed())->toBeTrue()
        ->and($cash)->toHaveSaldo(75000)
        ->and(countTransferTransaksi($user))->toBe(2);
});

test('hapus dompet bersaldo nol tidak membuat transaksi transfer', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    expect(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and(countTransaksi($user))->toBe(0);
});

test('sumber dana yang masih dipakai utang piutang tidak dapat dihapus melalui pemindahan saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    createUtangPiutangWithSumberDana($user, $cash, $bank);
    $bank->update(['saldo' => 50000]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($bank->fresh()->trashed())->toBeFalse()
        ->and($bank)->toHaveSaldo(50000)
        ->and($cash)->toHaveSaldo(100000)
        ->and(countTransferTransaksi($user))->toBe(0);
});

test('sumber dana yang masih dipakai utang piutang tidak dapat dihapus tanpa transfer', function () {
    ['user' => $user, 'cash' => $cash, 'bank' => $bank] = createDompetData();
    createUtangPiutangWithSumberDana($user, $cash, $bank);

    expect(fn () => app(TransferDompetService::class)->hapusTanpaTransfer($user, $bank))
        ->toThrow(ValidationException::class);

    expect($bank->fresh()->trashed())->toBeFalse();
});

test('dompet default tidak dapat dihapus', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = createDompetData();

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $cash, $bank, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($cash->fresh()->trashed())->toBeFalse()
        ->and($cash)->toHaveSaldo(100000)
        ->and($bank)->toHaveSaldo(0);
});

test('dompet terakhir tidak dapat dihapus', function () {
    // Sengaja tidak memakai createDompetData(): skenario ini butuh pengguna dengan satu dompet saja.
    $user = createUser();
    $bukuKas = createBukuKas($user, 'Kas Utama', 0, true);
    $dompet = createDompet($user, 'Satu-satunya');

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $dompet, $dompet, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($dompet->fresh()->trashed())->toBeFalse();
});

test('kegagalan pemindahan saldo membatalkan penghapusan dompet', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'bank' => $bank] = createExpiredDompetData();
    $dompetTerbatas = createDompet($user, saldo: 50000);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $dompetTerbatas, $bukuKas))
        ->toThrow(AuthorizationException::class);

    expect($bank->fresh()->trashed())->toBeFalse()
        ->and($bank)->toHaveSaldo(0)
        ->and($dompetTerbatas)->toHaveSaldo(50000)
        ->and(countTransaksi($user))->toBe(0);
});
