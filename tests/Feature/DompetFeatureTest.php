<?php

use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use App\Models\User;
use App\Services\TransaksiService;
use App\Services\TransferDompetService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function buatDataDompet(array $atributUser = []): array
{
    $user = User::factory()->create(array_merge([
        'role' => 'reguler',
        'masa_aktif' => today()->addMonth(),
    ], $atributUser));
    $bukuKas = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Utama',
        'saldo' => 0,
        'is_default' => true,
    ]);
    $cash = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'saldo' => 100000,
        'is_default' => true,
    ]);
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 0,
    ]);

    return compact('user', 'bukuKas', 'cash', 'bank');
}

test('service membuat transaksi biasa dan memperbarui kedua saldo secara atomik', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet();
    $kategori = Kategori::create([
        'user_id' => $user->id,
        'nama' => 'Gaji',
        'tipe' => 'Pemasukan',
    ]);
    app(\App\Services\KategoriService::class)->hubungkan($kategori, [$bukuKas->id]);

    $transaksi = app(TransaksiService::class)->buat($user, [
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'kategori_id' => $kategori->id,
        'tanggal' => now(),
        'nominal' => 25000,
        'deskripsi' => 'Pendapatan layanan',
    ], 'Pemasukan');

    expect($transaksi->user_id)->toBe($user->id)
        ->and($transaksi->jenis)->toBe('Pemasukan')
        ->and($bukuKas->fresh()->saldo)->toBe(25000)
        ->and($cash->fresh()->saldo)->toBe(125000);
});

test('service transaksi biasa menolak dompet terbatas dan kategori pengguna lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);
    ['user' => $userLain] = buatDataDompet();
    $kategoriLain = Kategori::create([
        'user_id' => $userLain->id,
        'nama' => 'Rahasia',
        'tipe' => 'Pemasukan',
    ]);
    $data = [
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $dompetKetiga->id,
        'kategori_id' => $kategoriLain->id,
        'nominal' => 10000,
    ];

    expect(fn () => app(TransaksiService::class)->buat($user, $data, 'Pemasukan'))
        ->toThrow(AuthorizationException::class);

    $data['dompet_id'] = $user->idDompetUtama();

    // Kategori pengguna lain tidak terhubung ke kas ini sehingga ditolak sebagai kesalahan validasi.
    expect(fn () => app(TransaksiService::class)->buat($user, $data, 'Pemasukan'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(Transaksi::where('user_id', $user->id)->count())->toBe(0)
        ->and($bukuKas->fresh()->saldo)->toBe(0)
        ->and($dompetKetiga->fresh()->saldo)->toBe(0);
});

test('service transfer buku kas membuat pasangan konsisten dan menjaga dompet yang sama', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet();
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);

    $hasil = app(TransaksiService::class)->transferBukuKas(
        $user,
        $bukuKas,
        $bukuKasTujuan,
        $cash,
        $cash,
        40000,
    );

    expect($hasil['keluar']->transfer_code)->toBe($hasil['masuk']->transfer_code)
        ->and($hasil['keluar']->tipe_transfer)->toBe('buku_kas')
        ->and($bukuKas->fresh()->saldo)->toBe(-40000)
        ->and($bukuKasTujuan->fresh()->saldo)->toBe(40000)
        ->and($cash->fresh()->saldo)->toBe(100000);
});

test('transfer kas saat dibuat diubah dan dihapus tidak mengubah saldo sumber dana', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);

    $hasil = app(TransaksiService::class)->transferBukuKas(
        $user,
        $bukuKas,
        $bukuKasTujuan,
        $cash,
        $bank,
        40000,
    );

    expect($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0);

    app(TransaksiService::class)->ubah($user, $hasil['keluar'], [
        'dompet_id' => $bank->id,
        'nominal' => 50000,
    ]);

    expect($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0);

    app(TransaksiService::class)->hapus($user, $hasil['masuk']);

    expect($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0);
});

test('service transfer buku kas menolak tujuan dompet terbatas tanpa perubahan parsial', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect(fn () => app(TransaksiService::class)->transferBukuKas(
        $user,
        $bukuKas,
        $bukuKasTujuan,
        $cash,
        $dompetKetiga,
        40000,
    ))->toThrow(AuthorizationException::class);

    expect(Transaksi::where('user_id', $user->id)->count())->toBe(0)
        ->and($bukuKas->fresh()->saldo)->toBe(0)
        ->and($bukuKasTujuan->fresh()->saldo)->toBe(0)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($dompetKetiga->fresh()->saldo)->toBe(0);
});

