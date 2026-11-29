<?php

use App\Filament\Pages\Laporan;
use App\Filament\Pages\PencarianTransaksi;
use App\Filament\Resources\TransaksiResource;
use App\Filament\Resources\TransaksiResource\Pages\ListTransaksis;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use App\Services\UtangPiutangSaldoService;
use App\Services\UtangPiutangTransaksiService;
use Livewire\Livewire;

/** Menyiapkan pengguna, kas, dan Sumber Dana untuk representasi transaksi. */
function siapkanRepUtangPiutang(): array
{
    $user = createRegularUserWithBukuKas();
    $sumberDana = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Representasi',
        'is_default' => true,
        'saldo' => 100000,
    ]);

    return [$user, $sumberDana];
}

/** Membuat data induk Utang atau Piutang. */
function buatRepInduk($user, SumberDana $sumberDana, string $tipe, string $kepada): UtangPiutang
{
    return UtangPiutang::create([
        'user_id' => $user->id,
        'sumber_dana_id' => $sumberDana->id,
        'code' => uniqid(),
        'tipe' => $tipe,
        'kepada' => $kepada,
        'created_at' => now(),
    ]);
}

/** Menerapkan detail melalui service agar saldo dan representasi dibuat bersamaan. */
function terapkanRepDetail(UtangPiutang $induk, SumberDana $sumberDana, string $tipe, int $nominal): UtangPiutangDetail
{
    $detail = UtangPiutangDetail::create([
        'utang_piutang_id' => $induk->id,
        'sumber_dana_id' => $sumberDana->id,
        'tipe' => $tipe,
        'nominal' => $nominal,
        'created_at' => now(),
    ]);

    app(UtangPiutangSaldoService::class)->terapkanDetail($detail);

    return $detail;
}

/** Mengambil representasi tanpa bergantung pada scope pengguna. */
function repDariDetail(UtangPiutangDetail $detail): Transaksi
{
    return Transaksi::withoutGlobalScopes()
        ->where('utang_piutang_detail_id', $detail->id)
        ->firstOrFail();
}

test('daftar transaksi menampilkan empat aktivitas utang piutang beserta datanya', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Utang');
    $piutang = buatRepInduk($user, $sumberDana, 'piutang', 'Pihak Piutang');

    $details = [
        terapkanRepDetail($utang, $sumberDana, 'tambah', 10000),
        terapkanRepDetail($utang, $sumberDana, 'kurang', 3000),
        terapkanRepDetail($piutang, $sumberDana, 'tambah', 7000),
        terapkanRepDetail($piutang, $sumberDana, 'kurang', 2000),
    ];
    $representasi = collect($details)->map(fn (UtangPiutangDetail $detail): Transaksi => repDariDetail($detail));

    expect($representasi->map(fn (Transaksi $record): ?string => $record->labelAktivitas())->all())
        ->toBe(['Utang', 'Pembayaran Utang', 'Piutang', 'Pembayaran Piutang'])
        ->and($representasi->map(fn (Transaksi $record): string => TransaksiResource::getWarnaTipeTransaksi(
            $record->jenis,
            $record->tipe_transfer,
            $record,
        ))->all())->toBe(['info', 'warning', 'danger', 'success'])
        ->and($representasi[0]->nominal)->toBe(10000)
        ->and($representasi[0]->sumber_dana_id)->toBe($sumberDana->id)
        ->and($representasi[0]->user_id)->toBe($user->id)
        ->and($representasi[0]->deskripsi)->toContain('Utang', 'Pihak Utang')
        ->and($representasi[0]->tanggal)->toContain(now()->format('Y-m-d'));

    $komponen = Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords($representasi->all());

    expect($komponen->html())->toContain(
        'Pihak Utang',
        'Pihak Piutang',
        'Sumber Representasi',
        'Utang',
        'Pembayaran Utang',
        'Piutang',
        'Pembayaran Piutang',
        'transaction-record--info',
        'transaction-record--warning',
        'transaction-record--danger',
        'transaction-record--success',
    );
})->group('filament', 'transaksi', 'utang-piutang');

test('perubahan detail dan induk memperbarui representasi yang sama tanpa duplikasi', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Awal');
    $detail = terapkanRepDetail($utang, $sumberDana, 'tambah', 10000);
    $representasi = repDariDetail($detail);
    $service = app(UtangPiutangSaldoService::class);

    $service->ubahDetail($detail, ['nominal' => 15000], $user);

    $representasiBaru = repDariDetail($detail);
    expect($representasiBaru->id)->toBe($representasi->id)
        ->and(Transaksi::withoutGlobalScopes()->where('utang_piutang_detail_id', $detail->id)->count())->toBe(1)
        ->and($representasiBaru->nominal)->toBe(15000);

    UtangPiutang::withoutGlobalScopes()->whereKey($utang->id)->update(['kepada' => 'Pihak Diubah']);
    $service->perbaruiInduk($utang->fresh());

    expect(repDariDetail($detail)->id)->toBe($representasi->id)
        ->and(repDariDetail($detail)->deskripsi)->toContain('Pihak Diubah');
})->group('filament', 'transaksi', 'utang-piutang');

