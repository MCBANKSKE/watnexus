<?php

namespace App\Filament\SuperAdmin\Resources\Payments\Pages;

use App\Filament\SuperAdmin\Resources\Payments\PaymentResource;
use App\Models\Company;
use App\Models\Plan;
use App\Services\Billing\BillingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use RuntimeException;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('record')
                ->label('Record payment')
                ->icon('heroicon-o-plus')
                ->modalDescription('For money received outside the automatic M-Pesa flow. It is added to the company credit and buys plan time.')
                ->schema([
                    Select::make('company_id')->label('Company')->options(fn () => Company::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                    TextInput::make('amount')->label('Amount (KES)')->numeric()->minValue(1)->required(),
                    TextInput::make('receipt')->label('M-Pesa receipt / reference')->required()->maxLength(40),
                    Select::make('plan_id')->label('Plan to buy')->options(fn () => Plan::purchasable()->pluck('display_name', 'id'))
                        ->helperText('Leave empty to renew their current plan.'),
                ])
                ->action(function (array $data) {
                    try {
                        app(BillingService::class)->recordManual(
                            Company::findOrFail($data['company_id']),
                            (float) $data['amount'],
                            $data['receipt'],
                            isset($data['plan_id']) ? Plan::find($data['plan_id']) : null,
                            auth()->user(),
                        );
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Payment recorded')->success()->send();
                }),
        ];
    }
}
