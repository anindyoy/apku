<?php

namespace App\Services;

use App\Models\BukuKas;
use App\Models\Transaksi;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;

/**
 * Menjaga record transaksi representasi untuk setiap aktivitas Utang/Piutang.
 *
 * Record ini hanya dipakai sebagai riwayat tampilan. Nilai pengaruhi_saldo
 * selalu false karena saldo Sumber Dana sudah diubah oleh UtangPiutangSaldoService.
 */
class UtangPiutangTransaksiService
{
    /**
     * Buat atau perbarui representasi satu detail.
     *
     * Pemanggil wajib menjalankan ini di dalam transaction yang sama dengan
     * perubahan detail dan saldo.
     */
    public function sinkronkan(UtangPiutangDetail $detail): Transaksi
    {
        $induk = $this->induk($detail);

        $atribut = [
            'user_id' => (int) $induk->user_id,
            'buku_kas_id' => $this->bukuKasId($induk),
            'sumber_dana_id' => (int) $detail->sumber_dana_id,
            'tanggal' => $detail->created_at ?? now(),
            'nominal' => (int) $detail->nominal,
            'jenis' => $this->dampakPositif($induk, $detail) ? 'Pemasukan' : 'Pengeluaran',
            'deskripsi' => $this->deskripsi($detail, $induk),
            'pengaruhi_saldo' => false,
            'kategori_id' => null,
        ];

        return Transaksi::withoutEvents(function () use ($detail, $atribut): Transaksi {
            $representasi = Transaksi::withoutGlobalScopes()
                ->where('utang_piutang_detail_id', $detail->id)
                ->first();

            if ($representasi) {
                if ($representasi->fill($atribut)->isDirty()) {
                    $representasi->save();
                }

                return $representasi;
            }

            return Transaksi::create($atribut + ['utang_piutang_detail_id' => $detail->id]);
        });
    }

    /** Hapus representasi saat detail dihapus. */
    public function hapusUntukDetail(UtangPiutangDetail $detail): void
    {
        Transaksi::withoutEvents(function () use ($detail): void {
            Transaksi::withoutGlobalScopes()
                ->where('utang_piutang_detail_id', $detail->id)
                ->delete();
        });
    }

    /** Hapus seluruh representasi sebelum data induk dan detailnya dihapus. */
    public function hapusUntukInduk(UtangPiutang $induk): void
    {
        $detailIds = UtangPiutangDetail::withoutGlobalScopes()
            ->where('utang_piutang_id', $induk->id)
            ->pluck('id');

        if ($detailIds->isEmpty()) {
            return;
        }

        Transaksi::withoutEvents(function () use ($detailIds): void {
            Transaksi::withoutGlobalScopes()
                ->whereIn('utang_piutang_detail_id', $detailIds)
                ->delete();
        });
    }

    /** Perbarui keterangan representasi setelah data induk diubah. */
    public function perbaruiInduk(UtangPiutang $induk): void
    {
        UtangPiutangDetail::withoutGlobalScopes()
            ->where('utang_piutang_id', $induk->id)
            ->orderBy('id')
            ->each(function (UtangPiutangDetail $detail) use ($induk): void {
                $detail->setRelation('utang_piutang', $induk);
                $this->sinkronkan($detail);
            });
    }

    /** Backfill representasi data lama secara idempoten tanpa mengubah saldo. */
    public function backfill(): void
    {
        UtangPiutangDetail::withoutGlobalScopes()
            ->orderBy('id')
            ->chunkById(100, function ($details): void {
                foreach ($details as $detail) {
                    $induk = UtangPiutang::withoutGlobalScopes()
                        ->whereKey($detail->utang_piutang_id)
                        ->first();

                    if (! $induk) {
                        continue;
                    }

                    $detail->setRelation('utang_piutang', $induk);
                    $this->sinkronkan($detail);
                }
            });
    }

    private function induk(UtangPiutangDetail $detail): UtangPiutang
    {
        // Selalu ambil data induk terbaru agar keterangan tidak memakai relasi basi.
        $induk = UtangPiutang::withoutGlobalScopes()
            ->whereKey($detail->utang_piutang_id)
            ->firstOrFail();

        $detail->setRelation('utang_piutang', $induk);

        return $induk;
    }

    /**
     * Arah dampak saldo menentukan jenis transaksi representasi agar tetap
     * kompatibel dengan enum jenis yang sudah dipakai tabel transaksi.
     */
    private function dampakPositif(UtangPiutang $induk, UtangPiutangDetail $detail): bool
    {
        return ($induk->tipe === 'utang') === ($detail->tipe === 'tambah');
    }

    private function deskripsi(UtangPiutangDetail $detail, UtangPiutang $induk): string
    {
        $deskripsi = $detail->labelAktivitas().' kepada '.$induk->kepada;
        $catatan = trim((string) $detail->deskripsi);

        return $catatan === '' ? $deskripsi : $deskripsi.' - '.$catatan;
    }

    private function bukuKasId(UtangPiutang $induk): int
    {
        $kasId = BukuKas::withoutGlobalScopes()
            ->where('user_id', $induk->user_id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('id');

        if ($kasId) {
            return (int) $kasId;
        }

        // Pengguna tanpa kas tetap dapat mencatat agar representasi tidak yatim.
        $kas = BukuKas::withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $induk->user_id, 'nama_buku' => 'Kas Utama'],
            ['saldo' => 0, 'is_default' => true],
        );

        return (int) $kas->id;
    }
}