test('transfer dompet memindahkan saldo tanpa mengubah saldo buku kas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();

    $hasil = app(TransferDompetService::class)->transfer(
        $user,
        $cash,
        $bank,
        $bukuKas,
        125000,
        now(),
        'Pindah ke bank',
    );

    expect($cash->fresh()->saldo)->toBe(-25000)
        ->and($bank->fresh()->saldo)->toBe(125000)
        ->and($bukuKas->fresh()->saldo)->toBe(0)
        ->and($hasil['keluar']->transfer_code)->toBe($hasil['masuk']->transfer_code)
        ->and($hasil['keluar']->tipe_transfer)->toBe('dompet')
        ->and($hasil['masuk']->tipe_transfer)->toBe('dompet');
});

test('transfer sumber dana ditolak untuk kas nonaktif', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bukuKas->update(['is_active' => false]);

    expect(fn () => app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 10000))
        ->toThrow(AuthorizationException::class)
        ->and(Transaksi::where('user_id', $user->id)->count())->toBe(0);
});

test('sumber dana nonaktif tidak dapat dihapus melalui pemindahan saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bank->update(['is_active' => false]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas))
        ->toThrow(AuthorizationException::class)
        ->and($bank->fresh()->trashed())->toBeFalse();
});

test('pengguna tanpa masa aktif tetap dapat transfer pada dua dompet gratis', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);

    app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 10000);

    expect($cash->fresh()->saldo)->toBe(90000)
        ->and($bank->fresh()->saldo)->toBe(10000);
});

test('dompet ketiga tidak dapat dipakai ketika masa aktif tidak valid', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect(fn () => app(TransferDompetService::class)->transfer($user, $cash, $dompetKetiga, $bukuKas, 10000))
        ->toThrow(AuthorizationException::class);

    expect($bank->fresh()->saldo)->toBe(0)
        ->and($dompetKetiga->fresh()->saldo)->toBe(0);
});

test('saldo dapat ditransfer keluar dari dompet terbatas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 50000,
    ]);

    app(TransferDompetService::class)->transfer($user, $dompetKetiga, $cash, $bukuKas, 20000);

    expect($dompetKetiga->fresh()->saldo)->toBe(30000)
        ->and($cash->fresh()->saldo)->toBe(120000)
        ->and($bukuKas->fresh()->saldo)->toBe(0);
});

test('dompet ketiga otomatis terbatas setelah masa aktif kedaluwarsa', function () {
    ['user' => $user, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue();

    $user->update(['masa_aktif' => today()->subDay()]);
    $user->refresh();

    expect($user->dapatMengelolaTransaksiPadaDompet($cash))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($bank))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeFalse();
});

test('service menolak pemindahan transaksi ke dompet terbatas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);
    $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 10000,
        'jenis' => 'Pemasukan',
    ]));

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, [
        'dompet_id' => $dompetKetiga->id,
    ]))->toThrow(AuthorizationException::class);

    expect($transaksi->fresh()->dompet_id)->toBe($cash->id);
});

test('transaksi lama pada dompet terbatas tidak dapat diubah atau dihapus', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatDataDompet();
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 50000,
    ]);
    $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $dompetKetiga->id,
        'tanggal' => now(),
        'nominal' => 50000,
        'jenis' => 'Pemasukan',
    ]));
    $user->update(['masa_aktif' => today()->subDay()]);
    $user->refresh();

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, ['nominal' => 60000]))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(TransaksiService::class)->hapus($user, $transaksi))
        ->toThrow(AuthorizationException::class);

    expect($transaksi->fresh())->not->toBeNull()
        ->and($transaksi->fresh()->nominal)->toBe(50000)
        ->and($dompetKetiga->fresh()->saldo)->toBe(50000);
});

test('seluruh dompet otomatis dapat digunakan kembali setelah masa aktif diperpanjang', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeFalse();

    $user->update(['masa_aktif' => today()->addMonth()]);
    $user->refresh();
    app(TransferDompetService::class)->transfer($user, $cash, $dompetKetiga, $bukuKas, 10000);

    expect($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue()
        ->and($cash->fresh()->saldo)->toBe(90000)
        ->and($dompetKetiga->fresh()->saldo)->toBe(10000);
});

test('admin tidak terkena batas jumlah dompet miliknya', function () {
    ['user' => $user, 'cash' => $cash, 'bank' => $bank] = buatDataDompet([
        'role' => 'admin',
        'masa_aktif' => null,
    ]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect($user->dapatMembuatDompet())->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($cash))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($bank))->toBeTrue()
        ->and($user->dapatMengelolaTransaksiPadaDompet($dompetKetiga))->toBeTrue();
});

