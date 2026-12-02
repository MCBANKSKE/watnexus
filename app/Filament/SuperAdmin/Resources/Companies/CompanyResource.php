<?php

namespace App\Filament\SuperAdmin\Resources\Companies;

use App\Filament\SuperAdmin\Resources\Companies\Pages;
use App\Filament\SuperAdmin\Resources\Companies\RelationManagers;
use App\Filament\SuperAdmin\Support\AdminActions;
use App\Models\Company;
use App\Models\Country;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationBadge(): ?string
    {
        return (string) Company::count();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'slug'];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Company')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->email()->required()->maxLength(255),
                    TextInput::make('phone')->tel()->maxLength(30),
                    TextInput::make('website')->url()->maxLength(255),
                    TextInput::make('registration_number')->maxLength(255),
                    TextInput::make('tax_number')->maxLength(255),
                    Select::make('country_id')->label('Country')->options(fn () => Country::orderBy('name')->pluck('name', 'id'))->searchable(),
                    Select::make('timezone')->options(fn () => collect(timezone_identifiers_list())->mapWithKeys(fn ($tz) => [$tz => $tz]))->searchable()->default('Africa/Nairobi'),
                    Select::make('status')->options(['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended'])->required()->default('active'),
                    Textarea::make('address')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Overview')
                ->columnSpanFull()
                ->columns(['default' => 2, 'lg' => 4])
                ->schema([
                    TextEntry::make('status')->badge()->color(fn ($state) => static::statusColor($state)),
                    TextEntry::make('owner')->label('Owner')->state(fn (Company $record) => $record->users()->wherePivot('role', 'admin')->first()?->email ?? '—'),
                    TextEntry::make('created_at')->label('Joined')->dateTime(),
                    TextEntry::make('timezone'),
                    TextEntry::make('numbers')->label('Connected numbers')->state(fn (Company $r) => $r->whatsappPhoneNumbers()->where('status', 'connected')->count()),
                    TextEntry::make('contacts')->label('Contacts')->state(fn (Company $r) => number_format($r->contacts()->count())),
                    TextEntry::make('messages_30d')->label('Messages (30 days)')->state(fn (Company $r) => number_format($r->messages()->where('created_at', '>=', now()->subDays(30))->count())),
                    TextEntry::make('failed_30d')->label('Failed (30 days)')->state(fn (Company $r) => number_format($r->messages()->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count())),
                    TextEntry::make('templates')->label('Approved templates')->state(fn (Company $r) => $r->messageTemplates()->where('status', 'approved')->count()),
                    TextEntry::make('campaigns')->label('Campaigns')->state(fn (Company $r) => $r->campaigns()->count()),
                    TextEntry::make('api_keys')->label('Active API keys')->state(fn (Company $r) => $r->apiKeys()->where('is_active', true)->count()),
                    TextEntry::make('webhook')->label('Company webhook')->state(fn (Company $r) => $r->settings['webhook']['url'] ?? 'Not set'),
                ]),
            Section::make('Details')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->collapsed()
                ->schema([
                    TextEntry::make('email'),
                    TextEntry::make('phone')->placeholder('—'),
                    TextEntry::make('website')->placeholder('—'),
                    TextEntry::make('country.name')->label('Country')->placeholder('—'),
                    TextEntry::make('registration_number')->placeholder('—'),
                    TextEntry::make('tax_number')->placeholder('—'),
                    TextEntry::make('address')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount([
                    'users',
                    'contacts',
                    'whatsappPhoneNumbers as connected_numbers_count' => fn ($query) => $query->where('status', 'connected'),
                    'messages as messages_30d_count' => fn ($query) => $query->where('created_at', '>=', now()->subDays(30)),
                ]))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (Company $r) => $r->email),
                TextColumn::make('status')->badge()->color(fn ($state) => static::statusColor($state))->sortable(),
                TextColumn::make('users_count')->label('Users')->numeric()->sortable(),
                TextColumn::make('connected_numbers_count')->label('Numbers')->numeric()->sortable(),
                TextColumn::make('contacts_count')->label('Contacts')->numeric()->sortable(),
                TextColumn::make('messages_30d_count')->label('Msgs 30d')->numeric()->sortable(),
                TextColumn::make('created_at')->label('Joined')->since()->sortable(),
                TextColumn::make('deleted_at')->label('Archived')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended']),
                TrashedFilter::make()->label('Archived'),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    EditAction::make(),
                    AdminActions::suspendCompany(),
                    AdminActions::activateCompany(),
                    AdminActions::loginAsCompanyOwner(),
                    AdminActions::deleteCompany(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function statusColor(?string $state): string
    {
        return match ($state) {
            'active' => 'success',
            'suspended' => 'danger',
            default => 'warning',
        };
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\UsersRelationManager::class,
            RelationManagers\PhoneNumbersRelationManager::class,
            RelationManagers\CampaignsRelationManager::class,
            RelationManagers\ApiKeysRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'view' => Pages\ViewCompany::route('/{record}'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}
