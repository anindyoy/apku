<?php

namespace App\Services;

use App\Models\SumberDana;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalur perubahan saldo Sumber Dana akibat aktivitas Utang/Piutang.
 *
 * Aturan dampak:
 * - utang   + tambah = saldo bertambah
 * - utang   + kurang = saldo berkurang
 * - piutang + tambah = saldo berkurang
 * - piutang + kurang = saldo bertambah
 */
class UtangPiutangSaldoService
{
    public function __construct(private readonly UtangPiutangTransaksiService $representasi) {}

    public function terapkanDetail(UtangPiutangDetail $detail): void
    {
        $detail->loadMissing('utang_piutang');

        DB::transaction(function () use ($detail): void {
            $this->sesuaikan($detail, $this->dampak($detail));
            $this->representasi->sinkronkan($detail);
        });
    }

    /**
     * Ubah detail dengan membalikkan dampak lama lalu menerapkan dampak baru.
     */
    public function ubahDetail(UtangPiutangDetail $detail, array $data, ?User $user = null): UtangPiutangDetail
    {
        return DB::transaction(function () use ($detail, $data, $user): UtangPiutangDetail {
            $detail = UtangPiutangDetail::withoutGlobalScopes()
                ->whereKey($detail->id)
                ->lockForUpdate()
                ->firstOrFail();

            $detail->loadMissing('utang_piutang');

            if ($user) {
                $this->pastikanSumberDanaDapatDikelola($user, $detail->utang_piutang, $data['sumber_dana_id'] ?? $detail->sumber_dana_id);
            }

            $dampakLama = $this->dampak($detail);
            $this->sesuaikan($detail, -$dampakLama);

            $detail->fill($data)->save();

            $dampakBaru = $this->dampak($detail->refresh());
            $this->sesuaikan($detail, $dampakBaru);
            $this->representasi->sinkronkan($detail);

            return $detail;
        });
    }

    public function hapusDetail(UtangPiutangDetail $detail): void
    {
        DB::transaction(function () use ($detail): void {
            $detail = UtangPiutangDetail::withoutGlobalScopes()
                ->whereKey($detail->id)
                ->lockForUpdate()
                ->first();

            if (! $detail) {
                return;
            }

            $detail->loadMissing('utang_piutang');
            $this->sesuaikan($detail, -$this->dampak($detail));
            $this->representasi->hapusUntukDetail($detail);

            $detail->delete();
        });
    }

    /**
     * Hapus data induk beserta pembalikan dampak seluruh detailnya.
     */
    public function hapusInduk(UtangPiutang $utangPiutang): void
    {
        DB::transaction(function () use ($utangPiutang): void {
            $induk = UtangPiutang::withoutGlobalScopes()
                ->whereKey($utangPiutang->id)
                ->lockForUpdate()
                ->first();

            if (! $induk) {
                return;
            }

            $details = UtangPiutangDetail::withoutGlobalScopes()
                ->where('utang_piutang_id', $induk->id)
                ->get();

            foreach ($details as $detail) {
                $detail->setRelation('utang_piutang', $induk);
                $this->sesuaikan($detail, -$this->dampak($detail));
            }

            $this->representasi->hapusUntukInduk($induk);
            $induk->utang_piutang_detail()->delete();
            $induk->delete();
        });
    }

    /**
     * Perbarui keterangan representasi setelah data induk diubah.
     */
    public function perbaruiInduk(UtangPiutang $utangPiutang): void
    {
        DB::transaction(function () use ($utangPiutang): void {
            $this->representasi->perbaruiInduk($utangPiutang);
        });
    }

    /**
     * Balikkan dampak saldo satu detail (tanpa menghapus datanya).
     */
    public function balikkanDetail(UtangPiutangDetail $detail): void
    {
        $detail->loadMissing('utang_piutang');

        DB::transaction(function () use ($detail): void {
            $this->sesuaikan($detail, -$this->dampak($detail));
        });
    }

    /**
     * Pastikan Sumber Dana milik pengguna, aktif, dan dapat dikelola.
     */
    public function pastikanSumberDanaDapatDikelola(User $user, UtangPiutang $utangPiutang, ?int $sumberDanaId): SumberDana
    {
        if (! $sumberDanaId) {
            throw ValidationException::withMessages([
                'sumber_dana_id' => 'Sumber Dana wajib dipilih.',
            ]);
        }

        $sumberDana = SumberDana::withoutGlobalScopes()->withTrashed()->find($sumberDanaId);

        if (! $sumberDana) {
            throw ValidationException::withMessages([
                'sumber_dana_id' => 'Sumber Dana tidak ditemukan.',
            ]);
        }

        if (
            $sumberDana->user_id !== $utangPiutang->user_id
            || $utangPiutang->user_id !== $user->id
            || $sumberDana->trashed()
            || ! $sumberDana->is_active
            || ! $user->dapatMengelolaTransaksiPadaSumberDana($sumberDana)
        ) {
            throw new AuthorizationException('Sumber Dana tidak dapat dikelola.');
        }

        return $sumberDana;
    }

    /**
     * Dampak nominal terhadap saldo Sumber Dana.
     */
    public function dampak(UtangPiutangDetail $detail): int
    {
        $detail->loadMissing('utang_piutang');
        $tipeInduk = $detail->utang_piutang?->tipe;

        if (! in_array($tipeInduk, ['utang', 'piutang'], true)) {
            throw ValidationException::withMessages([
                'tipe' => 'Tipe utang/piutang tidak valid.',
            ]);
        }

        $positif = ($tipeInduk === 'utang') === ($detail->tipe === 'tambah');

        return $positif ? (int) $detail->nominal : -(int) $detail->nominal;
    }

    private function sesuaikan(UtangPiutangDetail $detail, int $delta): void
    {
        if ($delta === 0 || ! $detail->sumber_dana_id) {
            return;
        }

        // Kunci baris Sumber Dana agar saldo aman saat ada proses bersamaan.
        SumberDana::withoutGlobalScopes()
            ->withTrashed()
            ->whereKey($detail->sumber_dana_id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($delta > 0) {
            SumberDana::withoutGlobalScopes()
                ->withTrashed()
                ->whereKey($detail->sumber_dana_id)
                ->increment('saldo', $delta);

            return;
        }

        SumberDana::withoutGlobalScopes()
            ->withTrashed()
            ->whereKey($detail->sumber_dana_id)
            ->decrement('saldo', abs($delta));
    }
}