test('penghapusan detail dan induk menghapus record representasinya', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Hapus');
    $detailPertama = terapkanRepDetail($utang, $sumberDana, 'tambah', 10000);
    $detailKedua = terapkanRepDetail($utang, $sumberDana, 'tambah', 5000);
    $service = app(UtangPiutangSaldoService::class);

    $service->hapusDetail($detailPertama);

    expect(Transaksi::withoutGlobalScopes()->where('utang_piutang_detail_id', $detailPertama->id)->exists())->toBeFalse()
        ->and(Transaksi::withoutGlobalScopes()->where('utang_piutang_detail_id', $detailKedua->id)->exists())->toBeTrue();

    $service->hapusInduk($utang->fresh());

    expect(Transaksi::withoutGlobalScopes()->where('utang_piutang_detail_id', $detailKedua->id)->exists())->toBeFalse();
})->group('filament', 'transaksi', 'utang-piutang');

test('record representasi tidak mengubah saldo dua kali', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $saldoAwal = $sumberDana->fresh()->saldo;
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Saldo');
    $detail = terapkanRepDetail($utang, $sumberDana, 'tambah', 10000);
    $representasi = repDariDetail($detail);

    expect($sumberDana->fresh()->saldo)->toBe($saldoAwal + 10000)
        ->and($representasi->pengaruhi_saldo)->toBeFalse();

    Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $user->buku_kas()->first()->id,
        'sumber_dana_id' => $sumberDana->id,
        'jenis' => 'Pemasukan',
        'nominal' => 5000,
        'tanggal' => now(),
        'pengaruhi_saldo' => false,
    ]);

    expect($sumberDana->fresh()->saldo)->toBe($saldoAwal + 10000);
})->group('filament', 'transaksi', 'utang-piutang');

test('saldo berjalan pada daftar transaksi tidak berubah karena representasi', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $kas = $user->buku_kas()->first();
    $kas->update(['saldo' => 100000]);

    $normal = Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $kas->id,
        'sumber_dana_id' => $sumberDana->id,
        'jenis' => 'Pemasukan',
        'nominal' => 5000,
        'tanggal' => now()->subDay(),
    ]));

    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Saldo Berjalan');
    $detail = terapkanRepDetail($utang, $sumberDana, 'tambah', 10000);
    $representasi = repDariDetail($detail);
    $saldoSumberDana = (float) $sumberDana->fresh()->saldo;

    $baris = TransaksiResource::queryDenganSaldo(Transaksi::withoutGlobalScopes())
        ->whereKey($normal->id)
        ->firstOrFail();

    expect((float) $baris->saldo)->toBe(100000.0)
        ->and((float) $baris->saldo_dompet)->toBe($saldoSumberDana)
        ->and($representasi->pengaruhi_saldo)->toBeFalse();
})->group('filament', 'transaksi', 'utang-piutang');

test('filter sumber aktivitas dan pencarian menemukan aktivitas utang piutang', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $sumberDanaLain = SumberDana::factory()->create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Lain',
        'is_default' => false,
        'saldo' => 50000,
    ]);
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Alpha');
    $piutang = buatRepInduk($user, $sumberDana, 'piutang', 'Pihak Beta');
    $piutangLain = buatRepInduk($user, $sumberDanaLain, 'piutang', 'Pihak Gamma');
    $repUtang = repDariDetail(terapkanRepDetail($utang, $sumberDana, 'tambah', 10000));
    $repPiutang = repDariDetail(terapkanRepDetail($piutang, $sumberDana, 'tambah', 7000));
    $repLain = repDariDetail(terapkanRepDetail($piutangLain, $sumberDanaLain, 'tambah', 4000));

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterSumberAktivitas' => 'utang'])
        ->assertCanSeeTableRecords([$repUtang])
        ->assertCanNotSeeTableRecords([$repPiutang, $repLain]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterSumberAktivitas' => 'piutang'])
        ->assertCanSeeTableRecords([$repPiutang, $repLain])
        ->assertCanNotSeeTableRecords([$repUtang]);

    Livewire::actingAs($user)
        ->test(ListTransaksis::class, ['filterSumberAktivitas' => 'biasa'])
        ->assertCanNotSeeTableRecords([$repUtang, $repPiutang, $repLain]);

    Livewire::actingAs($user)
        ->withQueryParams(['filter_dompet' => (string) $sumberDana->id])
        ->test(ListTransaksis::class)
        ->assertCanSeeTableRecords([$repUtang, $repPiutang])
        ->assertCanNotSeeTableRecords([$repLain]);

    Livewire::actingAs($user)
        ->withQueryParams(['filter_dompet' => (string) $sumberDanaLain->id])
        ->test(ListTransaksis::class)
        ->assertCanSeeTableRecords([$repLain])
        ->assertCanNotSeeTableRecords([$repUtang, $repPiutang]);

    Livewire::actingAs($user)
        ->withQueryParams([])
        ->test(ListTransaksis::class)
        ->searchTable('Pihak Alpha')
        ->assertCanSeeTableRecords([$repUtang])
        ->assertCanNotSeeTableRecords([$repPiutang, $repLain]);
})->group('filament', 'transaksi', 'utang-piutang');

