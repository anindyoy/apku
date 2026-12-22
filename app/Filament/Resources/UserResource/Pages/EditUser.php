<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Kunci di sisi server: email, masa aktif, tipe akun, dan waktu
        // verifikasi tidak boleh berubah lewat halaman edit pengguna,
        // termasuk bila nilai form dimanipulasi dari sisi klien.
        unset($data['email'], $data['masa_aktif'], $data['type'], $data['email_verified_at']);

        return $data;
    }
}
