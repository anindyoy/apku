<?php

namespace App\Models;

use App\Filament\Forms\KomponenNominal;
use App\Filament\Forms\SelectKasDanSumberDana;
use App\Models\UtangPiutang;
use App\Services\UtangPiutangSaldoService;
use Illuminate\Database\Eloquent\Model;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use App\Filament\Forms\Components\DateTimePicker;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UtangPiutangDetail extends Model
{
    /** @use HasFactory<\Database\Factories\UtangPiutangDetailFactory> */
    use HasFactory;
    protected $guarded = [];
    protected $table = 'utang_piutang_detail';

    protected static function booted(): void
    {
        // Sumber Dana detail mengikuti induk bila tidak dipilih pengguna.
        static::creating(function (UtangPiutangDetail $detail): void {
            if ($detail->sumber_dana_id) {
                return;
            }

            $detail->sumber_dana_id = UtangPiutang::withoutGlobalScopes()
                ->whereKey($detail->utang_piutang_id)
                ->value('sumber_dana_id');
        });
    }

    public function utang_piutang()
    {
        return $this->belongsTo(UtangPiutang::class);
    }

    public function sumberDana()
    {
        return $this->belongsTo(SumberDana::class, 'sumber_dana_id');
    }

    public function transaksiRepresentasi()
    {
        return $this->hasOne(Transaksi::class, 'utang_piutang_detail_id');
    }

    /** Kelompok sumber aktivitas untuk filter daftar Transaksi. */
    public function tipeAktivitas(): ?string
    {
        $this->loadMissing('utang_piutang');

        return in_array($this->utang_piutang?->tipe, ['utang', 'piutang'], true)
            ? $this->utang_piutang->tipe
            : null;
    }

    /** Empat label aktivitas yang tampil pada daftar Transaksi. */
    public function labelAktivitas(): string
    {
        $tipeInduk = $this->tipeAktivitas();

        return match (true) {
            $tipeInduk === 'utang' && $this->tipe === 'tambah' => 'Utang',
            $tipeInduk === 'utang' && $this->tipe === 'kurang' => 'Pembayaran Utang',
            $tipeInduk === 'piutang' && $this->tipe === 'tambah' => 'Piutang',
            $tipeInduk === 'piutang' && $this->tipe === 'kurang' => 'Pembayaran Piutang',
            default => 'Utang/Piutang',
        };
    }

    public function scopeKurang($query)
    {
        return $query->whereTipe('kurang');
    }

    public function scopeTambah($query)
    {
        return $query->whereTipe('tambah');
    }

    public static function form()
    {
        return [
            KomponenNominal::terapkan(
                TextInput::make('nominal')
                    ->required()
                    ->minValue(1)
                    ->placeholder('Contoh: 50.000')
            ),

            SelectKasDanSumberDana::terapkan(
                Select::make('sumber_dana_id')
                    ->label('Sumber Dana')
                    ->options(fn (): array => UtangPiutang::opsiSumberDana())
                    ->default(fn () => auth()->user()?->idSumberDanaUtama())
                    ->required()
                    ->native(false)
            ),

            TextInput::make('deskripsi'),

            DateTimePicker::make('created_at')
                ->required()
                ->seconds(false)
                ->native(false)
                ->closeOnDateSelection()
                ->default(now())
                ->displayFormat('d M Y, H:i')
                ->maxDate(now()),
        ];
    }

    public static function action($data, $record, $tipe)
    {
        $data['utang_piutang_id'] = $record;
        $data['tipe'] = $tipe;
        $data['nominal'] = KomponenNominal::bersihkanKeInteger($data['nominal']);

        // Terapkan dampak saldo melalui service agar satu jalur perubahan saldo.
        app(UtangPiutangSaldoService::class)->terapkanDetail(self::create($data));

        $text = $tipe == 'tambah' ? 'Berhasil tambah piutang' : 'Berhasil bayar piutang';

        return Notification::make()
            ->title($text)
            ->success()
            ->send();
    }
}