test('aksi pada representasi tidak membuka jalur ubah atau hapus transaksi biasa', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Aman');
    $representasi = repDariDetail(terapkanRepDetail($utang, $sumberDana, 'tambah', 10000));

    $this->actingAs($user);
    expect(TransaksiResource::alasanTransaksiTidakDapatDikelola($representasi)['label'])->toBe('Aktivitas Utang/Piutang');

    Livewire::actingAs($user)
        ->test(ListTransaksis::class)
        ->assertTableActionHidden('edit', $representasi)
        ->assertTableActionHidden('delete', $representasi)
        ->assertTableActionVisible('infoAkses', $representasi);
})->group('filament', 'transaksi', 'utang-piutang');

test('pencarian global menemukan aktivitas utang piutang berdasarkan nama pihak', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Delta');
    $representasi = repDariDetail(terapkanRepDetail($utang, $sumberDana, 'tambah', 12000));

    $komponen = Livewire::actingAs($user)
        ->test(PencarianTransaksi::class)
        ->searchTable('Pihak Delta')
        ->assertCanSeeTableRecords([$representasi]);

    expect($komponen->html())->toContain('Pihak Delta', 'Utang', 'transaction-record--info');
})->group('filament', 'transaksi', 'utang-piutang', 'pencarian-transaksi');

test('backfill representasi data lama dapat dijalankan ulang tanpa duplikasi', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $saldoAwal = $sumberDana->fresh()->saldo;
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Lama');
    $detail = UtangPiutangDetail::create([
        'utang_piutang_id' => $utang->id,
        'sumber_dana_id' => $sumberDana->id,
        'tipe' => 'tambah',
        'nominal' => 10000,
        'created_at' => now(),
    ]);
    $service = app(UtangPiutangTransaksiService::class);

    $service->backfill();
    $service->backfill();

    $representasi = Transaksi::withoutGlobalScopes()
        ->where('utang_piutang_detail_id', $detail->id)
        ->get();

    expect($representasi)->toHaveCount(1)
        ->and($representasi->first()->pengaruhi_saldo)->toBeFalse()
        ->and($sumberDana->fresh()->saldo)->toBe($saldoAwal);
})->group('filament', 'transaksi', 'utang-piutang');

test('ekspor laporan membedakan aktivitas utang piutang tanpa menghitungnya dua kali', function () {
    [$user, $sumberDana] = siapkanRepUtangPiutang();
    $utang = buatRepInduk($user, $sumberDana, 'utang', 'Pihak Ekspor');
    $detail = terapkanRepDetail($utang, $sumberDana, 'tambah', 10000);
    $representasi = repDariDetail($detail);

    Transaksi::withoutEvents(fn () => Transaksi::create([
        'user_id' => $user->id,
        'buku_kas_id' => $user->buku_kas()->first()->id,
        'sumber_dana_id' => $sumberDana->id,
        'jenis' => 'Pemasukan',
        'nominal' => 5000,
        'tanggal' => now(),
    ]));

    $komponen = Livewire::actingAs($user)
        ->test(Laporan::class)
        ->call('muatLaporan')
        ->set('bulan', now()->format('m'))
        ->set('tahun', (int) now()->format('Y'))
        ->assertSuccessful();

    $laporan = $komponen->instance()->dataLaporan;

    expect($laporan['pemasukan'])->toBe(5000)
        ->and($laporan['transaksi']->count())->toBe(2)
        ->and($laporan['transaksi']->firstWhere('id', $representasi->id)->labelAktivitas())->toBe('Utang')
        ->and($laporan['transaksi']->firstWhere('id', $representasi->id)->namaKategoriLaporan())->toBe('Utang');

    $halaman = $komponen->instance();
    $metodeEkspor = new ReflectionMethod($halaman, 'dataEkspor');
    $metodeEkspor->setAccessible(true);
    $metodeBaris = new ReflectionMethod($halaman, 'barisExcel');
    $metodeBaris->setAccessible(true);
    $baris = $metodeBaris->invoke($halaman, $metodeEkspor->invoke($halaman));

    expect(collect($baris)->flatten()->contains('Utang'))->toBeTrue()
        ->and(collect($baris)->flatten()->contains('Pemasukan'))->toBeTrue();
})->group('filament', 'transaksi', 'utang-piutang');
