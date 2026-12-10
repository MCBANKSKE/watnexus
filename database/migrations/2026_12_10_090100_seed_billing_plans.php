<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The WatNexus plans. Data migration so every environment gets them;
 * prices can be changed later in Super Admin → Plans.
 */
return new class extends Migration
{
    public function up(): void
    {
        $business = ['whatsapp_numbers_limit' => 3, 'users_limit' => 10, 'contacts_limit' => 50000];
        $starter = ['whatsapp_numbers_limit' => 1, 'users_limit' => 3, 'contacts_limit' => 5000];

        $plans = [
            ['name' => 'trial', 'display_name' => 'Free trial', 'description' => 'Everything in Business for 7 days. No payment needed.', 'price' => 0, 'billing_interval' => 'monthly', 'sort_order' => 1, 'is_default' => false, 'features' => ['trial' => true, 'trial_days' => 7]] + $business,
            ['name' => 'starter_monthly', 'display_name' => 'Starter', 'description' => 'For small businesses with one WhatsApp number.', 'price' => 2500, 'billing_interval' => 'monthly', 'sort_order' => 2, 'is_default' => false, 'features' => []] + $starter,
            ['name' => 'business_monthly', 'display_name' => 'Business', 'description' => 'For growing teams with several numbers.', 'price' => 5000, 'billing_interval' => 'monthly', 'sort_order' => 3, 'is_default' => true, 'features' => []] + $business,
            ['name' => 'starter_yearly', 'display_name' => 'Starter yearly', 'description' => 'Starter paid once a year. Save KES 5,000.', 'price' => 25000, 'billing_interval' => 'yearly', 'sort_order' => 4, 'is_default' => false, 'features' => ['savings' => 'Save KES 5,000']] + $starter,
        ];

        foreach ($plans as $plan) {
            $plan['features'] = json_encode($plan['features']);
            DB::table('plans')->updateOrInsert(
                ['name' => $plan['name']],
                $plan + ['currency' => 'KES', 'is_active' => true, 'messages_limit' => null, 'otp_limit' => null, 'api_requests_limit' => null, 'campaigns_limit' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        DB::table('plans')->whereIn('name', ['trial', 'starter_monthly', 'business_monthly', 'starter_yearly'])
            ->whereNotIn('id', DB::table('company_subscriptions')->select('plan_id'))
            ->delete();
    }
};
