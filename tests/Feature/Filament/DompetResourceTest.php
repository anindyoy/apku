<?php

use App\Filament\Resources\DompetResource\Pages\ListDompet;
use App\Filament\Resources\DompetResource;
use App\Filament\Resources\SumberDanaResource\Pages\ListSumberDana;
use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

function buatPenggunaUntukUiDompet(?string $masaAktif = null): array
{
    $user = User::factory()->create([
        'role' => 'reguler',
        'masa_aktif' => $masaAktif ?? today()->addMonth(),
    ]);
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

    return compact('user', 'bukuKas', 'cash');
}

test('halaman dompet dapat membuat dan mengubah dompet', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->assertSuccessful()
        ->callAction('create', data: [
            'nama_dompet' => 'Bank',
            'saldo' => 0,
            'description' => 'Rekening utama',
        ])
        ->assertHasNoActionErrors();

    $bank = $user->dompet()->where('nama_dompet', 'Bank')->firstOrFail();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callTableAction('edit', $bank, data: [
            'nama_dompet' => 'Bank Bisnis',
            'description' => 'Rekening bisnis',
        ])
        ->assertHasNoTableActionErrors();

    expect($bank->fresh()->nama_dompet)->toBe('Bank Bisnis')
        ->and($bank->fresh()->saldo)->toBe(0);
});

test('edit sumber dana tidak mengubah saldo karena perubahan saldo lewat cocokkan saldo', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet();
    $bank = $user->dompet()->firstOrFail();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callTableAction('edit', $bank, data: [
            'nama_dompet' => 'Bank Bisnis',
            'saldo' => '999.999',
            'description' => 'Rekening bisnis',
        ])
        ->assertHasNoTableActionErrors();

    // Field saldo dinonaktifkan pada form ubah sehingga nilai yang dikirim diabaikan.
    expect($bank->fresh()->saldo)->toBe(100000)
        ->and($user->transaksi()->count())->toBe(0);
});

test('halaman dompet dapat membuat sumber dana dengan saldo awal lebih dari nol', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatPenggunaUntukUiDompet();

    Livewire::actingAs($user)
        ->test(ListSumberDana::class)
        ->callAction('create', data: [
            'nama_dompet' => 'GoPay',
            'jenis' => 'e_wallet',
            'saldo' => 75000,
            'cara_saldo_awal' => 'pemasukan',
            'asal_id' => $bukuKas->id,
            'description' => 'Dompet digital',
        ])
        ->assertHasNoActionErrors();

    $gopay = $user->dompet()->where('nama_dompet', 'GoPay')->firstOrFail();

    // Sumber dana baru dibuat sekali saja dengan saldo hasil transaksi saldo awal.
    expect($user->dompet()->where('nama_dompet', 'GoPay')->count())->toBe(1)
        ->and($gopay->saldo)->toBe(75000)
        // Buku kas penerima tercatat transaksi pemasukan saldo awal.
        ->and($user->buku_kas()->where('nama_buku', 'Kas Utama')->first()->saldo)->toBe(75000);
});

test('nama sumber dana dapat digunakan kembali setelah sumber dana dihapus', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet();
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank Lama',
        'saldo' => 0,
    ]);
    $bank->delete();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callAction('create', data: [
            'nama_dompet' => 'Bank Lama',
            'saldo' => 0,
            'description' => 'Rekening baru',
        ])
        ->assertHasNoActionErrors();

    expect($user->sumberDana()->where('nama_dompet', 'Bank Lama')->exists())->toBeTrue()
        ->and(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue();
});

test('nama sumber dana tetap harus unik di antara sumber dana aktif', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callAction('create', data: [
            'nama_dompet' => 'Cash',
            'saldo' => 0,
        ])
        ->assertHasActionErrors(['nama_dompet' => 'unique']);
});

