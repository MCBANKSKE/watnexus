<?php

namespace App\Filament\Pages;

use App\Models\Company;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\Billing\MpesaClient;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use RuntimeException;
use UnitEnum;

/**
 * The company's WatNexus plan: status, M-Pesa payments (phone prompt or
 * Paybill with the company's account number), usage and history.
 */
class Billing extends Page
{
    use \App\Filament\Concerns\AdminOnly;

    protected string $view = 'filament.admin.pages.billing';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Plan & billing';

    protected static ?string $title = 'Plan & billing';

    protected static ?int $navigationSort = 41;

    public string $phone = '';

    public ?int $pendingPaymentId = null;

    /** @var array<int, int|string> numbers that keep sending when the plan allows fewer */
    public array $keepNumbers = [];

    public function mount(): void
    {
        $company = $this->company();
        $this->keepNumbers = $company ? $this->billing()->includedNumberIds($company) : [];
        $this->phone = (string) (BillingService::mpesaPhone($company?->phone) ? '0'.substr(BillingService::mpesaPhone($company->phone), 3) : '');
        $this->pendingPaymentId = Payment::query()->where('method', 'stk')->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(5))->latest()->value('id');
    }

    protected function company(): ?Company
    {
        return auth()->user()?->activeCompany();
    }

    protected function billing(): BillingService
    {
        return app(BillingService::class);
    }

    #[Computed]
    public function state(): array
    {
        return $this->billing()->state($this->company());
    }

    #[Computed]
    public function plans(): Collection
    {
        return Plan::purchasable()->values();
    }

    #[Computed]
    public function renewPlan(): ?Plan
    {
        return $this->billing()->planToRenew($this->company());
    }

    #[Computed]
    public function usage(): array
    {
        return $this->billing()->usage($this->company());
    }

    #[Computed]
    public function payments(): Collection
    {
        return Payment::query()->with('plan')->latest()->limit(20)->get();
    }

    #[Computed]
    public function numbers(): Collection
    {
        return WhatsAppPhoneNumber::query()->where('status', 'connected')->orderByDesc('is_default')->orderBy('id')->get();
    }

    #[Computed]
    public function pausedNumberIds(): array
    {
        return $this->billing()->pausedNumbers($this->company())->pluck('id')->all();
    }

    /** Smallest number limit among the plans, to decide whether the picker matters. */
    #[Computed]
    public function smallestNumberLimit(): ?int
    {
        return $this->plans->pluck('whatsapp_numbers_limit')->filter(fn ($l) => $l !== null)->min();
    }

    /** @return array<string, string> */
    public function overLimits(Plan $plan): array
    {
        return $this->billing()->overLimits($this->company(), $plan);
    }

    /** Save which numbers keep sending on a plan with fewer numbers. */
    public function saveNumbers(): void
    {
        $ids = $this->numbers->pluck('id')->intersect(array_map('intval', $this->keepNumbers))->values()->all();

        if ($ids === []) {
            Notification::make()->title('Choose at least one number')->warning()->send();

            return;
        }

        $this->billing()->chooseNumbers($this->company(), $ids);
        $this->keepNumbers = $this->billing()->includedNumberIds($this->company()->fresh());
        unset($this->pausedNumberIds);

        $limit = $this->state['plan']?->whatsapp_numbers_limit;
        Notification::make()
            ->title('Numbers saved')
            ->body($limit !== null && count($ids) > $limit
                ? "Your plan includes {$limit}, so only the first {$limit} you ticked will send."
                : null)
            ->success()->send();
    }

    #[Computed]
    public function pendingPayment(): ?Payment
    {
        return $this->pendingPaymentId ? Payment::query()->find($this->pendingPaymentId) : null;
    }

    public function amountDue(Plan $plan): int
    {
        return $this->billing()->amountDue($this->company(), $plan);
    }

    public function mpesaReady(): bool
    {
        return app(MpesaClient::class)->isConfigured();
    }

    public function paybillNumber(): string
    {
        return app(MpesaClient::class)->shortcode();
    }

    /** Send an M-Pesa PIN prompt for one period of the plan. */
    public function pay(int $planId): void
    {
        $plan = $this->plans->firstWhere('id', $planId);

        if (! $plan) {
            return;
        }

        try {
            $payment = $this->billing()->startStkPayment($this->company(), $plan, $this->phone, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title('Payment not started')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->resetComputed();

        if (! $payment) {
            Notification::make()->title("{$plan->display_name} activated")->body('Paid from your WatNexus credit.')->success()->send();

            return;
        }

        $this->pendingPaymentId = $payment->id;
        Notification::make()->title('Check your phone')->body("Enter your M-Pesa PIN to pay KES ".number_format((float) $payment->amount).'.')->success()->send();
    }

    /** Polled while a prompt is pending. */
    public function checkPayment(): void
    {
        $payment = $this->pendingPayment;

        if (! $payment) {
            $this->pendingPaymentId = null;

            return;
        }

        $payment = $this->billing()->refresh($payment);

        if ($payment->isPending()) {
            return;
        }

        $this->pendingPaymentId = null;
        $this->resetComputed();

        match ($payment->status) {
            'paid' => Notification::make()->title('Payment received')
                ->body('Thank you! KES '.number_format((float) $payment->amount).' received'.($payment->receipt_number ? " (receipt {$payment->receipt_number})" : '').'. Your plan is active.')
                ->success()->send(),
            'cancelled' => Notification::make()->title('Payment cancelled')->body('The M-Pesa prompt was cancelled. You can try again or pay via Paybill.')->warning()->send(),
            default => Notification::make()->title('Payment not completed')->body($payment->result_description ?: 'M-Pesa did not complete the payment.')->danger()->send(),
        };
    }

    public function stopWaiting(): void
    {
        $this->pendingPaymentId = null;
    }

    /** Pick the plan that Paybill payments renew. */
    public function choosePlan(int $planId): void
    {
        $plan = $this->plans->firstWhere('id', $planId);

        if ($plan) {
            $this->billing()->choosePlan($this->company(), $plan);
            unset($this->renewPlan);
            Notification::make()->title("Paybill payments will now pay for {$plan->display_name}")->success()->send();
        }
    }

    protected function resetComputed(): void
    {
        unset($this->state, $this->renewPlan, $this->usage, $this->payments, $this->pendingPayment, $this->pausedNumberIds);
        $this->keepNumbers = $this->billing()->includedNumberIds($this->company()->fresh());
    }
}
