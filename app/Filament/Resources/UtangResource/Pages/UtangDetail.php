<?php

namespace App\Filament\Resources\UtangResource\Pages;

use App\Filament\Forms\KomponenNominal;
use App\Filament\Forms\SelectKasDanSumberDana;
use App\Filament\Resources\UtangResource;
use App\Filament\Widgets\UtangPiutangDetailOverview;
use App\Models\UtangPiutang;
use App\Models\UtangPiutangDetail as DataModel;
use App\Models\UtangPiutangDetail as ModelsUtangPiutangDetail;
use App\Services\UtangPiutangSaldoService;
use Filament\Actions\Action;
use Filament\Actions\Action as ActionsAction;
use Filament\Actions\DeleteAction;
use App\Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

class UtangDetail extends Page implements HasTable
{
    use ExposesTableToWidgets, InteractsWithTable;

    protected static string $resource = UtangResource::class;

    protected string $view = 'filament.resources.utang-resource.pages.utang-detail';

    public $code;

    public $parent;

    public $activeTab;

    public function mount($record)
    {
        $this->code = $record;
        $this->parent = UtangPiutang::whereCode($this->code)->first();
    }

    public function getHeaderWidgets(): array
    {
        if (! $this->parent) {
            return [];
        }

        return [
            UtangPiutangDetailOverview::make([
                'record' => $this->parent->id,
            ]),
        ];
    }

    protected function getHeaderActions(): array
    {
        $utang = $this->parent;

        // If parent is null, return empty array
        if (! $utang) {
            return [];
        }

        $utang_detail = $utang->utang_piutang_detail->first() ?? null;

        // If no detail found, return empty array
        if (! $utang_detail) {
            return [];
        }

        return [
            ActionsAction::make('ubah')
                ->fillForm(fn (): array => [
                    'kepada' => $utang->kepada,
                    'sumber_dana_id' => $utang->sumber_dana_id,
                    'created_at' => $utang->created_at,
                    'jatuh_tempo' => $utang->tempo ? true : false,
                    'tempo' => $utang->tempo,
                    'nominal' => $utang_detail->nominal,
                    'deskripsi' => $utang->deskripsi,
                ])
                ->modalWidth('md')
                ->form(UtangPiutang::formSchema())
                ->action(function ($data) use ($utang_detail, $utang): void {
                    DB::transaction(function () use ($data, $utang_detail, $utang) {
                        $utang->kepada = $data['kepada'];
                        $utang->sumber_dana_id = $data['sumber_dana_id'];
                        $utang->created_at = $data['created_at'];
                        $utang->tempo = $data['tempo'] ?? null;
                        $utang->deskripsi = $data['deskripsi'];
                        $utang->save();

                        // Saldo ikut disesuaikan bila nominal atau Sumber Dana berubah.
                        app(UtangPiutangSaldoService::class)->ubahDetail($utang_detail, [
                            'nominal' => KomponenNominal::bersihkanKeInteger($data['nominal']),
                            'created_at' => $data['created_at'],
                            'sumber_dana_id' => $data['sumber_dana_id'],
                        ], auth()->user());

                        // Seluruh representasi mengikuti nama pihak pada data induk.
                        app(UtangPiutangSaldoService::class)->perbaruiInduk($utang);

                        Notification::make()
                            ->title('Berhasil mengubah data')
                            ->success()
                            ->send();
                    });
                }),

            ActionsAction::make('hapus')
                ->color('danger')
                ->requiresConfirmation()
                ->action(function () {
                    $tipe = $this->parent->tipe;
                    // Pembalikan dampak saldo seluruh detail dilakukan sebelum data dihapus.
                    app(UtangPiutangSaldoService::class)->hapusInduk($this->parent);
                    redirect(url('/app/'.$tipe.'s'));
                    Notification::make()
                        ->title('Berhasil menghapus data')
                        ->success()
                        ->send();
                })
                ->icon('heroicon-m-trash'),
        ];
    }

    public function getTitle(): string|Htmlable
    {
        if (! $this->parent) {
            return 'Detail Utang/Piutang';
        }

        $data = $this->parent;

        return ucfirst($data->tipe).' kepada '.$data->kepada;
    }

    public function getSubheading(): ?string
    {
        if (! $this->parent || ! $this->parent->tempo) {
            return null;
        }

        return 'Jatuh tempo: '.date('d M Y', strtotime($this->parent->tempo));
    }

