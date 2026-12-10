<?php

namespace App\Services\Billing;

use App\Exceptions\SubscriptionRequiredException;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Contact;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WhatsAppPhoneNumber;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * WatNexus subscriptions: 7-day trial, plan periods, M-Pesa payments
 * (STK Push and Paybill with a per-company account number), the company
 * credit balance and plan limits.
 *
 * Every payment is credited to the company's balance first; whole plan
 * periods are then bought from the balance. Under-payments wait for a
 * top-up and over-payments carry forward.
 */
class BillingService
{
    public function __construct(protected MpesaClient $mpesa) {}

    /* ------------------------------------------------------------------
     | Subscription state
     * ----------------------------------------------------------------- */

    /** The company's current trial or paid subscription; starts the trial the first time. */
    public function current(Company $company): ?CompanySubscription
    {
        $subscription = CompanySubscription::query()
            ->where('company_id', $company->id)
            ->whereIn('status', ['trialing', 'active'])
            ->orderByDesc('ends_at')
            ->first()
            // Nothing running: the most recent one (expired), so the UI can say so.
            ?? CompanySubscription::query()->where('company_id', $company->id)->latest('id')->first();

        return $subscription ?? $this->startTrial($company);
    }

    public function startTrial(Company $company): ?CompanySubscription
    {
        $trial = Plan::query()->where('is_active', true)->get()->first(fn (Plan $plan) => $plan->isTrial());

        if (! $trial) {
            return null;
        }

        $ends = now()->addDays($trial->trialDays());

        return CompanySubscription::create([
            'company_id' => $company->id,
            'plan_id' => $trial->id,
            'status' => 'trialing',
            'starts_at' => now(),
            'trial_ends_at' => $ends,
            'ends_at' => $ends,
            'price' => 0,
            'currency' => $trial->currency ?? 'KES',
            'billing_interval' => $trial->billing_interval ?? 'monthly',
        ]);
    }

    public function endsAt(?CompanySubscription $subscription): ?Carbon
    {
        if (! $subscription) {
            return null;
        }

        return $subscription->status === 'trialing'
            ? ($subscription->trial_ends_at ?? $subscription->ends_at)
            : $subscription->ends_at;
    }

    /**
     * Everything the UI needs about a company's plan.
     *
     * @return array{subscription: ?CompanySubscription, plan: ?Plan, status: string, ends_at: ?Carbon, days_left: ?int, can_send: bool, balance: float, account: string}
     */
    public function state(Company $company): array
    {
        $subscription = $this->current($company);
        $endsAt = $this->endsAt($subscription);
        $live = $subscription && in_array($subscription->status, ['trialing', 'active'], true) && $endsAt && $endsAt->isFuture();

        $status = match (true) {
            ! $subscription => 'none',
            ! $live => 'expired',
            $subscription->status === 'trialing' => 'trialing',
            default => 'active',
        };

        return [
            'subscription' => $subscription,
            'plan' => $subscription?->plan,
            'status' => $status,
            'ends_at' => $endsAt,
            'days_left' => $live ? (int) ceil(now()->diffInHours($endsAt) / 24) : 0,
            'can_send' => $live || ! Plan::query()->exists(),
            'balance' => (float) $company->billing_balance,
            'account' => $this->accountNumber($company),
        ];
    }

    public function canSend(Company $company): bool
    {
        return $this->state($company)['can_send'];
    }

    /** @throws SubscriptionRequiredException */
    public function ensureCanSend(Company $company): void
    {
        $state = $this->state($company);

        if ($state['can_send']) {
            return;
        }

        throw new SubscriptionRequiredException(match ($state['status']) {
            'expired' => ($state['plan']?->isTrial() ? 'Your 7-day free trial has ended.' : 'Your WatNexus plan expired on '.$state['ends_at']?->format('j M Y').'.')
                .' Choose a plan under Billing and pay with M-Pesa to keep sending messages.',
            default => 'Choose a WatNexus plan under Billing to send messages.',
        });
    }

