<?php

namespace App\Models;

use App\Filament\Forms\KomponenNominal;
use App\Models\Scopes\UserScope;
use App\Models\SumberDana;
use App\Observers\UtangPiutangObserver;
use Database\Factories\UtangPiutangFactory;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
// use Filament\Support\Enums\MaxWidth; // Removed for Filament v5
use Filament\Actions\DeleteAction;
use App\Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[ScopedBy([UserScope::class])]
#[ObservedBy([UtangPiutangObserver::class])]
class UtangPiutang extends Model
{
    /** @use HasFactory<UtangPiutangFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $table = 'utang_piutang';

    protected static function booted(): void
    {
        // Lengkapi Sumber Dana default pengguna bila belum diisi.
        static::creating(function (UtangPiutang $utangPiutang): void {
            if ($utangPiutang->sumber_dana_id) {
                return;
            }

            $utangPiutang->sumber_dana_id = SumberDana::withoutGlobalScopes()
                ->where('user_id', $utangPiutang->user_id)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('id');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sumberDana()
    {
        return $this->belongsTo(SumberDana::class, 'sumber_dana_id');
    }

    public function utang_piutang_detail()
    {
        return $this->hasMany(UtangPiutangDetail::class);
    }

    public static function tableActions()
    {
        return [
            Action::make('Detail')
                ->tooltip('Lihat detail')
                ->icon('heroicon-o-magnifying-glass')
                ->url(
                    fn (?Model $record): string => $record->tipe == 'utang'
                        ? url('/app/utangs/'.$record->code.'/detail')
                        : url('/app/piutangs/'.$record->code.'/detail')
                ),

            DeleteAction::make()
                ->label('Hapus')
                ->icon('heroicon-o-trash')
                ->tooltip('Hapus'),
        ];
    }

    public static function tableColumns()
    {
        return [
            // TextColumn::make('id'),

            IconColumn::make('status')
                ->tooltip(fn ($record) => $record->nominal <= 0 ? 'Selesai' : 'Belum selesai')
                ->getStateUsing(fn ($record) => $record->nominal <= 0 ? 'selesai' : 'belum')
                ->icon(fn (string $state): string => match ($state) {
                    'selesai' => 'heroicon-o-check-circle',
                    'belum' => 'heroicon-o-x-circle',
                })
                ->color(fn (string $state): string => match ($state) {
                    'selesai' => 'success',
                    'belum' => 'warning',
                }),

            TextColumn::make('created_at')
                ->date('d M Y')
                ->label('Tanggal')
                ->description(
                    fn ($record) => 'Pembaruan terakhir: '.date(
                        'd M Y, H:i',
                        strtotime($record->last_activity_date)
                    )
                ),

            TextColumn::make('kepada')
                ->description(
                    fn ($record) => $record->tempo ? ('Jatuh tempo: '.date('d M Y', strtotime($record->tempo))) : null
                )
                ->searchable(),

            TextColumn::make('deskripsi')->wrap(),

            TextColumn::make('nominal')
                ->numeric()
                ->prefix('Rp '),
        ];
    }

    public static function stat($data)
    {
        return [
            Stat::make(
                'Total '.ucfirst($data->first()?->tipe),
                'Rp '.number_format($data->sum('nominal'))
            ),
        ];
    }

    public static function formSchema()
    {
        return [
            TextInput::make('kepada')->required(),
            KomponenNominal::terapkan(
                TextInput::make('nominal')
                    ->required()
                    ->minValue(1)
                    ->placeholder('Contoh: 50.000')
            ),

            DatePicker::make('created_at')
                ->default(now())
                ->maxDate(now())
                ->label('Tanggal')
                ->native(false)
                ->closeOnDateSelection(),

            Toggle::make('jatuh_tempo')
                ->dehydrated(false)
                ->live(),

            DatePicker::make('tempo')
                ->minDate(now()->addDay())
                ->required()
                ->native(false)
                ->closeOnDateSelection()
                ->visible(fn ($get) => $get('jatuh_tempo')),

            Textarea::make('deskripsi'),
        ];
    }

    public static function headerActions($tipe)
    {
        return [
            CreateAction::make()
                ->hidden(auth()->user()->isAdmin())
                ->mutateFormDataUsing(function (array $data) use ($tipe): array {
                    $data['user_id'] = auth()->id();
                    $data['code'] = uniqid();
                    $data['tipe'] = $tipe;
                    unset($data['nominal']);

                    return $data;
                })
                ->after(function ($record, Action $action) {
                    $data = $action->getRawData();
                    UtangPiutangDetail::create([
                        'utang_piutang_id' => $record->id,
                        'nominal' => KomponenNominal::bersihkanKeInteger($data['nominal']),
                        'tipe' => 'tambah',
                        'deskripsi' => $data['deskripsi'] ?? '',
                        'created_at' => $record->created_at,
                    ]);
                })
                ->modalWidth('md'),
        ];
    }

    /*
    SCOPES
    */
    public function scopeUtang($query)
    {
        return $query->whereTipe('utang');
    }

    public function scopePiutang($query)
    {
        return $query->whereTipe('piutang');
    }

    public function scopeselectRawNominalAndLastActivityDate($query)
    {
        return $query->select(
            '*',

            DB::raw('(
            SELECT
                   SUM(CASE WHEN tipe = "tambah" THEN nominal ELSE 0 END) -
                   SUM(CASE WHEN tipe = "kurang" THEN nominal ELSE 0 END)
            FROM utang_piutang_detail
            WHERE utang_piutang_id = utang_piutang.id
        ) as nominal'),

            DB::raw('(
            SELECT created_at
            FROM utang_piutang_detail
            WHERE utang_piutang_id = utang_piutang.id
            ORDER BY created_at DESC
            LIMIT 1
        ) as last_activity_date')
        )
            ->orderby('last_activity_date', 'desc');
    }
}