test('admin tidak dapat mengubah saldo dompet pengguna lain', function () {
    ['user' => $admin, 'bukuKas' => $bukuKasAdmin, 'cash' => $cashAdmin] = buatDataDompet([
        'role' => 'admin',
    ]);
    ['cash' => $cashPenggunaLain] = buatDataDompet();

    expect($admin->dapatMengelolaTransaksiPadaDompet($cashPenggunaLain))->toBeFalse()
        ->and(fn () => app(TransferDompetService::class)->transfer(
            $admin,
            $cashAdmin,
            $cashPenggunaLain,
            $bukuKasAdmin,
            10000,
        ))->toThrow(AuthorizationException::class);

    expect($cashAdmin->fresh()->saldo)->toBe(100000)
        ->and($cashPenggunaLain->fresh()->saldo)->toBe(100000);
});

test('filter dompet hanya menampilkan transaksi dompet terpilih', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();

    $transaksiCash = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 1000,
        'jenis' => 'Pemasukan',
    ]));
    $transaksiBank = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $bank->id,
        'tanggal' => now(),
        'nominal' => 2000,
        'jenis' => 'Pemasukan',
    ]));

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->set('filterDompet', (string) $cash->id)
        ->assertCanSeeTableRecords([$transaksiCash])
        ->assertCanNotSeeTableRecords([$transaksiBank]);
});

test('hapus dompet memindahkan saldo lalu mempertahankan histori dengan soft delete', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bank->update(['saldo' => 50000]);

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    expect(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and(Dompet::withTrashed()->findOrFail($bank->id)->saldo)->toBe(0)
        ->and($cash->fresh()->saldo)->toBe(150000)
        ->and($cash->fresh()->is_default)->toBeTrue();

    $this->assertDatabaseHas('transaksi', [
        'dompet_id' => $bank->id,
        'tipe_transfer' => 'dompet',
        'jenis' => 'Transfer Pengeluaran',
    ]);
});

test('hapus dompet bersaldo negatif memindahkan kewajiban ke dompet tujuan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bank->update(['saldo' => -25000]);

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    expect(Dompet::withTrashed()->findOrFail($bank->id)->saldo)->toBe(0)
        ->and(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and($cash->fresh()->saldo)->toBe(75000)
        ->and(Transaksi::where('user_id', $user->id)->whereNotNull('transfer_code')->count())->toBe(2);
});

test('hapus dompet bersaldo nol tidak membuat transaksi transfer', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();

    app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas);

    expect(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and(Transaksi::where('user_id', $user->id)->count())->toBe(0);
});

test('sumber dana yang masih dipakai utang piutang tidak dapat dihapus', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $utang = UtangPiutang::create([
        'user_id' => $user->id,
        'code' => 'UJI-HAPUS',
        'tipe' => 'utang',
        'kepada' => 'Pihak Terkait',
        'sumber_dana_id' => $cash->id,
    ]);
    UtangPiutangDetail::create([
        'utang_piutang_id' => $utang->id,
        'sumber_dana_id' => $bank->id,
        'tipe' => 'tambah',
        'nominal' => 25000,
    ]);
    $bank->update(['saldo' => 50000]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $bank, $cash, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($bank->fresh()->trashed())->toBeFalse()
        ->and($bank->fresh()->saldo)->toBe(50000)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and(Transaksi::where('user_id', $user->id)->whereNotNull('transfer_code')->count())->toBe(0);

    $bank->update(['saldo' => 0]);

    expect(fn () => app(TransferDompetService::class)->hapusTanpaTransfer($user, $bank))
        ->toThrow(ValidationException::class);

    expect($bank->fresh()->trashed())->toBeFalse();
});

test('dompet default tidak dapat dihapus', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $cash, $bank, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($cash->fresh()->trashed())->toBeFalse()
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0);
});

test('dompet terakhir tidak dapat dihapus', function () {
    $user = User::factory()->create(['role' => 'reguler', 'masa_aktif' => today()->addMonth()]);
    $bukuKas = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Utama',
        'saldo' => 0,
        'is_default' => true,
    ]);
    $dompet = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Satu-satunya',
        'saldo' => 0,
    ]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus($user, $dompet, $dompet, $bukuKas))
        ->toThrow(ValidationException::class);

    expect($dompet->fresh()->trashed())->toBeFalse();
});

