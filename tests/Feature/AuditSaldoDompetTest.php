<?php

use App\Filament\Resources\AuditSaldoDompetResource;
use App\Filament\Resources\AuditSaldoDompetResource\Pages\ListAuditSaldoDompet;
use App\Filament\Resources\DompetResource\Pages\ListDompet;
use App\Filament\Resources\SumberDanaResource\Pages\ListSumberDana;
use App\Models\AuditSaldoDompet;
use App\Models\AuditSaldoDompetDetail;
use App\Models\BukuKas;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\AuditSaldoDompetService;
use App\Services\TransaksiService;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function buatDataAuditSaldo(): array
{
    $user = User::factory()->create([
        'role' => 'reguler',
        'masa_aktif' => today()->addMonth(),
    ]);
    $bukuKas = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Utama',
        'saldo' => 1000000,
        'is_default' => true,
    ]);
    $tunai = SumberDana::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Tunai',
        'jenis' => 'tunai',
        'saldo' => 500000,
        'is_default' => true,
    ]);
    $bank = SumberDana::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Bank',
        'jenis' => 'rekening',
        'saldo' => 500000,
    ]);
    foreach ([$tunai, $bank] as $sumberDana) {
        Transaksi::withoutEvents(fn () => Transaksi::factory()->create([
            'user_id' => $user->id,
            'buku_kas_id' => $bukuKas->id,
            'sumber_dana_id' => $sumberDana->id,
            'nominal' => 1,
            'jenis' => 'Pemasukan',
            'tanggal' => now(),
        ]));
    }

    return compact('user', 'bukuKas', 'tunai', 'bank');
}

test('pencocokan saldo tidak terdaftar di navigasi untuk semua peran', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]));

    expect(AuditSaldoDompetResource::shouldRegisterNavigation())->toBeFalse();
})->with(['reguler', 'premium', 'admin']);

test('pencocokan saldo membuat transaksi penyesuaian per sumber dana dan menyimpan snapshot', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Rekonsiliasi bulanan', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
        ['dompet_id' => $bank->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 600000, 'catatan' => 'Bunga bank'],
    ]);

    expect($audit->total_saldo_aplikasi)->toBe(1000000)
        ->and($audit->total_saldo_riil)->toBe(1050000)
        ->and($audit->total_selisih)->toBe(50000)
        ->and($audit->detail)->toHaveCount(2)
        ->and($tunai->fresh()->saldo)->toBe(450000)
        ->and($bank->fresh()->saldo)->toBe(600000)
        ->and($bukuKas->fresh()->saldo)->toBe(1050000)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(2)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->whereNotNull('kategori_id')->count())->toBe(0)
        ->and(Kategori::withoutGlobalScopes()->where('nama', 'Penyesuaian Saldo')->count())->toBe(0)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->get()
            ->map(fn (Transaksi $transaksi): string => $transaksi->namaKategoriLaporan())->unique()->all())->toBe(['Penyesuaian Saldo']);
});

test('audit tanpa selisih tetap menyimpan snapshot tanpa transaksi', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Saldo sesuai', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000],
        ['dompet_id' => $bank->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000],
    ]);

    expect($audit->detail)->toHaveCount(2)
        ->and($audit->total_selisih)->toBe(0)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0);
});

test('audit menolak snapshot saat saldo aplikasi telah berubah', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    $tunai->update(['saldo' => 525000]);

    expect(fn () => app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Data lama', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
    ]))->toThrow(ValidationException::class)
        ->and(AuditSaldoDompet::count())->toBe(0)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0);
});

test('audit menolak sumber dana milik pengguna lain', function () {
    ['user' => $user, 'bukuKas' => $bukuKas] = buatDataAuditSaldo();
    $userLain = User::factory()->create(['role' => 'reguler', 'masa_aktif' => today()->addMonth()]);
    $sumberDanaLain = SumberDana::withoutGlobalScopes()->create([
        'user_id' => $userLain->id,
        'nama_dompet' => 'Sumber dana lain',
        'saldo' => 1000,
        'is_default' => true,
    ]);

    expect(fn () => app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Tidak sah', [
        ['dompet_id' => $sumberDanaLain->id, 'saldo_aplikasi' => 1000, 'saldo_riil' => 2000],
    ]))->toThrow(AuthorizationException::class)
        ->and(AuditSaldoDompet::count())->toBe(0);
});

