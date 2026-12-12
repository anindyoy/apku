<?php

namespace App\Filament\Forms;

use App\Models\BukuKas;
use App\Models\SumberDana;
use App\Enums\JenisSumberDana;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\Rule;

class SumberDanaFormSchema
{
    /** @return array<int, string> */
    public static function opsiBukuKas(): array
    {
        $userId = auth()->id();
        if (! $userId) {
            return [];
        }

        return BukuKas::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('nama_buku')
            ->get()
            ->mapWithKeys(fn (BukuKas $kas): array => [
                $kas->id => $kas->nama_buku,
            ])
            ->all();
    }

    /** @return array<int, string> */
    public static function opsiSumberDanaAsal(): array
    {
        $userId = auth()->id();
        if (! $userId) {
            return [];
        }

        return SumberDana::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('nama_dompet')
            ->get()
            ->mapWithKeys(fn (SumberDana $sd): array => [
                $sd->id => $sd->nama_dompet,
            ])
            ->all();
    }

    /** @return array<int, mixed> */
    public static function fields(): array
    {
        return [
            TextInput::make('nama_dompet')
                ->label('Nama sumber dana')
                ->helperText('Tempat uang Anda disimpan, misalnya uang tunai, rekening bank, atau saldo e-wallet.')
                ->required()
                ->maxLength(50)
                ->rules(fn (?SumberDana $record): array => [
                    Rule::unique('sumber_dana', 'nama_dompet')
                        ->where('user_id', auth()->id())
                        ->whereNull('deleted_at')
                        ->ignore($record?->id),
                ])
                // Komentar kode boleh menyebut nama kolom; placeholder UI memakai sumber dana.
                ->placeholder('Contoh: Tunai di rumah, BCA, GoPay'),

            Select::make('jenis')
                ->label('Jenis sumber dana')
                ->options([
                    JenisSumberDana::Tunai->value => 'Tunai',
                    JenisSumberDana::Rekening->value => 'Rekening bank',
                    JenisSumberDana::EWallet->value => 'E-wallet',
                    JenisSumberDana::Lainnya->value => 'Lainnya',
                ])
                ->default(JenisSumberDana::Tunai->value)
                ->required(),

            KomponenNominal::terapkan(
                TextInput::make('saldo')
                    ->label('Saldo')
                    ->default(0)
                    // Saldo hanya dapat diisi saat membuat baru; saat mengubah data saldo dinonaktifkan
                    // agar perubahan saldo selalu tercatat melalui Cocokkan Saldo.
                    ->required(fn (?SumberDana $record): bool => $record === null)
                    ->disabled(fn (?SumberDana $record): bool => $record !== null)
                    ->helperText(fn (?SumberDana $record): ?string => $record !== null
                        ? 'Saldo tidak dapat diubah di sini. Gunakan Cocokkan saldo untuk menyesuaikan saldo dengan uang yang benar-benar Anda miliki.'
                        : null)
                    ->numeric()
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                        $saldo = (int) KomponenNominal::bersihkanKeInteger($state);
                        $set('cara_saldo_awal', $saldo > 0 ? 'pemasukan' : null);
                        $set('asal_id', $saldo > 0 ? null : null);
                    })
            ),

            // Pilihan cara memperoleh saldo awal (hanya tampil saat membuat baru dengan saldo > 0)
            // Saat mengubah data, saldo diperbarui langsung tanpa transaksi saldo awal.
            Radio::make('cara_saldo_awal')
                ->label('Cara memperoleh saldo awal')
                ->options([
                    'pemasukan' => 'Pemasukan baru',
                    'transfer_dompet' => 'Pindahkan dari sumber dana lain',
                ])
                ->default('pemasukan')
                ->live()
                ->visible(fn (?SumberDana $record, Get $get): bool => $record === null
                    && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->required(fn (?SumberDana $record, Get $get): bool => $record === null
                    && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->columnSpanFull()
                ->helperText('Pilih sumber saldo awal untuk sumber dana baru.'),

            // Pilih sumber dana asal untuk transfer atau buku kas untuk pemasukan
            Select::make('asal_id')
                ->label(fn (Get $get): string => $get('cara_saldo_awal') === 'transfer_dompet' ? 'Sumber dana asal' : 'Buku kas penerima')
                ->options(fn (Get $get): array => $get('cara_saldo_awal') === 'transfer_dompet'
                    ? static::opsiSumberDanaAsal()
                    : static::opsiBukuKas())
                ->visible(fn (?SumberDana $record, Get $get): bool => $record === null
                    && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->required(fn (?SumberDana $record, Get $get): bool => $record === null
                    && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->default(fn (?SumberDana $record, Get $get): ?int =>
                    ($record !== null || (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) === 0)
                        ? null
                        : ($get('cara_saldo_awal') === 'transfer_dompet'
                            ? (static::opsiSumberDanaAsal() ? array_key_first(static::opsiSumberDanaAsal()) : null)
                            : (static::opsiBukuKas() ? array_key_first(static::opsiBukuKas()) : null)))
                ->helperText(fn (Get $get): string => $get('cara_saldo_awal') === 'transfer_dompet'
                    ? 'Pilih sumber dana asal yang saldonya akan dipindahkan ke sumber dana baru.'
                    : 'Pilih buku kas yang akan menerima pencatatan pemasukan saldo awal.'),

            TextInput::make('description')
                ->label('Deskripsi')
                ->maxLength(200)
                ->placeholder('Catatan tambahan (maks. 200 karakter)'),
        ];
    }
}
