<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HidesFromAdminNavigation;
use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\SumberDana;
use App\Models\Transaksi;
use App\Services\OpsiSelectCache;
use BackedEnum;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class Laporan extends Page
{
    use HidesFromAdminNavigation;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Laporan Kas';

    protected string $view = 'filament.pages.laporan';

    public string $periode = 'bulanan';

    public string $tanggalAcuan = '';

    public string $bulan = '';

    public int $tahun;

    public string $tanggalMulai = '';

    public string $tanggalSelesai = '';

    public string $bukuKasId = 'semua';

    public string $dompetId = 'semua';

    // Toggle laporan untuk menyertakan kas kolaborasi milik pengguna lain (default nonaktif, sama seperti dashboard).
    public bool $tampilkanKasKolaborasi = false;

    public string $tabLaporan = 'umum';

    public bool $laporanSiap = false;

    public function muatLaporan(): void
    {
        $this->laporanSiap = true;
    }

    public function getLabelPeriodeProperty(): string
    {
        return $this->labelPeriode(...$this->rentangTanggal());
    }

    public function getOpsiBukuKasProperty(): array
    {
        // Pilihan kas mengikuti toggle: kas kolaborasi hanya muncul bila toggle aktif.
        return $this->tampilkanKasKolaborasi
            ? Transaksi::opsiBukuKasDefault()
            : Transaksi::opsiBukuKasMilikSendiri();
    }

    /** Apakah pengguna menerima akses kolaborasi kas milik pengguna lain. */
    public function menerimaKolaborasiKas(): bool
    {
        return auth()->user()->menerimaKolaborasiKas();
    }

    public function updatedTampilkanKasKolaborasi(bool $aktif): void
    {
        // Kas kolaborasi yang sedang dipilih tidak lagi tersedia saat toggle dimatikan.
        if (! $aktif && $this->bukuKasId !== 'semua' && ! array_key_exists((int) $this->bukuKasId, Transaksi::opsiBukuKasMilikSendiri())) {
            $this->bukuKasId = 'semua';
        }
    }

    public function getOpsiSumberDanaProperty(): array
    {
        return OpsiSelectCache::ingat('sumber_dana', fn (): array => SumberDana::withTrashed()
            ->orderByDesc('is_default')
            ->orderBy('nama_dompet')
            ->get()
            ->mapWithKeys(fn (SumberDana $sumberDana): array => [
                $sumberDana->id => $sumberDana->nama_dompet.($sumberDana->trashed() ? ' (Dihapus)' : ''),
            ])
            ->all(), auth()->id(), 'dengan-terhapus');
    }

    public function mount(): void
    {
        $hariIni = now()->toDateString();
        $this->tanggalAcuan = $hariIni;
        $this->bulan = now()->format('m');
        $this->tahun = now()->year;
        $this->tanggalMulai = now()->startOfMonth()->toDateString();
        $this->tanggalSelesai = $hariIni;
    }

    public function pilihPeriode(string $periode): void
    {
        if (in_array($periode, ['harian', 'bulanan', 'tahunan', 'custom'], true)) {
            $this->periode = $periode;
        }
    }

    public function pilihTabLaporan(string $tab): void
    {
        if (in_array($tab, ['umum', 'kategori'], true)) {
            $this->tabLaporan = $tab;
        }
    }

    public function geserPeriode(int $arah): void
    {
        if (! in_array($arah, [-1, 1], true) || $this->periode === 'custom') {
            return;
        }

        if ($this->periode === 'harian') {
            $this->tanggalAcuan = CarbonImmutable::parse($this->tanggalAcuan)->addDays($arah)->toDateString();

            return;
        }

        if ($this->periode === 'tahunan') {
            $this->tahun += $arah;

            return;
        }

        $periode = CarbonImmutable::create($this->tahun, (int) $this->bulan, 1)->addMonths($arah);
        $this->bulan = $periode->format('m');
        $this->tahun = $periode->year;
    }

    /** @return array<string, mixed> */
    public function getDataLaporanProperty(): array
    {
        [$mulai, $selesai] = $this->rentangTanggal();
        $query = $this->queryTransaksi();
        $transaksiPeriode = (clone $query)
            ->with(['kategori:id,nama', 'buku_kas:id,nama_buku', 'dompet' => fn ($query) => $query->withTrashed(), 'utangPiutangDetail.utang_piutang'])
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->orderBy('tanggal')
            ->get();

        // Arus kas ringkasan memakai saringan yang sama dengan kategori di bawah.
        $transaksiArusKas = $transaksiPeriode->filter(fn (Transaksi $item): bool => $this->adalahArusKas($item));
        $pemasukan = $transaksiArusKas->whereIn('jenis', ['Pemasukan', 'Transfer Pemasukan'])->sum('nominal');
        $pengeluaran = $transaksiArusKas->whereIn('jenis', ['Pengeluaran', 'Transfer Pengeluaran'])->sum('nominal');
        $saldoSekarang = $this->dompetId !== 'semua'
            ? (int) Dompet::withTrashed()->whereKey($this->dompetId)->sum('saldo')
            : (int) BukuKas::withoutGlobalScopes()
                ->whereIn('id', $this->idBukuKasLaporan())
                ->sum('saldo');
        $setelahMulai = (clone $query)->where('tanggal', '>=', $mulai)->get();
        $perubahanSetelahMulai = $this->perubahanSaldo($setelahMulai);
        $saldoAwal = $saldoSekarang - $perubahanSetelahMulai;
        $perubahanPeriode = $this->perubahanSaldo($transaksiPeriode);

        return [
            'mulai' => $mulai,
            'selesai' => $selesai,
            'label' => $this->labelPeriode($mulai, $selesai),
            'saldoAwal' => $saldoAwal,
            'pemasukan' => $pemasukan,
            'pengeluaran' => $pengeluaran,
            'akumulasi' => $pemasukan - $pengeluaran,
            'saldoAkhir' => $saldoAwal + $perubahanPeriode,
            'kategoriPemasukan' => $this->ringkasanKategori($transaksiPeriode, 'Pemasukan'),
            'kategoriPengeluaran' => $this->ringkasanKategori($transaksiPeriode, 'Pengeluaran'),
            'rincianPemasukan' => $this->rincianKategori($transaksiPeriode, 'Pemasukan'),
            'rincianPengeluaran' => $this->rincianKategori($transaksiPeriode, 'Pengeluaran'),
            'transaksi' => $transaksiPeriode,
        ];
    }

    public function unduhPdf(): StreamedResponse
    {
        $data = $this->dataEkspor();
        $opsi = new Options;
        $opsi->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($opsi);
        $pdf->loadHtml(view('laporan.pdf', $data)->render());
        $pdf->setPaper('a4', 'landscape');
        $pdf->render();

        return response()->streamDownload(
            static fn () => print $pdf->output(),
            $this->namaFileLaporan('pdf'),
            ['Content-Type' => 'application/pdf']
        );
    }

    public function unduhExcel(): BinaryFileResponse
    {
        $data = $this->dataEkspor();
        $lokasi = tempnam(sys_get_temp_dir(), 'laporan-');
        $penulis = new Writer;
        $penulis->openToFile($lokasi);

        foreach ($this->barisExcel($data) as $baris) {
            $penulis->addRow(Row::fromValues($baris));
        }

        $penulis->close();

        return response()->download(
            $lokasi,
            $this->namaFileLaporan('xlsx'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend();
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function rentangTanggal(): array
    {
        $acuan = $this->tanggalAcuan ? CarbonImmutable::parse($this->tanggalAcuan) : CarbonImmutable::today();

        if ($this->periode === 'custom') {
            $mulai = $this->tanggalMulai ? CarbonImmutable::parse($this->tanggalMulai) : $acuan->startOfMonth();
            $selesai = $this->tanggalSelesai ? CarbonImmutable::parse($this->tanggalSelesai) : $acuan;

            if ($mulai->greaterThan($selesai)) {
                [$mulai, $selesai] = [$selesai, $mulai];
            }

            return [$mulai->startOfDay(), $selesai->endOfDay()];
        }

        return match ($this->periode) {
            'harian' => [$acuan->startOfDay(), $acuan->endOfDay()],
            'tahunan' => [CarbonImmutable::create($this->tahun)->startOfYear(), CarbonImmutable::create($this->tahun)->endOfYear()],
            default => [
                CarbonImmutable::create($this->tahun, (int) $this->bulan)->startOfMonth(),
                CarbonImmutable::create($this->tahun, (int) $this->bulan)->endOfMonth(),
            ],
        };
    }

    private function queryTransaksi(): Builder
    {
        return Transaksi::query()
            // Laporan dibatasi kas yang dihitung agar kas kolaborasi tidak ikut secara default.
            ->whereIn('buku_kas_id', $this->idBukuKasLaporan())
            // Kolom aktual adalah sumber_dana_id; dompetId hanya nama properti filter lama.
            ->when($this->dompetId !== 'semua', fn (Builder $q) => $q->where('sumber_dana_id', $this->dompetId));
    }

    /**
     * Kas yang dihitung laporan: kas milik sendiri, ditambah kas kolaborasi
     * milik pengguna lain hanya bila toggle aktif (sama seperti dashboard).
     *
     * @return array<int, int>
     */
    private function idBukuKasLaporan(): array
    {
        $pengguna = auth()->user();

        $idMilikSendiri = BukuKas::withoutGlobalScopes()
            ->where('user_id', $pengguna->id)
            ->pluck('id')
            ->all();

        $idKolaborasi = $this->tampilkanKasKolaborasi && $pengguna->menerimaKolaborasiKas()
            ? BukuKas::withoutGlobalScopes()
                ->where('user_id', '<>', $pengguna->id)
                ->whereHas('shares', fn (Builder $query) => $query->where('user_id', $pengguna->id)->aktif())
                ->pluck('id')
                ->all()
            : [];

        $idDiizinkan = [...$idMilikSendiri, ...$idKolaborasi];

        if ($this->bukuKasId !== 'semua') {
            return in_array((int) $this->bukuKasId, $idDiizinkan, true) ? [(int) $this->bukuKasId] : [];
        }

        return $idDiizinkan;
    }

    /**
     * Transaksi yang dihitung sebagai arus kas laporan: transaksi biasa yang
     * memengaruhi saldo, ditambah riwayat hasil impor tanpa pembaruan saldo
     * agar tetap terbaca di ringkasan dan kategori. Representasi Utang/Piutang
     * tidak punya batch impor sehingga tetap tersaring dan tidak menjadi arus
     * kas kedua; transfer sumber dana juga tetap tersaring seperti semula.
     * Saldo awal/akhir tidak memakai saringan ini, jadi tidak ikut bergeser.
     */
    private function adalahArusKas(Transaksi $item): bool
    {
        return $item->tipe_transfer !== 'dompet'
            && ($item->pengaruhi_saldo || $item->import_transaksi_id !== null);
    }

    private function perubahanSaldo(Collection $transaksi): int
    {
        return (int) $transaksi
            ->reject(fn (Transaksi $item): bool => ! $item->pengaruhi_saldo)
            ->sum(fn (Transaksi $item) => in_array($item->jenis, ['Pemasukan', 'Transfer Pemasukan'], true)
                ? $item->nominal
                : -$item->nominal);
    }

    /** @return array<int, array{nama: string, nominal: int, warna: string, persen: float}> */
    private function ringkasanKategori(Collection $transaksi, string $jenis): array
    {
        $jenisYangDipilih = $jenis === 'Pemasukan'
            ? ['Pemasukan', 'Transfer Pemasukan']
            : ['Pengeluaran', 'Transfer Pengeluaran'];
        $warna = $jenis === 'Pemasukan'
            ? ['#4f8f72', '#79aa91', '#a4c7b4', '#d0e3d8', '#2f6f53']
            : ['#be5b62', '#d47b80', '#e4a1a5', '#f0c5c7', '#9e4149'];
        $ringkasan = $transaksi->filter(fn (Transaksi $item): bool => $this->adalahArusKas($item))
            ->whereIn('jenis', $jenisYangDipilih)
            ->groupBy(fn (Transaksi $item): string => $item->namaKategoriLaporan())
            ->map(fn (Collection $items, string $nama) => ['nama' => $nama, 'nominal' => (int) $items->sum('nominal')])
            ->sortByDesc('nominal')
            ->values();
        $total = max(1, (int) $ringkasan->sum('nominal'));

        return $ringkasan->map(fn (array $item, int $index) => [
            ...$item,
            'warna' => $warna[$index % count($warna)],
            'persen' => ($item['nominal'] / $total) * 100,
        ])->all();
    }

    /** @return array<int, array{nama: string, nominal: int, transaksi: Collection<int, Transaksi>}> */
    private function rincianKategori(Collection $transaksi, string $jenis): array
    {
        $jenisYangDipilih = $jenis === 'Pemasukan'
            ? ['Pemasukan', 'Transfer Pemasukan']
            : ['Pengeluaran', 'Transfer Pengeluaran'];

        return $transaksi
            ->filter(fn (Transaksi $item): bool => $this->adalahArusKas($item))
            ->whereIn('jenis', $jenisYangDipilih)
            ->groupBy(fn (Transaksi $item): string => $item->namaKategoriLaporan())
            ->map(fn (Collection $items, string $nama): array => [
                'nama' => $nama,
                'nominal' => (int) $items->sum('nominal'),
                'transaksi' => $items->sortBy('tanggal')->values(),
            ])
            ->sortByDesc('nominal')
            ->values()
            ->all();
    }

    private function labelPeriode(CarbonImmutable $mulai, CarbonImmutable $selesai): string
    {
        return match ($this->periode) {
            'harian' => $mulai->locale('id')->translatedFormat('d F Y'),
            'bulanan' => $mulai->locale('id')->translatedFormat('F Y'),
            'tahunan' => $mulai->format('Y'),
            default => $mulai->locale('id')->translatedFormat('d M Y').' – '.$selesai->locale('id')->translatedFormat('d M Y'),
        };
    }

    /** @return array{laporan: array<string, mixed>, namaBuku: string, namaDompet: string, tipePeriode: string} */
    private function dataEkspor(): array
    {
        return [
            'laporan' => $this->dataLaporan,
            'namaBuku' => $this->bukuKasId === 'semua'
                ? 'Semua Kas'
                : BukuKas::withoutGlobalScopes()->whereIn('id', $this->idBukuKasLaporan())->findOrFail($this->bukuKasId)->nama_buku,
            'namaDompet' => $this->dompetId === 'semua'
                ? 'Semua Sumber Dana'
                : Dompet::withTrashed()->findOrFail($this->dompetId)->nama_dompet,
            'tipePeriode' => Str::headline($this->periode),
        ];
    }

    /** @param array{laporan: array<string, mixed>, namaBuku: string, namaDompet: string, tipePeriode: string} $data */
    private function barisExcel(array $data): array
    {
        $laporan = $data['laporan'];
        $baris = [
            ['LAPORAN KAS'],
            ['Kas', $data['namaBuku']],
            // Label ekspor memakai sumber dana; kunci namaDompet dipertahankan untuk kompatibilitas.
            ['Sumber Dana', $data['namaDompet']],
            ['Tipe Periode', $data['tipePeriode']],
            ['Periode', $laporan['label']],
            [],
            ['RINGKASAN'],
            ['Saldo Awal', $laporan['saldoAwal']],
            ['Pemasukan', $laporan['pemasukan']],
            ['Pengeluaran', $laporan['pengeluaran']],
            ['Akumulasi', $laporan['akumulasi']],
            ['Saldo Akhir', $laporan['saldoAkhir']],
            [],
            ['RINCIAN TRANSAKSI'],
            ['Tanggal', 'Kas', 'Sumber Dana', 'Jenis', 'Kategori', 'Deskripsi', 'Nominal'],
        ];

        foreach ($laporan['transaksi'] as $transaksi) {
            $baris[] = [
                CarbonImmutable::parse($transaksi->tanggal)->format('d/m/Y H:i'),
                $transaksi->buku_kas?->nama_buku ?? '-',
                $transaksi->labelDompetUntuk(auth()->user()),
                $transaksi->labelAktivitas() ?? $transaksi->jenis,
                $transaksi->namaKategoriLaporan(),
                $transaksi->deskripsi ?? '',
                $transaksi->nominal,
            ];
        }

        return $baris;
    }

    private function namaFileLaporan(string $ekstensi): string
    {
        [$mulai, $selesai] = $this->rentangTanggal();

        return sprintf(
            'laporan-%s-%s-%s.%s',
            $this->periode,
            $mulai->format('Ymd'),
            $selesai->format('Ymd'),
            $ekstensi
        );
    }
}