test('audit menolak kas nonaktif', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    $bukuKas->update(['is_active' => false]);

    expect(fn () => app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Kas nonaktif', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000],
    ]))->toThrow(AuthorizationException::class)
        ->and(AuditSaldoDompet::count())->toBe(0);
});

test('transaksi penyesuaian audit dapat diubah dan dihapus langsung', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Rekonsiliasi', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
    ]);
    $transaksi = Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->firstOrFail();
    $detailId = $transaksi->audit_saldo_dompet_detail_id;
    $saldoKasSebelum = $bukuKas->fresh()->saldo;

    // Ubah nominal: dampak saldo lama dibalik, dampak baru diterapkan
    // (pengeluaran berkurang 50.000 menjadi 25.000, saldo kas naik 25.000).
    $hasil = app(TransaksiService::class)->ubah($user, $transaksi, ['nominal' => 25000]);

    expect((int) $hasil->nominal)->toBe(25000)
        ->and((int) $bukuKas->fresh()->saldo)->toBe($saldoKasSebelum + 25000);

    // Hapus: penyesuaian dibatalkan penuh, saldo kas kembali seperti sebelum audit
    // (saldoKasSebelum adalah saldo setelah audit, yaitu 1.000.000 - 50.000).
    expect(app(TransaksiService::class)->hapus($user, $hasil))->toBeTrue()
        ->and($bukuKas->fresh()->saldo)->toBe($saldoKasSebelum + 50000)
        ->and(AuditSaldoDompetDetail::find($detailId))->toBeNull()
        ->and(Transaksi::whereKey($hasil->id)->exists())->toBeFalse();
});

test('pengguna dapat menjalankan audit dari halaman dompet atau daftar audit dan membuka riwayatnya', function (string $halaman) {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    $komponen = Livewire::actingAs($user)->test($halaman);

    if ($halaman === ListDompet::class) {
        $komponen->assertActionVisible('riwayatAudit');
    }

    $komponen
        ->assertActionVisible('auditSaldo')
        ->callAction('auditSaldo', data: [
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'catatan' => null,
            'rincian' => [
                [
                    'dompet_id' => $tunai->id,
                    'nama_dompet' => $tunai->nama_dompet,
                    'saldo_aplikasi' => 500000,
                    'saldo_riil' => 490000,
                    'catatan' => null,
                ],
                [
                    'dompet_id' => $bank->id,
                    'nama_dompet' => $bank->nama_dompet,
                    'saldo_aplikasi' => 500000,
                    'saldo_riil' => 500000,
                    'catatan' => null,
                ],
            ],
        ])
        ->assertHasNoActionErrors();

    if ($halaman === ListAuditSaldoDompet::class) {
        $komponen->assertCanSeeTableRecords(AuditSaldoDompet::all());
    }

    Livewire::actingAs($user)
        ->test(ListAuditSaldoDompet::class)
        ->assertCanSeeTableRecords(AuditSaldoDompet::all());

    expect(AuditSaldoDompet::firstOrFail()->catatan)->toBeNull()
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->firstOrFail()->deskripsi)->toBe('Penyesuaian saldo sumber dana')
        ->and($tunai->fresh()->saldo)->toBe(490000)
        ->and($bukuKas->fresh()->saldo)->toBe(990000);
})->with([
    'halaman dompet' => [ListDompet::class],
    'daftar audit' => [ListAuditSaldoDompet::class],
]);

test('action audit pada record hanya mengaudit sumber dana tersebut', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->assertTableActionVisible('auditSaldo', $tunai)
        ->callTableAction('auditSaldo', $tunai, data: [
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'catatan' => 'Audit tunai saja',
            'rincian' => [[
                'dompet_id' => $tunai->id,
                'nama_dompet' => $tunai->nama_dompet,
                'saldo_aplikasi' => 500000,
                'saldo_riil' => 490000,
                'catatan' => null,
            ]],
        ])
        ->assertHasNoTableActionErrors();

    $audit = AuditSaldoDompet::firstOrFail();
    expect($audit->detail)->toHaveCount(1)
        ->and($audit->detail->first()->dompet_id)->toBe($tunai->id)
        ->and($tunai->fresh()->saldo)->toBe(490000)
        ->and($bank->fresh()->saldo)->toBe(500000);
});