test('kegagalan pemindahan saldo membatalkan penghapusan dompet', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'bank' => $bank] = buatDataDompet([
        'masa_aktif' => today()->subDay(),
    ]);
    $dompetTerbatas = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 50000,
    ]);

    expect(fn () => app(TransferDompetService::class)->pindahkanSaldoDanHapus(
        $user,
        $bank,
        $dompetTerbatas,
        $bukuKas,
    ))->toThrow(AuthorizationException::class);

    expect($bank->fresh()->trashed())->toBeFalse()
        ->and($bank->fresh()->saldo)->toBe(0)
        ->and($dompetTerbatas->fresh()->saldo)->toBe(50000)
        ->and(Transaksi::where('user_id', $user->id)->count())->toBe(0);
});

test('edit pasangan transfer memperbarui nominal dan kedua saldo secara atomik', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $hasil = app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 25000);

    app(TransaksiService::class)->ubah($user, $hasil['keluar'], [
        'nominal' => 40000,
        'tanggal' => now()->subHour(),
        'deskripsi' => 'Transfer diperbarui',
    ]);

    $pasangan = Transaksi::where('transfer_code', $hasil['keluar']->transfer_code)->get();

    expect($pasangan)->toHaveCount(2)
        ->and($pasangan->pluck('nominal')->unique()->all())->toBe([40000])
        ->and($pasangan->pluck('deskripsi')->unique()->all())->toBe(['Transfer diperbarui'])
        ->and($cash->fresh()->saldo)->toBe(60000)
        ->and($bank->fresh()->saldo)->toBe(40000)
        ->and($bukuKas->fresh()->saldo)->toBe(0);
});

test('edit transfer kas memindahkan kas dan dompet pada kedua sisi', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $kasTujuan = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan', 'saldo' => 0]);
    $kasBaru = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Baru', 'saldo' => 0]);
    $pasangan = app(TransaksiService::class)->transferBukuKas($user, $kasAsal, $kasTujuan, $cash, $cash, 25000);

    app(TransaksiService::class)->ubah($user, $pasangan['masuk'], [
        'buku_kas_id' => $kasTujuan->id,
        'buku_kas_id_tujuan' => $kasBaru->id,
        'dompet_id' => $bank->id,
        'nominal' => 40000,
    ]);

    expect($kasAsal->fresh()->saldo)->toBe(0)
        ->and($kasTujuan->fresh()->saldo)->toBe(-40000)
        ->and($kasBaru->fresh()->saldo)->toBe(40000)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0)
        ->and($pasangan['keluar']->fresh()->buku_kas_id)->toBe($kasTujuan->id)
        ->and($pasangan['keluar']->fresh()->tujuan_buku_tabungan_id)->toBe($kasBaru->id)
        ->and($pasangan['masuk']->fresh()->buku_kas_id)->toBe($kasBaru->id)
        ->and($pasangan['masuk']->fresh()->asal_buku_tabungan_id)->toBe($kasTujuan->id)
        ->and($pasangan['keluar']->fresh()->dompet_id)->toBe($bank->id)
        ->and($pasangan['masuk']->fresh()->dompet_id)->toBe($bank->id);
});

test('edit transfer dompet memindahkan kas serta dompet asal dan tujuan', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $kasBaru = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Baru', 'saldo' => 0]);
    $dompetBaru = Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'E-Wallet', 'saldo' => 0]);
    $pasangan = app(TransferDompetService::class)->transfer($user, $cash, $bank, $kasAsal, 25000);

    expect(Transaksi::dataFormUbah($pasangan['masuk']))->toMatchArray([
        'buku_kas_id' => $kasAsal->id,
        'dompet_id' => $cash->id,
        'dompet_id_tujuan' => $bank->id,
    ]);

    app(TransaksiService::class)->ubah($user, $pasangan['keluar'], [
        'buku_kas_id' => $kasBaru->id,
        'dompet_id' => $bank->id,
        'dompet_id_tujuan' => $dompetBaru->id,
        'nominal' => 40000,
    ]);

    expect($kasAsal->fresh()->saldo)->toBe(0)
        ->and($kasBaru->fresh()->saldo)->toBe(0)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(-40000)
        ->and($dompetBaru->fresh()->saldo)->toBe(40000)
        ->and($pasangan['keluar']->fresh()->buku_kas_id)->toBe($kasBaru->id)
        ->and($pasangan['masuk']->fresh()->buku_kas_id)->toBe($kasBaru->id)
        ->and($pasangan['keluar']->fresh()->dompet_id)->toBe($bank->id)
        ->and($pasangan['masuk']->fresh()->dompet_id)->toBe($dompetBaru->id);
});

