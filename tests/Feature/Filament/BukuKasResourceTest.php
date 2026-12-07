<?php

use App\Filament\Resources\BukuKasResource;
use App\Filament\Resources\BukuKasResource\Pages\CreateBukuKas;
use App\Filament\Resources\BukuKasResource\Pages\EditBukuKas;
use App\Filament\Resources\BukuKasResource\Pages\ListBukuKas;
use App\Models\BukuKas;
use App\Models\SumberDana;
use App\Models\ShareBuku;
use App\Models\TabunganEmas;
use App\Models\Transaksi;
use App\Services\TransaksiService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

test('tabel kas memadatkan kolom dan tetap mencari deskripsi', function () {
    $user = createRegularUserWithBukuKas();
    // Aktifkan fitur tabungan emas agar indikator produk emas ditampilkan pada kolom saldo.
    $user->forceFill(['tabungan_emas_aktif' => true])->save();
    $kas = $user->buku_kas()->first();
    $kas->update(['description' => 'Dana perjalanan keluarga']);
    TabunganEmas::factory()->count(2)->create(['buku_kas_id' => $kas->id]);

    $component = Livewire::actingAs($user)->test(ListBukuKas::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$kas]);
    $table = $component->instance()->getTable();
    $record = $component->instance()->getTableRecords()->firstWhere('id', $kas->id);

    expect(array_keys($table->getColumns()))->toBe(['nama_buku', 'badges', 'saldo', 'progres_tabungan', 'created_at', 'updated_at'])
        ->and($table->getContentGrid())->toBe(['default' => 1, 'md' => 2, 'xl' => 3])
        ->and($table->getColumn('nama_buku')->record($record)->getDescriptionBelow())->toBe('Deskripsi: Dana perjalanan keluarga')
        ->and($table->getColumn('badges')->record($record)->getDescriptionBelow())->toBe('Kepemilikan: Milik saya')
        ->and($table->getColumn('badges')->record($record)->getState())->toBe([
            'Kas Biasa',
            'Status: Aktif',
            'Akses: Owner',
        ])
        ->and($table->getColumn('saldo')->record($record)->getPrefix())->toBe('Saldo: Rp ')
        ->and($table->getColumn('saldo')->record($record)->getDescriptionBelow())->toBe('Jumlah transaksi: 0 · Produk emas: 2')
        ->and($table->getColumn('created_at')->isToggledHiddenByDefault())->toBeTrue()
        ->and($table->getColumn('updated_at')->getPrefix())->toBe('Diperbarui: ')
        ->and($table->getColumn('updated_at')->isToggledHiddenByDefault())->toBeFalse();

    $component->searchTable('perjalanan')->assertCanSeeTableRecords([$kas])
        ->searchTable('tidak ditemukan')->assertCanNotSeeTableRecords([$kas])
        ->searchTable($kas->nama_buku)->assertCanSeeTableRecords([$kas]);
})->group('filament', 'buku-kas');

test('daftar kas menempatkan kas utama sebelum kas lainnya', function () {
    $user = createRegularUserWithBukuKas();
    $kasLama = $user->buku_kas()->firstOrFail();
    $kasLama->update(['is_default' => false]);
    $kasBiasa = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'A Kas Biasa',
        'is_default' => false,
        'is_tabungan' => false,
    ]);
    $kasUtama = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Z Kas Tabungan Utama',
        'is_default' => true,
        'is_tabungan' => true,
    ]);

    $component = Livewire::actingAs($user)->test(ListBukuKas::class)->assertSuccessful();

    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$kasUtama->id, $kasBiasa->id, $kasLama->id]);
})->group('filament', 'buku-kas');