test('form audit meletakkan kontrol kas di bawah rincian dan mengaktifkan pencatatan secara default', function () {
    ['user' => $user] = buatDataAuditSaldo();

    $komponen = Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->mountAction('auditSaldo');
    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $grid = collect($komponen->instance()->{$namaSchema}->getComponents())
        ->first(fn ($component): bool => $component instanceof Grid);

    $komponen->assertFormFieldExists('catatan', fn (Textarea $field): bool => ! $field->isRequired());
    $komponen->assertFormFieldDoesNotExist('rincian.0.catatan');
    $komponen->assertFormFieldExists('catat_penyesuaian', fn ($field): bool => $field->getDefaultState() === true);

    $komponen->assertFormFieldExists('buku_kas_id');
    $komponenForm = $komponen->instance()->{$namaSchema};
    expect($grid)->toBeInstanceOf(Grid::class)
        ->and($grid->getChildSchema()->getFlatFields())->toHaveKeys(['tanggal', 'catatan'])
        ->and(array_key_last($komponenForm->getFlatFields()) )->toBe('buku_kas_id');
});

test('audit dapat menyimpan snapshot tanpa membuat transaksi penyesuaian', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Snapshot saja', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
    ], false);

    expect($audit->detail)->toHaveCount(1)
        ->and($audit->detail->first()->selisih)->toBe(-50000)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0)
        ->and($tunai->fresh()->saldo)->toBe(450000)
        ->and($bukuKas->fresh()->saldo)->toBe(1000000);
});
test('saldo sumber dana mengikuti saldo riil apa pun status saklar pencatatan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Saklar mati', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
        ['dompet_id' => $bank->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 600000, 'catatan' => 'Bunga bank'],
    ], false);

    expect($audit->detail)->toHaveCount(2)
        ->and($tunai->fresh()->saldo)->toBe(450000)
        ->and($bank->fresh()->saldo)->toBe(600000)
        ->and($bukuKas->fresh()->saldo)->toBe(1000000)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0);
});

test('form audit menampilkan semua sumber dana pada kas terpilih termasuk tanpa transaksi', function () {
    ['user' => $user, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();
    $kasLain = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Lain',
        'saldo' => 0,
    ]);
    $sumberDanaLain = SumberDana::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Sumber Dana Kas Lain',
        'saldo' => 25000,
    ]);
    Transaksi::withoutEvents(fn () => Transaksi::factory()->create([
        'user_id' => $user->id,
        'buku_kas_id' => $kasLain->id,
        'sumber_dana_id' => $sumberDanaLain->id,
        'nominal' => 1,
        'jenis' => 'Pemasukan',
        'tanggal' => now(),
    ]));

    $komponen = Livewire::actingAs($user)
        ->test(ListSumberDana::class)
        ->mountAction('auditSaldo');
    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $rincian = $komponen->instance()->{$namaSchema}->getFlatFields(withHidden: true)['rincian'];
    expect(collect($rincian->getState())->pluck('dompet_id')->sort()->values()->all())->toBe([$tunai->id, $bank->id, $sumberDanaLain->id]);

    $komponen->set('mountedActions.0.data.buku_kas_id', $kasLain->id);

    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $rincian = $komponen->instance()->{$namaSchema}->getFlatFields(withHidden: true)['rincian'];

    expect(collect($rincian->getState())->pluck('dompet_id')->sort()->values()->all())->toBe([$tunai->id, $bank->id, $sumberDanaLain->id]);
});

test('audit menerima sumber dana tanpa transaksi pada kas terpilih', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    $kasLain = BukuKas::create([
        'user_id' => $user->id,
        'nama_buku' => 'Kas Lain',
        'saldo' => 0,
    ]);

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $kasLain, now(), null, [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 450000],
    ]);

    expect($audit->detail)->toHaveCount(1)
        ->and($tunai->fresh()->saldo)->toBe(450000);
});

