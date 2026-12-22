<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Conversation;
use App\Models\Country;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Support\MetaBilling;
use App\Support\WhatsAppPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppPricingTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([['Kenya', 'KE', '254'], ['Uganda', 'UG', '256'], ['United States', 'US', '1'], ['Nigeria', 'NG', '234']] as [$name, $iso, $code]) {
            Country::create([
                'name' => $name, 'iso2' => $iso, 'iso3' => $iso.'X', 'phonecode' => $code, 'emoji' => '-',
                'capital' => '-', 'currency' => '-', 'currency_symbol' => '-', 'tld' => '-', 'region' => '-',
                'subregion' => '-', 'timezones' => [], 'emojiU' => '-', 'latitude' => '0', 'longitude' => '0', 'flag' => true,
            ]);
        }
        Cache::flush();

        $this->company = Company::create(['name' => 'Acme', 'status' => 'active']);
        $this->user = User::factory()->create(['is_superadmin' => true]);
        $this->user->attachToCompany($this->company, 'admin');
        $this->user->assignRole(Role::findOrCreate('admin', 'web'));
    }

    public function test_estimates_use_the_recipients_country_and_template_category(): void
    {
        $estimate = WhatsAppPricing::estimate(['254711000001', '+256 772 000000', '14155550100', '2348031234567'], 'marketing');

        $this->assertSame(4, $estimate['messages']);
        $this->assertSame(2, $estimate['priced']);
        $this->assertSame(2, $estimate['unpriced'], 'US and Nigeria are not in the configured price list');
        $this->assertEqualsWithDelta(0.045, $estimate['usd'], 0.0001);

        $otp = WhatsAppPricing::estimate(array_fill(0, 1000, '254711000001'), 'AUTHENTICATION');
        $this->assertEqualsWithDelta(4.0, $otp['usd'], 0.0001);
        $this->assertStringContainsString('1,000 authentication messages ≈ $4.00', WhatsAppPricing::summary($otp));
    }

    public function test_public_pricing_page_explains_who_pays_and_shows_rates(): void
    {
        $this->get('/whatsapp-pricing')
            ->assertOk()
            ->assertSee('You pay Meta')
            ->assertSee('Replies within 24 hours')
            ->assertSee('Kenya &amp; rest of Africa', false)
            ->assertSee('$0.0225')
            ->assertSee('$22.50')
            ->assertSee('data-cost-calc', false)
            ->assertSee('Add a payment method in WhatsApp Manager')
            ->assertSee(config('whatsapp_pricing.billing_url'), false);

        $this->get('/')->assertSee(route('whatsapp-pricing'), false);
        $this->get('/sitemap.xml')->assertSee('/whatsapp-pricing');
        $this->get('/docs/whatsapp-costs')->assertOk()->assertSee('131042');
    }

    public function test_checklist_asks_for_a_payment_method_until_confirmed(): void
    {
        $this->actingAs($this->user);

        $this->get('/admin')->assertInertia(fn ($page) => $page->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'payment')['done'] === false));
        $this->post('/admin/payment-method-added')->assertSessionHas('success');
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'payment')['done'] === true));

        $this->assertNotNull($this->company->fresh()->settings['meta_payment_method_confirmed_at'] ?? null);
        $this->assertTrue(MetaBilling::paymentMethodLikelyAdded());
    }

    public function test_payment_errors_show_a_warning_and_reopen_the_step(): void
    {
        $this->actingAs($this->user);
        MetaBilling::confirmPaymentMethod();

        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'w1', 'name' => 'A', 'status' => 'connected', 'access_token' => 't']);
        $number = WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'p1', 'phone_number' => '+254700000000', 'status' => 'connected', 'is_default' => true]);
        $contact = Contact::create(['company_id' => $this->company->id, 'phone' => '254711000001']);
        $conversation = Conversation::create(['company_id' => $this->company->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'status' => 'open']);
        Message::create(['company_id' => $this->company->id, 'conversation_id' => $conversation->id, 'whatsapp_phone_number_id' => $number->id, 'contact_id' => $contact->id, 'direction' => 'outbound', 'type' => 'template', 'status' => 'failed', 'error_code' => '131042', 'error_message' => 'Business eligibility payment issue']);

        $this->assertFalse(MetaBilling::paymentMethodLikelyAdded());

        $this->get('/admin')->assertInertia(fn ($page) => $page->where('paymentProblems', 1));

        // After fixing the card in Meta, confirming clears the old failures.
        $this->travel(1)->minutes();
        $this->post('/admin/payment-method-added');
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('paymentProblems', 0));
        $this->assertTrue(MetaBilling::paymentMethodLikelyAdded());
    }

    public function test_campaign_form_and_send_confirmation_show_the_estimate(): void
    {
        $this->actingAs($this->user);

        $template = MessageTemplate::create(['company_id' => $this->company->id, 'name' => 'promo', 'category' => 'marketing', 'language' => 'en', 'status' => 'approved', 'body' => 'Hi there!']);
        $list = ContactList::create(['company_id' => $this->company->id, 'name' => 'VIP', 'is_active' => true]);
        foreach (['254711000001', '254711000002', '254711000003'] as $phone) {
            $list->contacts()->attach(Contact::create(['company_id' => $this->company->id, 'phone' => $phone, 'status' => 'active']));
        }
        $list->contacts()->attach(Contact::create(['company_id' => $this->company->id, 'phone' => '254711000009', 'status' => 'blocked']));

        $this->getJson('/admin/campaigns/estimate?template_id='.$template->id.'&lists[]='.$list->id)->assertOk()
            ->assertJsonPath('data.recipients', 3)
            ->assertJsonPath('data.summary', fn ($s) => str_contains($s, '3 marketing messages ≈ $0.0675'))
            ->assertJsonPath('data.payment_method', false);

        $campaign = Campaign::create(['company_id' => $this->company->id, 'created_by' => $this->user->id, 'name' => 'Promo', 'message_template_id' => $template->id, 'status' => 'draft']);
        $campaign->contactLists()->attach($list);

        $this->get("/admin/campaigns/{$campaign->id}")->assertInertia(fn ($page) => $page->where('sendNote.recipients', 3)->where('sendNote.summary', fn ($s) => str_contains($s, '3 marketing messages')));
    }
}