    /* ------------------------------------------------------------------
     | Limits
     * ----------------------------------------------------------------- */

    /** @return array<string, array{label: string, used: int, limit: ?int}> */
    public function usage(Company $company, ?Plan $plan = null): array
    {
        $plan ??= $this->current($company)?->plan;

        return [
            'numbers' => ['label' => 'WhatsApp numbers', 'used' => WhatsAppPhoneNumber::forCompany($company)->where('status', 'connected')->count(), 'limit' => $plan?->whatsapp_numbers_limit],
            'users' => ['label' => 'Team members', 'used' => $company->users()->count(), 'limit' => $plan?->users_limit],
            'contacts' => ['label' => 'Contacts', 'used' => Contact::forCompany($company)->count(), 'limit' => $plan?->contacts_limit],
        ];
    }

    /** @throws SubscriptionRequiredException when adding $count contacts would pass the plan limit */
    public function ensureCanAddContacts(Company $company, int $count = 1): void
    {
        $usage = $this->usage($company)['contacts'];

        if ($usage['limit'] !== null && $usage['used'] + $count > $usage['limit']) {
            throw new SubscriptionRequiredException(sprintf(
                'Your plan allows %s contacts and you have %s. Upgrade under Billing to add more.',
                number_format($usage['limit']),
                number_format($usage['used'])
            ));
        }
    }

    /**
     * What the company has beyond $plan's limits (e.g. before switching to a
     * smaller plan). Empty when everything fits.
     *
     * @return array<string, string> key => human sentence
     */
    public function overLimits(Company $company, ?Plan $plan = null): array
    {
        $over = [];

        foreach ($this->usage($company, $plan) as $key => $row) {
            if ($row['limit'] !== null && $row['used'] > $row['limit']) {
                $over[$key] = sprintf('You have %s %s; this plan includes %s.', number_format($row['used']), str_replace('whatsapp', 'WhatsApp', strtolower($row['label'])), number_format($row['limit']));
            }
        }

        return $over;
    }

    /** Connected numbers, the ones that count towards the plan first. */
    protected function connectedNumbers(Company $company)
    {
        $chosen = array_map('intval', (array) data_get($company->settings, 'billing_number_ids', []));

        return WhatsAppPhoneNumber::forCompany($company)->where('status', 'connected')->get()
            ->sortBy(fn (WhatsAppPhoneNumber $n) => [in_array($n->id, $chosen, true) ? 0 : 1, $n->is_default ? 0 : 1, $n->id])
            ->values();
    }

    /**
     * IDs of the connected numbers the plan covers. When a company has more
     * numbers than its plan allows, the ones it picked on the Billing page
     * (else the default, then the oldest) keep sending; the rest are paused.
     *
     * @return array<int, int>
     */
    public function includedNumberIds(Company $company): array
    {
        $limit = $this->current($company)?->plan?->whatsapp_numbers_limit;
        $numbers = $this->connectedNumbers($company);

        return ($limit === null ? $numbers : $numbers->take($limit))->pluck('id')->all();
    }

    /** @return \Illuminate\Support\Collection<int, WhatsAppPhoneNumber> numbers paused by the plan limit */
    public function pausedNumbers(Company $company)
    {
        $included = $this->includedNumberIds($company);

        return $this->connectedNumbers($company)->reject(fn (WhatsAppPhoneNumber $n) => in_array($n->id, $included, true))->values();
    }

    /** Pick which numbers count towards the plan. */
    public function chooseNumbers(Company $company, array $ids): void
    {
        $company->forceFill(['settings' => array_merge($company->settings ?? [], [
            'billing_number_ids' => array_values(array_map('intval', $ids)),
        ])])->saveQuietly();
    }

