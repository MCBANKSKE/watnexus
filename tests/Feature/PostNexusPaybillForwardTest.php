<?php

namespace Tests\Feature;

use App\Jobs\ForwardPaybillToPostNexusJob;
use App\Models\Company;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** PostNexus plans are paid on the same PayBill: PN payments are passed on and not recorded here. */
class PostNexusPaybillForwardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.mpesa', ['environment' => 'sandbox', 'consumer_key' => 'ck', 'consumer_secret' => 'cs', 'shortcode' => '4329099', 'passkey' => 'pass', 'callback_token' => 'secret-token', 'c2b_version' => 'v1', 'account_prefix' => 'WN']);
        config()->set('services.postnexus', ['paybill_url' => 'https://post-nexus.test/webhooks/paybill', 'paybill_secret' => 'shared-secret', 'account_prefix' => 'PN']);
        Cache::flush();
    }

    protected function c2b(string $account, float $amount, string $receipt): array
    {
        return ['TransactionType' => 'Pay Bill', 'TransID' => $receipt, 'TransTime' => '20261227120000', 'TransAmount' => (string) $amount,
            'BusinessShortCode' => '4329099', 'BillRefNumber' => $account, 'MSISDN' => '254712345678', 'FirstName' => 'Wanjiru'];
    }

    public function test_pn_payments_are_accepted_signed_and_passed_on_without_being_recorded(): void
    {
        Http::fake(['https://post-nexus.test/*' => Http::response(['ok' => true, 'status' => 'paid'])]);

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/validate', $this->c2b('pn7k3qx#business', 2500, 'SLP1'))->assertJson(['ResultCode' => 0]);
        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/confirm', $this->c2b('pn7k3qx#business', 2500, 'SLP1'))->assertOk()->assertJson(['ResultCode' => 0]);

        Http::assertSent(function (Request $r) {
            $body = $r->body();
            $time = $r->header('X-PostNexus-Timestamp')[0];

            return $r->url() === 'https://post-nexus.test/webhooks/paybill'
                && $r->header('X-PostNexus-Signature')[0] === hash_hmac('sha256', $time.'.'.$body, 'shared-secret')
                && $r['TransID'] === 'SLP1' && $r['BillRefNumber'] === 'pn7k3qx#business' && $r['TransAmount'] === '2500';
        });
        $this->assertSame(0, Payment::withoutGlobalScopes()->count(), 'WatNexus records nothing for PostNexus payments');
    }

    public function test_a_failed_forward_is_retried_from_the_queue(): void
    {
        Queue::fake();
        Http::fake(['https://post-nexus.test/*' => Http::response(['ok' => false], 503)]);

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/confirm', $this->c2b('PN7K3QX', 1000, 'SLP2'))->assertOk();

        Queue::assertPushed(ForwardPaybillToPostNexusJob::class, fn ($job) => $job->payload['TransID'] === 'SLP2');
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_without_forwarding_set_up_pn_payments_are_rejected_at_validation(): void
    {
        config()->set('services.postnexus.paybill_url', null);

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/validate', $this->c2b('PN7K3QX', 1000, 'SLP3'))->assertJson(['ResultCode' => 'C2B00012']);
    }

    public function test_watnexus_payments_work_as_before(): void
    {
        Http::fake();
        $company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $account = app(BillingService::class)->accountNumber($company);

        $this->postJson('/api/v1/billing/callbacks/secret-token/c2b/confirm', $this->c2b($account, 2500, 'SLP4'))->assertOk();

        $this->assertSame($company->id, Payment::withoutGlobalScopes()->firstOrFail()->company_id);
        Http::assertNothingSent();
    }
}