test('edit transfer menolak pilihan kas atau dompet terbatas tanpa mengubah saldo', function () {
    ['user' => $user, 'bukuKas' => $kasAsal, 'cash' => $cash, 'bank' => $bank] = buatDataDompet(['masa_aktif' => today()->subDay()]);
    $kasTujuan = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Tujuan', 'saldo' => 0]);
    $kasTerbatas = BukuKas::create(['user_id' => $user->id, 'nama_buku' => 'Kas Terbatas', 'saldo' => 0]);
    $dompetTerbatas = Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'Dompet Terbatas', 'saldo' => 0]);
    $pasangan = app(TransaksiService::class)->transferBukuKas($user, $kasAsal, $kasTujuan, $cash, $cash, 25000);

    expect(fn () => app(TransaksiService::class)->ubah($user, $pasangan['keluar'], [
        'buku_kas_id_tujuan' => $kasTerbatas->id,
        'dompet_id' => $dompetTerbatas->id,
    ]))->toThrow(AuthorizationException::class);

    expect($kasAsal->fresh()->saldo)->toBe(-25000)
        ->and($kasTujuan->fresh()->saldo)->toBe(25000)
        ->and($kasTerbatas->fresh()->saldo)->toBe(0)
        ->and($dompetTerbatas->fresh()->saldo)->toBe(0)
        ->and($pasangan['masuk']->fresh()->buku_kas_id)->toBe($kasTujuan->id);
});

test('hapus salah satu sisi transfer menghapus pasangan dan mengembalikan seluruh saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $hasil = app(TransferDompetService::class)->transfer($user, $cash, $bank, $bukuKas, 25000);

    app(TransaksiService::class)->hapus($user, $hasil['masuk']);

    expect(Transaksi::where('transfer_code', $hasil['masuk']->transfer_code)->count())->toBe(0)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0)
        ->and($bukuKas->fresh()->saldo)->toBe(0);
});

test('edit transaksi biasa dapat memindahkan dampak saldo ke buku kas dan dompet lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);
    $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 25000,
        'jenis' => 'Pemasukan',
    ]));
    $bukuKas->update(['saldo' => 25000]);
    $cash->update(['saldo' => 25000]);

    app(TransaksiService::class)->ubah($user, $transaksi, [
        'buku_kas_id' => $bukuKasTujuan->id,
        'dompet_id' => $bank->id,
        'nominal' => 40000,
    ]);

    expect($bukuKas->fresh()->saldo)->toBe(0)
        ->and($cash->fresh()->saldo)->toBe(0)
        ->and($bukuKasTujuan->fresh()->saldo)->toBe(40000)
        ->and($bank->fresh()->saldo)->toBe(40000)
        ->and($transaksi->fresh()->buku_kas_id)->toBe($bukuKasTujuan->id)
        ->and($transaksi->fresh()->dompet_id)->toBe($bank->id);
});

test('edit transaksi menolak buku kas atau dompet milik pengguna lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatDataDompet();
    ['bukuKas' => $bukuKasLain, 'bank' => $dompetLain] = buatDataDompet();
    $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 10000,
        'jenis' => 'Pemasukan',
    ]));

    expect(fn () => app(TransaksiService::class)->ubah($user, $transaksi, [
        'buku_kas_id' => $bukuKasLain->id,
        'dompet_id' => $dompetLain->id,
    ]))->toThrow(AuthorizationException::class);

    expect($transaksi->fresh()->buku_kas_id)->toBe($bukuKas->id)
        ->and($transaksi->fresh()->dompet_id)->toBe($cash->id);
});

test('filter gabungan buku kas dan dompet hanya menampilkan irisan transaksi', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash, 'bank' => $bank] = buatDataDompet();
    $bukuKasKedua = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Kedua',
        'saldo' => 0,
    ]);

    $sesuai = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 1000,
        'jenis' => 'Pemasukan',
    ]));
    $bedaDompet = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $bank->id,
        'tanggal' => now(),
        'nominal' => 2000,
        'jenis' => 'Pemasukan',
    ]));
    $bedaBuku = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKasKedua->id,
        'dompet_id' => $cash->id,
        'tanggal' => now(),
        'nominal' => 3000,
        'jenis' => 'Pemasukan',
    ]));

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->set('filterDompet', (string) $cash->id)
        ->assertCanSeeTableRecords([$sesuai])
        ->assertCanNotSeeTableRecords([$bedaDompet, $bedaBuku]);
});

test('filter dompet dari query string mengabaikan dompet pengguna lain', function () {
    ['user' => $user] = buatDataDompet();
    ['bank' => $dompetLain] = buatDataDompet();

    Livewire::withQueryParams(['filter_dompet' => $dompetLain->id])
        ->actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSet('filterDompet', null);
});