test('hasil hitung pecahan menjadi saldo riil saat audit disimpan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    $user->update(['tampilkan_hitung_uang_kas' => true]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callAction('auditSaldo', data: [
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'catatan' => 'Hitung uang tunai',
            'rincian' => [
                [
                    'dompet_id' => $tunai->id,
                    'nama_dompet' => $tunai->nama_dompet,
                    'saldo_aplikasi' => 500000,
                    'saldo_riil' => 999999,
                    'tampilkan_hitung_uang_kas' => true,
                    'jumlah_pecahan' => [
                        'kertas_100000' => 2,
                        'kertas_1000' => 2,
                        'logam_1000' => 1,
                        'logam_500' => 1,
                    ],
                    'catatan' => null,
                ],
            ],
        ])
        ->assertHasNoActionErrors();

    expect(AuditSaldoDompet::firstOrFail()->detail->firstOrFail()->saldo_riil)->toBe(203500)
        ->and($tunai->fresh()->saldo)->toBe(203500);
});

test('hitung kas aktif memakai nol saat semua pecahan kosong dan mengabaikan saldo riil manual', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();
    $user->update(['tampilkan_hitung_uang_kas' => true]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callAction('auditSaldo', data: [
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'catatan' => 'Hitung kas kosong',
            'rincian' => [[
                'dompet_id' => $tunai->id,
                'nama_dompet' => $tunai->nama_dompet,
                'saldo_aplikasi' => 500000,
                'saldo_riil' => 999999,
                'tampilkan_hitung_uang_kas' => true,
                'jumlah_pecahan' => [],
            ]],
        ])
        ->assertHasNoActionErrors();

    expect(AuditSaldoDompet::firstOrFail()->detail->firstOrFail()->saldo_riil)->toBe(0)
        ->and($tunai->fresh()->saldo)->toBe(0);
});

test('hitung kas tetap menyesuaikan saldo aplikasi saat saklar transaksi dimatikan', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();
    $user->update(['tampilkan_hitung_uang_kas' => true]);

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->callAction('auditSaldo', data: [
            'buku_kas_id' => $bukuKas->id,
            'tanggal' => now(),
            'catatan' => 'Hitung kas dengan saklar mati',
            'catat_penyesuaian' => false,
            'rincian' => [[
                'dompet_id' => $tunai->id,
                'nama_dompet' => $tunai->nama_dompet,
                'saldo_aplikasi' => 500000,
                'saldo_riil' => 999999,
                'tampilkan_hitung_uang_kas' => true,
                'jumlah_pecahan' => ['kertas_100000' => 2],
            ], [
                'dompet_id' => $bank->id,
                'nama_dompet' => $bank->nama_dompet,
                'saldo_aplikasi' => 500000,
                'saldo_riil' => 400000,
            ]],
        ])
        ->assertHasNoActionErrors();

    expect(AuditSaldoDompet::firstOrFail()->detail->firstOrFail()->saldo_riil)->toBe(200000)
        ->and($tunai->fresh()->saldo)->toBe(200000)
        ->and($bank->fresh()->saldo)->toBe(400000)
        ->and($bukuKas->fresh()->saldo)->toBe(1000000)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0);
});

