<?php

namespace App\Filament\Resources\SumberDanaResource\Pages;

use App\Filament\Concerns\CachesResourceListRecords;
use App\Filament\Concerns\HasAuditSaldoAction;
use App\Filament\Resources\AuditSaldoDompetResource;
use App\Filament\Resources\SumberDanaResource;
use App\Services\KuotaAkun;
use App\Services\TransaksiService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class ListSumberDana extends ListRecords
{
    use CachesResourceListRecords;
    use HasAuditSaldoAction;

    protected static string $resource = SumberDanaResource::class;

    // Properti untuk menyimpan data saldo awal dari form
    public ?string $caraSaldoAwal = null;
    public ?int $asalId = null;
    public int $saldoAwal = 0;
    public ?string $deskripsiSaldoAwal = null;
    public ?array $dataSumberDana = null;

    public function getSubheading(): Htmlable
    {
        return KuotaAkun::sumberDana(auth()->user());
    }

    protected function resourceListCacheSection(): string
    {
        return 'sumber_dana';
    }

    public function table(Table $table): Table
    {
        return $table
            ->contentGrid(fn (): array => [
                'default' => 2,
                'md' => 2,
                'xl' => ($this->getFilteredTableQuery()?->count() ?? 0) >= 3 ? 3 : 2,
            ])
            ->pushRecordActions([$this->auditSaldoAction()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->auditSaldoAction(),
            Action::make('riwayatAudit')
                ->label('Riwayat pencocokan')
                ->icon('heroicon-o-clock')
                ->url(AuditSaldoDompetResource::getUrl()),
            CreateAction::make()
                ->modalDescription(fn (): string => KuotaAkun::teksSumberDana(auth()->user()))
                ->visible(fn (): bool => auth()->user()->dapatMembuatSumberDana())
                ->before(fn () => abort_unless(auth()->user()->dapatMembuatSumberDana(), 403))
                ->mutateFormDataUsing(function (array $data): array {
                    $data['user_id'] = auth()->id();
                    $data['is_default'] = ! auth()->user()->sumberDana()->aktif()->exists();

                    // Simpan data saldo awal dan data sumber dana untuk diproses di after()
                    $this->caraSaldoAwal = $data['cara_saldo_awal'] ?? null;
                    $this->asalId = $data['asal_id'] ?? null;
                    $this->saldoAwal = (int) ($data['saldo'] ?? 0);
                    $this->deskripsiSaldoAwal = $data['description'] ?? 'Sumber dana baru dibuat';
                    // Simpan data sumber dana lengkap untuk service atomik
                    $this->dataSumberDana = [
                        'nama_dompet' => $data['nama_dompet'],
                        'jenis' => $data['jenis'] ?? \App\Enums\JenisSumberDana::Tunai->value,
                        'description' => $data['description'] ?? null,
                    ];

                    // Unset field yang bukan kolom sumber_dana (kecuali saldo yang perlu default 0)
                    unset($data['cara_saldo_awal'], $data['asal_id']);
                    $data['saldo'] = 0; // Default 0, akan diupdate oleh transaksi

                    return $data;
                })
                ->after(function ($record): void {
                    // Proses saldo awal melalui service atomik
                    if ($this->saldoAwal > 0 && $this->caraSaldoAwal && $this->asalId) {
                        app(TransaksiService::class)->buatSumberDanaDenganSaldoAwal(
                            auth()->user(),
                            $record, // SumberDana yang sudah dibuat
                            $this->dataSumberDana, // Data sumber dana lengkap dari form
                            $this->caraSaldoAwal,
                            $this->asalId,
                            $this->saldoAwal,
                            $this->deskripsiSaldoAwal,
                        );
                    } elseif ($this->saldoAwal > 0) {
                        // Fallback: gunakan buku kas default (untuk kompatibilitas jika form tidak mengirim cara_saldo_awal)
                        $bukuKas = \App\Models\BukuKas::withoutGlobalScopes()
                            ->where('user_id', auth()->id())
                            ->where('is_default', true)
                            ->where('is_active', true)
                            ->firstOrFail();
                        app(TransaksiService::class)->buatSaldoAwal(
                            auth()->user(),
                            $bukuKas,
                            $record,
                            $this->saldoAwal,
                            $this->deskripsiSaldoAwal,
                        );
                    }

                    // Reset saldo ke 0 karena sudah ditangani transaksi
                    $record->update(['saldo' => 0]);
                }),
        ];
    }
}