test('daftar kas menempatkan seluruh kas milik sendiri sebelum kas kolaborasi', function () {
    $pemilik = createRegularUserWithBukuKas();
    $pengguna = createRegularUserWithBukuKas();
    $kasSendiri = $pengguna->buku_kas()->firstOrFail();
    $kasSendiri->update(['is_default' => false, 'nama_buku' => 'Z Kas Sendiri']);
    $kasSendiriTabungan = BukuKas::factory()->create([
        'user_id' => $pengguna->id,
        'nama_buku' => 'A Kas Sendiri Tabungan',
        'is_default' => false,
        'is_tabungan' => true,
    ]);
    $kasKolaborasi = $pemilik->buku_kas()->firstOrFail();

    ShareBuku::create([
        'buku_kas_id' => $kasKolaborasi->id,
        'user_id' => $pengguna->id,
        'invited_by_user_id' => $pemilik->id,
        'privilege' => 'editor',
        'berlaku_mulai' => now()->subMinute(),
    ]);

    $component = Livewire::actingAs($pengguna)->test(ListBukuKas::class)->assertSuccessful();

    // Kas biasa milik sendiri, kas tabungan milik sendiri, lalu kas kolaborasi (yang merupakan kas utama pemilik).
    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$kasSendiri->id, $kasSendiriTabungan->id, $kasKolaborasi->id]);
})->group('filament', 'buku-kas');

test('daftar kas dapat difilter menurut kepemilikan kas', function () {
    $pemilik = createRegularUserWithBukuKas();
    $pengguna = createRegularUserWithBukuKas();
    $kasSendiri = $pengguna->buku_kas()->firstOrFail();
    $kasSendiriTabungan = BukuKas::factory()->create([
        'user_id' => $pengguna->id,
        'nama_buku' => 'Kas Sendiri Tabungan',
        'is_default' => false,
        'is_tabungan' => true,
    ]);
    $kasKolaborasi = $pemilik->buku_kas()->firstOrFail();

    ShareBuku::create([
        'buku_kas_id' => $kasKolaborasi->id,
        'user_id' => $pengguna->id,
        'invited_by_user_id' => $pemilik->id,
        'privilege' => 'editor',
        'berlaku_mulai' => now()->subMinute(),
    ]);

    $component = Livewire::actingAs($pengguna)->test(ListBukuKas::class)->assertSuccessful();
    $filter = $component->instance()->getTable()->getFilters()['kepemilikan'] ?? null;

    expect($filter)->not->toBeNull()
        ->and($filter->getLabel())->toBe('Kepemilikan kas')
        ->and($filter->getOptions())->toBe([
            'milik' => 'Milik sendiri',
            'kolaborasi' => 'Kas kolaborasi',
        ]);

    // Tanpa filter: kas milik sendiri dan kas kolaborasi tampil.
    $component->assertCanSeeTableRecords([$kasSendiri, $kasSendiriTabungan, $kasKolaborasi]);

    // Filter milik sendiri: hanya kas milik pengguna.
    Livewire::actingAs($pengguna)->test(ListBukuKas::class, [
        'tableFilters' => ['kepemilikan' => ['value' => 'milik']],
    ])->assertSuccessful()
        ->assertCanSeeTableRecords([$kasSendiri, $kasSendiriTabungan])
        ->assertCanNotSeeTableRecords([$kasKolaborasi]);

    // Filter kas kolaborasi: hanya kas milik pengguna lain.
    Livewire::actingAs($pengguna)->test(ListBukuKas::class, [
        'tableFilters' => ['kepemilikan' => ['value' => 'kolaborasi']],
    ])->assertSuccessful()
        ->assertCanSeeTableRecords([$kasKolaborasi])
        ->assertCanNotSeeTableRecords([$kasSendiri, $kasSendiriTabungan]);

    // Deskripsi kepemilikan kas kolaborasi menampilkan nama pemilik kas.
    $recordKolaborasi = $component->instance()->getTableRecords()->firstWhere('id', $kasKolaborasi->id);
    $deskripsiKolaborasi = $component->instance()->getTable()->getColumn('badges')->record($recordKolaborasi)->getDescriptionBelow();

    expect($deskripsiKolaborasi)->toBe('Kepemilikan: '.$pemilik->name)
        ->and($component->instance()->getTable()->getColumn('badges')
            ->record($component->instance()->getTableRecords()->firstWhere('id', $kasSendiri->id))
            ->getDescriptionBelow())->toBe('Kepemilikan: Milik saya');
})->group('filament', 'buku-kas');