test('hitung kas aktif memakai preferensi tersimpan jika nilai toggle tidak terkirim', function () {
    ['user' => $user, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    $komponen = Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->mountAction('auditSaldo')
        ->set('mountedActions.0.data.rincian', [
            [
                'dompet_id' => $tunai->id,
                'nama_sumber_dana' => $tunai->nama_dompet,
                'saldo_aplikasi' => $tunai->saldo,
                'saldo_riil' => $tunai->saldo,
                'jumlah_pecahan' => [],
            ],
            [
                'dompet_id' => $bank->id,
                'nama_sumber_dana' => $bank->nama_dompet,
                'saldo_aplikasi' => $bank->saldo,
                'saldo_riil' => $bank->saldo,
            ],
        ])
        ->set('mountedActions.0.data.rincian.0.tampilkan_hitung_uang_kas', true)
        ->set('mountedActions.0.data.rincian.0.jumlah_pecahan.kertas_100000', 2)
        ->set('mountedActions.0.data.rincian.0.tampilkan_hitung_uang_kas', null);

    $user->update(['tampilkan_hitung_uang_kas' => true]);

    $komponen
        ->set('mountedActions.0.data.catat_penyesuaian', false)
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(AuditSaldoDompet::firstOrFail()->detail->firstOrFail()->saldo_riil)->toBe(200000)
        ->and($tunai->fresh()->saldo)->toBe(200000)
        ->and($bank->fresh()->saldo)->toBe(500000);
});

test('form hitung kas yang diisi bertahap mengubah saldo aplikasi saat disimpan', function () {
    ['user' => $user, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();

    Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->mountAction('auditSaldo')
        ->set('mountedActions.0.data.rincian', [
            [
                'dompet_id' => $tunai->id,
                'nama_sumber_dana' => $tunai->nama_dompet,
                'saldo_aplikasi' => $tunai->saldo,
                'saldo_riil' => $tunai->saldo,
                'jumlah_pecahan' => [],
            ],
            [
                'dompet_id' => $bank->id,
                'nama_sumber_dana' => $bank->nama_dompet,
                'saldo_aplikasi' => $bank->saldo,
                'saldo_riil' => $bank->saldo,
            ],
        ])
        ->set('mountedActions.0.data.rincian.0.tampilkan_hitung_uang_kas', true)
        ->set('mountedActions.0.data.rincian.0.jumlah_pecahan.kertas_100000', 2)
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($tunai->fresh()->saldo)->toBe(200000)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(1);
});

test('input saldo riil dinonaktifkan hanya untuk sumber dana tunai saat penghitung aktif', function () {
    ['user' => $user] = buatDataAuditSaldo();
    $user->update(['tampilkan_hitung_uang_kas' => true]);

    $komponen = Livewire::actingAs($user)
        ->test(ListDompet::class)
        ->mountAction('auditSaldo');
    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $fieldSaldoRiil = collect($komponen->instance()->{$namaSchema}->getFlatFields(withHidden: true))
        ->filter(fn ($field): bool => $field instanceof \Filament\Forms\Components\TextInput
            && $field->getName() === 'saldo_riil')
        ->values();

    expect($fieldSaldoRiil)->toHaveCount(2)
        ->and($fieldSaldoRiil->map(fn ($field): bool => $field->isDisabled())->all())->toBe([true, false]);
});

test('penghitung pecahan menghitung lokal dengan Alpine dan memakai binding Livewire tertunda', function () {
    $html = view('filament.forms.components.hitung-uang-kas', [
        'kelompokPecahan' => [
            'Uang Kertas' => ['kertas_100000' => 100000],
        ],
        'getStatePath' => fn (): string => 'data.rincian.0.jumlah_pecahan',
        'getState' => fn (): array => ['kertas_100000' => null],
    ])->render();

    expect($html)->toContain(
        'x-model.number="pecahan[\'kertas_100000\']"',
        'wire:model="data.rincian.0.jumlah_pecahan.kertas_100000"',
        "saldoRiilPath: 'data.rincian.0.saldo_riil'",
        "jumlahPecahanPath: 'data.rincian.0.jumlah_pecahan'",
        'x-effect="$wire.set(jumlahPecahanPath, pecahan, false); $wire.set(saldoRiilPath, total(), false)"',
        'this.denominasi.reduce((total, pecahan)',
    )->not->toContain('$wire.', 'wire:ignore', 'jadwalkanSinkronisasi');
});

test('form audit menyembunyikan penghitung uang dari sumber dana non-Tunai', function () {
    ['user' => $user, 'bank' => $bank] = buatDataAuditSaldo();
    $bank->update(['jenis' => 'rekening']);

    $komponen = Livewire::actingAs($user)
        ->test(ListSumberDana::class)
        ->mountAction('auditSaldo');
    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $bagianHitungUang = collect($komponen->instance()->{$namaSchema}->getFlatComponents(withActions: false, withHidden: true))
        ->filter(fn ($bagian): bool => $bagian instanceof Section && $bagian->getHeading() === 'Hitung uang kas')
        ->values();
    $toggleHitungUang = collect($komponen->instance()->{$namaSchema}->getFlatFields(withHidden: true))
        ->filter(fn ($field): bool => $field instanceof \Filament\Forms\Components\Toggle
            && $field->getName() === 'tampilkan_hitung_uang_kas')
        ->values();

    expect($bagianHitungUang)->toHaveCount(2)
        ->and($bagianHitungUang->map(fn (Section $bagian): bool => $bagian->isVisible())->sort()->values()->all())->toBe([false, false])
        ->and($toggleHitungUang)->toHaveCount(2)
        ->and($toggleHitungUang->filter(fn ($toggle): bool => $toggle->isVisible()))->toHaveCount(1)
        ->and((new SumberDana(['jenis' => null]))->mendukungHitungUang())->toBeFalse();
});

test('toggle penghitung uang kas nonaktif secara default dan menyimpan pilihan per pengguna', function () {
    ['user' => $user] = buatDataAuditSaldo();
    $penggunaLain = User::factory()->create(['role' => 'reguler']);

    $komponen = Livewire::actingAs($user)
        ->test(ListSumberDana::class)
        ->mountAction('auditSaldo');
    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $fieldToggle = collect($komponen->instance()->{$namaSchema}->getFlatFields(withHidden: true))
        ->first(fn ($field): bool => $field instanceof \Filament\Forms\Components\Toggle
            && $field->getName() === 'tampilkan_hitung_uang_kas');

    expect($user->fresh()->tampilkan_hitung_uang_kas)->toBeFalse()
        ->and($fieldToggle->getState())->toBeFalse();

    $komponen->set('mountedActions.0.data.rincian.0.tampilkan_hitung_uang_kas', true);

    $namaSchema = $komponen->instance()->getMountedActionSchemaName();
    $bagianHitungUang = collect($komponen->instance()->{$namaSchema}->getFlatComponents(withActions: false, withHidden: true))
        ->filter(fn ($bagian): bool => $bagian instanceof Section && $bagian->getHeading() === 'Hitung uang kas');

    expect($user->fresh()->tampilkan_hitung_uang_kas)->toBeTrue()
        ->and($penggunaLain->fresh()->tampilkan_hitung_uang_kas)->toBeFalse()
        ->and($bagianHitungUang->filter(fn (Section $bagian): bool => $bagian->isVisible()))->toHaveCount(1);
});

test('audit menolak pecahan untuk sumber dana non-Tunai meski data dikirim langsung', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai, 'bank' => $bank] = buatDataAuditSaldo();
    $bank->update(['jenis' => 'rekening']);

    expect(fn () => app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Data tidak valid', [
        ['dompet_id' => $bank->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000, 'jumlah_pecahan' => ['kertas_100000' => 1]],
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000],
    ]))->toThrow(ValidationException::class)
        ->and(AuditSaldoDompet::count())->toBe(0)
        ->and(Transaksi::whereNotNull('audit_saldo_dompet_detail_id')->count())->toBe(0);
});

