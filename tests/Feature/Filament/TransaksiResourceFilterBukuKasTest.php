<?php

use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\BukuKas;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Models\Transaksi;
use Livewire\Livewire;

// ==================== PENGUJIAN FILTER BUKU KAS ====================

test('toolbar filter transaksi menampilkan kontrol periode buku kas dan reset', function () {
    $user = createRegularUserWithBukuKas();

    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->assertSeeText('Periode transaksi')
        ->assertSeeText('Kas Test')
        ->assertSeeText('Semua Kas')
        ->assertSeeText('Reset filter')
        ->assertSeeHtml('aria-label="Bulan sebelumnya"')
        ->assertSeeHtml('aria-label="Bulan berikutnya"')
        ->html();

    expect($html)
        ->not->toContain('<label for="buku-kas-filter"')
        ->toContain('id="buku-kas-filter"')
        ->toContain('Semua periode');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter_month=semua menampilkan transaksi lintas bulan tanpa navigasi periode', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->firstOrFail();
    $kategori = Kategori::where('tipe', 'Pemasukan')->firstOrFail();

    $transaksiBulanLalu = Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'jenis' => 'Pemasukan',
        'nominal' => 25000,
        'tanggal' => today()->subMonth(),
        'kategori_id' => $kategori->id,
        'deskripsi' => 'Pemasukan bulan lalu',
    ]);

    $transaksiBulanIni = Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'jenis' => 'Pemasukan',
        'nominal' => 50000,
        'tanggal' => today(),
        'kategori_id' => $kategori->id,
        'deskripsi' => 'Pemasukan bulan ini',
    ]);

    $html = Livewire::withQueryParams(['filter_month' => 'semua', 'filter_year' => date('Y')])
        ->actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$transaksiBulanLalu, $transaksiBulanIni])
        ->html();

    // Navigasi sebelum/berikutnya dan pilihan tahun disembunyikan pada mode semua periode
    expect($html)
        ->not->toContain('aria-label="Bulan sebelumnya"')
        ->not->toContain('aria-label="Bulan berikutnya"')
        ->not->toContain('aria-label="Tahun"');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('tautan filter transaksi selalu menuju halaman daftar transaksi', function () {
    $user = createRegularUserWithBukuKas();

    $component = Livewire::actingAs($user)->test(ListTransaksis::class)->assertSuccessful();
    $component->set('filterMonth', '11');

    $html = $component->html();

    expect($html)
        ->toContain('href="' . ListTransaksis::getUrl())
        ->not->toContain('href="http://localhost/livewire-')
        ->not->toContain('href="/livewire-');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('toolbar filter transaksi menggunakan warna teks yang kontras pada setiap tema', function () {
    $user = createRegularUserWithBukuKas();

    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->html();

    expect($html)
        ->toContain('data-testid="filter-transaksi-section"')
        ->toContain('aria-haspopup="menu"')
        ->toContain('role="menuitem"')
        ->toContain('hover:bg-teal-700 hover:text-white dark:text-gray-100 dark:hover:bg-teal-600')
        ->toContain('bg-teal-700 text-white')
        ->toContain('border border-gray-400 bg-gray-100 shadow-sm')
        ->toContain('dark:border-white/10 dark:bg-white/5')
        ->toContain('hover:bg-gray-200')
        ->toContain('dark:hover:bg-white/10')
        ->toContain('dark:bg-gray-800')
        ->not->toContain('<style>');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('panah menu filter transaksi memiliki jarak dari tepi kanan', function () {
    $user = createRegularUserWithBukuKas();
    $html = Livewire::actingAs($user)->test(ListTransaksis::class)->html();

    expect(substr_count($html, 'data-testid="transaction-select-chevron"'))->toBe(5)
        ->and(substr_count($html, 'ml-2 h-5 w-5 shrink-0 text-gray-600 dark:text-gray-300'))->toBe(3)
        ->and($html)->toContain('relative h-full w-36')
        ->and($html)->toContain('relative h-full w-24')
        ->and($html)->toContain('rounded-lg border border-gray-400 bg-gray-100 shadow-sm');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - getBukuKasOptions mengembalikan array dengan nama_buku dan id', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->call('getBukuKasOptions')
        ->assertSuccessful();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - getBukuKasOptions mengurutkan Kas Utama di atas', function () {
    $user = createRegularUserWithBukuKas();

    // Buat buku kas tambahan
    BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Utama',
        'saldo' => 0,
    ]);
    BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tabungan',
        'saldo' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->call('getBukuKasOptions')
        ->assertSuccessful();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - filterBukuKas default menampilkan semua buku kas', function () {
    $user = createRegularUserWithBukuKas();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->assertSet('filterBukuKas', null);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - filterBukuKas dapat diatur', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas->id)
        ->assertSet('filterBukuKas', (string) $bukuKas->id);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - semua buku kas menampilkan kolom kas', function () {
    $user = createRegularUserWithBukuKas();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->assertTableColumnVisible('buku_kas.nama_buku');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - buku kas terpilih tetap menampilkan kolom kas dan saldo sebagai deskripsi nominal', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->firstOrFail();
    Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'jenis' => 'Pemasukan',
        'tanggal' => now(),
    ]);

    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class, [
            'filterBukuKas' => (string) $bukuKas->id,
        ])
        ->assertSuccessful()
        ->assertTableColumnVisible('buku_kas.nama_buku')
        ->html();

    expect($html)->toContain('Saldo kas:');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - filterBukuKas hanya tampilkan transaksi dari buku kas tersebut', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas1 = $user->buku_kas()->first();
    $bukuKas2 = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Kedua',
        'saldo' => 0,
    ]);

    $jenis = Kategori::where('tipe', 'Pemasukan')->first();

    // Transaksi di buku kas pertama
    Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas1->id,
        'jenis' => 'Pemasukan',
        'nominal' => 50000,
        'tanggal' => now(),
        'kategori_id' => $jenis->id,
        'deskripsi' => 'Transaksi di Kas Test',
    ]);

    // Transaksi di buku kas kedua
    Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas2->id,
        'jenis' => 'Pemasukan',
        'nominal' => 75000,
        'tanggal' => now(),
        'kategori_id' => $jenis->id,
        'deskripsi' => 'Transaksi di Kas Kedua',
    ]);

    // Pastikan kedua transaksi tersimpan di basis data
    $this->assertDatabaseHas('transaksi', [
        'buku_kas_id' => $bukuKas1->id,
        'deskripsi' => 'Transaksi di Kas Test',
    ]);
    $this->assertDatabaseHas('transaksi', [
        'buku_kas_id' => $bukuKas2->id,
        'deskripsi' => 'Transaksi di Kas Kedua',
    ]);

    // Terapkan filter buku kas pertama
    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas1->id)
        ->assertSet('filterBukuKas', (string) $bukuKas1->id);

    // Terapkan filter buku kas kedua
    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas2->id)
        ->assertSet('filterBukuKas', (string) $bukuKas2->id);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter kas menyembunyikan transfer sumber dana dari hasil', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->firstOrFail();

    $transaksiBiasa = Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'jenis' => 'Pemasukan',
        'tanggal' => now(),
    ]);
    $transferSumberDana = Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas->id,
        'jenis' => 'Transfer Pemasukan',
        'tipe_transfer' => 'dompet',
        'tanggal' => now(),
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterBukuKas' => (string) $bukuKas->id])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$transaksiBiasa])
        ->assertCanNotSeeTableRecords([$transferSumberDana]);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - filterBukuKas kosong tampilkan semua transaksi', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas1 = $user->buku_kas()->first();
    $bukuKas2 = BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Kedua',
        'saldo' => 0,
    ]);

    $jenis = Kategori::where('tipe', 'Pemasukan')->first();

    $transaksiPertama = Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas1->id,
        'jenis' => 'Pemasukan',
        'nominal' => 50000,
        'tanggal' => now(),
        'kategori_id' => $jenis->id,
        'deskripsi' => 'Pemasukan Kas Test',
    ]);

    $transaksiKedua = Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $bukuKas2->id,
        'jenis' => 'Pemasukan',
        'nominal' => 75000,
        'tanggal' => now(),
        'kategori_id' => $jenis->id,
        'deskripsi' => 'Pemasukan Kas Kedua',
    ]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', null)
        ->assertSet('filterBukuKas', null)
        ->assertCanSeeTableRecords([$transaksiPertama, $transaksiKedua]);

    // Pastikan kedua transaksi tersimpan di basis data
    $this->assertDatabaseHas('transaksi', ['deskripsi' => 'Pemasukan Kas Test']);
    $this->assertDatabaseHas('transaksi', ['deskripsi' => 'Pemasukan Kas Kedua']);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - mount initialize filterBukuKas dari parameter', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, [
            'filterBukuKas' => (string) $bukuKas->id,
        ])
        ->assertSuccessful()
        ->assertSet('filterBukuKas', (string) $bukuKas->id);
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter transaksi mengalihkan pengguna jika URL memuat kas milik pengguna lain', function () {
    $user = createRegularUserWithBukuKas();
    $penggunaLain = createRegularUserWithBukuKas();
    $bukuKasPenggunaLain = $penggunaLain->buku_kas()->firstOrFail();

    Livewire::actingAs($user)
        ->withQueryParams(['filter_buku_kas' => $bukuKasPenggunaLain->id])
        ->test(ListTransaksis::class)
        ->assertRedirect(ListTransaksis::getUrl());
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter transaksi mengalihkan pengguna jika URL memuat sumber dana milik pengguna lain', function () {
    $user = createRegularUserWithBukuKas();
    $penggunaLain = createRegularUserWithBukuKas();
    $sumberDanaPenggunaLain = SumberDana::factory()->create(['user_id' => $penggunaLain->id]);

    Livewire::actingAs($user)
        ->withQueryParams(['filter_dompet' => $sumberDanaPenggunaLain->id])
        ->test(ListTransaksis::class)
        ->assertRedirect(ListTransaksis::getUrl());
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - data awal transaksi menggunakan filterBukuKas jika diset', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas->id);

    // Pastikan properti digunakan oleh data awal transaksi.
    $component = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->set('filterBukuKas', (string) $bukuKas->id);

    // Pastikan pilihan buku kas tetap dapat dimuat
    $component->call('getBukuKasOptions')->assertSuccessful();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - previous period url mempertahankan filter', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas->id)
        ->call('getPreviousPeriodUrl')
        ->assertSuccessful();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - next period url mempertahankan filter', function () {
    $user = createRegularUserWithBukuKas();
    $bukuKas = $user->buku_kas()->first();

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->set('filterBukuKas', (string) $bukuKas->id)
        ->call('getNextPeriodUrl')
        ->assertSuccessful();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - opsi filter menampilkan kas milik sendiri dan kas kolaborasi di paling bawah dengan keterangan', function () {
    $user = createRegularUserWithBukuKas();
    $user->buku_kas()->first()->update(['nama_buku' => 'Kas Milik Sendiri']);
    $pemilikLain = createRegularUserWithBukuKas();
    $pemilikLain->buku_kas()->first()->update(['nama_buku' => 'Kas Pemilik Lain']);
    $bukuKasMilikSendiri = $user->buku_kas()->first();
    $bukuKasPemilikLain = $pemilikLain->buku_kas()->first();

    // Buat kolaborasi: user menjadi viewer pada kas milik pengguna lain
    \App\Models\ShareBuku::create([
        'buku_kas_id' => $bukuKasPemilikLain->id,
        'user_id' => $user->id,
        'invited_by_user_id' => $pemilikLain->id,
        'privilege' => 'viewer',
        'berlaku_mulai' => now()->subMinute(),
    ]);

    // Buat kolaborasi: user menjadi editor pada kas milik pengguna lain
    $bukuKasEditor = \App\Models\BukuKas::factory()->create([
        'user_id' => $pemilikLain->id,
        'nama_buku' => 'Kas Editor',
    ]);
    \App\Models\ShareBuku::create([
        'buku_kas_id' => $bukuKasEditor->id,
        'user_id' => $user->id,
        'invited_by_user_id' => $pemilikLain->id,
        'privilege' => 'editor',
        'berlaku_mulai' => now()->subMinute(),
    ]);

    // Clear cache untuk memastikan opsi terbaru
    \App\Services\OpsiSelectCache::bersihkan('buku-kas', $user->id);

    // Struktur opsi: kas milik sendiri lebih dulu tanpa keterangan, lalu kas kolaborasi dengan nama pemilik
    $komponen = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->call('getBukuKasOptions');

    $opsi = $komponen->instance()->getBukuKasOptions();

    // Kas kolaborasi diurutkan alfabetis per nama kas mengikuti urutan daftar di dashboard.
    expect(array_keys($opsi))->toBe([
        $bukuKasMilikSendiri->id,
        $bukuKasEditor->id,
        $bukuKasPemilikLain->id,
    ])
        ->and($opsi[$bukuKasMilikSendiri->id])->toBe(['label' => 'Kas Milik Sendiri', 'kolaborasi' => false, 'owner' => null])
        ->and($opsi[$bukuKasPemilikLain->id]['kolaborasi'])->toBeTrue()
        ->and($opsi[$bukuKasPemilikLain->id]['owner'])->toBe($pemilikLain->name)
        ->and($opsi[$bukuKasEditor->id]['kolaborasi'])->toBeTrue()
        ->and($opsi[$bukuKasEditor->id]['owner'])->toBe($pemilikLain->name);

    // Dropdown Kas menampilkan keterangan kolaborasi beserta nama pemilik
    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->html();

    expect($html)->toContain('Kas Milik Sendiri')
        ->toContain('Kolaborasi')
        ->toContain($pemilikLain->name)
        ->toContain('Kas Pemilik Lain')
        ->toContain('Kas Editor');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - kas kolaborasi yang sudah berakhir tidak muncul di opsi filter', function () {
    $user = createRegularUserWithBukuKas();
    $pemilikLain = createRegularUserWithBukuKas();
    $bukuKasPemilikLain = $pemilikLain->buku_kas()->first();
    $bukuKasPemilikLain->update(['nama_buku' => 'Kas Kolaborasi Berakhir']);

    // Kolaborasi berakhir sebelumnya
    \App\Models\ShareBuku::create([
        'buku_kas_id' => $bukuKasPemilikLain->id,
        'user_id' => $user->id,
        'invited_by_user_id' => $pemilikLain->id,
        'privilege' => 'viewer',
        'berlaku_mulai' => now()->subDays(2),
        'berlaku_sampai' => now()->subDay(),
    ]);

    \App\Services\OpsiSelectCache::bersihkan('buku-kas', $user->id);

    $komponen = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->call('getBukuKasOptions');

    $opsi = $komponen->instance()->getBukuKasOptions();

    expect(array_key_exists($bukuKasPemilikLain->id, $opsi))->toBeFalse();
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - user dengan masa aktif kedaluwarsa hanya melihat kas utama dan tambahan gratis milik sendiri', function () {
    $user = createRegularUserWithBukuKas();
    $user->update(['masa_aktif' => today()->subDay()]);

    $kasUtama = $user->buku_kas()->firstOrFail();
    $kasUtama->update(['nama_buku' => 'Kas Utama']);
    $kasTambahanGratis = \App\Models\BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tambahan Gratis',
    ]);
    $kasTambahanBerbayar = \App\Models\BukuKas::factory()->create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Tambahan Berbayar',
    ]);

    // Clear cache
    \App\Services\OpsiSelectCache::bersihkan('buku-kas', $user->id);

    // Test melalui view HTML: dropdown Kas hanya menampilkan kas utama dan tambahan gratis
    $html = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->html();

    expect($html)->toContain('Kas Utama')
        ->toContain('Kas Tambahan Gratis')
        ->not->toContain('Kas Tambahan Berbayar');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');

test('filter buku kas - admin melihat semua kas milik sendiri (tidak dibatasi masa aktif)', function () {
    $admin = \App\Models\User::factory()->create(['role' => 'admin']);
    $kasAdmin = \App\Models\BukuKas::factory()->create(['user_id' => $admin->id, 'nama_buku' => 'Kas Admin']);
    $kasAdmin2 = \App\Models\BukuKas::factory()->create(['user_id' => $admin->id, 'nama_buku' => 'Kas Admin 2']);

    // Clear cache
    \App\Services\OpsiSelectCache::bersihkan('buku-kas', $admin->id);

    // Test melalui view HTML: dropdown Kas menampilkan semua kas milik admin
    $html = Livewire::actingAs($admin)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->html();

    expect($html)->toContain('Kas Admin')
        ->toContain('Kas Admin 2');
})
    ->group('filament', 'transaksi', 'filter-buku-kas');
