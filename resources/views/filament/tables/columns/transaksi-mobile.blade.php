@php
    $record = $getRecord();
    $warna = \App\Filament\Resources\TransaksiResource::getWarnaTipeTransaksi($record->jenis, $record->tipe_transfer, $record);
    $jenis = $record->labelAktivitas() ?? $record->jenis;

    // Label utama transfer disederhanakan: "Transfer Kas" / "Transfer Sumber Dana" agar tidak muncul "Transfer Pengeluaran".
    if (str_starts_with($record->jenis, 'Transfer')) {
        $jenis = $record->tipe_transfer === 'dompet' ? 'Transfer Sumber Dana' : 'Transfer Kas';
    }

    $saldoKasAkhir = $record->saldo;
    $saldoSumberDanaAkhir = $record->saldo_dompet;

    // Menentukan apakah transaksi transfer dan rincian asal-tujuan
    $isTransfer = str_starts_with($record->jenis, 'Transfer');
    $transferDetail = null;
    if ($isTransfer) {
        if ($record->tipe_transfer === 'dompet') {
            // Transfer antar sumber dana
            $pasangan = $record->transfer_code ? $record->pasanganTransfer : collect([$record]);
            $asal = $pasangan->firstWhere('jenis', 'Transfer Pengeluaran');
            $tujuan = $pasangan->firstWhere('jenis', 'Transfer Pemasukan');
            $asalNama = $asal?->labelSumberDanaUntuk(auth()->user()) ?? '—';
            $tujuanNama = $tujuan?->labelSumberDanaUntuk(auth()->user()) ?? '—';
            $transferDetail = $asalNama . ' → ' . $tujuanNama;
        } else {
            // Transfer antar kas
            $asal = $record->jenis === 'Transfer Pengeluaran' ? $record->buku_kas : $record->asal_buku_tabungan;
            $tujuan = $record->jenis === 'Transfer Pemasukan' ? $record->buku_kas : $record->tujuan_buku_tabungan;
            $asalNama = $asal?->nama_buku ?? '—';
            $tujuanNama = $tujuan?->nama_buku ?? '—';
            $transferDetail = $asalNama . ' → ' . $tujuanNama;
        }
    }
    $tanggalFormatted = date('d M Y, H:i', strtotime($record->tanggal));

    // Atribut kas dan sumber dana hanya tampil untuk transaksi biasa.
    // Kartu transfer cukup menampilkan asal → tujuan di baris kedua.
    $namaKas = $record->buku_kas?->nama_buku ?? '—';
    $namaSumberDana = $record->sumber_dana_id
        ? $record->labelSumberDanaUntuk(auth()->user())
        : '—';
    $atributKasSumberDana = 'Kas: ' . $namaKas . ' • Sumber dana: ' . $namaSumberDana;

    // Pembeda transaksi pada kas kolaborasi dan keterangan pencatatnya, selaras tampilan desktop.
    $kasKolaborasi = \App\Filament\Resources\TransaksiResource::adalahTransaksiKasKolaborasi($record);
    $keteranganPencatat = \App\Filament\Resources\TransaksiResource::keteranganPencatat($record);
@endphp

<div
    class="transaction-mobile-summary px-3 py-2.5"
    data-transaksi-mobile
    data-tone="{{ $warna }}">
    {{-- Header --}}
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span class="text-sm font-semibold leading-5 text-gray-900 dark:text-white">
                    {{ $jenis }}
                </span>
                @if ($kasKolaborasi)
                    {{-- Badge pembeda transaksi kas kolaborasi --}}
                    <span
                        class="transaction-mobile-collab-badge inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold leading-4"
                        data-kas-kolaborasi>
                        <x-heroicon-o-users class="h-3 w-3 shrink-0" aria-hidden="true" />
                        Kas kolaborasi
                    </span>
                @endif
            </div>
        </div>

        <div class="shrink-0 text-right">
            <div class="text-[15px] font-bold leading-5 text-gray-900 dark:text-white">
                Rp {{ number_format((float) $record->nominal, 0, ',', '.') }}
            </div>
        </div>
    </div>

    {{-- Detail Transfer / Kategori & Tanggal --}}
    <div class="mt-1 text-[11px] leading-4 text-gray-500 dark:text-gray-400">
        @if ($isTransfer && $transferDetail)
            {{-- Transfer: jenis sudah tampil di baris atas, baris ini cukup asal → tujuan + tanggal --}}
            {{ $transferDetail }} | {{ $tanggalFormatted }}
        @else
            {{-- Non-transfer: Tampilkan kategori + tanggal --}}
            <span class="font-medium text-gray-600 dark:text-gray-300">
                {{ \App\Filament\Resources\TransaksiResource::getKategoriLabel($record) ?: 'Tanpa kategori' }}
            </span>
            <span class="text-gray-300 dark:text-gray-600 mx-1.5">•</span>
            <span>{{ $tanggalFormatted }}</span>
        @endif
    </div>

    {{-- Atribut kas dan sumber dana, disembunyikan untuk transfer --}}
    @if (! $isTransfer)
        <div class="mt-0.5 text-[11px] leading-4 text-gray-500 dark:text-gray-400">
            {{ $atributKasSumberDana }}
        </div>
    @endif

    {{-- Keterangan pencatat untuk transaksi kolaborasi yang dicatat pengguna lain --}}
    @if ($keteranganPencatat)
        <div class="mt-0.5 text-[11px] leading-4 text-gray-500 dark:text-gray-400">
            {{ $keteranganPencatat }}
        </div>
    @endif

    {{-- Deskripsi --}}
    @if ($record->deskripsi)
        <div class="mt-1">
            <div class="text-xs font-medium leading-3 tracking-wide text-gray-400 dark:text-gray-500">
                Deskripsi:
            </div>

            <div class="text-xs leading-4 text-gray-700 dark:text-gray-300">
                {{ $record->deskripsi }}
            </div>
        </div>
    @endif

    {{-- Saldo --}}
    @if ($filterKasAktif && !$isTransfer && $record->tipe_transfer !== 'dompet')
        <div class="mt-1.5 flex items-center justify-between gap-2 border-t border-gray-200/70 pt-1.5 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400">
                Saldo Kas
            </span>

            <span class="text-[11px] font-semibold text-gray-800 dark:text-gray-200">
                Rp {{ number_format((float) $saldoKasAkhir, 0, ',', '.') }}
            </span>
        </div>
    @elseif ($filterSumberDanaAktif && !$isTransfer)
        <div class="mt-1.5 flex items-center justify-between gap-2 border-t border-gray-200/70 pt-1.5 dark:border-gray-700">
            <span class="text-[10px] text-gray-500 dark:text-gray-400">
                Saldo Sumber Dana
            </span>

            <span class="text-[11px] font-semibold text-gray-800 dark:text-gray-200">
                Rp {{ number_format((float) $saldoSumberDanaAkhir, 0, ',', '.') }}
            </span>
        </div>
    @endif
</div>
