<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\Billing\MpesaClient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** The company's WatNexus plan: status, M-Pesa payments (phone prompt or Paybill), usage and history. */
class BillingController extends Controller
{
    public function __construct(protected BillingService $billing) {}

    public function index(Request $request, MpesaClient $mpesa)
    {
        $company = $request->attributes->get('company');
        $state = $this->billing->state($company);
        $plan = $state['plan'];
        $plans = Plan::purchasable()->values();
        $numbers = WhatsAppPhoneNumber::query()->where('status', 'connected')->orderByDesc('is_default')->orderBy('id')->get();
        $paused = $this->billing->pausedNumbers($company)->pluck('id')->all();
        $smallest = $plans->pluck('whatsapp_numbers_limit')->filter(fn ($l) => $l !== null)->min();
        $mpesaPhone = BillingService::mpesaPhone($company->phone);
        $pending = Payment::query()->where('method', 'stk')->where('status', 'pending')->where('created_at', '>=', now()->subMinutes(5))->latest()->first();

        return Inertia::render('Billing', [
            'state' => [
                'status' => $state['status'],
                'plan' => $plan ? ['id' => $plan->id, 'name' => $plan->display_name, 'interval' => $plan->billing_interval, 'numbers_limit' => $plan->whatsapp_numbers_limit, 'trial' => $plan->isTrial()] : null,
                'ends_at' => $state['ends_at']?->toIso8601String(),
                'days_left' => $state['days_left'],
                'balance' => $state['balance'],
                'account' => $state['account'],
            ],
            'plans' => $plans->map(fn (Plan $p) => [
                'id' => $p->id,
                'name' => $p->display_name,
                'price' => (float) $p->price,
                'interval' => $p->billing_interval,
                'featured' => (bool) $p->is_default,
                'savings' => $p->features['savings'] ?? null,
                'numbers' => $p->whatsapp_numbers_limit,
                'users' => $p->users_limit,
                'contacts' => $p->contacts_limit,
                'due' => $this->billing->amountDue($company, $p),
                'over' => $this->billing->overLimits($company, $p),
            ]),
            'renewPlanId' => $this->billing->planToRenew($company)?->id,
            'planChosen' => (bool) data_get($company->settings, 'billing_plan_id'),
            'usage' => array_values($this->billing->usage($company)),
            'payments' => Payment::query()->latest()->limit(20)->get()->map(fn (Payment $p) => [
                'id' => $p->id,
                'date' => $p->created_at?->toIso8601String(),
                'amount' => (float) $p->amount,
                'method' => ['stk' => 'Phone prompt', 'paybill' => 'Paybill', 'manual' => 'Recorded'][$p->method] ?? $p->method,
                'receipt' => $p->receipt_number,
                'status' => $p->status,
            ]),
            'numbers' => ($smallest !== null && $numbers->count() > $smallest) ? $numbers->map(fn ($n) => [
                'id' => $n->id, 'phone_number' => $n->phone_number, 'display_name' => $n->display_name, 'is_default' => (bool) $n->is_default, 'paused' => in_array($n->id, $paused, true),
            ]) : null,
            'keepNumbers' => $this->billing->includedNumberIds($company),
            'pausedCount' => count($paused),
            'phone' => $mpesaPhone ? '0'.substr($mpesaPhone, 3) : '',
            'mpesaReady' => $mpesa->isConfigured(),
            'paybill' => $mpesa->shortcode(),
            'pending' => $pending ? ['id' => $pending->id, 'amount' => (float) $pending->amount, 'phone' => $pending->phone] : null,
        ]);
    }

    public function pay(Request $request)
    {
        $data = $request->validate(['plan' => ['required', 'integer'], 'phone' => ['required', 'string', 'max:20']], [], ['phone' => 'M-Pesa phone number']);
        $plan = Plan::purchasable()->firstWhere('id', $data['plan']);
        abort_unless($plan, 404);

        try {
            $payment = $this->billing->startStkPayment($request->attributes->get('company'), $plan, $data['phone'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', 'Payment not started: '.$e->getMessage());
        }

        return $payment
            ? back()->with('info', 'Check your phone: enter your M-Pesa PIN to pay KES '.number_format((float) $payment->amount).'.')
            : back()->with('success', "{$plan->display_name} activated — paid from your WatNexus credit.");
    }

    /** Polled while a phone prompt is pending. */
    public function check(Payment $payment)
    {
        $payment = $this->billing->refresh($payment);

        return response()->json(['data' => [
            'status' => $payment->status,
            'pending' => $payment->isPending(),
            'message' => match ($payment->status) {
                'paid' => 'Thank you! KES '.number_format((float) $payment->amount).' received'.($payment->receipt_number ? " (receipt {$payment->receipt_number})" : '').'. Your plan is active.',
                'cancelled' => 'The M-Pesa prompt was cancelled. You can try again or pay via Paybill.',
                'pending' => null,
                default => $payment->result_description ?: 'M-Pesa did not complete the payment.',
            },
        ]]);
    }

    public function choosePlan(Request $request)
    {
        $plan = Plan::purchasable()->firstWhere('id', $request->integer('plan'));
        abort_unless($plan, 404);
        $this->billing->choosePlan($request->attributes->get('company'), $plan);

        return back()->with('success', "Paybill payments will now pay for {$plan->display_name}");
    }

    public function saveNumbers(Request $request)
    {
        $company = $request->attributes->get('company');
        $ids = WhatsAppPhoneNumber::query()->where('status', 'connected')->pluck('id')
            ->intersect(array_map('intval', (array) $request->input('numbers', [])))->values()->all();

        if ($ids === []) {
            return back()->with('warning', 'Choose at least one number');
        }

        $this->billing->chooseNumbers($company, $ids);
        $limit = $this->billing->state($company->fresh())['plan']?->whatsapp_numbers_limit;

        return back()->with('success', 'Numbers saved'.($limit !== null && count($ids) > $limit ? ". Your plan includes {$limit}, so only the first {$limit} you ticked will send." : ''));
    }
}
