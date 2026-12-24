<?php

use App\Models\BukuKas;
use App\Models\Transaksi;
use App\Support\RupiahSingkat;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;

// Helper uji: buat kas milik pengguna dengan satu transaksi pemasukan awal.
function buatKasDenganTransaksi(int $userId, string $nama, int $saldo): BukuKas
{
    $kas = BukuKas::create([
        'user_id' => $userId,
        'nama_buku' => $nama,
        'saldo' => $saldo,
    ]);

    Transaksi::withoutEvents(fn (): Transaksi => Transaksi::create([
        'user_id' => $userId,
        'buku_kas_id' => $kas->id,
        'jenis' => 'Pemasukan',
        'nominal' => $saldo,
        'tanggal' => now(),
    ]));

    return $kas;
}

test('format rupiah singkat menghasilkan bentuk ringkas', function () {
    expect(RupiahSingkat::format(50000))->toBe('Rp50k')
        ->and(RupiahSingkat::format(1200000))->toBe('Rp1,2jt')
        ->and(RupiahSingkat::format(999))->toBe('Rp999')
        ->and(RupiahSingkat::format(-750000))->toBe('-Rp750k')
        ->and(RupiahSingkat::format(2500000000))->toBe('Rp2,5M');
});

test('opsi kas dan sumber dana menampilkan saldo singkat pada label', function () {
    $user = createRegularUserWithBukuKas();
    $sumberDana = \App\Models\Dompet::create([
        'user_id' => $user->id,
        'nama_dompet' => 'Cash',
        'saldo' => 1200000,
        'is_default' => true,
    ]);
    actingAs($user);

    $kas = BukuKas::query()->where('user_id', $user->id)->first();
    $kas->update(['saldo' => 50000]);
    $sumberDana->update(['saldo' => 1200000]);

    $opsiKas = Transaksi::opsiBukuKasDefault();
    expect($opsiKas)->toHaveKey((string) $kas->id)
        ->and($opsiKas[$kas->id])->toContain('· Rp50k');

    $opsiSumber = Transaksi::opsiSumberDanaSumberTransfer();
    expect($opsiSumber)->toHaveKey((string) $sumberDana->id)
        ->and($opsiSumber[$sumberDana->id])->toContain('· Rp1,2jt');

    // Varian "dapat dikelola" (dipakai form Tambah transaksi) juga menampilkan saldo.
    $opsiKasDikelola = Transaksi::opsiBukuKasYangDapatDikelola();
    expect($opsiKasDikelola)->toHaveKey((string) $kas->id)
        ->and($opsiKasDikelola[$kas->id])->toContain('· Rp50k');

    $opsiSumberDikelola = Transaksi::opsiSumberDanaYangDapatDikelola();
    expect($opsiSumberDikelola)->toHaveKey((string) $sumberDana->id)
        ->and($opsiSumberDikelola[$sumberDana->id])->toContain('· Rp1,2jt');
});

test('list transaksi menyembunyikan kas kolaborasi secara default dan menampilkannya saat toggle mati', function () {
    $data = createLaporanKolaborasiData();
    actingAs($data['user']);

    // Instansiasi halaman list tanpa panel penuh untuk membaca kueri tabel.
    $halaman = new class extends App\Filament\Resources\TransaksiResource\Pages\ListTransaksis
    {
        public function mount($filterBukuKas = null, $filterSumberAktivitas = null): void
        {
            // Filter periode dikosongkan agar seluruh transaksi ikut kueri uji.
            $this->filterMonth = '';
            $this->filterYear = '';
        }

        public function ambilIdTransaksi(): array
        {
            return $this->getTableQuery()->pluck('transaksi.id')->all();
        }
    };
    $halaman->mount();

    $idKasSendiri = $data['kasSendiri']->transaksi()->value('id');
    $idKasKolaborasi = $data['kasKolaborasi']->transaksi()->value('id');

    // Default: hanya transaksi kas sendiri yang tampil.
    expect($halaman->ambilIdTransaksi())
        ->toContain($idKasSendiri)
        ->not->toContain($idKasKolaborasi);

    // Toggle dimatikan: transaksi kas kolaborasi muncul kembali.
    $halaman->sembunyikanKolaborasi = false;
    expect($halaman->ambilIdTransaksi())->toContain($idKasKolaborasi);
});