test('daftar dompet menggunakan kartu responsif', function () {
    ['user' => $user, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Rekening Bank',
        'saldo' => 0,
    ]);

    $component = Livewire::actingAs($user)->test(ListDompet::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$cash, $bank])
        ->assertTableActionVisible('edit', $bank)
        ->assertTableActionVisible('jadikanDefault', $bank)
        ->assertTableActionVisible('pindahkanDanHapus', $bank);

    $document = new DOMDocument;
    @$document->loadHTML($component->html());
    $xpath = new DOMXPath($document);
    $response = $this->actingAs($user)->get(DompetResource::getUrl());
    $response->assertSuccessful();
    $pageDocument = new DOMDocument;
    @$pageDocument->loadHTML($response->getContent());
    $pageXpath = new DOMXPath($pageDocument);
    $stylesheet = \Illuminate\Support\Facades\Vite::asset('resources/css/filament-toolbar.css');
    expect($pageXpath->query('//link[@href="'.$stylesheet.'"]')->length)->toBeGreaterThan(0);

    $table = $component->instance()->getTable();
    $record = $component->instance()->getTableRecords()->firstWhere('id', $cash->id);

    expect($component->html())->toContain('Utama: Ya', 'Jadikan utama')->not->toContain('Default: ', 'Jadikan default')
        ->and($table->getContentGrid())->toBe(['default' => 2, 'md' => 2, 'xl' => 2])
        ->and($table->getColumn('jenis_label')->record($record)->getPrefix())->toBe('Jenis: ')
        ->and($table->getColumn('jenis_label')->record($record)->getState())->toBe('Tunai')
        ->and($table->getColumn('saldo')->record($record)->getPrefix())->toBe('Saldo: Rp ')
        ->and($table->getColumn('is_default')->record($record)->getPrefix())->toBe('Utama: ')
        ->and($table->getColumn('is_default')->record($record)->formatState(true))->toBe('Utama: Ya')
        ->and($table->getColumn('status_akses')->record($record)->getPrefix())->toBe('Status: ')
        ->and($table->getColumn('is_active')->record($record)->formatState(true))->toBe('Kondisi: Aktif')
        ->and($table->getColumn('description')->record($record)->getPrefix())->toBe('Deskripsi: ');
});

test('sumber dana bersaldo nol dapat dinonaktifkan dan diaktifkan kembali', function () {
    ['user' => $user, 'cash' => $cash] = buatPenggunaUntukUiDompet(today()->subDay()->toDateString());
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 0,
    ]);

    $component = Livewire::actingAs($user)->test(ListSumberDana::class)
        ->assertTableActionVisible('nonaktifkan', $bank)
        ->assertTableActionHidden('nonaktifkan', $cash)
        ->callTableAction('nonaktifkan', $bank)
        ->assertHasNoTableActionErrors();

    expect($bank->fresh()->is_active)->toBeFalse()
        ->and(array_keys(Transaksi::opsiSumberDanaYangDapatDikelola()))->toBe([$cash->id])
        ->and($user->fresh()->dapatMembuatSumberDana())->toBeTrue();

    $component->assertCanSeeTableRecords([$bank])
        ->assertTableActionVisible('aktifkan', $bank)
        ->callTableAction('aktifkan', $bank)
        ->assertHasNoTableActionErrors();

    expect($bank->fresh()->is_active)->toBeTrue()
        ->and(array_keys(Transaksi::opsiSumberDanaYangDapatDikelola()))->toBe([$cash->id, $bank->id]);
});

test('sumber dana nonaktif ditolak oleh layanan pencatatan transaksi', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatPenggunaUntukUiDompet();
    $nonaktif = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Rekening Nonaktif',
        'saldo' => 0,
        'is_active' => false,
    ]);

    expect(fn () => app(\App\Services\TransaksiService::class)->buat($user, [
        'buku_kas_id' => $bukuKas->id,
        'sumber_dana_id' => $nonaktif->id,
        'nominal' => 1000,
    ], 'Pemasukan'))->toThrow(AuthorizationException::class);
});

test('daftar sumber dana menempatkan sumber dana utama sebelum sumber dana lainnya', function () {
    ['user' => $user, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $cash->update(['is_default' => false]);
    $sumberDanaLain = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'A Rekening',
        'saldo' => 0,
    ]);
    $sumberDanaUtama = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Z Tabungan',
        'saldo' => 0,
        'is_default' => true,
    ]);

    $component = Livewire::actingAs($user)->test(ListSumberDana::class)->assertSuccessful();

    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$sumberDanaUtama->id, $sumberDanaLain->id, $cash->id])
        ->and(array_keys(Transaksi::opsiSumberDanaYangDapatDikelola()))
        ->toBe([$sumberDanaUtama->id, $sumberDanaLain->id, $cash->id]);
});

test('grid daftar dompet menyesuaikan jumlah sumber dana', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet();

    $component = Livewire::actingAs($user)->test(ListDompet::class);
    $table = $component->instance()->getTable();

    expect($table->getContentGrid())->toBe(['default' => 2, 'md' => 2, 'xl' => 2]);

    Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Rekening Bank',
        'saldo' => 0,
    ]);

    expect($table->getContentGrid())->toBe(['default' => 2, 'md' => 2, 'xl' => 2]);

    Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 0,
    ]);

    expect($table->getContentGrid())->toBe(['default' => 2, 'md' => 2, 'xl' => 3]);
});

