<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Plan;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\WhatsApp\Webhooks\ProcessWhatsAppWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * While a plan has lapsed or the company is suspended, WhatsApp keeps sending
 * webhooks. Nothing is dropped: customer messages, phone-app messages and
 * delivery statuses are stored, so the inbox matches the phone again as soon
 * as the company pays or is reactivated.
 */
class PausedAccountMessageFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');

        $this->company = Company::create(['name' => 'Mama Mboga', 'status' => 'active']);
        $this->owner = User::factory()->create(['is_superadmin' => true]);
        $this->owner->attachToCompany($this->company, 'admin');
        $this->owner->assignRole(Role::findOrCreate('admin', 'web'));
        $account = WhatsAppAccount::create(['company_id' => $this->company->id, 'business_account_id' => 'waba-1', 'name' => 'Mama Mboga', 'status' => 'connected', 'access_token' => 'tok', 'connection_method' => WhatsAppAccount::METHOD_COEXISTENCE]);
        WhatsAppPhoneNumber::create(['company_id' => $this->company->id, 'whatsapp_account_id' => $account->id, 'phone_number_id' => 'pn-1', 'phone_number' => '+254 716 000827', 'status' => 'connected', 'is_default' => true]);
    }

    protected function webhook(string $field, array $value): void
    {
        app(ProcessWhatsAppWebhookService::class)->handle(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'waba-1',
            'changes' => [['field' => $field, 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '254716000827', 'phone_number_id' => 'pn-1']] + $value]],
        ]]]);
    }

    protected function customerWrites(string $id, string $body, int $minutesAgo): void
    {
        $this->webhook('messages', [
            'contacts' => [['wa_id' => '254711000001', 'profile' => ['name' => 'Jane']]],
            'messages' => [['from' => '254711000001', 'id' => $id, 'timestamp' => (string) now()->subMinutes($minutesAgo)->timestamp, 'type' => 'text', 'text' => ['body' => $body]]],
        ]);
    }

    protected function phoneAppSends(string $id, string $body, int $minutesAgo): void
    {
        $this->webhook('smb_message_echoes', ['message_echoes' => [[
            'from' => '254716000827', 'to' => '254711000001', 'id' => $id, 'timestamp' => (string) now()->subMinutes($minutesAgo)->timestamp, 'type' => 'text', 'text' => ['body' => $body],
        ]]]);
    }

    protected function inbox(): array
    {
        $this->flushSession();
        $conversation = Conversation::withoutGlobalScopes()->firstOrFail();

        return collect($this->actingAs($this->owner)->getJson("/admin/chat/conversations/{$conversation->id}/messages")->assertOk()->json('data.items'))
            ->map(fn ($m) => [$m['direction'], $m['body']])->all();
    }

    public function test_messages_keep_flowing_while_the_plan_has_lapsed(): void
    {
        $billing = app(BillingService::class);
        $plan = Plan::query()->where('name', 'starter_monthly')->firstOrFail();
        $billing->current($this->company); // free trial starts
        $this->travel(8)->days();          // ...and ends
        $this->assertFalse($billing->state($this->company->fresh())['can_send']);

        $this->customerWrites('wamid.1', 'Are you open today?', 30);
        $this->phoneAppSends('wamid.2', 'Yes, until 8pm', 25);
        $this->customerWrites('wamid.3', 'Great, coming over', 20);

        // Sending from WatNexus is paused, but the conversation is complete and in phone order.
        $this->assertSame([['inbound', 'Are you open today?'], ['outbound', 'Yes, until 8pm'], ['inbound', 'Great, coming over']], $this->inbox());
        $this->actingAs($this->owner)->postJson('/admin/chat/conversations/'.Conversation::withoutGlobalScopes()->value('id').'/messages', ['body' => 'Hi'])->assertStatus(402);

        // After paying, everything is there and replies work again.
        $billing->recordManual($this->company->fresh(), 2500, 'RENEW1', $plan);
        $this->assertTrue($billing->state($this->company->fresh())['can_send']);
        $this->assertCount(3, $this->inbox());
    }

    public function test_messages_keep_flowing_while_the_company_is_suspended(): void
    {
        $this->company->update(['status' => 'suspended']);

        $this->customerWrites('wamid.10', 'Hello?', 15);
        $this->phoneAppSends('wamid.11', 'Hi Jane', 10);

        $this->actingAs($this->owner)->get('/admin/chat')->assertRedirect(route('account.suspended'));
        $this->assertSame(2, Message::withoutGlobalScopes()->count());

        $this->company->update(['status' => 'active']);
        $this->assertSame([['inbound', 'Hello?'], ['outbound', 'Hi Jane']], $this->inbox());
    }

    public function test_late_processed_messages_use_the_time_the_customer_sent_them(): void
    {
        // The phone app reply was processed first; the customer's earlier message arrives late (e.g. worker was down).
        $this->phoneAppSends('wamid.21', 'Your order is ready', 60);
        $this->customerWrites('wamid.20', 'Is my order ready?', 90);

        $this->assertSame([['inbound', 'Is my order ready?'], ['outbound', 'Your order is ready']], $this->inbox());

        $inbound = Message::withoutGlobalScopes()->where('whatsapp_message_id', 'wamid.20')->first();
        $this->assertEqualsWithDelta(now()->subMinutes(90)->timestamp, $inbound->created_at->timestamp, 2);

        // The preview stays on the newest message.
        $conversation = Conversation::withoutGlobalScopes()->first();
        $this->assertSame('outbound', $conversation->last_message_direction);
        $this->assertSame(1, $conversation->unread_count);
    }
}