    /** @throws SubscriptionRequiredException when $number isn't covered by the plan */
    public function ensureNumberIncluded(Company $company, WhatsAppPhoneNumber $number): void
    {
        if (in_array($number->id, $this->includedNumberIds($company), true)) {
            return;
        }

        $plan = $this->current($company)?->plan;
        $limit = (int) $plan?->whatsapp_numbers_limit;

        throw new SubscriptionRequiredException(sprintf(
            '%s is paused: your %s plan includes %d WhatsApp %s. Upgrade, or choose which numbers to use, under Billing.',
            $number->phone_number ?: 'This number',
            $plan?->display_name ?? 'current',
            $limit,
            Str::plural('number', $limit)
        ));
    }

    /* ------------------------------------------------------------------
     | Paybill account number
     * ----------------------------------------------------------------- */

    /** The company's short Paybill account number, e.g. WN7K3QX (created on first use). */
    public function accountNumber(Company $company): string
    {
        if ($company->billing_account) {
            return $company->billing_account;
        }

        $prefix = strtoupper((string) config('services.mpesa.account_prefix', 'WN'));
        // No 0/O/1/I so it can be read out and typed without mistakes.
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        do {
            $code = $prefix;
            for ($i = 0; $i < 5; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Company::query()->where('billing_account', $code)->exists());

        $company->forceFill(['billing_account' => $code])->saveQuietly();

        return $code;
    }

    public function companyForAccount(?string $account): ?Company
    {
        $normalised = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $account));

