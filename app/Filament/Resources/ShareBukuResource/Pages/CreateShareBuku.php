<?php

namespace App\Filament\Resources\ShareBukuResource\Pages;

use App\Filament\Resources\ShareBukuResource;
use App\Models\ShareBuku;
use App\Notifications\BukuDibagikan;
use App\Services\BuatKolaborasiKas;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;

class CreateShareBuku extends CreateRecord
{
    protected static string $resource = ShareBukuResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Layanan memisahkan alur kolaborator terdaftar dan undangan belum terdaftar.
        if (! BuatKolaborasiKas::proses($data)) {
            // Undangan tersimpan; hentikan pembuatan share_buku tanpa rollback.
            throw new Halt;
        }

        $data['invited_by_user_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->user?->notify(new BukuDibagikan($this->record));
    }
}
