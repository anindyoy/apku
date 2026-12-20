<?php

namespace App\Filament\Resources\ShareBukuResource\Pages;

use App\Filament\Resources\ShareBukuResource;
use App\Models\ShareBuku;
use App\Notifications\BukuDibagikan;
use App\Services\BuatKolaborasiKas;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Exceptions\Halt;

class ListShareBukus extends ListRecords
{
    protected static string $resource = ShareBukuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->mutateFormDataUsing(function (array $data): array {
                    // Layanan memisahkan alur kolaborator terdaftar dan undangan belum terdaftar.
                    if (! BuatKolaborasiKas::proses($data, $this->getMountedActionSchema()->getStatePath().'.user_id')) {
                        // Undangan tersimpan; hentikan pembuatan share_buku tanpa rollback.
                        throw new Halt;
                    }

                    $data['invited_by_user_id'] = auth()->id();

                    return $data;
                })
                ->after(function (ShareBuku $record): void {
                    $record->user?->notify(new BukuDibagikan($record));
                }),
        ];
    }
}
