<?php

namespace App\Filament\Resources\BukuKasResource\Pages;

use App\Filament\Concerns\CachesResourceListRecords;
use App\Filament\Resources\BukuKasResource;
use App\Models\BukuKas;
use App\Models\Dompet;
use App\Models\Kategori;
use App\Models\SumberDana;
use App\Services\DashboardCache;
use App\Services\KategoriService;
use App\Services\KuotaAkun;
use App\Services\TransaksiService;
use Filament\Actions;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class ListBukuKas extends ListRecords
{
    use CachesResourceListRecords;

    protected static string $resource = BukuKasResource::class;

    public bool $hubungkanKategoriKasBaru = false;

    /** @var array<int, int> */
    public array $kategoriKasBaru = [];

    // Properti untuk menyimpan data saldo awal dari form
    public ?string $caraSaldoAwal = null;
    public ?int $asalId = null;
    public int $saldoAwal = 0;
    public ?string $deskripsiSaldoAwal = null;

    public function getSubheading(): Htmlable
    {
        return KuotaAkun::kas(auth()->user());
    }

    protected function resourceListCacheSection(): string
    {
        return 'kas';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pengaturanTampilan')
                ->label('Pengaturan tampilan')
                ->icon('heroicon-o-adjustments-horizontal')
                ->modalHeading('Pengaturan tampilan kas')
                ->modalSubmitActionLabel('Simpan pengaturan')
                ->modalWidth('md')
                ->form(fn (): array => [
                    Toggle::make('hitung_tabungan_di_total')
                        ->label('Hitung saldo tabungan ke total saldo kas')
                        ->helperText('Aktif: saldo kas tabungan diikutsertakan dalam kalkulasi total saldo kas di dashboard. Nonaktif: total saldo kas hanya menghitung kas biasa.'),
                ])
                ->fillForm(fn (): array => ['hitung_tabungan_di_total' => auth()->user()->hitungTabunganDiTotal()])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $user->forceFill(['hitung_tabungan_di_total' => (bool) $data['hitung_tabungan_di_total']])->save();
                    Notification::make()->title('Pengaturan kas disimpan')->success()->send();
                }),

            Actions\CreateAction::make()
                ->modalDescription(fn (): string => KuotaAkun::teksKas(auth()->user()))
                ->visible(fn (): bool => auth()->user()->dapatMembuatBukuKas())
                ->before(function (): void {
                    abort_unless(auth()->user()->dapatMembuatBukuKas(), 403);
                })
                ->mutateFormDataUsing(function (array $data): array {
                    $data['user_id'] = auth()->id();
                    $data['is_default'] = ! auth()->user()->buku_kas()->aktif()->exists();
                    // Pilihan ini bukan kolom kas, jadi disimpan sementara sampai kas selesai dibuat.
                    $kategori = (array) ($data['kategori'] ?? []);
                    if (empty($kategori) && (bool) ($data['hubungkan_kategori'] ?? false)) {
                        $this->kategoriKasBaru = Kategori::withoutGlobalScopes()
                            ->where('user_id', auth()->id())
                            ->pluck('id')
                            ->all();
                    } else {
                        $this->kategoriKasBaru = array_values(array_map('intval', $kategori));
                    }
                    $this->hubungkanKategoriKasBaru = ! empty($this->kategoriKasBaru);

                    // Simpan data saldo awal untuk diproses di after()
                    $this->caraSaldoAwal = $data['cara_saldo_awal'] ?? null;
                    $this->asalId = $data['asal_id'] ?? null;
                    $this->saldoAwal = (int) ($data['saldo'] ?? 0);
                    $this->deskripsiSaldoAwal = $data['description'] ?? 'Kas baru dibuat';

                    // Unset field yang bukan kolom buku_kas (kecuali saldo yang perlu default 0)
                    unset($data['kategori'], $data['hubungkan_kategori'], $data['aktifkan_di_semua_kategori'], $data['cara_saldo_awal'], $data['asal_id']);
                    $data['saldo'] = 0; // Default 0, akan diupdate oleh transaksi

                    return $data;
                })
                ->after(function ($record): void {
                    if (! empty($this->kategoriKasBaru)) {
                        app(KategoriService::class)->hubungkanKasKeKategori($record, $this->kategoriKasBaru);
                    }

                    // Proses saldo awal melalui service atomik
                    if ($this->saldoAwal > 0 && $this->caraSaldoAwal && $this->asalId) {
                        $service = app(TransaksiService::class);
                        $user = auth()->user();

                        if ($this->caraSaldoAwal === 'pemasukan') {
                            // Pemasukan baru: catat transaksi pemasukan ke buku kas, saldo bertambah di sumber dana
                            $sumberDana = SumberDana::withoutGlobalScopes()
                                ->whereKey($this->asalId)
                                ->where('user_id', $user->id)
                                ->where('is_active', true)
                                ->firstOrFail();

                            $service->buatSaldoAwal(
                                $user,
                                $record,
                                $sumberDana,
                                $this->saldoAwal,
                                $this->deskripsiSaldoAwal
                            );
                        } elseif ($this->caraSaldoAwal === 'transfer_kas') {
                            // Transfer dari kas lain: pindahkan saldo dari kas asal ke buku kas baru
                            $bukuKasAsal = BukuKas::withoutGlobalScopes()
                                ->whereKey($this->asalId)
                                ->where('user_id', $user->id)
                                ->where('is_active', true)
                                ->firstOrFail();

                            if ($bukuKasAsal->is($record)) {
                                throw ValidationException::withMessages(['asal_id' => 'Kas asal harus berbeda dari kas baru.']);
                            }

                            // Gunakan sumber dana utama user untuk transfer kas
                            $sumberDana = SumberDana::withoutGlobalScopes()
                                ->where('user_id', $user->id)
                                ->where('is_default', true)
                                ->where('is_active', true)
                                ->firstOrFail();

                            $service->pastikanTujuanDapatDikelola($user, $bukuKasAsal, $sumberDana);
                            $service->pastikanTujuanDapatDikelola($user, $record, $sumberDana);

                            $service->transferBukuKas(
                                $user,
                                $bukuKasAsal,
                                $record,
                                $sumberDana,
                                $sumberDana,
                                $this->saldoAwal,
                                now(),
                                $this->deskripsiSaldoAwal
                            );
                        }
                    } elseif ($this->saldoAwal > 0) {
                        // Fallback: gunakan sumber dana default (untuk kompatibilitas jika form tidak mengirim cara_saldo_awal)
                        $dompet = \App\Models\Dompet::findOrFail(auth()->user()->idDompetUtama());
                        app(TransaksiService::class)->buatSaldoAwal(
                            auth()->user(),
                            $record,
                            $dompet,
                            $this->saldoAwal,
                            $this->deskripsiSaldoAwal,
                        );
                    }
                }),
        ];
    }
}