test('riwayat audit tetap menyimpan rincian pecahan lama setelah jenis sumber dana berubah', function () {
    ['user' => $user, 'bukuKas' => $bukuKas, 'tunai' => $tunai] = buatDataAuditSaldo();

    $audit = app(AuditSaldoDompetService::class)->simpan($user, $bukuKas, now(), 'Audit awal', [
        ['dompet_id' => $tunai->id, 'saldo_aplikasi' => 500000, 'saldo_riil' => 500000, 'jumlah_pecahan' => ['logam_1000' => 2]],
    ]);

    $tunai->update(['jenis' => 'rekening']);
    $audit->refresh();

    expect($audit->detail)->toHaveCount(1)
        ->and($audit->detail->first()->saldo_riil)->toBe(2000)
        ->and($tunai->fresh()->jenis)->toBe(
            \App\Enums\JenisSumberDana::Rekening,
        );
});

test('bagian uang logam pada penghitung pecahan tertutup secara default', function () {
    $html = view('filament.forms.components.hitung-uang-kas', [
        'kelompokPecahan' => [
            'Uang Kertas' => ['kertas_1000' => 1000],
            'Uang Logam' => ['logam_1000' => 1000],
        ],
        'getStatePath' => fn (): string => 'data.rincian.0.jumlah_pecahan',
        'getState' => fn (): array => ['kertas_1000' => null, 'logam_1000' => null],
    ])->render();

    expect($html)->toContain('uangLogamTerbuka: false', 'x-show="uangLogamTerbuka"', 'type="checkbox"', 'x-model="uangLogamTerbuka"', 'transform: translateX(')
        ->and($html)->toContain(
            'grid-cols-1 gap-2 p-2 sm:grid-cols-2 sm:p-3',
            'bg-white',
            'text-slate-800',
            'border-slate-200',
            'dark:bg-gray-900',
            'dark:text-gray-100',
            'grid grid-cols-1 gap-3 sm:grid-cols-2',
        )
        ->and($html)->toContain('pecahan-uang-logam', 'Tampilkan pecahan uang logam', 'Uang Logam', '<svg', 'Ulangi');
});
