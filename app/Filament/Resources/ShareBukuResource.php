<?php

namespace App\Filament\Resources;

use App\Filament\Clusters\Pengaturan;
use App\Filament\Concerns\HidesFromAdminNavigation;
use App\Filament\Forms\SelectKasDanSumberDana;
use App\Filament\Resources\ShareBukuResource\Pages;
use App\Models\BukuKas;
use App\Models\ShareBuku;
use App\Rules\EmailKolaboratorValid;
use App\Models\Transaksi;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use App\Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Js;
use Illuminate\Validation\Rule;

class ShareBukuResource extends Resource
{
    use HidesFromAdminNavigation;

    protected static ?string $cluster = Pengaturan::class;

    protected static ?string $model = ShareBuku::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Kolaborator Kas';

    protected static ?string $modelLabel = 'Kolaborator Kas';

    protected static ?string $pluralModelLabel = 'Kolaborator Kas';

    protected static ?string $pluralLabel = 'Kolaborator Kas';

    protected static ?string $slug = 'kolaborator-kas';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            SelectKasDanSumberDana::terapkan(
                Select::make('buku_kas_id')
                    ->label('Kas')
                    ->options(fn (): array => Transaksi::opsiBukuKasMilikSendiri())
                    ->rules([Rule::exists('buku_kas', 'id')->where('user_id', auth()->id())])
                    ->required()
            ),
            TextInput::make('user_id')
                ->label('Email Kolaborator')
                ->email()
                ->maxLength(255)
                ->placeholder('contoh@email.com')
                ->live(onBlur: true)
                ->afterStateHydrated(function (TextInput $component, ?ShareBuku $record): void {
                    if ($record !== null) {
                        $component->state($record->user?->email);
                    }
                })
                ->hint(function (?string $state): ?string {
                    if (blank($state)) {
                        return null;
                    }

                    $terdaftar = User::where('email', trim($state))->exists();

                    return $terdaftar
                        ? 'Email sudah terdaftar di aplikasi.'
                        : 'Email belum terdaftar — akan dikirim undangan pendaftaran.';
                })
                ->hintColor(fn (?string $state): string => filled($state) && User::where('email', trim($state))->exists() ? 'success' : 'warning')
                ->helperText('Kosongkan untuk membuat link publik. Email yang belum terdaftar akan menerima undangan pendaftaran via email.')
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (blank($state)) {
                        $set('privilege', 'viewer');
                    }
                })
                ->disabled(fn (?ShareBuku $record): bool => $record !== null)
                ->dehydrated()
                ->mutateStateForValidationUsing(fn (?string $state): string => trim($state ?? ''))
                // Untuk record lama kembalikan id; untuk input baru kembalikan id bila terdaftar,
                // atau email apa adanya bila belum terdaftar (akan diubah menjadi undangan di halaman create).
                ->dehydrateStateUsing(function (?string $state, ?ShareBuku $record): ?string {
                    // Untuk record publik (user_id kosong) kembalikan null agar tidak menulis string kosong.
                    if ($record !== null) {
                        return $record->user_id === null ? null : (string) $record->user_id;
                    }

                    if (blank($state)) {
                        return null;
                    }

                    $pengguna = User::where('email', trim($state))->first();

                    return $pengguna?->id ?? trim($state);
                })
                ->rules([new EmailKolaboratorValid])
                ->nullable(),
            Select::make('privilege')
                ->label('Hak Akses')
                ->options(fn (Get $get): array => blank($get('user_id')) ? ['viewer' => 'Viewer'] : ['viewer' => 'Viewer', 'editor' => 'Editor'])
                ->default('viewer')
                ->dehydrateStateUsing(fn (string $state, Get $get): string => blank($get('user_id')) ? 'viewer' : $state)
                ->required(),
            DatePicker::make('berlaku_mulai')
                ->label('Mulai Berlaku')
                ->default(today())
                ->required(),
            DatePicker::make('berlaku_sampai')
                ->label('Berakhir Pada')
                ->after('berlaku_mulai')
                ->nullable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid(['default' => 1, 'md' => 2, 'xl' => 3])
            ->columns([
                Stack::make([
                    TextColumn::make('buku_kas.nama_buku')->label('Kas')->searchable()->weight('bold')->size('lg')->wrap(),
                    TextColumn::make('user.name')->label('Kolaborator')
                        ->wrap()
                        ->placeholder('Publik — siapa pun dengan link')
                        ->description(fn (ShareBuku $record): ?string => $record->user?->email),
                    TextColumn::make('privilege')->label('Akses')->prefix('Akses: ')->badge(),
                    TextColumn::make('status')->prefix('Status: ')->badge()->state(fn (ShareBuku $record): string => match (true) {
                        $record->berlaku_mulai?->isFuture() => 'Terjadwal',
                        $record->berlaku_sampai?->lte(now()) => 'Kedaluwarsa',
                        default => 'Aktif',
                    }),
                    TextColumn::make('berlaku_mulai')->label('Mulai')->prefix('Mulai: ')->dateTime('d M Y'),
                    TextColumn::make('berlaku_sampai')->label('Berlaku hingga')->prefix('Berlaku hingga: ')->dateTime('d M Y')->placeholder('Berlaku hingga: -'),
                ])->space(3),
            ])
            ->actions([
                Action::make('salinLinkPublik')
                    ->label('Salin link')
                    ->icon('heroicon-o-clipboard-document')
                    ->button()
                    ->color('gray')
                    ->visible(fn (ShareBuku $record): bool => filled($record->urlPublik()))
                    ->alpineClickHandler(function (ShareBuku $record): string {
                        $url = Js::from($record->urlPublik());

                        return <<<JS
                            (async () => {
                                try {
                                    await window.navigator.clipboard.writeText({$url});
                                    new FilamentNotification().title('Link publik berhasil disalin').success().send();
                                } catch (error) {
                                    new FilamentNotification().title('Link gagal disalin').body('Izinkan akses clipboard atau salin alamat link secara manual.').danger().send();
                                }
                            })()
                            JS;
                    }),
                EditAction::make(),
                DeleteAction::make()->label('Cabut akses'),
            ])
            ->bulkActions([BulkActionGroup::make([DeleteBulkAction::make()->label('Cabut akses')])]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('buku_kas', fn (Builder $query): Builder => $query
                ->withoutGlobalScopes()
                ->where('user_id', auth()->id()));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShareBukus::route('/'),
        ];
    }
}
