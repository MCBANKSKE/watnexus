<?php

namespace App\Filament\SuperAdmin\Resources\Companies\RelationManagers;

use App\Filament\SuperAdmin\Support\AdminActions;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('pivot.role')->label('Role')->badge(),
                IconColumn::make('pivot.is_active')->label('Active')->boolean(),
                IconColumn::make('email_verified_at')->label('Verified')->boolean()->getStateUsing(fn (User $r) => $r->email_verified_at !== null),
                TextColumn::make('created_at')->label('Joined')->since(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Add existing user')
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'email'])
                    ->schema(fn (AttachAction $action) => [
                        $action->getRecordSelect(),
                        Select::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->default('member')->required(),
                        Toggle::make('is_active')->default(true),
                    ]),
            ])
            ->recordActions([
                AdminActions::loginAsUser(),
                Action::make('toggleActive')
                    ->label(fn (User $record) => $record->pivot->is_active ? 'Deactivate' : 'Activate')
                    ->icon('heroicon-o-power')
                    ->color(fn (User $record) => $record->pivot->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(fn (User $record) => $this->getOwnerRecord()->users()->updateExistingPivot($record->id, ['is_active' => ! $record->pivot->is_active])),
                DetachAction::make()->label('Remove'),
            ]);
    }
}
