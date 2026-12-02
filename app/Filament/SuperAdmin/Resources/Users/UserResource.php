<?php

namespace App\Filament\SuperAdmin\Resources\Users;

use App\Filament\SuperAdmin\Resources\Users\Pages;
use App\Filament\SuperAdmin\Support\AdminActions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Password;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                    TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->minLength(8)
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(fn ($state) => filled($state))
                        ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
                    Toggle::make('email_verified')
                        ->label('Email verified')
                        ->default(true)
                        ->afterStateHydrated(fn (Toggle $component, ?User $record) => $component->state($record ? $record->email_verified_at !== null : true))
                        ->dehydrated(false),
                ]),
            Section::make('Access')->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('companies')
                        ->relationship('companies', 'name')
                        ->multiple()
                        ->preload()
                        ->searchable()
                        ->pivotData(['role' => 'member', 'is_active' => true])
                        ->helperText('Set roles and remove access from the company page.'),
                    Select::make('roles')
                        ->relationship('roles', 'name')
                        ->multiple()
                        ->preload()
                        ->helperText('super_admin = platform staff. admin = company dashboard access.'),
                    Toggle::make('is_superadmin')
                        ->label('Company admin rights')
                        ->helperText('Lets the user manage their company in the dashboard.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['companies', 'roles']))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('companies.name')->label('Companies')->badge()->placeholder('—'),
                TextColumn::make('roles.name')->label('Roles')->badge()->color('gray'),
                IconColumn::make('email_verified_at')->label('Verified')->boolean()->getStateUsing(fn (User $r) => $r->email_verified_at !== null),
                TextColumn::make('created_at')->label('Joined')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name')->label('Role'),
                Filter::make('unverified')->label('Email not verified')->query(fn (Builder $query) => $query->whereNull('email_verified_at')),
                Filter::make('no_company')->label('No company (stuck in setup)')->query(fn (Builder $query) => $query->doesntHave('companies')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    AdminActions::loginAsUser(),
                    Action::make('verifyEmail')
                        ->label('Mark email verified')
                        ->icon('heroicon-o-check-badge')
                        ->visible(fn (User $record) => $record->email_verified_at === null)
                        ->action(function (User $record) {
                            $record->forceFill(['email_verified_at' => now()])->save();
                            Notification::make()->title('Email marked as verified')->success()->send();
                        }),
                    Action::make('sendReset')
                        ->label('Send password reset link')
                        ->icon('heroicon-o-envelope')
                        ->requiresConfirmation()
                        ->action(function (User $record) {
                            $status = Password::sendResetLink(['email' => $record->email]);
                            Notification::make()->title(__($status))->status($status === Password::RESET_LINK_SENT ? 'success' : 'warning')->send();
                        }),
                    DeleteAction::make()
                        ->label('Delete login')
                        ->modalDescription('Deletes this login only. Company data is kept. To remove a company and its data, delete it from Companies.')
                        ->visible(fn (User $record) => $record->id !== auth()->id())
                        ->before(fn (User $record) => $record->companies()->detach()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
