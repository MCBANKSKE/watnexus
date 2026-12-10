<?php

namespace Tests\Feature;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_has_tour_comparison_pricing_and_faq(): void
    {
        Plan::query()->delete();

        $this->get('/')
            ->assertOk()
            ->assertSee('Meta Tech Provider')
            ->assertSee('id="tour"', false)
            ->assertSee('{{contact.first_name}}', false)
            ->assertSee('Outgrown the WhatsApp Business app?')
            ->assertSee('id="pricing"', false)
            ->assertSee('Start free today')
            ->assertSee('free while in early access')
            ->assertSee('What does it cost to send a message?')
            ->assertSee('#pricing', false);
    }

    public function test_active_plans_are_listed_with_prices_and_limits(): void
    {
        Plan::query()->delete();
        Plan::create(['name' => 'starter', 'display_name' => 'Starter', 'price' => 0, 'currency' => 'KES', 'billing_interval' => 'monthly', 'whatsapp_numbers_limit' => 1, 'messages_limit' => 1000, 'is_active' => true, 'sort_order' => 1]);
        Plan::create(['name' => 'growth', 'display_name' => 'Growth', 'description' => 'For growing teams', 'price' => 2500, 'currency' => 'KES', 'billing_interval' => 'monthly', 'whatsapp_numbers_limit' => 3, 'messages_limit' => null, 'is_active' => true, 'is_default' => true, 'sort_order' => 2]);
        Plan::create(['name' => 'hidden', 'display_name' => 'Legacy plan', 'price' => 99, 'is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Starter', 'Free', '1 WhatsApp number', '1,000 messages / month', 'Most popular', 'Growth', 'KES', '2,500', '/ month', 'Unlimited messages / month'])
            ->assertSee('Pay WatNexus for the platform.')
            ->assertDontSee('Legacy plan')
            ->assertDontSee('Start free today');
    }

    public function test_billing_plans_show_the_free_trial_and_mpesa_prices(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Try everything free for 7 days')
            ->assertSeeInOrder(['Free trial', 'Free', 'for 7 days', 'Starter', '2,500', '/ month', 'Business', '5,000', '/ month', 'Starter yearly', '25,000', '/ year', 'Save KES 5,000'])
            ->assertSee('Start free trial');
    }
}
