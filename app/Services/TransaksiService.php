<?php

namespace App\Services;

use App\Enums\JenisSumberDana;
use App\Models\AuditSaldoDompetDetail;
use App\Models\BukuKas;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TransaksiService
{
    public function buatSaldoAwal(
        User $user,
        BukuKas $bukuKas,
        SumberDana $sumberDana,
        int $nominal,
        string $deskripsi = 'Saldo awal',
    ): Transaksi {
        if ($nominal < 0) {
            throw ValidationException::withMessages(['nominal' => 'Saldo awal tidak boleh negatif.']);
        }

        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);

        return DB::transaction(function () use ($user, $bukuKas, $sumberDana, $nominal, $deskripsi): Transaksi {
            $bukuKas = $this->kunciSatu(BukuKas::class, $bukuKas->id);
            $sumberDana = $this->kunciSatu(SumberDana::class, $sumberDana->id);
            $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);
            $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
                'user_id' => $user->id,
                'buku_kas_id' => $bukuKas->id,
                'sumber_dana_id' => $sumberDana->id,
                'tanggal' => now(),
                'nominal' => $nominal,
                'jenis' => 'Pemasukan',
                'deskripsi' => $deskripsi,
            ]));
            $this->terapkanDampak($transaksi);

            return $transaksi;
        });
    }

    public function buat(User $user, array $data, string $jenis): Transaksi
    {
        if (! in_array($jenis, ['Pemasukan', 'Pengeluaran'], true)) {
            throw ValidationException::withMessages(['jenis' => 'Jenis transaksi tidak valid.']);
        }

        if ((int) ($data['nominal'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal transaksi harus lebih dari nol.']);
        }

        // Normalisasi kunci lama dompet_id ke sumber_dana_id untuk kompatibilitas test lama.
        $data = $this->normalisasiKunciLama($data);

        $bukuKas = BukuKas::withoutGlobalScopes()->findOrFail($data['buku_kas_id']);
        $sumberDana = SumberDana::withoutGlobalScopes()->findOrFail($data['sumber_dana_id']);
        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);
        $this->pastikanKategoriValid($bukuKas, $this->kategoriId($data), $jenis);

        return DB::transaction(function () use ($user, $data, $jenis): Transaksi {
            $bukuKas = $this->kunciSatu(BukuKas::class, $data['buku_kas_id']);
            $sumberDana = $this->kunciSatu(SumberDana::class, $data['sumber_dana_id']);
            $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);
            $this->pastikanKategoriValid($bukuKas, $this->kategoriId($data), $jenis);

            $transaksi = Transaksi::withoutEvents(fn () => Transaksi::create([
                'user_id' => $user->id,
                'import_transaksi_id' => $data['import_transaksi_id'] ?? null,
                'pengaruhi_saldo' => $data['pengaruhi_saldo'] ?? true,
                'buku_kas_id' => $bukuKas->id,
                'sumber_dana_id' => $sumberDana->id,
                'kategori_id' => $this->kategoriId($data),
                'tanggal' => $data['tanggal'] ?? now(),
                'nominal' => (int) $data['nominal'],
                'jenis' => $jenis,
                'deskripsi' => $data['deskripsi'] ?? null,
            ]));
            $this->terapkanDampak($transaksi);

            return $transaksi;
        });
    }

    /** @return array{keluar: Transaksi, masuk: Transaksi} */
    public function transferBukuKas(
        User $user,
        BukuKas $bukuKasAsal,
        BukuKas $bukuKasTujuan,
        SumberDana $sumberDanaAsal,
        SumberDana $sumberDanaTujuan,
        int $nominal,
        mixed $tanggal = null,
        ?string $deskripsi = null,
    ): array {
        if ($nominal <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal transfer harus lebih dari nol.']);
        }

        if ($bukuKasAsal->is($bukuKasTujuan)) {
            throw ValidationException::withMessages(['buku_kas_id_tujuan' => 'Kas tujuan harus berbeda dari kas asal.']);
        }

        if (
            $bukuKasAsal->user_id !== $user->id
            || $bukuKasTujuan->user_id !== $user->id
            || $sumberDanaAsal->user_id !== $user->id
            || $sumberDanaTujuan->user_id !== $user->id
            || ! $sumberDanaAsal->is_active
            || ! $sumberDanaTujuan->is_active
            || ! $user->dapatMengelolaTransaksiPada($bukuKasAsal)
            || ! $user->dapatMengelolaTransaksiPada($bukuKasTujuan)
            || ! $user->dapatMengelolaTransaksiPadaDompet($sumberDanaTujuan)
        ) {
            throw new AuthorizationException('Sumber dana atau kas tidak dapat dikelola.');
        }

        return DB::transaction(function () use ($user, $bukuKasAsal, $bukuKasTujuan, $sumberDanaAsal, $sumberDanaTujuan, $nominal, $tanggal, $deskripsi): array {
            $kas = $this->kunciBanyak(BukuKas::class, [$bukuKasAsal->id, $bukuKasTujuan->id]);
            $sumberDana = $this->kunciBanyak(SumberDana::class, [$sumberDanaAsal->id, $sumberDanaTujuan->id]);

            if (
                $kas->count() !== 2
                || $sumberDana->count() !== ($sumberDanaAsal->is($sumberDanaTujuan) ? 1 : 2)
                || $kas->contains(fn (BukuKas $kasItem): bool => ! $kasItem->is_active)
                || $sumberDana->contains(fn (SumberDana $sumber): bool => ! $sumber->is_active)
            ) {
                throw new AuthorizationException('Sumber dana atau kas tidak tersedia.');
            }

            $kodeTransfer = (string) Str::uuid();
            $data = [
                'user_id' => $user->id,
                'tanggal' => $tanggal ?? now(),
                'nominal' => $nominal,
                'transfer_code' => $kodeTransfer,
                'tipe_transfer' => 'buku_kas',
                'deskripsi' => $deskripsi,
            ];
            $transaksi = Transaksi::withoutEvents(fn (): array => [
                'keluar' => Transaksi::create($data + [
                    'buku_kas_id' => $bukuKasAsal->id,
                    'sumber_dana_id' => $sumberDanaAsal->id,
                    'jenis' => 'Transfer Pengeluaran',
                    'tujuan_buku_tabungan_id' => $bukuKasTujuan->id,
                ]),
                'masuk' => Transaksi::create($data + [
                    'buku_kas_id' => $bukuKasTujuan->id,
                    'sumber_dana_id' => $sumberDanaTujuan->id,
                    'jenis' => 'Transfer Pemasukan',
                    'asal_buku_tabungan_id' => $bukuKasAsal->id,
                ]),
            ]);

            $this->terapkanDampak($transaksi['keluar']);
            $this->terapkanDampak($transaksi['masuk']);

            return $transaksi;
        });
    }

    public function ubah(User $user, Transaksi $transaksi, array $data): Transaksi
    {
        // Normalisasi kunci lama dompet_id ke sumber_dana_id untuk kompatibilitas test lama.
        $data = $this->normalisasiKunciLama($data);

        $this->pastikanDapatMengelola($user, $transaksi);

        $proses = function () use ($user, $transaksi, $data): Transaksi {
            $terkunci = Transaksi::withoutGlobalScopes()->whereKey($transaksi->id)->lockForUpdate()->firstOrFail();
            $this->pastikanDapatMengelola($user, $terkunci);

            if ($terkunci->transfer_code) {
                return $this->ubahPasanganTransfer($user, $terkunci, $data);
            }

            return $this->ubahTransaksiBiasa($user, $terkunci, $data);
        };

        return DB::transactionLevel() > 0 ? $proses() : DB::transaction($proses);
    }

    public function hapus(User $user, Transaksi $transaksi): bool
    {
        $this->pastikanDapatMengelola($user, $transaksi);

        $proses = function () use ($user, $transaksi): bool {
            $query = $transaksi->transfer_code
                ? Transaksi::withoutGlobalScopes()->where('transfer_code', $transaksi->transfer_code)
                : Transaksi::withoutGlobalScopes()->whereKey($transaksi->id);
            $semua = $query->orderBy('id')->lockForUpdate()->get();

            foreach ($semua as $item) {
                $this->pastikanDapatMengelola($user, $item);
                $this->balikDampak($item);
            }

            // Transaksi penyesuaian saldo: hapus bekat detail auditnya agar FK
            // restrictOnDelete tidak menolak; snapshot riwayat pencocokan tetap ada.
            $detailPenyesuaian = $semua
                ->pluck('audit_saldo_dompet_detail_id')
                ->filter()
                ->unique();

            Transaksi::withoutEvents(function () use ($semua): void {
                foreach ($semua as $item) {
                    $item->delete();
                }
            });

            if ($detailPenyesuaian->isNotEmpty()) {
                AuditSaldoDompetDetail::withoutGlobalScopes()
                    ->whereKey($detailPenyesuaian->all())
                    ->delete();
            }

            return true;
        };

        return DB::transactionLevel() > 0 ? $proses() : DB::transaction($proses);
    }

    private function ubahTransaksiBiasa(User $user, Transaksi $terkunci, array $data): Transaksi
    {
        // Kunci tujuan tidak ada di tabel transaksi; buang agar update transaksi biasa tidak error kolom.
        unset($data['sumber_dana_id_tujuan']);

        $dataBaru = array_merge($terkunci->only([
            'buku_kas_id', 'sumber_dana_id', 'kategori_id', 'tanggal', 'nominal', 'jenis', 'deskripsi',
        ]), $data);
        $bukuKasBaru = $this->kunciSatu(BukuKas::class, $dataBaru['buku_kas_id']);
        $sumberDanaBaru = $this->kunciSatu(SumberDana::class, $dataBaru['sumber_dana_id']);

        $this->pastikanTujuanDapatDikelola($user, $bukuKasBaru, $sumberDanaBaru);
        $dataBaru['kategori_id'] = $this->kategoriId($dataBaru);

        // Pasangan kas dan kategori divalidasi ulang hanya ketika salah satunya berubah.
        if ((int) $dataBaru['buku_kas_id'] !== (int) $terkunci->buku_kas_id || $dataBaru['kategori_id'] !== ($terkunci->kategori_id === null ? null : (int) $terkunci->kategori_id)) {
            $this->pastikanKategoriValid($bukuKasBaru, $dataBaru['kategori_id'], $dataBaru['jenis']);
        }

        $this->balikDampak($terkunci);
        Transaksi::withoutEvents(fn () => $terkunci->update($dataBaru));
        $this->terapkanDampak($terkunci->fresh());

        return $terkunci->fresh();
    }

    private function ubahPasanganTransfer(User $user, Transaksi $transaksi, array $data): Transaksi
    {
        $pasangan = Transaksi::withoutGlobalScopes()
            ->where('transfer_code', $transaksi->transfer_code)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($pasangan->count() !== 2) {
            throw new RuntimeException('Pasangan transaksi transfer tidak lengkap.');
        }

        $keluar = $pasangan->firstWhere('jenis', 'Transfer Pengeluaran');
        $masuk = $pasangan->firstWhere('jenis', 'Transfer Pemasukan');

        if (! $keluar || ! $masuk || $keluar->tipe_transfer !== $masuk->tipe_transfer) {
            throw new RuntimeException('Pasangan transaksi transfer tidak valid.');
        }

        $tipeTransfer = $keluar->tipe_transfer ?: 'buku_kas';
        $nominal = (int) ($data['nominal'] ?? $keluar->nominal);

        if ($nominal <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal transfer harus lebih dari nol.']);
        }

        // Normalisasi kunci lama dompet_id agar pasangan transfer lama tetap dapat diubah.
        $data = $this->normalisasiKunciLama($data);

        $kasAsalId = (int) ($data['buku_kas_id'] ?? $keluar->buku_kas_id);
        $kasTujuanId = (int) ($tipeTransfer === 'buku_kas'
            ? ($data['buku_kas_id_tujuan'] ?? $masuk->buku_kas_id)
            : ($data['buku_kas_id'] ?? $masuk->buku_kas_id));
        $sumberDanaAsalId = (int) ($data['sumber_dana_id'] ?? $keluar->sumber_dana_id);
        $sumberDanaTujuanId = (int) ($tipeTransfer === 'dompet'
            ? ($data['sumber_dana_id_tujuan'] ?? $masuk->sumber_dana_id)
            : ($data['sumber_dana_id'] ?? $masuk->sumber_dana_id));

        if ($tipeTransfer === 'buku_kas' && $kasAsalId === $kasTujuanId) {
            throw ValidationException::withMessages(['buku_kas_id_tujuan' => 'Kas tujuan harus berbeda dari kas asal.']);
        }

        if ($tipeTransfer === 'dompet' && $sumberDanaAsalId === $sumberDanaTujuanId) {
            throw ValidationException::withMessages(['sumber_dana_id_tujuan' => 'Sumber dana tujuan harus berbeda dari sumber dana asal.']);
        }

        $kas = $this->kunciBanyak(BukuKas::class, array_unique([$kasAsalId, $kasTujuanId]));
        $sumberDana = $this->kunciBanyak(SumberDana::class, array_unique([$sumberDanaAsalId, $sumberDanaTujuanId]));

        foreach ([[$kasAsalId, $sumberDanaAsalId], [$kasTujuanId, $sumberDanaTujuanId]] as [$kasId, $sumberDanaId]) {
            $bukuKas = $kas->get($kasId);
            $sumberDanaTerpilih = $sumberDana->get($sumberDanaId);

            if (! $bukuKas || ! $sumberDanaTerpilih || $bukuKas->user_id !== $user->id) {
                throw new AuthorizationException('Sumber dana atau kas tidak dapat dikelola.');
            }

            $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDanaTerpilih);
        }

        foreach ($pasangan as $item) {
            $this->pastikanDapatMengelola($user, $item);
            $this->balikDampak($item);
        }

        foreach ($pasangan as $item) {
            $pengeluaran = $item->jenis === 'Transfer Pengeluaran';
            Transaksi::withoutEvents(fn () => $item->update([
                'buku_kas_id' => $pengeluaran ? $kasAsalId : $kasTujuanId,
                'sumber_dana_id' => $pengeluaran ? $sumberDanaAsalId : $sumberDanaTujuanId,
                'tujuan_buku_tabungan_id' => $tipeTransfer === 'buku_kas' && $pengeluaran ? $kasTujuanId : null,
                'asal_buku_tabungan_id' => $tipeTransfer === 'buku_kas' && ! $pengeluaran ? $kasAsalId : null,
                'nominal' => $nominal,
                'tanggal' => $data['tanggal'] ?? $item->tanggal,
                'deskripsi' => $data['deskripsi'] ?? $item->deskripsi,
            ]));
            $this->terapkanDampak($item->fresh());
        }

        return Transaksi::withoutGlobalScopes()->findOrFail($transaksi->id);
    }

    private function pastikanDapatMengelola(User $user, Transaksi $transaksi): void
    {
        if ($transaksi->user_id !== $user->id) {
            throw new AuthorizationException('Hanya pembuat transaksi yang dapat mengubah atau menghapus transaksi ini.');
        }

        $queryKas = BukuKas::withoutGlobalScopes()->whereKey($transaksi->buku_kas_id);
        $querySumberDana = SumberDana::withoutGlobalScopes()->withTrashed()->whereKey($transaksi->sumber_dana_id);
        if (DB::transactionLevel() > 0) {
            $queryKas->lockForUpdate();
            $querySumberDana->lockForUpdate();
        }
        $this->pastikanTujuanDapatDikelola($user, $queryKas->firstOrFail(), $querySumberDana->firstOrFail());
    }

    private function pastikanTujuanDapatDikelola(User $user, BukuKas $bukuKas, SumberDana $sumberDana): void
    {
        if (
            $sumberDana->user_id !== $user->id
            || $sumberDana->trashed()
            || ! $bukuKas->is_active
            || ! $sumberDana->is_active
            || ! $user->dapatMengelolaTransaksiPada($bukuKas)
            || ! $user->dapatMengelolaTransaksiPadaDompet($sumberDana)
        ) {
            throw new AuthorizationException('Transaksi tidak dapat dikelola.');
        }
    }

    private function pastikanKategoriValid(BukuKas $bukuKas, ?int $kategoriId, string $jenis): void
    {
        // Kategori bersifat opsional; transaksi tanpa kategori tetap sah.
        if ($kategoriId === null) {
            return;
        }

        $kategori = Kategori::withoutGlobalScopes()->find($kategoriId);

        if (! $kategori || ! $kategori->terhubungKe($bukuKas->id)) {
            throw ValidationException::withMessages([
                'kategori_id' => 'Kategori tidak terhubung ke kas yang dipilih.',
            ]);
        }

        if ($kategori->tipe !== $jenis) {
            throw ValidationException::withMessages([
                'kategori_id' => 'Tipe kategori tidak sesuai dengan jenis transaksi.',
            ]);
        }
    }

    private function pastikanKetentuanSaldoAwal(int $nominal, string $cara, ?int $asalId, array $caraValid): void
    {
        if ($nominal < 0) {
            throw ValidationException::withMessages(['nominal' => 'Saldo awal tidak boleh negatif.']);
        }

        if ($nominal > 0 && ! in_array($cara, $caraValid, true)) {
            throw ValidationException::withMessages(['cara_saldo_awal' => 'Cara memperoleh saldo tidak valid.']);
        }

        if ($nominal > 0 && ! $asalId) {
            throw ValidationException::withMessages(['asal_id' => 'Asal saldo wajib dipilih saat saldo awal lebih dari nol.']);
        }
    }

    private function balikDampak(Transaksi $transaksi): void
    {
        $this->ubahSaldoDampak($transaksi, -1);
    }

    private function terapkanDampak(Transaksi $transaksi): void
    {
        $this->ubahSaldoDampak($transaksi, 1);
    }

    private function ubahSaldoDampak(Transaksi $transaksi, int $arah): void
    {
        if (! $transaksi->pengaruhi_saldo) {
            return;
        }

        $dampak = $this->dampak($transaksi) * $arah;
        BukuKas::withoutGlobalScopes()->whereKey($transaksi->buku_kas_id)->increment('saldo', $dampak);

        if ($transaksi->tipe_transfer !== 'buku_kas') {
            SumberDana::withoutGlobalScopes()->withTrashed()->whereKey($transaksi->sumber_dana_id)->increment('saldo', $dampak);
        }
    }

    private function dampak(Transaksi $transaksi): int
    {
        return in_array($transaksi->jenis, ['Pengeluaran', 'Transfer Pengeluaran'], true)
            ? -$transaksi->nominal
            : $transaksi->nominal;
    }

    /** Memetakan kunci lama dompet_id ke sumber_dana_id hanya bila kunci lama ada. */
    private function normalisasiKunciLama(array $data): array
    {
        if (array_key_exists('dompet_id', $data)) {
            $data['sumber_dana_id'] ??= $data['dompet_id'];
            unset($data['dompet_id']);
        }
        if (array_key_exists('dompet_id_tujuan', $data)) {
            $data['sumber_dana_id_tujuan'] ??= $data['dompet_id_tujuan'];
            unset($data['dompet_id_tujuan']);
        }

        return $data;
    }

    private function kategoriId(array $data): ?int
    {
        return filled($data['kategori_id'] ?? null) ? (int) $data['kategori_id'] : null;
    }

    /** Mengambil satu model dengan lock for update, tanpa global scope. */
    private function kunciSatu(string $model, int $id): Model
    {
        return $model::withoutGlobalScopes()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** Mengambil beberapa model sekaligus dengan lock for update, diindeks berdasarkan id. */
    private function kunciBanyak(string $model, array $ids): Collection
    {
        return $model::withoutGlobalScopes()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /** Mengambil satu model milik pengguna yang aktif, opsional berdasarkan id atau penanda default. */
    private function ambilAktifMilikUser(string $model, User $user, ?int $id = null, bool $hanyaDefault = false): Model
    {
        $query = $model::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('is_active', true);
        if ($id !== null) {
            $query->whereKey($id);
        }
        if ($hanyaDefault) {
            $query->where('is_default', true);
        }

        return $query->firstOrFail();
    }

    /**
     * Membuat Buku Kas baru beserta transaksi saldo awal secara atomik.
     *
     * @param  string  $caraSaldoAwal  'pemasukan' atau 'transfer_kas'
     * @param  int|null  $asalId  ID sumber dana (untuk pemasukan) atau ID buku kas asal (untuk transfer)
     * @return array{buku_kas: BukuKas, transaksi: Transaksi|null}
     */
    public function buatBukuKasDenganSaldoAwal(
        User $user,
        array $dataBukuKas,
        string $caraSaldoAwal,
        ?int $asalId,
        int $nominal,
        ?string $deskripsi = null,
    ): array {
        abort_unless($user->dapatMembuatBukuKas(), 403);
        $this->pastikanKetentuanSaldoAwal($nominal, $caraSaldoAwal, $asalId, ['pemasukan', 'transfer_kas']);

        return DB::transaction(function () use ($user, $dataBukuKas, $caraSaldoAwal, $asalId, $nominal, $deskripsi): array {
            $bukuKas = BukuKas::create([
                'user_id' => $user->id,
                'nama_buku' => $dataBukuKas['nama_buku'],
                'is_tabungan' => $dataBukuKas['is_tabungan'] ?? false,
                'goal' => $dataBukuKas['goal'] ?? null,
                'tanggal_goal' => $dataBukuKas['tanggal_goal'] ?? null,
                'description' => $dataBukuKas['description'] ?? null,
                'saldo' => 0,
                'is_default' => ! $user->buku_kas()->aktif()->exists(),
            ]);

            $this->hubungkanKategoriKasBaru($user, $bukuKas, $dataBukuKas);

            $transaksi = $nominal > 0
                ? ($caraSaldoAwal === 'pemasukan'
                    ? $this->saldoAwalPemasukanKas($user, $bukuKas, $asalId, $nominal, $deskripsi)
                    : $this->saldoAwalTransferKas($user, $bukuKas, $asalId, $nominal, $deskripsi))
                : null;

            return ['buku_kas' => $bukuKas, 'transaksi' => $transaksi];
        });
    }

    /** Menghubungkan kategori ke kas baru sesuai pilihan pengguna. */
    private function hubungkanKategoriKasBaru(User $user, BukuKas $bukuKas, array $dataBukuKas): void
    {
        $kategoriService = app(KategoriService::class);
        $kategori = (array) ($dataBukuKas['kategori'] ?? []);
        if (! empty($kategori)) {
            $kategoriService->hubungkanKasKeKategori($bukuKas, $kategori);
        } elseif ((bool) ($dataBukuKas['hubungkan_kategori'] ?? false)) {
            $kategoriService->hubungkanSemuaKategoriPemilik($bukuKas);
        }
    }

    /** Saldo awal kas baru melalui pemasukan dari sumber dana milik pengguna. */
    private function saldoAwalPemasukanKas(User $user, BukuKas $bukuKas, ?int $asalId, int $nominal, ?string $deskripsi): Transaksi
    {
        /** @var SumberDana $sumberDana */
        $sumberDana = $this->ambilAktifMilikUser(SumberDana::class, $user, $asalId);
        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);

        return $this->buatSaldoAwal($user, $bukuKas, $sumberDana, $nominal, $deskripsi ?? 'Saldo awal kas baru (pemasukan)');
    }

    /** Saldo awal kas baru melalui transfer dari kas milik pengguna menggunakan sumber dana utama. */
    private function saldoAwalTransferKas(User $user, BukuKas $bukuKasBaru, ?int $asalId, int $nominal, ?string $deskripsi): Transaksi
    {
        /** @var BukuKas $bukuKasAsal */
        $bukuKasAsal = $this->ambilAktifMilikUser(BukuKas::class, $user, $asalId);

        if ($bukuKasAsal->is($bukuKasBaru)) {
            throw ValidationException::withMessages(['asal_id' => 'Kas asal harus berbeda dari kas baru.']);
        }

        /** @var SumberDana $sumberDana */
        $sumberDana = $this->ambilAktifMilikUser(SumberDana::class, $user, hanyaDefault: true);
        $this->pastikanTujuanDapatDikelola($user, $bukuKasAsal, $sumberDana);
        $this->pastikanTujuanDapatDikelola($user, $bukuKasBaru, $sumberDana);

        $transfer = $this->transferBukuKas(
            $user,
            $bukuKasAsal,
            $bukuKasBaru,
            $sumberDana,
            $sumberDana,
            $nominal,
            now(),
            $deskripsi ?? 'Saldo awal kas baru (transfer dari kas lain)',
        );

        return $transfer['masuk'];
    }

    /**
     * Membuat Sumber Dana baru beserta transaksi saldo awal secara atomik.
     *
     * @param  string  $caraSaldoAwal  'pemasukan' atau 'transfer_dompet'
     * @param  int|null  $asalId  ID buku kas (untuk pemasukan) atau ID sumber dana asal (untuk transfer)
     * @return array{sumber_dana: SumberDana, transaksi: Transaksi|null}
     */
    public function buatSumberDanaDenganSaldoAwal(
        User $user,
        ?SumberDana $sumberDana,
        array $dataSumberDana,
        string $caraSaldoAwal,
        ?int $asalId,
        int $nominal,
        ?string $deskripsi = null,
    ): array {
        abort_unless($user->dapatMembuatSumberDana(), 403);
        $this->pastikanKetentuanSaldoAwal($nominal, $caraSaldoAwal, $asalId, ['pemasukan', 'transfer_dompet']);

        return DB::transaction(function () use ($user, $sumberDana, $dataSumberDana, $caraSaldoAwal, $asalId, $nominal, $deskripsi): array {
            // Jika SumberDana belum dibuat (misalnya dipanggil langsung), buat baru
            if (! $sumberDana) {
                $sumberDana = SumberDana::create([
                    'user_id' => $user->id,
                    'nama_dompet' => $dataSumberDana['nama_dompet'],
                    'jenis' => $dataSumberDana['jenis'] ?? JenisSumberDana::Tunai->value,
                    'description' => $dataSumberDana['description'] ?? null,
                    'saldo' => 0,
                    'is_default' => ! $user->sumberDana()->aktif()->exists(),
                ]);
            }

            $transaksi = $nominal > 0
                ? ($caraSaldoAwal === 'pemasukan'
                    ? $this->saldoAwalPemasukanSumberDana($user, $sumberDana, $asalId, $nominal, $deskripsi)
                    : $this->saldoAwalTransferSumberDana($user, $sumberDana, $asalId, $nominal, $deskripsi))
                : null;

            return ['sumber_dana' => $sumberDana, 'transaksi' => $transaksi];
        });
    }

    /** Saldo awal sumber dana baru melalui pemasukan dari kas milik pengguna. */
    private function saldoAwalPemasukanSumberDana(User $user, SumberDana $sumberDana, ?int $asalId, int $nominal, ?string $deskripsi): Transaksi
    {
        /** @var BukuKas $bukuKas */
        $bukuKas = $this->ambilAktifMilikUser(BukuKas::class, $user, $asalId);
        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDana);

        return $this->buatSaldoAwal($user, $bukuKas, $sumberDana, $nominal, $deskripsi ?? 'Saldo awal sumber dana baru (pemasukan)');
    }

    /** Saldo awal sumber dana baru melalui transfer dari sumber dana milik pengguna menggunakan kas utama. */
    private function saldoAwalTransferSumberDana(User $user, SumberDana $sumberDanaBaru, ?int $asalId, int $nominal, ?string $deskripsi): Transaksi
    {
        /** @var SumberDana $sumberDanaAsal */
        $sumberDanaAsal = $this->ambilAktifMilikUser(SumberDana::class, $user, $asalId);

        if ($sumberDanaAsal->is($sumberDanaBaru)) {
            throw ValidationException::withMessages(['asal_id' => 'Sumber dana asal harus berbeda dari sumber dana baru.']);
        }

        /** @var BukuKas $bukuKas */
        $bukuKas = $this->ambilAktifMilikUser(BukuKas::class, $user, hanyaDefault: true);
        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDanaAsal);
        $this->pastikanTujuanDapatDikelola($user, $bukuKas, $sumberDanaBaru);

        $transfer = app(TransferDompetService::class)->transfer(
            $user,
            $sumberDanaAsal,
            $sumberDanaBaru,
            $bukuKas,
            $nominal,
            now(),
            $deskripsi ?? 'Saldo awal sumber dana baru (transfer dari sumber dana lain)',
        );

        return $transfer['masuk'];
    }
}
