<?php

namespace App\Filament\Resources\BukuKasResource\Pages;

use App\Filament\Resources\BukuKasResource;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Services\KategoriService;
use App\Services\TransaksiService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateBukuKas extends CreateRecord
{
    protected static string $resource = BukuKasResource::class;

    public bool $hubungkanKategoriKasBaru = false;

    /** @var array<int, int> */
    public array $kategoriKasBaru = [];

    // Data saldo awal untuk diproses di afterCreate
    public ?string $caraSaldoAwal = null;
    public ?int $asalId = null;
    public int $saldoAwal = 0;
    public string $deskripsiSaldoAwal = 'Kas baru dibuat';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = Auth::id();
        // Pilihan ini bukan kolom kas, jadi disimpan sementara sampai kas selesai dibuat.
        $kategori = (array) ($data['kategori'] ?? []);
        if (empty($kategori) && (bool) ($data['hubungkan_kategori'] ?? false)) {
            $this->kategoriKasBaru = Kategori::withoutGlobalScopes()
                ->where('user_id', Auth::id())
                ->pluck('id')
                ->all();
        } else {
            $this->kategoriKasBaru = array_values(array_map('intval', $kategori));
        }
        $this->hubungkanKategoriKasBaru = ! empty($this->kategoriKasBaru);

        // Simpan data saldo awal untuk diproses di afterCreate
        $this->caraSaldoAwal = $data['cara_saldo_awal'] ?? null;
        $this->asalId = $data['asal_id'] ?? null;
        $this->saldoAwal = (int) ($data['saldo'] ?? 0);
        $this->deskripsiSaldoAwal = $data['description'] ?? 'Kas baru dibuat';

        // Unset field yang bukan kolom buku_kas (kecuali saldo yang perlu default 0)
        unset($data['kategori'], $data['hubungkan_kategori'], $data['aktifkan_di_semua_kategori'], $data['cara_saldo_awal'], $data['asal_id']);
        $data['saldo'] = 0; // Default 0, akan diupdate oleh transaksi

        return $data;
    }

    protected function afterCreate(): void
    {
        if (! empty($this->kategoriKasBaru)) {
            app(KategoriService::class)->hubungkanKasKeKategori($this->record, $this->kategoriKasBaru);
        }

        // Proses saldo awal melalui service atomik
        if ($this->saldoAwal > 0 && $this->caraSaldoAwal && $this->asalId) {
            $service = app(TransaksiService::class);
            $user = Auth::user();

            if ($this->caraSaldoAwal === 'pemasukan') {
                // Pemasukan baru: catat transaksi pemasukan ke buku kas, saldo bertambah di sumber dana
                $sumberDana = SumberDana::withoutGlobalScopes()
                    ->whereKey($this->asalId)
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->firstOrFail();

                $service->buatSaldoAwal(
                    $user,
                    $this->record,
                    $sumberDana,
                    $this->saldoAwal,
                    $this->deskripsiSaldoAwal
                );
            } elseif ($this->caraSaldoAwal === 'transfer_kas') {
                // Transfer dari kas lain: pindahkan saldo dari kas asal ke buku kas baru
                $bukuKasAsal = \App\Models\BukuKas::withoutGlobalScopes()
                    ->whereKey($this->asalId)
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->firstOrFail();

                if ($bukuKasAsal->is($this->record)) {
                    throw ValidationException::withMessages(['asal_id' => 'Kas asal harus berbeda dari kas baru.']);
                }

                // Gunakan sumber dana utama user untuk transfer kas
                $sumberDana = SumberDana::withoutGlobalScopes()
                    ->where('user_id', $user->id)
                    ->where('is_default', true)
                    ->where('is_active', true)
                    ->firstOrFail();

                $service->pastikanTujuanDapatDikelola($user, $bukuKasAsal, $sumberDana);
                $service->pastikanTujuanDapatDikelola($user, $this->record, $sumberDana);

                $service->transferBukuKas(
                    $user,
                    $bukuKasAsal,
                    $this->record,
                    $sumberDana,
                    $sumberDana,
                    $this->saldoAwal,
                    now(),
                    $this->deskripsiSaldoAwal
                );
            }
        }
    }
}