    public function table(Table $table)
    {
        $utang = $this->parent;

        // If parent is null, return empty query
        if (! $utang) {
            return $table->query(DataModel::where('id', 0));
        }

        return $table
            ->headerActions([
                Action::make('tambah')
                    ->label('Tambah Piutang')
                    ->modalWidth('md')
                    ->hidden(auth()->user()->isAdmin())
                    ->action(
                        fn ($data) => ModelsUtangPiutangDetail::action($data, $utang->id, 'tambah')
                    )
                    ->icon('heroicon-o-plus-circle')
                    ->model(ModelsUtangPiutangDetail::class)
                    ->form(ModelsUtangPiutangDetail::form()),

                Action::make('kurang')
                    ->label('Piutang dibayar')
                    ->modalWidth('md')
                    ->hidden(auth()->user()->isAdmin())
                    ->action(
                        fn ($data) => ModelsUtangPiutangDetail::action($data, $utang->id, 'kurang')
                    )
                    ->color('success')
                    ->icon('heroicon-o-minus-circle')
                    ->model(ModelsUtangPiutangDetail::class)
                    ->form(ModelsUtangPiutangDetail::form()),
            ])
            ->query(
                DataModel::whereUtangPiutangId($utang->id)
                    ->selectRaw(
                        "*, SUM(CASE WHEN tipe = 'kurang' THEN -nominal ELSE nominal END) OVER (ORDER BY created_at) as running_balance"
                    )
                    ->latest()
            )
            ->actions([
                Action::make('ubah')
                    ->hiddenLabel()
                    ->tooltip('Ubah')
                    ->modalHeading(
                        fn ($record) => 'Ubah '
                            .ucfirst($utang->tipe)
                            .' '
                            .(ucfirst($record->tipe) == 'tambah' ? 'Ditambah' : 'Dibayar')
                    )
                    ->icon('heroicon-o-pencil')
                    ->modalWidth('md')
                    ->fillForm(fn ($record): array => [
                        'created_at' => $record->created_at,
                        'nominal' => $record->nominal,
                        'sumber_dana_id' => $record->sumber_dana_id,
                        'deskripsi' => $record->deskripsi,
                    ])
                    ->form([
                        KomponenNominal::terapkan(
                            TextInput::make('nominal')
                                ->required()
                                ->minValue(1)
                                ->placeholder('Contoh: 500.000')
                        ),

                        SelectKasDanSumberDana::terapkan(
                            Select::make('sumber_dana_id')
                                ->label('Sumber Dana')
                                ->options(fn (): array => UtangPiutang::opsiSumberDana())
                                ->required()
                                ->native(false)
                        ),

                        DatePicker::make('created_at')
                            ->default(now())
                            ->maxDate(now())
                            ->label('Tanggal')
                            ->native(false)
                            ->closeOnDateSelection(),

                        Textarea::make('deskripsi'),
                    ])
                    ->action(function ($record, $data) {
                        // Saldo lama dibalikkan lalu dampak baru diterapkan.
                        app(UtangPiutangSaldoService::class)->ubahDetail($record, [
                            'nominal' => KomponenNominal::bersihkanKeInteger($data['nominal']),
                            'created_at' => $data['created_at'],
                            'sumber_dana_id' => $data['sumber_dana_id'],
                            'deskripsi' => $data['deskripsi'],
                        ], auth()->user());

                        if ($record->id == $this->parent->utang_piutang_detail->first()->id) {
                            $this->parent->created_at = $data['created_at'];
                            $this->parent->save();
                        }

                        Notification::make()
                            ->title('Berhasil mengubah data')
                            ->success()
                            ->send();
                    })
                    ->hidden(auth()->user()->isAdmin()),

                DeleteAction::make()
                    ->hiddenLabel()
                    ->tooltip('Hapus')
                    ->action(function ($record) {
                        // Pembalikan saldo dilakukan sebelum detail dihapus.
                        app(UtangPiutangSaldoService::class)->hapusDetail($record);

                        Notification::make()
                            ->title('Berhasil menghapus data')
                            ->success()
                            ->send();
                    })
                    ->hidden(auth()->user()->isAdmin()),
            ])
            ->columns([
                IconColumn::make('tipe')
                    ->tooltip(fn (string $state): string => match ($state) {
                        'tambah' => 'Ditambah',
                        'kurang' => 'Dibayar',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'tambah' => 'heroicon-o-plus-circle',
                        'kurang' => 'heroicon-o-minus-circle',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'tambah' => 'success',
                        'kurang' => 'danger',
                    }),

                TextColumn::make('created_at')->date('d M Y, H:i')
                    ->label('Tanggal'),

                TextColumn::make('nominal')
                    ->numeric()
                    ->prefix('Rp '),

                TextColumn::make('sumberDana.nama_dompet')
                    ->label('Sumber Dana')
                    ->placeholder('-'),

                TextColumn::make('deskripsi')->wrap(),

                TextColumn::make('running_balance')
                    ->label('Sisa')
                    ->numeric()
                    ->prefix('Rp '),
            ]);
    }
}
