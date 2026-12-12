<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages\ListActivities;
use App\Filament\Resources\ActivityLogResource\Pages\ViewActivity;
use BackedEnum;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

// Daftar log aktivitas (activity log) baca-saja khusus admin.
class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Langganan';

    protected static ?string $navigationLabel = 'Log Aktivitas';

    protected static ?string $modelLabel = 'Log Aktivitas';

    protected static ?string $pluralModelLabel = 'Log Aktivitas';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        // Log aktivitas tidak dapat diubah melalui panel admin.
        return $schema->schema([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Detail aktivitas')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('causer.name')
                                ->label('Pengguna')
                                ->placeholder('Sistem')
                                ->icon('heroicon-o-user'),
                            TextEntry::make('description')
                                ->label('Aktivitas')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    'created' => 'success',
                                    'updated' => 'warning',
                                    'deleted' => 'danger',
                                    default => 'gray',
                                }),
                            TextEntry::make('subject_type')
                                ->label('Objek')
                                ->formatStateUsing(fn (?string $state): string => filled($state) ? class_basename($state) : '-'),
                            TextEntry::make('subject_id')
                                ->label('ID Objek')
                                ->placeholder('-'),
                            TextEntry::make('log_name')
                                ->label('Nama log')
                                ->placeholder('-'),
                            TextEntry::make('event')
                                ->label('Event')
                                ->placeholder('-'),
                            TextEntry::make('created_at')
                                ->label('Waktu')
                                ->dateTime('d M Y H:i'),
                            TextEntry::make('causer_type')
                                ->label('Tipe pengguna')
                                ->formatStateUsing(fn (?string $state): string => filled($state) ? class_basename($state) : '-')
                                ->placeholder('-'),
                        ]),
                    ]),
                Section::make('Perubahan atribut')
                    ->description('Atribut baru dan nilai lama yang tercatat pada aktivitas ini.')
                    ->schema([
                        // Menampilkan atribut baru setelah perubahan.
                        RepeatableEntry::make('attribute_changes.attributes')
                            ->label('Atribut baru')
                            ->hidden(fn (Activity $record): bool => blank($record->attribute_changes['attributes'] ?? null))
                            ->schema([
                                TextEntry::make('key'),
                                TextEntry::make('value'),
                            ])
                            ->afterStateHydrated(function (RepeatableEntry $entry, $state): void {
                                // Merubah struktur associative array menjadi daftar key-value agar dapat dirender repeatable entry.
                                $entry->state(collect($state ?? [])
                                    ->map(fn ($value, $key) => ['key' => $key, 'value' => json_encode($value)])
                                    ->values()
                                    ->all());
                            })
                            ->columnSpanFull(),
                        // Menampilkan nilai lama sebelum perubahan.
                        RepeatableEntry::make('attribute_changes.old')
                            ->label('Nilai lama')
                            ->hidden(fn (Activity $record): bool => blank($record->attribute_changes['old'] ?? null))
                            ->schema([
                                TextEntry::make('key'),
                                TextEntry::make('value'),
                            ])
                            ->afterStateHydrated(function (RepeatableEntry $entry, $state): void {
                                // Merubah struktur associative array menjadi daftar key-value agar dapat dirender repeatable entry.
                                $entry->state(collect($state ?? [])
                                    ->map(fn ($value, $key) => ['key' => $key, 'value' => json_encode($value)])
                                    ->values()
                                    ->all());
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('causer.name')
                    ->label('Pengguna')
                    ->searchable()
                    ->placeholder('Sistem')
                    ->wrap(),
                TextColumn::make('description')
                    ->label('Aktivitas')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label('Objek')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? class_basename($state) : '-'),
                TextColumn::make('subject_id')
                    ->label('ID Objek')
                    ->placeholder('-'),
                TextColumn::make('attribute_changes')
                    ->label('Perubahan')
                    ->formatStateUsing(function ($state): string {
                        // Menampilkan ringkasan atribut yang berubah dalam format key = value.
                        $attributes = is_array($state) ? ($state['attributes'] ?? []) : [];

                        if ($attributes === []) {
                            return '-';
                        }

                        return collect($attributes)
                            ->map(fn ($value, $key) => $key.' = '.json_encode($value))
                            ->implode(', ');
                    })
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('description')
                    ->label('Jenis aktivitas')
                    ->options([
                        'created' => 'Dibuat',
                        'updated' => 'Diperbarui',
                        'deleted' => 'Dihapus',
                    ]),
            ])
            ->recordActions([
                \Filament\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
            'view' => ViewActivity::route('/{record}'),
        ];
    }
}