test('kas saldo nol dapat dinonaktifkan setelah mengganti kas utama lalu diaktifkan kembali', function () {
    $user = createRegularUserWithBukuKas();
    $kasUtama = $user->buku_kas()->firstOrFail();
    $kasUtama->update(['saldo' => 0, 'is_default' => true]);
    $kasLain = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Kedua',
        'saldo' => 0,
        'is_default' => false,
    ]);

    $component = Livewire::actingAs($user)->test(ListBukuKas::class)
        ->assertTableActionHidden('nonaktifkan', $kasUtama)
        ->assertTableActionVisible('jadikanDefault', $kasLain)
        ->callTableAction('jadikanDefault', $kasLain)
        ->assertHasNoTableActionErrors();

    $component = Livewire::actingAs($user)->test(ListBukuKas::class)
        ->assertTableActionVisible('nonaktifkan', $kasUtama)
        ->callTableAction('nonaktifkan', $kasUtama)
        ->assertHasNoTableActionErrors();

    expect($kasUtama->fresh()->is_active)->toBeFalse()
        ->and($kasUtama->fresh()->is_default)->toBeFalse()
        ->and(array_keys(Transaksi::opsiBukuKasDefault()))->toBe([$kasLain->id])
        ->and($user->fresh()->dapatMembuatBukuKas())->toBeTrue();

    $component->assertCanSeeTableRecords([$kasUtama])
        ->assertTableActionVisible('aktifkan', $kasUtama)
        ->callTableAction('aktifkan', $kasUtama)
        ->assertHasNoTableActionErrors();

    expect($kasUtama->fresh()->is_active)->toBeTrue()
        ->and(array_keys(Transaksi::opsiBukuKasDefault()))->toBe([$kasLain->id, $kasUtama->id]);
})->group('filament', 'buku-kas');

test('kas dengan saldo atau produk emas tidak dapat dinonaktifkan', function () {
    $user = createRegularUserWithBukuKas();
    $kasBersaldo = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Bersaldo',
        'saldo' => 1000,
        'is_default' => false,
    ]);
    $kasEmas = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Emas',
        'saldo' => 0,
        'is_default' => false,
    ]);
    TabunganEmas::factory()->create(['buku_kas_id' => $kasEmas->id]);

    Livewire::actingAs($user)->test(ListBukuKas::class)
        ->assertTableActionHidden('nonaktifkan', $kasBersaldo)
        ->assertTableActionHidden('nonaktifkan', $kasEmas);
})->group('filament', 'buku-kas');

test('kas nonaktif ditolak oleh layanan pencatatan transaksi', function () {
    $user = createRegularUserWithBukuKas();
    $kas = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Nonaktif',
        'saldo' => 0,
        'is_active' => false,
    ]);
    $sumberDana = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Dana Aktif',
    ]);

    expect(fn () => app(TransaksiService::class)->buat($user, [
        'buku_kas_id' => $kas->id,
        'sumber_dana_id' => $sumberDana->id,
        'nominal' => 1000,
    ], 'Pemasukan'))->toThrow(AuthorizationException::class);
})->group('filament', 'buku-kas');

test('card kas menyembunyikan informasi emas saat tidak ada produk', function () {
    $user = createRegularUserWithBukuKas();
    // Pastikan fitur tabungan emas aktif namun kas belum memiliki produk emas.
    $user->forceFill(['tabungan_emas_aktif' => true])->save();
    $kas = $user->buku_kas()->firstOrFail();
    $component = Livewire::actingAs($user)->test(ListBukuKas::class)->assertSuccessful();
    $record = $component->instance()->getTableRecords()->firstWhere('id', $kas->id);

    expect($component->instance()->getTable()->getColumn('saldo')->record($record)->getDescriptionBelow())
        ->toBe('Jumlah transaksi: 0');
})->group('filament', 'buku-kas');