        return $normalised === '' ? null : Company::query()->where('billing_account', $normalised)->first();
    }

    /* ------------------------------------------------------------------
     | STK Push (phone prompt)
     * ----------------------------------------------------------------- */

    /** Kenyan M-Pesa number in 2547XXXXXXXX / 2541XXXXXXXX form, or null. */
    public static function mpesaPhone(?string $phone): ?string
    {
        $digits = Phone::withCountry((string) $phone, '254');

        return preg_match('/^254(7|1)\d{8}$/', (string) $digits) ? $digits : null;
    }

    /** Amount the company still has to pay for one period of $plan after its credit. */
    public function amountDue(Company $company, Plan $plan): int
    {
        return (int) max(0, ceil((float) $plan->price - (float) $company->billing_balance));
    }

    /** Remember which plan the company wants, so Paybill payments buy the right plan. */
    public function choosePlan(Company $company, Plan $plan): void
    {
        $company->forceFill(['settings' => array_merge($company->settings ?? [], [
            'billing_plan_id' => $plan->id,
        ])])->saveQuietly();
    }

    /**
     * Send an M-Pesa prompt for one period of $plan. If the company's credit
     * already covers it, the plan is activated straight away and null returned.
     */
    public function startStkPayment(Company $company, Plan $plan, string $phone, ?User $user = null): ?Payment
    {
        if ($plan->isTrial() || (float) $plan->price <= 0 || ! $plan->is_active) {
            throw new RuntimeException('This plan cannot be bought.');
        }

        $msisdn = self::mpesaPhone($phone) ?? throw new RuntimeException('Enter a Safaricom M-Pesa number, e.g. 0712 345 678.');

        $this->choosePlan($company, $plan);
        $amount = $this->amountDue($company, $plan);

        if ($amount === 0) {
            $this->applyBalance($company->fresh(), $plan);

            return null;
        }

        $payment = Payment::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'user_id' => $user?->id,
            'method' => 'stk',
            'status' => 'pending',
            'amount' => $amount,
            'currency' => $plan->currency ?? 'KES',
            'phone' => $msisdn,
            'account_number' => $this->accountNumber($company),
        ]);

        try {
            $response = $this->mpesa->stkPush(
                $msisdn,
                $amount,
                $payment->account_number,
                'WatNexus',
                route('billing.callbacks.stk', MpesaClient::callbackToken()),
            );
        } catch (RuntimeException $e) {
            $payment->update(['status' => 'failed', 'result_description' => $e->getMessage()]);

            throw $e;
        }

        $payment->update([
            'merchant_request_id' => $response['MerchantRequestID'] ?? null,
            'checkout_request_id' => $response['CheckoutRequestID'] ?? null,
        ]);

        return $payment;
    }

    /** Handle Safaricom's STK Push callback. */
    public function handleStkCallback(array $payload): void
    {
        $callback = data_get($payload, 'Body.stkCallback', []);
        $payment = Payment::withoutGlobalScopes()->where('checkout_request_id', $callback['CheckoutRequestID'] ?? '-')->first();

        if (! $payment) {
            Log::warning('M-Pesa STK callback for unknown request', ['checkout' => $callback['CheckoutRequestID'] ?? null]);

            return;
        }

        $code = (string) ($callback['ResultCode'] ?? '');
        $items = collect(data_get($callback, 'CallbackMetadata.Item', []))->mapWithKeys(fn ($item) => [$item['Name'] ?? '' => $item['Value'] ?? null]);
        $state = MpesaClient::stateForResultCode($code);

        if ($state === 'paid') {
            $this->markPaid($payment, (string) ($items['MpesaReceiptNumber'] ?? ''), (float) ($items['Amount'] ?? $payment->amount), ['callback' => $callback]);

            return;
        }

        if ($payment->isPending()) {
            $payment->update(['status' => $state, 'result_code' => $code, 'result_description' => $callback['ResultDesc'] ?? null]);
        }
    }

    /**
     * Ask Safaricom about a pending prompt when the callback is slow or
     * blocked (common on shared hosting). Rate-limited per payment.
     */
    public function refresh(Payment $payment): Payment
    {
        if (! $payment->isPending() || $payment->method !== 'stk' || ! $payment->checkout_request_id) {
            return $payment;
        }

        if ($payment->created_at->gt(now()->subSeconds(20)) || ($payment->last_checked_at && $payment->last_checked_at->gt(now()->subSeconds(10)))) {
            return $payment;
        }

        $payment->update(['last_checked_at' => now()]);

        try {
            $result = $this->mpesa->stkQuery($payment->checkout_request_id);
        } catch (RuntimeException $e) {
            Log::warning('M-Pesa STK query failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);

            return $payment;
        }

        if ($result['state'] === 'paid') {
            $this->markPaid($payment, '', (float) $payment->amount, ['confirmed_by' => 'status_query']);
        } elseif ($result['state'] !== 'pending') {
            $payment->update(['status' => $result['state'], 'result_code' => $result['code'], 'result_description' => $result['description']]);
        } elseif ($payment->created_at->lt(now()->subMinutes(5))) {
            $payment->update(['status' => 'failed', 'result_description' => 'No response from M-Pesa. If money left your account, it will be matched automatically.']);
        }

        return $payment->fresh();
    }

    /* ------------------------------------------------------------------
     | Paybill (C2B) payments
     * ----------------------------------------------------------------- */

    /** Validation: accept only account numbers that belong to a company. */
    public function validatePaybill(array $payload): bool
    {
        return $this->companyForAccount($payload['BillRefNumber'] ?? null) !== null;
    }

    /** Confirmation: record the payment and credit the company. */
    public function handlePaybill(array $payload): ?Payment
    {
        $receipt = strtoupper(trim((string) ($payload['TransID'] ?? '')));
        $amount = (float) ($payload['TransAmount'] ?? 0);

        if ($receipt === '' || $amount <= 0) {
            return null;
        }

        // Already recorded (Safaricom retries, or the STK callback came first).
        if ($existing = Payment::withoutGlobalScopes()->where('receipt_number', $receipt)->first()) {
            return $existing;
        }

        $company = $this->companyForAccount($payload['BillRefNumber'] ?? null);

        $payment = Payment::withoutGlobalScopes()->create([
            'company_id' => $company?->id,
            'method' => 'paybill',
            'status' => $company ? 'pending' : 'unmatched',
            'amount' => $amount,
            'currency' => 'KES',
            'phone' => $payload['MSISDN'] ?? null,
            'account_number' => strtoupper(trim((string) ($payload['BillRefNumber'] ?? ''))),
            'receipt_number' => $receipt,
            'result_code' => '0',
            'result_description' => trim(($payload['FirstName'] ?? '').' '.($payload['TransactionType'] ?? 'Pay Bill')),
            'metadata' => ['c2b' => $payload],
        ]);

        if (! $company) {
            Log::warning('M-Pesa Paybill payment with unknown account number', ['receipt' => $receipt, 'account' => $payload['BillRefNumber'] ?? null]);

            return $payment;
        }

        // An STK prompt for this company that is still waiting is this same money.
        $stk = Payment::withoutGlobalScopes()->where('company_id', $company->id)->where('method', 'stk')->where('status', 'pending')
            ->where('amount', $amount)->where('created_at', '>=', now()->subMinutes(15))->latest()->first();
        $stk?->update(['status' => 'paid', 'paid_at' => now(), 'metadata' => array_merge($stk->metadata ?? [], ['settled_by_receipt' => $receipt])]);

        $this->credit($company, $payment, $stk?->plan);

        return $payment->fresh();
    }

    /** Staff records a payment by hand (e.g. received outside the API). */
    public function recordManual(Company $company, float $amount, string $receipt, ?Plan $plan = null, ?User $by = null): Payment
    {
        $receipt = strtoupper(trim($receipt));

        if (Payment::withoutGlobalScopes()->where('receipt_number', $receipt)->exists()) {
            throw new RuntimeException("Receipt {$receipt} has already been recorded.");
        }

        $payment = Payment::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'plan_id' => $plan?->id,
            'user_id' => $by?->id,
            'method' => 'manual',
            'status' => 'pending',
            'amount' => $amount,
            'currency' => 'KES',
            'account_number' => $this->accountNumber($company),
            'receipt_number' => $receipt,
            'result_description' => 'Recorded by '.($by?->name ?? 'staff'),
        ]);

        if ($plan) {
            $this->choosePlan($company, $plan);
        }

        $this->credit($company, $payment, $plan);

        return $payment->fresh();
    }

    /* ------------------------------------------------------------------
     | Money → plan periods
     * ----------------------------------------------------------------- */

    protected function markPaid(Payment $payment, string $receipt, float $amount, array $metadata = []): void
    {
        $receipt = strtoupper($receipt);

        if (! $payment->isPending()) {
            // Late callback after a status query: just fill in the receipt.
            if ($payment->status === 'paid' && ! $payment->receipt_number && $receipt !== ''
                && ! Payment::withoutGlobalScopes()->where('receipt_number', $receipt)->exists()) {
                $payment->update(['receipt_number' => $receipt]);
            }

            return;
        }

        // The same receipt already arrived as a Paybill confirmation: don't credit twice.
        if ($receipt !== '' && Payment::withoutGlobalScopes()->where('receipt_number', $receipt)->exists()) {
            $payment->update(['status' => 'paid', 'paid_at' => now(), 'metadata' => array_merge($payment->metadata ?? [], ['duplicate_of_receipt' => $receipt])]);

            return;
        }

        $payment->forceFill([
            'receipt_number' => $receipt !== '' ? $receipt : null,
            'amount' => $amount > 0 ? $amount : $payment->amount,
            'result_code' => '0',
            'metadata' => array_merge($payment->metadata ?? [], $metadata),
        ])->save();

        $company = Company::query()->find($payment->company_id);

        if ($company) {
            $this->credit($company, $payment, $payment->plan);
        }
    }

    /** Add a payment to the company balance and buy plan periods with it. */
    public function credit(Company $company, Payment $payment, ?Plan $preferred = null): void
    {
        DB::transaction(function () use ($company, $payment, $preferred) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $payment = Payment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === 'paid') {
                return;
            }

            $company->forceFill(['billing_balance' => (float) $company->billing_balance + (float) $payment->amount])->saveQuietly();
            $payment->forceFill(['status' => 'paid', 'paid_at' => $payment->paid_at ?? now()])->save();

            $subscription = $this->applyBalance($company, $preferred);

            if ($subscription) {
                $payment->forceFill(['company_subscription_id' => $subscription->id, 'plan_id' => $payment->plan_id ?? $subscription->plan_id])->save();
            }
        });
    }

    /**
     * Buy as many periods as the balance covers. The plan is: the one asked
     * for, else the plan chosen on the Billing page, else the current/last
     * paid plan, else a plan whose price equals the balance.
     */
    public function applyBalance(Company $company, ?Plan $preferred = null): ?CompanySubscription
    {
        $plan = $preferred && ! $preferred->isTrial() ? $preferred : $this->planToRenew($company);

        if (! $plan || (float) $plan->price <= 0) {
            return null;
        }

        $subscription = null;
        $balance = (float) $company->billing_balance;

        for ($i = 0; $i < 36 && $balance + 0.001 >= (float) $plan->price; $i++) {
            $subscription = $this->activate($company, $plan);
            $balance -= (float) $plan->price;
        }

        $company->forceFill(['billing_balance' => round($balance, 2)])->saveQuietly();

        return $subscription;
    }

    public function planToRenew(Company $company): ?Plan
    {
        $chosen = data_get($company->settings, 'billing_plan_id');

        if ($chosen && ($plan = Plan::query()->where('is_active', true)->find($chosen)) && ! $plan->isTrial()) {
            return $plan;
        }

        $last = CompanySubscription::query()->where('company_id', $company->id)->where('price', '>', 0)->latest('id')->first()?->plan;

        if ($last && $last->is_active) {
            return $last;
        }

        // No choice yet: the dearest plan the money covers (KES 2,500 → Starter, 5,000 → Business, 25,000 → yearly).
        return Plan::purchasable()
            ->filter(fn (Plan $plan) => (float) $plan->price <= (float) $company->billing_balance + 0.001)
            ->sortByDesc(fn (Plan $plan) => (float) $plan->price)
            ->first();
    }

    /**
     * Start or extend one period of $plan.
     * Same plan: the period is added to the end. Different plan: the unused
     * value of the old plan (or remaining trial days) is added as extra time.
     */
    public function activate(Company $company, Plan $plan): CompanySubscription
    {
        $current = CompanySubscription::query()
            ->where('company_id', $company->id)
            ->whereIn('status', ['trialing', 'active'])
            ->orderByDesc('ends_at')
            ->first();

        $currentEnd = $this->endsAt($current);
        $live = $current && $currentEnd && $currentEnd->isFuture();

        if ($live && $current->status === 'active' && $current->plan_id === $plan->id) {
            $end = $plan->periodEndFrom($currentEnd);
            $current->update(['ends_at' => $end, 'next_billing_at' => $end]);

            return $current;
        }

        $bonusSeconds = 0;

        if ($live) {
            $remaining = now()->diffInSeconds($currentEnd);

            if ($current->status === 'trialing') {
                $bonusSeconds = $remaining;
            } elseif ($current->plan && (float) $current->plan->price > 0) {
                $oldPerSecond = (float) $current->price / max(1, now()->diffInSeconds($current->plan->periodEndFrom(now())));
                $newPerSecond = (float) $plan->price / max(1, now()->diffInSeconds($plan->periodEndFrom(now())));
                $bonusSeconds = (int) floor($remaining * $oldPerSecond / $newPerSecond);
            }
        }

        if ($current && in_array($current->status, ['trialing', 'active'], true)) {
            $current->update(['status' => $live ? 'cancelled' : 'expired', 'cancelled_at' => $live ? now() : null]);
        }

        $end = $plan->periodEndFrom(now())->addSeconds($bonusSeconds);

        return CompanySubscription::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => $end,
            'next_billing_at' => $end,
            'price' => $plan->price,
            'currency' => $plan->currency ?? 'KES',
            'billing_interval' => $plan->billing_interval,
            'provider' => 'mpesa',
            'metadata' => $bonusSeconds > 0 ? ['carried_over_days' => round($bonusSeconds / 86400, 1)] : null,
        ]);
    }
}
