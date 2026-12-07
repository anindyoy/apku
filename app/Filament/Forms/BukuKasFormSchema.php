<?php

namespace App\Filament\Forms;

use App\Models\BukuKas;
use App\Models\Kategori;
use App\Models\SumberDana;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use App\Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class BukuKasFormSchema
{
    /** @return array<int, string> */
    public static function opsiKategori(?BukuKas $record = null): array
    {
        $userId = $record?->user_id ?? auth()->id();
        if (! $userId) {
            return [];
        }

        return Kategori::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->orderBy('nama')
            ->get()
            ->mapWithKeys(fn (Kategori $kategori): array => [
                $kategori->id => $kategori->nama.' ('.$kategori->tipe.')',
            ])
            ->all();
    }

    /** @return array<int, string> */
    public static function opsiSumberDana(): array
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

    /** @return array<int, string> */
    public static function opsiBukuKasAsal(): array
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

    /** @return array<int, mixed> */
    public static function fields(): array
    {
        return [
            TextInput::make('nama_buku')
                ->required()
                ->rules(fn (?BukuKas $record): array => [
                    Rule::unique('buku_kas', 'nama_buku')
                        ->where('user_id', auth()->id())
                        ->ignore($record?->id),
                ])
                ->maxLength(50)
                ->placeholder('Contoh: Kas Pribadi, Kas Rumah Tangga, Kas Usaha'),

            Radio::make('is_tabungan')
                ->label('Tipe Kas')
                ->boolean('Kas Tabungan', 'Kas Biasa')
                ->default(false)
                ->live()
                ->disabled(fn (): bool => ! auth()->user()?->masaAktifBerlaku())
                ->helperText(fn (): string => auth()->user()?->masaAktifBerlaku()
                    ? 'Kas Tabungan punya target dan tenggat.'
                    : 'Fitur Kas Tabungan hanya untuk pengguna Premium.')
                ->rules([
                    function (?BukuKas $record): \Closure {
                        return function (string $attribute, $value, \Closure $fail) use ($record): void {
                            $user = auth()->user();
                            $isTabungan = (bool) $value;
                            if ($isTabungan && ! $user?->masaAktifBerlaku()) {
                                $fail('Fitur Kas Tabungan hanya untuk pengguna Premium.');
                            }
                            if ($record && (bool) $record->is_tabungan !== $isTabungan && ! $user?->masaAktifBerlaku()) {
                                $fail('Hanya pengguna Premium yang dapat mengubah tipe kas.');
                            }
                        };
                    },
                ]),

            KomponenNominal::terapkan(
                TextInput::make('goal')
                    ->label('Target nominal')
                    ->placeholder('Contoh: 10.000.000')
                    ->nullable()
                    ->disabled(fn (): bool => ! auth()->user()?->masaAktifBerlaku())
                    ->visible(fn (Get $get): bool => (bool) $get('is_tabungan'))
                    ->dehydratedWhenHidden()
                    ->rules([
                        function (?BukuKas $record): \Closure {
                            return function (string $attribute, $value, \Closure $fail) use ($record): void {
                                $user = auth()->user();
                                $valInt = filled($value) ? KomponenNominal::bersihkanKeInteger($value) : null;
                                $oldInt = $record?->goal !== null ? (int) $record->goal : null;
                                $berubah = $valInt !== $oldInt;

                                if (filled($value) && $valInt < 10000 && (! $record || $berubah)) {
                                    $fail('Target nominal minimal bernilai 10000.');
                                }

                                if ($berubah && ! $user?->masaAktifBerlaku()) {
                                    $fail('Hanya pengguna Premium yang dapat mengubah target kas tabungan.');
                                }
                            };
                        },
                    ])
            ),

            DatePicker::make('tanggal_goal')
                ->label('Tenggat waktu')
                ->placeholder('Pilih tenggat waktu')
                ->nullable()
                ->disabled(fn (): bool => ! auth()->user()?->masaAktifBerlaku())
                ->visible(fn (Get $get): bool => (bool) $get('is_tabungan'))
                ->dehydratedWhenHidden()
                ->rules([
                    function (?BukuKas $record): \Closure {
                        return function (string $attribute, $value, \Closure $fail) use ($record): void {
                            $user = auth()->user();
                            $valStr = filled($value) ? Carbon::parse($value)->format('Y-m-d') : null;
                            $oldStr = $record?->tanggal_goal ? Carbon::parse($record->tanggal_goal)->format('Y-m-d') : null;
                            if ($valStr !== $oldStr && ! $user?->masaAktifBerlaku()) {
                                $fail('Hanya pengguna Premium yang dapat mengubah tenggat waktu kas tabungan.');
                                return;
                            }
                            if (filled($valStr)) {
                                $tanggal = Carbon::parse($valStr)->startOfDay();
                                $tanggalLama = $record?->tanggal_goal ? Carbon::parse($record->tanggal_goal)->startOfDay() : null;
                                if (($tanggalLama === null || ! $tanggal->equalTo($tanggalLama)) && $tanggal->lessThan(today())) {
                                    $fail('Tenggat waktu harus hari ini atau setelahnya.');
                                }
                            }
                        };
                    },
                ]),

            KomponenNominal::terapkan(
                TextInput::make('saldo')
                    ->required()
                    ->placeholder('Contoh: 500.000')
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, $state): void {
                        $saldo = (int) KomponenNominal::bersihkanKeInteger($state);
                        $set('cara_saldo_awal', $saldo > 0 ? 'pemasukan' : null);
                        // Biarkan default asal_id menangani nilai (pertama sumber dana untuk pemasukan)
                    })
            ),

            // Pilihan cara memperoleh saldo awal (hanya tampil saat saldo > 0 dan membuat kas baru)
            Radio::make('cara_saldo_awal')
                ->label('Cara memperoleh saldo awal')
                ->options([
                    'pemasukan' => 'Pemasukan baru',
                    'transfer_kas' => 'Pindahkan dari kas lain',
                ])
                ->default('pemasukan')
                ->live()
                ->visible(fn (Get $get, ?BukuKas $record): bool => $record === null && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->required(fn (Get $get, ?BukuKas $record): bool => $record === null && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->columnSpanFull()
                ->helperText('Pilih sumber saldo awal untuk kas baru.'),

            // Pilih sumber dana untuk pemasukan
            Select::make('asal_id')
                ->label(fn (Get $get): string => $get('cara_saldo_awal') === 'transfer_kas' ? 'Kas asal' : 'Sumber dana penerima')
                ->options(fn (Get $get): array => $get('cara_saldo_awal') === 'transfer_kas'
                    ? static::opsiBukuKasAsal()
                    : static::opsiSumberDana())
                ->visible(fn (Get $get, ?BukuKas $record): bool => $record === null && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->required(fn (Get $get, ?BukuKas $record): bool => $record === null && (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) > 0)
                ->default(fn (Get $get): ?int =>
                    (int) KomponenNominal::bersihkanKeInteger($get('saldo') ?? 0) === 0
                        ? null
                        : ($get('cara_saldo_awal') === 'transfer_kas'
                            ? (static::opsiBukuKasAsal() ? array_key_first(static::opsiBukuKasAsal()) : null)
                            : (static::opsiSumberDana() ? array_key_first(static::opsiSumberDana()) : null))
                )
                ->helperText(fn (Get $get): string => $get('cara_saldo_awal') === 'transfer_kas'
                    ? 'Pilih kas asal yang saldonya akan dipindahkan ke kas baru.'
                    : 'Pilih sumber dana yang akan menerima pencatatan pemasukan saldo awal.'),

            TextInput::make('description')
                ->maxLength(200)
                ->default(null)
                ->placeholder('Catatan singkat tentang buku kas ini (maks. 200 karakter)'),

            // Kompatibilitas mundur untuk aksi yang mengirimkan parameter hubungkan_kategori
            Hidden::make('hubungkan_kategori')
                ->default(false)
                ->visible(fn (?BukuKas $record): bool => $record === null)
                ->dehydrated(),

            Checkbox::make('aktifkan_di_semua_kategori')
                ->label('Aktifkan di semua kategori')
                ->dehydrated(false)
                ->live()
                ->default(false)
                ->visible(fn (?BukuKas $record): bool => static::opsiKategori($record) !== [])
                ->afterStateUpdated(function (mixed $state, Set $set, ?BukuKas $record): void {
                    $opsi = static::opsiKategori($record);
                    $set('kategori', (bool) $state ? array_keys($opsi) : []);
                })
                ->columnSpanFull(),

            CheckboxList::make('kategori')
                ->label('Kategori')
                ->options(fn (?BukuKas $record): array => static::opsiKategori($record))
                ->helperText('Pilih kategori yang dapat digunakan pada transaksi kas ini. Hubungan kategori dapat diubah di Setting > Kategori.')
                ->default([])
                ->live()
                ->columns(fn (CheckboxList $component): array|int => count($component->getOptions()) > 5 ? ['default' => 1, 'sm' => 2] : 1)
                ->visible(fn (?BukuKas $record): bool => static::opsiKategori($record) !== [])
                ->afterStateUpdated(function (?array $state, Set $set, ?BukuKas $record): void {
                    $opsi = static::opsiKategori($record);
                    $opsiKeys = array_map('strval', array_keys($opsi));
                    $terpilih = array_map('strval', (array) ($state ?? []));

                    $semuaTerpilih = ! empty($opsiKeys) && count(array_intersect($opsiKeys, $terpilih)) === count($opsiKeys);

                    $set('aktifkan_di_semua_kategori', $semuaTerpilih);
                })
                ->columnSpanFull(),
        ];
    }
}