test('card kas menampilkan aksi baris secara langsung tanpa menu aksi', function () {
    $user = createRegularUserWithBukuKas();
    $kas = $user->buku_kas()->first();

    $component = Livewire::actingAs($user)->test(ListBukuKas::class)
        ->assertSuccessful()
        ->assertTableActionVisible('edit', $kas)
        ->assertTableActionVisible('kolaborator', $kas)
        ->assertTableActionVisible('delete', $kas)
        ->assertTableActionHidden('hapusDanPindahkan', $kas)
        ->assertTableActionHidden('cekNilaiEmas', $kas)
        ->assertTableActionHidden('hargaEmasManual', $kas);

    $actions = $component->instance()->getTable()->getRecordActions();

    expect($actions)->toHaveCount(9)
        ->and(array_map(fn ($action) => $action->getName(), $actions))->toBe([
            'edit', 'jadikanDefault', 'nonaktifkan', 'aktifkan', 'kolaborator', 'cekNilaiEmas', 'hargaEmasManual', 'delete', 'hapusDanPindahkan',
        ]);

    $component->callTableAction('edit', $kas, data: [
        'nama_buku' => 'Kas dari menu aksi',
        'saldo' => $kas->saldo,
    ])->assertHasNoTableActionErrors();

    expect($kas->fresh()->nama_buku)->toBe('Kas dari menu aksi');
})->group('filament', 'buku-kas');

// ==================== BUKU KAS RESOURCE ====================

test('buku kas resource dapat menampilkan halaman list', function () {
    $user = createRegularUserWithBukuKas();

    Livewire::actingAs($user)
        ->test(ListBukuKas::class)
        ->assertSuccessful()
        ->assertSeeText('Kas Test');
})
    ->group('filament', 'buku-kas');

test('buku kas resource menggunakan label kas', function () {
    expect(BukuKasResource::getModelLabel())->toBe('Kas')
        ->and(BukuKasResource::getPluralModelLabel())->toBe('Kas')
        ->and(BukuKasResource::getNavigationLabel())->toBe('Kas');
})
    ->group('filament', 'buku-kas', 'label-kas');

test('buku kas resource dapat membuat record baru', function () {
    $user = createRegularUserWithBukuKas();
    // Pastikan user memiliki sumber dana default (createRegularUserWithBukuKas hanya membuat BukuKas)
    $dompet = \App\Models\SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'saldo' => 0,
        'is_default' => true,
    ]);

    Livewire::actingAs($user)
        ->test(CreateBukuKas::class)
        ->assertSuccessful()
        ->set('data.nama_buku', 'Kas Baru')
        ->set('data.saldo', 50000)
        ->set('data.cara_saldo_awal', 'pemasukan')
        ->set('data.asal_id', $dompet->id)
        ->call('create')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('buku_kas', [
        'user_id' => $user->id,
        'nama_buku' => 'Kas Baru',
        'saldo' => 50000,
    ]);
})
    ->group('filament', 'buku-kas');

test('pengguna tidak dapat membuat buku kas dengan nama yang sama', function () {
    $user = createRegularUserWithBukuKas();

    Livewire::actingAs($user)
        ->test(CreateBukuKas::class)
        ->set('data.nama_buku', 'Kas Test')
        ->set('data.saldo', 50000)
        ->call('create')
        ->assertHasErrors(['data.nama_buku' => 'unique']);

    expect($user->buku_kas()->where('nama_buku', 'Kas Test')->count())->toBe(1);
})
    ->group('filament', 'buku-kas');

test('pengguna berbeda dapat memakai nama buku kas yang sama', function () {
    $userPertama = createRegularUserWithBukuKas();
    $userKedua = createRegularUserWithBukuKas();

    expect($userPertama->buku_kas()->where('nama_buku', 'Kas Test')->count())->toBe(1)
        ->and($userKedua->buku_kas()->where('nama_buku', 'Kas Test')->count())->toBe(1);
})
    ->group('filament', 'buku-kas');

test('buku kas resource dapat mengedit record', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(EditBukuKas::class, ['record' => $bukuKas->id])
        ->assertSuccessful()
        ->set('data.nama_buku', 'Kas Updated')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertEquals('Kas Updated', $bukuKas->fresh()->nama_buku);
})
    ->group('filament', 'buku-kas');

test('buku kas resource validasi form required', function () {
    $user = createRegularUserWithBukuKas();

    Livewire::actingAs($user)
        ->test(CreateBukuKas::class)
        ->assertSuccessful()
        ->set('data.nama_buku', '')
        ->set('data.saldo', '')
        ->call('create')
        ->assertHasErrors(['data.nama_buku' => 'required'])
        ->assertHasErrors(['data.saldo' => 'required']);
})
    ->group('filament', 'buku-kas');
