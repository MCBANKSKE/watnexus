<?php

namespace App\Filament\SuperAdmin\Resources\Payments;

use App\Models\Company;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Every M-Pesa payment, including Paybill payments whose account number
 * didn't match a company ("unmatched") so staff can assign them.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'Payments';

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Payment::query()->where('status', 'unmatched')->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'plan']))
            ->columns([
                TextColumn::make('created_at')->label('Time')->dateTime('M j, H:i')->sortable(),
                TextColumn::make('company.name')->label('Company')->placeholder('— unmatched —')->searchable(),
                TextColumn::make('amount')->money('KES')->sortable(),
                TextColumn::make('method')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => ['stk' => 'Prompt', 'paybill' => 'Paybill', 'manual' => 'Manual'][$state] ?? $state),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'paid' => 'success', 'pending' => 'info', 'unmatched' => 'danger', default => 'warning',
                }),
                TextColumn::make('receipt_number')->label('Receipt')->searchable()->copyable()->placeholder('—'),
                TextColumn::make('account_number')->label('Account')->searchable()->placeholder('—'),
                TextColumn::make('phone')->placeholder('—')->toggleable(),
                TextColumn::make('plan.display_name')->label('Plan')->placeholder('—')->toggleable(),
                TextColumn::make('result_description')->label('Note')->limit(40)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'paid' => 'Paid', 'pending' => 'Pending', 'unmatched' => 'Unmatched', 'failed' => 'Failed', 'cancelled' => 'Cancelled',
                ]),
                SelectFilter::make('method')->options(['stk' => 'Prompt', 'paybill' => 'Paybill', 'manual' => 'Manual']),
                SelectFilter::make('company')->relationship('company', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('assign')
                    ->label('Assign to company')
                    ->icon('heroicon-o-link')
                    ->visible(fn (Payment $record) => $record->status === 'unmatched')
                    ->schema([
                        Select::make('company_id')->label('Company')->options(fn () => Company::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                        Select::make('plan_id')->label('Plan to buy')->options(fn () => Plan::purchasable()->pluck('display_name', 'id'))
                            ->helperText('Leave empty to renew their current plan (or keep the money as credit).'),
                    ])
                    ->action(function (Payment $record, array $data) {
                        $company = Company::findOrFail($data['company_id']);
                        $record->update(['company_id' => $company->id, 'status' => 'pending']);
                        app(BillingService::class)->credit($company, $record, isset($data['plan_id']) ? Plan::find($data['plan_id']) : null);
                        Notification::make()->title("KES {$record->amount} credited to {$company->name}")->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
        ];
    }
}
