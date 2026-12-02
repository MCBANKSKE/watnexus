<?php

namespace App\Filament\SuperAdmin\Resources\OtpVerifications;

use App\Filament\SuperAdmin\Resources\OtpVerifications\Pages;
use App\Models\OtpVerification;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OtpVerificationResource extends Resource
{
    protected static ?string $model = OtpVerification::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static string|UnitEnum|null $navigationGroup = 'Messaging';

    protected static ?string $navigationLabel = 'OTP codes';

    protected static ?string $modelLabel = 'OTP';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->description('Codes are stored hashed and cannot be shown.')->columns(4)->schema([
                TextEntry::make('company.name')->label('Company'),
                TextEntry::make('phone')->prefix('+'),
                TextEntry::make('reference')->copyable()->fontFamily('mono'),
                TextEntry::make('status')->badge(),
                TextEntry::make('attempts')->state(fn (OtpVerification $r) => "{$r->attempts} / {$r->max_attempts}"),
                TextEntry::make('created_at')->label('Sent')->dateTime(),
                TextEntry::make('expires_at')->dateTime(),
                TextEntry::make('verified_at')->dateTime()->placeholder('—'),
                TextEntry::make('message.status')->label('Delivery')->badge()->placeholder('—'),
                TextEntry::make('message.error_message')->label('Delivery error')->placeholder('—')->columnSpan(3),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('created_at')->label('Sent')->dateTime('M j, H:i')->sortable(),
                TextColumn::make('company.name')->label('Company')->searchable(),
                TextColumn::make('phone')->prefix('+')->searchable(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'verified' => 'success', 'pending' => 'warning', default => 'danger' }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('reference')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true)->searchable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Pending', 'verified' => 'Verified', 'expired' => 'Expired', 'failed' => 'Failed', 'cancelled' => 'Cancelled']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOtpVerifications::route('/'),
            'view' => Pages\ViewOtpVerification::route('/{record}'),
        ];
    }
}