test('action transaksi biasa menggunakan service untuk memperbarui saldo', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $kategoriMasuk = Kategori::create([
        'user_id' => $user->id,
        'nama' => 'Gaji',
        'tipe' => 'Pemasukan',
    ]);
    $kategoriKeluar = Kategori::create([
        'user_id' => $user->id,
        'nama' => 'Belanja',
        'tipe' => 'Pengeluaran',
    ]);
    app(\App\Services\KategoriService::class)->hubungkan($kategoriMasuk, [$bukuKas->id]);
    app(\App\Services\KategoriService::class)->hubungkan($kategoriKeluar, [$bukuKas->id]);
    $komponen = Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id]);

    $komponen->callAction('Tambah transaksi', data: [
        'jenis_form' => 'pemasukan',
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'kategori_id' => $kategoriMasuk->id,
        'tanggal' => now(),
        'nominal' => 25000,
        'deskripsi' => 'Pemasukan lewat service',
    ])->assertHasNoActionErrors();
    $komponen->callAction('Tambah transaksi', data: [
        'jenis_form' => 'pengeluaran',
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $cash->id,
        'kategori_id' => $kategoriKeluar->id,
        'tanggal' => now(),
        'nominal' => 10000,
        'deskripsi' => 'Pengeluaran lewat service',
    ])->assertHasNoActionErrors();

    expect($bukuKas->fresh()->saldo)->toBe(15000)
        ->and($cash->fresh()->saldo)->toBe(115000)
        ->and(Transaksi::where('user_id', $user->id)->count())->toBe(2);
});

test('pengguna tanpa masa aktif tidak dapat membuat dompet ketiga', function () {
    ['user' => $user] = buatPenggunaUntukUiDompet(today()->subDay()->toDateString());
    Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->assertActionHidden('create');
});

test('admin dapat membuat dompet tanpa mengelola dompet pengguna lain', function () {
    $admin = User::factory()->create(['role' => 'admin', 'masa_aktif' => null]);
    Dompet::create(['user_id' => $admin->id, 'nama_dompet' => 'Cash', 'saldo' => 0, 'is_default' => true]);
    Dompet::create(['user_id' => $admin->id, 'nama_dompet' => 'Bank', 'saldo' => 0]);
    Dompet::create(['user_id' => $admin->id, 'nama_dompet' => 'E-Wallet', 'saldo' => 0]);
    ['cash' => $dompetPenggunaLain] = buatPenggunaUntukUiDompet();

    Livewire::actingAs($admin)
        ->test(ListDompet::class)
        ->set('tableRecordsPerPage', 50)
        ->assertActionVisible('create')
        ->assertCanSeeTableRecords([$dompetPenggunaLain])
        ->assertTableActionHidden('edit', $dompetPenggunaLain)
        ->assertTableActionHidden('pindahkanDanHapus', $dompetPenggunaLain);
});

test('dompet dan transaksi ketiga tetap terlihat tetapi action pengelolaan disembunyikan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatPenggunaUntukUiDompet();
    Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'Bank', 'saldo' => 0]);
    $dompetKetiga = Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'E-Wallet', 'saldo' => 50000]);
    $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'dompet_id' => $dompetKetiga->id,
        'tanggal' => now(),
        'nominal' => 50000,
        'jenis' => 'Pemasukan',
    ]));
    $user->update(['masa_aktif' => today()->subDay()]);

    Livewire::actingAs($user->refresh())
        ->test(ListDompet::class)
        ->assertCanSeeTableRecords([$dompetKetiga])
        ->assertTableColumnStateSet('status_akses', 'Terbatas', $dompetKetiga)
        ->assertTableActionHidden('edit', $dompetKetiga)
        ->assertTableActionHidden('pindahkanDanHapus', $dompetKetiga);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertCanSeeTableRecords([$transaksi])
        ->assertTableActionHidden('edit', $transaksi)
        ->assertTableActionHidden('delete', $transaksi);
});

test('action transfer dompet tersedia tanpa masa aktif dan menghasilkan saldo negatif', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet(today()->subDay()->toDateString());
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertActionVisible('Tambah transaksi')
        ->callAction('Tambah transaksi', data: [
            'jenis_form' => 'transfer_dompet',
            'dompet_id' => $cash->id,
            'dompet_id_tujuan' => $bank->id,
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'nominal' => 125000,
            'deskripsi' => 'Transfer melalui UI',
        ])
        ->assertHasNoActionErrors();

    expect($cash->fresh()->saldo)->toBe(-25000)
        ->and($bank->fresh()->saldo)->toBe(125000);
});

