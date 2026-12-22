<?php

namespace Tests\Feature;

use App\Exceptions\SubscriptionRequiredException;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Notifications\SubscriptionReminder;
use App\Services\ApiKey\ApiKeyService;
use App\Services\Billing\BillingService;
use App\Services\Billing\MpesaClient;
use App\Services\Campaign\SendCampaignService;
use App\Services\Contacts\ContactImportService;
use App\Services\Messaging\OutboundMessageService;
use App\Support\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.mpesa', [
            'environment' => 'sandbox',
            'consumer_key' => 'ck',
            'consumer_secret' => 'cs',
            'shortcode' => '600100',
            'passkey' => 'pass',
            'callback_token' => 'secret-token',
            'c2b_version' => 'v1',
            'account_prefix' => 'WN',
        ]);
        Cache::flush();

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create();
        $this->user->attachToCompany($this->company, 'admin');
    }

    protected function billing(): BillingService
    {
        return app(BillingService::class);
    }

    protected function plan(string $name): Plan
    {
        return Plan::where('name', $name)->firstOrFail();
    }

    protected function fakeMpesa(array $extra = []): void
    {
        Http::fake($extra + [
            'https://sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => '3599']),
            'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest' => Http::response([
                'MerchantRequestID' => 'm-1', 'CheckoutRequestID' => 'ws_CO_1', 'ResponseCode' => '0', 'CustomerMessage' => 'Success',
            ]),
        ]);
    }

    protected function stkCallback(string $checkout, int $code, ?float $amount = null, ?string $receipt = null): array
    {
        $callback = ['MerchantRequestID' => 'm-1', 'CheckoutRequestID' => $checkout, 'ResultCode' => $code, 'ResultDesc' => $code ? 'Request cancelled by user' : 'The service request is processed successfully.'];

        if ($code === 0) {
            $callback['CallbackMetadata'] = ['Item' => [
                ['Name' => 'Amount', 'Value' => $amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ]];
        }

        return ['Body' => ['stkCallback' => $callback]];
    }

    protected function c2b(string $account, float $amount, string $receipt): array
    {
        return [
            'TransactionType' => 'Pay Bill', 'TransID' => $receipt, 'TransTime' => '20261210120000', 'TransAmount' => (string) $amount,
            'BusinessShortCode' => '600100', 'BillRefNumber' => $account, 'MSISDN' => '2547 ***** 678', 'FirstName' => 'JANE',
        ];
    }

    public function test_plans_are_seeded(): void
    {
        $this->assertSame(['trial', 'starter_monthly', 'business_monthly', 'starter_yearly'], Plan::orderBy('sort_order')->pluck('name')->all());
        $this->assertSame([2500.0, 5000.0, 25000.0], Plan::purchasable()->pluck('price')->map(fn ($p) => (float) $p)->all());
        $this->assertTrue($this->plan('trial')->isTrial());
        $this->assertSame(7, $this->plan('trial')->trialDays());
    }

    public function test_new_company_gets_a_seven_day_trial_and_an_account_number(): void
    {
        $state = $this->billing()->state($this->company);

        $this->assertSame('trialing', $state['status']);
        $this->assertTrue($state['can_send']);
        $this->assertSame(7, $state['days_left']);
        $this->assertMatchesRegularExpression('/^WN[2-9A-HJ-NP-Z]{5}$/', $state['account']);
        $this->assertSame($state['account'], $this->company->fresh()->billing_account);
        $this->assertSame(1, CompanySubscription::where('company_id', $this->company->id)->count());
    }

    public function test_sending_stops_when_the_trial_ends(): void
    {
        $this->billing()->current($this->company);
        $this->travel(8)->days();

        $this->assertFalse($this->billing()->canSend($this->company));
        $this->expectException(SubscriptionRequiredException::class);
        $this->expectExceptionMessage('Your 7-day free trial has ended.');
        $this->billing()->ensureCanSend($this->company);
    }

    public function test_api_returns_402_when_the_plan_has_ended(): void
    {
        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);
        WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 700 000000', 'status' => 'connected', 'is_default' => true]);
        $key = app(ApiKeyService::class)->generate($this->company, $this->user, 'Prod', ['*'])['plain_text_key'];

        $this->billing()->current($this->company);
        $this->travel(8)->days();
        app(CompanyContext::class)->forget();

        $this->withToken($key)->postJson('/api/v1/messages/send', ['to' => '254711000001', 'message' => 'Hi'])
            ->assertStatus(402)
            ->assertJsonPath('success', false);

        $this->assertSame(0, Message::withoutGlobalScopes()->count());
    }

    public function test_stk_push_payment_activates_the_plan_and_keeps_remaining_trial_days(): void
    {
        $this->fakeMpesa();
        $this->billing()->current($this->company);
        $this->travel(2)->days();

        $payment = $this->billing()->startStkPayment($this->company, $this->plan('starter_monthly'), '0712 345 678', $this->user);

        Http::assertSent(function (Request $request) {
            return str_ends_with($request->url(), '/stkpush/v1/processrequest')
                && $request['PhoneNumber'] === '254712345678'
                && $request['Amount'] === 2500
                && $request['PartyB'] === '600100'
                && $request['TransactionType'] === 'CustomerPayBillOnline'
                && $request['AccountReference'] === $this->company->fresh()->billing_account
                && str_contains($request['CallBackURL'], '/api/v1/billing/callbacks/secret-token/stk')
                && ! str_contains(strtolower($request['CallBackURL']), 'mpesa');
        });
        $this->assertSame('pending', $payment->status);
        $this->assertSame('ws_CO_1', $payment->checkout_request_id);

        $this->postJson('/api/v1/billing/callbacks/secret-token/stk', $this->stkCallback('ws_CO_1', 0, 2500, 'SLK1ABC2DE'))
            ->assertOk()->assertJson(['ResultCode' => 0]);

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('SLK1ABC2DE', $payment->receipt_number);

        $state = $this->billing()->state($this->company->fresh());
        $this->assertSame('active', $state['status']);
        $this->assertSame('starter_monthly', $state['plan']->name);
        // One month plus the ~5 unused trial days.
        $this->assertTrue($state['ends_at']->between(now()->addMonth()->addDays(5)->subHour(), now()->addMonth()->addDays(5)->addHour()));
        $this->assertSame(0.0, $state['balance']);
    }

    public function test_cancelled_prompt_is_marked_and_callback_token_is_checked(): void
    {
        $this->fakeMpesa();
        $payment = $this->billing()->startStkPayment($this->company, $this->plan('business_monthly'), '254712345678');

        $this->postJson('/api/v1/billing/callbacks/wrong/stk', $this->stkCallback('ws_CO_1', 0, 5000, 'X1'))->assertNotFound();
        $this->assertSame('pending', $payment->fresh()->status);

        $this->postJson('/api/v1/billing/callbacks/secret-token/stk', $this->stkCallback('ws_CO_1', 1032))->assertOk();
        $this->assertSame('cancelled', $payment->fresh()->status);
        $this->assertSame('trialing', $this->billing()->state($this->company)['status']);
    }

    public function test_invalid_phone_is_rejected_before_calling_mpesa(): void
    {
        $this->fakeMpesa();

        try {
            $this->billing()->startStkPayment($this->company, $this->plan('starter_monthly'), '+44 7911 123456');
            $this->fail('Expected an exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Safaricom M-Pesa number', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_paybill_payment_with_account_number_is_matched_automatically(): void
    {
        $account = $this->billing()->accountNumber($this->company);
        $this->billing()->choosePlan($this->company, $this->plan('business_monthly'));

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/validate', $this->c2b(strtolower($account), 5000, 'SLP0000001'))
            ->assertJson(['ResultCode' => 0]);
        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/validate', $this->c2b('NOPE123', 5000, 'SLP0000001'))
            ->assertJson(['ResultCode' => 'C2B00012']);

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/confirm', $this->c2b(' '.strtolower($account), 5000, 'SLP0000001'))
            ->assertOk()->assertJson(['ResultCode' => 0]);
        // Safaricom retries the same confirmation.
        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/confirm', $this->c2b($account, 5000, 'SLP0000001'))->assertOk();

        $this->assertSame(1, Payment::withoutGlobalScopes()->count());
        $payment = Payment::withoutGlobalScopes()->first();
        $this->assertSame(['paybill', 'paid', $this->company->id], [$payment->method, $payment->status, $payment->company_id]);

        $state = $this->billing()->state($this->company->fresh());
        $this->assertSame('business_monthly', $state['plan']->name);
        $this->assertSame('active', $state['status']);
    }

    public function test_partial_paybill_payments_add_up_and_overpayment_is_kept_as_credit(): void
    {
        $account = $this->billing()->accountNumber($this->company);
        $this->billing()->choosePlan($this->company, $this->plan('starter_monthly'));

        $this->billing()->handlePaybill($this->c2b($account, 1000, 'R1'));
        $this->assertSame('trialing', $this->billing()->state($this->company->fresh())['status']);
        $this->assertSame(1000.0, (float) $this->company->fresh()->billing_balance);
        $this->assertSame(1500, $this->billing()->amountDue($this->company->fresh(), $this->plan('starter_monthly')));

        $this->billing()->handlePaybill($this->c2b($account, 2000, 'R2'));
        $company = $this->company->fresh();
        $this->assertSame('active', $this->billing()->state($company)['status']);
        $this->assertSame(500.0, (float) $company->billing_balance);
    }

    public function test_paybill_with_unknown_account_is_kept_for_review_and_can_be_assigned(): void
    {
        $payment = $this->billing()->handlePaybill($this->c2b('WRONG', 2500, 'R9'));

        $this->assertNull($payment->company_id);
        $this->assertSame('unmatched', $payment->status);

        $payment->update(['company_id' => $this->company->id, 'status' => 'pending']);
        $this->billing()->credit($this->company, $payment, $this->plan('starter_monthly'));

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('starter_monthly', $this->billing()->state($this->company->fresh())['plan']->name);
    }

    public function test_same_money_is_not_credited_twice_when_prompt_and_paybill_both_report_it(): void
    {
        $this->fakeMpesa();
        $account = $this->billing()->accountNumber($this->company);
        $payment = $this->billing()->startStkPayment($this->company, $this->plan('starter_monthly'), '0712345678');

        // Paybill confirmation arrives first with the same receipt…
        $this->billing()->handlePaybill($this->c2b($account, 2500, 'SAME123'));
        // …then the STK callback.
        $this->billing()->handleStkCallback($this->stkCallback('ws_CO_1', 0, 2500, 'SAME123'));

        $company = $this->company->fresh();
        $this->assertSame(0.0, (float) $company->billing_balance);
        $this->assertSame('paid', $payment->fresh()->status);
        $end = $this->billing()->state($company)['ends_at'];
        $this->assertTrue($end->lt(now()->addMonth()->addDays(8)), 'Only one month should have been bought');
    }

    public function test_pending_prompt_is_resolved_by_status_query(): void
    {
        $this->fakeMpesa([
            'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query' => Http::response(['ResponseCode' => '0', 'ResultCode' => '0', 'ResultDesc' => 'The service request is processed successfully.']),
        ]);
        $payment = $this->billing()->startStkPayment($this->company, $this->plan('starter_monthly'), '0712345678');

        $this->assertTrue($this->billing()->refresh($payment)->isPending(), 'Too early to query');

        $this->travel(30)->seconds();
        $this->assertSame('paid', $this->billing()->refresh($payment->fresh())->status);
        $this->assertSame('active', $this->billing()->state($this->company->fresh())['status']);
    }

    public function test_renewing_extends_and_upgrading_carries_over_unused_value(): void
    {
        $starter = $this->plan('starter_monthly');
        $this->billing()->recordManual($this->company, 2500, 'M1', $starter);
        $firstEnd = $this->billing()->state($this->company->fresh())['ends_at'];

        $this->billing()->recordManual($this->company, 2500, 'M2', $starter);
        $this->assertTrue($this->billing()->state($this->company->fresh())['ends_at']->eq($starter->periodEndFrom($firstEnd)));

        // ~2 months of Starter left (≈ KES 5,000) → about one extra month of Business.
        $this->billing()->recordManual($this->company, 5000, 'M3', $this->plan('business_monthly'));
        $state = $this->billing()->state($this->company->fresh());
        $this->assertSame('business_monthly', $state['plan']->name);
        $this->assertTrue($state['ends_at']->between(now()->addMonths(2)->subDays(3), now()->addMonths(2)->addDays(3)));
        $this->assertSame(1, CompanySubscription::where('company_id', $this->company->id)->whereIn('status', ['active', 'trialing'])->count());

        $this->expectExceptionMessage('already been recorded');
        $this->billing()->recordManual($this->company, 5000, 'm3');
    }

    public function test_yearly_plan_lasts_a_year(): void
    {
        $this->billing()->recordManual($this->company, 25000, 'Y1', $this->plan('starter_yearly'));
        $this->billing()->current($this->company); // no trial bonus expected beyond 7 days

        $end = $this->billing()->state($this->company->fresh())['ends_at'];
        $this->assertTrue($end->between(now()->addYear()->subMinute(), now()->addYear()->addDays(8)));
    }

    public function test_contact_limit_is_enforced_on_import(): void
    {
        $this->billing()->recordManual($this->company, 2500, 'C1', $this->plan('starter_monthly'));
        $this->plan('starter_monthly')->update(['contacts_limit' => 2]);
        Contact::create(['company_id' => $this->company->id, 'phone' => '254700000001', 'status' => 'active']);

        $csv = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, "phone\n254700000001\n254700000002\n254700000003\n");

        $result = app(ContactImportService::class)->import($this->company, $csv, null, '254');

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['skipped']);
        $this->assertStringContainsString('your plan allows 2 contacts', $result['errors'][0]);
        $this->assertSame(2, Contact::forCompany($this->company)->count());
    }

    public function test_daily_check_expires_plans_and_emails_reminders(): void
    {
        Notification::fake();
        $this->billing()->current($this->company);

        $this->travel(5)->days();
        $this->artisan('billing:check-subscriptions')->assertSuccessful();
        $this->artisan('billing:check-subscriptions')->assertSuccessful();
        Notification::assertSentToTimes($this->user, SubscriptionReminder::class, 1);

        $this->travel(3)->days();
        $this->artisan('billing:check-subscriptions')->assertSuccessful();
        Notification::assertSentTo($this->user, SubscriptionReminder::class, fn ($n) => $n->kind === 'ended');
        $this->assertSame('expired', CompanySubscription::where('company_id', $this->company->id)->first()->status);

        $state = $this->billing()->state($this->company->fresh());
        $this->assertSame('expired', $state['status']);
        $this->assertFalse($state['can_send']);
    }

    public function test_billing_page_sends_a_prompt_and_shows_paybill_details(): void
    {
        $this->fakeMpesa();
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($this->user);
        $account = $this->billing()->accountNumber($this->company);

        $business = $this->plan('business_monthly');
        $this->get('/admin/billing')->assertOk()->assertInertia(fn ($page) => $page->component('Billing')
            ->where('state.plan.trial', true)->where('paybill', '600100')->where('state.account', $account)
            ->where('plans', fn ($plans) => (float) collect($plans)->firstWhere('id', $business->id)['due'] === 5000.0));

        $this->post('/admin/billing/pay', ['plan' => $business->id, 'phone' => '0712345678'])->assertSessionHasNoErrors();

        $this->assertSame('pending', Payment::first()->status);
        $this->get('/admin/billing')->assertInertia(fn ($page) => $page->where('pending.id', Payment::first()->id));
    }

    public function test_register_c2b_urls_command(): void
    {
        $this->fakeMpesa([
            'https://sandbox.safaricom.co.ke/mpesa/c2b/v1/registerurl' => Http::response(['ResponseCode' => '0', 'ResponseDescription' => 'Success']),
        ]);

        $this->artisan('billing:register-c2b-urls')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/c2b/v1/registerurl')
            && $request['ShortCode'] === '600100'
            && str_ends_with($request['ConfirmationURL'], '/api/v1/billing/callbacks/'.MpesaClient::callbackToken().'/c2b/confirm'));
    }

    public function test_paybill_without_a_chosen_plan_buys_the_plan_the_amount_covers(): void
    {
        $account = $this->billing()->accountNumber($this->company);

        $this->billing()->handlePaybill($this->c2b($account, 3000, 'A1'));
        $company = $this->company->fresh();
        $this->assertSame('starter_monthly', $this->billing()->state($company)['plan']->name);
        $this->assertSame(500.0, (float) $company->billing_balance);

        // Next payment renews the same plan.
        $this->billing()->handlePaybill($this->c2b($account, 2000, 'A2'));
        $this->assertSame('starter_monthly', $this->billing()->state($this->company->fresh())['plan']->name);
        $this->assertSame(0.0, (float) $this->company->fresh()->billing_balance);
    }

    public function test_dashboard_banner_warns_before_and_after_the_trial_ends(): void
    {
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->billing()->current($this->company);

        $banner = fn () => collect($this->actingAs($this->user)->get('/admin')->assertOk()->viewData('page')['props']['banners'])->pluck('text')->implode(' | ');

        $this->assertStringNotContainsString('Your free trial ends in', $banner());

        $this->travel(5)->days();
        $this->assertStringContainsString('Your free trial ends in 2 days.', $banner());

        $this->travel(3)->days();
        $this->assertStringContainsString('Your free trial has ended. Messages are paused until you pay.', $banner());
    }

    /** @return array<int, WhatsAppPhoneNumber> three connected numbers, the second is the default */
    protected function threeNumbers(): array
    {
        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme', 'status' => 'connected', 'access_token' => 'tok']);

        return collect([1, 2, 3])->map(fn ($i) => WhatsAppPhoneNumber::create([
            'company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => "pn-{$i}",
            'phone_number' => "+254 700 00000{$i}", 'status' => 'connected', 'is_default' => $i === 2,
        ]))->all();
    }

    public function test_trial_covers_three_numbers_but_starter_pauses_the_extra_ones(): void
    {
        [$first, $default, $third] = $this->threeNumbers();
        $contact = Contact::create(['company_id' => $this->company->id, 'phone' => '254711000001', 'status' => 'active']);
        $outbound = app(OutboundMessageService::class);

        $this->assertSame([], $this->billing()->pausedNumbers($this->company)->all());
        $this->assertSame([], $this->billing()->overLimits($this->company, $this->plan('business_monthly')));
        $this->assertSame(['numbers' => 'You have 3 WhatsApp numbers; this plan includes 1.'], $this->billing()->overLimits($this->company, $this->plan('starter_monthly')));

        $this->billing()->recordManual($this->company, 2500, 'S1', $this->plan('starter_monthly'));
        $company = $this->company->fresh();

        // The default number keeps sending; the others are paused.
        $this->assertSame([$default->id], $this->billing()->includedNumberIds($company));
        $this->assertSame([$first->id, $third->id], $this->billing()->pausedNumbers($company)->pluck('id')->all());
        $outbound->queue($company, $default, $contact, ['type' => 'text', 'body' => 'Hi']);

        try {
            $outbound->queue($company, $third, $contact, ['type' => 'text', 'body' => 'Hi']);
            $this->fail('Paused number should not send');
        } catch (SubscriptionRequiredException $e) {
            $this->assertStringContainsString('+254 700 000003 is paused: your Starter plan includes 1 WhatsApp number', $e->getMessage());
        }

        // The company can choose which number to keep.
        $this->billing()->chooseNumbers($company, [$third->id]);
        $this->assertSame([$third->id], $this->billing()->includedNumberIds($company->fresh()));

        // Upgrading un-pauses everything.
        $this->billing()->recordManual($company->fresh(), 5000, 'B1', $this->plan('business_monthly'));
        $this->assertCount(0, $this->billing()->pausedNumbers($company->fresh()));
    }

    public function test_campaign_from_a_paused_number_is_refused(): void
    {
        [, $default, $third] = $this->threeNumbers();
        $this->billing()->recordManual($this->company, 2500, 'S1', $this->plan('starter_monthly'));
        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en', 'status' => 'approved', 'body' => 'Hello']);
        $campaign = Campaign::create([
            'company_id' => $this->company->id, 'name' => 'Promo', 'status' => 'draft',
            'message_template_id' => $template->id, 'whatsapp_phone_number_id' => $third->id,
        ]);

        $this->expectException(SubscriptionRequiredException::class);
        app(SendCampaignService::class)->handle($campaign);
    }

    public function test_billing_page_warns_about_smaller_plans_and_lets_you_choose_numbers(): void
    {
        [$first, $default, $third] = $this->threeNumbers();
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($this->user);

        $starter = $this->plan('starter_monthly');
        $this->get('/admin/billing')->assertInertia(fn ($page) => $page
            ->where('plans', fn ($plans) => collect($plans)->firstWhere('id', $starter->id)['over'] === ['numbers' => 'You have 3 WhatsApp numbers; this plan includes 1.'])
            ->has('numbers', 3)
            ->where('keepNumbers', [$default->id, $first->id, $third->id]));

        $this->post('/admin/billing/numbers', ['numbers' => [(string) $third->id]]);
        $this->assertSame([$third->id], data_get($this->company->fresh()->settings, 'billing_number_ids'));

        $this->billing()->recordManual($this->company->fresh(), 2500, 'S1', $starter);

        $this->get('/admin/billing')->assertInertia(fn ($page) => $page->where('pausedCount', 2));
        $banners = collect($this->get('/admin')->viewData('page')['props']['banners'])->pluck('text')->implode(' ');
        $this->assertStringContainsString('2 WhatsApp numbers are paused: your Starter plan includes 1.', $banners);
        $this->get('/admin/phone-numbers')->assertOk()->assertInertia(fn ($page) => $page->where('numbers', fn ($n) => collect($n)->pluck('plan')->sort()->values()->all() === ['included', 'paused', 'paused']));
    }

    public function test_register_command_falls_back_to_c2b_v2_when_v1_rejects_the_token(): void
    {
        $this->fakeMpesa([
            'https://sandbox.safaricom.co.ke/mpesa/c2b/v1/registerurl' => Http::response(['errorCode' => '404.001.03', 'errorMessage' => 'Invalid Access Token'], 404),
            'https://sandbox.safaricom.co.ke/mpesa/c2b/v2/registerurl' => Http::response(['ResponseCode' => '0', 'ResponseDescription' => 'Success']),
        ]);

        $this->artisan('billing:register-c2b-urls')
            ->expectsOutputToContain('Access token: OK')
            ->expectsOutputToContain('Invalid Access Token')
            ->expectsOutputToContain('Registered with C2B v2: Success')
            ->expectsOutputToContain('Set MPESA_C2B_VERSION=v2')
            ->assertSuccessful();
    }

    public function test_register_command_explains_a_missing_c2b_product(): void
    {
        $this->fakeMpesa([
            'https://sandbox.safaricom.co.ke/mpesa/c2b/*' => Http::response(['errorCode' => '404.001.03', 'errorMessage' => 'Invalid Access Token'], 404),
        ]);

        $this->artisan('billing:register-c2b-urls')
            ->expectsOutputToContain('this Daraja app is not allowed to register Paybill URLs')
            ->expectsOutputToContain('must include "C2B"')
            ->assertFailed();

        // Fresh token tried before giving up: 1 for the check + 1 retry per version.
        Http::assertSentCount(1 + 2 * 2 + 2);
    }

    public function test_register_command_explains_already_registered_urls(): void
    {
        $this->fakeMpesa([
            'https://sandbox.safaricom.co.ke/mpesa/c2b/v1/registerurl' => Http::response(['errorCode' => '500.003.1001', 'errorMessage' => 'URLs are already registered'], 500),
        ]);

        $this->artisan('billing:register-c2b-urls')
            ->expectsOutputToContain('already registered for this Paybill')
            ->expectsOutputToContain('pay KES 10 via Paybill')
            ->assertSuccessful();
    }

    public function test_sidebar_is_grouped_in_daily_use_order(): void
    {
        $nav = file_get_contents(resource_path('js/lib/nav.js'));
        $nav = substr($nav, 0, strpos($nav, 'superAdminNav'));

        $this->assertMatchesRegularExpression('/'.implode('.*', array_map(fn ($l) => preg_quote("'{$l}'", '/'), [
            'Dashboard', 'Chat', 'Calls',
            'Customers', 'Contacts', 'Contact lists',
            'Messaging', 'Bulk campaigns', 'Message templates', 'Conversation history',
            'WhatsApp', 'Phone numbers', 'Business profile', 'WhatsApp accounts', 'Connect WhatsApp',
            'Settings', 'Team', 'Plan & billing', 'API keys',
        ])).'/s', $nav);
    }
}