test('action transfer mengizinkan saldo keluar dari dompet terbatas', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet(today()->subDay()->toDateString());
    Dompet::create(['user_id' => $user->id, 'nama_dompet' => 'Bank', 'saldo' => 0]);
    $dompetKetiga = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'E-Wallet',
        'saldo' => 50000,
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertActionVisible('Tambah transaksi')
        ->callAction('Tambah transaksi', data: [
            'jenis_form' => 'transfer_dompet',
            'dompet_id' => $dompetKetiga->id,
            'dompet_id_tujuan' => $cash->id,
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'nominal' => 20000,
            'deskripsi' => 'Keluarkan saldo dompet terbatas',
        ])
        ->assertHasNoActionErrors();

    expect($dompetKetiga->fresh()->saldo)->toBe(30000)
        ->and($cash->fresh()->saldo)->toBe(120000);
});

test('action hapus dompet dengan saldo nol hanya menghapus tanpa form tambahan', function () {
    ['user' => $user, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank Nol',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->assertTableActionVisible('pindahkanDanHapus', $bank)
        ->callTableAction('pindahkanDanHapus', $bank)
        ->assertHasNoTableActionErrors();

    expect(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and($cash->fresh()->saldo)->toBe(100000);
});

test('action hapus dompet memindahkan saldo dan melakukan soft delete', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 50000,
    ]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->assertTableActionHidden('pindahkanDanHapus', $cash)
        ->callTableAction('pindahkanDanHapus', $bank, data: [
            'dompet_tujuan_id' => $cash->id,
            'buku_kas_id' => $bukuKas->id,
        ])
        ->assertHasNoTableActionErrors();

    expect(Dompet::withTrashed()->findOrFail($bank->id)->trashed())->toBeTrue()
        ->and($cash->fresh()->saldo)->toBe(150000)
        ->and($cash->fresh()->is_default)->toBeTrue();
});

test('transfer kas menolak kas asal dan tujuan yang sama', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->callAction('Tambah transaksi', data: [
            'jenis_form' => 'transfer_kas',
            'buku_kas_id' => $bukuKas->id,
            'buku_kas_id_tujuan' => $bukuKas->id,
            'dompet_id' => $cash->id,
            'dompet_id_tujuan' => $cash->id,
            'tanggal' => now(),
            'nominal' => 25000,
        ])
        ->assertHasActionErrors(['buku_kas_id_tujuan' => 'different']);

    expect(Transaksi::count())->toBe(0);
});

test('transfer buku kas dengan dompet sama menjaga saldo bersih dompet', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->callAction('Tambah transaksi', data: [
            'jenis_form' => 'transfer_kas',
            'buku_kas_id' => $bukuKas->id,
            'buku_kas_id_tujuan' => $bukuKasTujuan->id,
            'dompet_id' => $cash->id,
            'dompet_id_tujuan' => $cash->id,
            'tanggal' => now(),
            'nominal' => 25000,
        ])
        ->assertHasNoActionErrors();

    expect($bukuKas->fresh()->saldo)->toBe(-25000)
        ->and($bukuKasTujuan->fresh()->saldo)->toBe(25000)
        ->and($cash->fresh()->saldo)->toBe(100000);
});

test('transfer buku kas menggunakan dompet pencatatan otomatis meski data dompet dikirim', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'cash' => $cash] = buatPenggunaUntukUiDompet();
    $bukuKasTujuan = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tujuan',
        'saldo' => 0,
    ]);
    $bank = Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->callAction('Tambah transaksi', data: [
            'jenis_form' => 'transfer_kas',
            'buku_kas_id' => $bukuKas->id,
            'buku_kas_id_tujuan' => $bukuKasTujuan->id,
            'dompet_id' => $cash->id,
            'dompet_id_tujuan' => $bank->id,
            'tanggal' => now(),
            'nominal' => 25000,
            'deskripsi' => 'Transfer buku dengan dompet berbeda',
        ])
        ->assertHasNoActionErrors();

    expect($bukuKas->fresh()->saldo)->toBe(-25000)
        ->and($bukuKasTujuan->fresh()->saldo)->toBe(25000)
        ->and($cash->fresh()->saldo)->toBe(100000)
        ->and($bank->fresh()->saldo)->toBe(0);
});
