<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckSetupCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_missing_configuration(): void
    {
        config()->set('services.whatsapp.app_id', null);
        config()->set('mail.default', 'log');

        $this->artisan('watnexus:check --offline')
            ->expectsOutputToContain('WHATSAPP_APP_ID is set')
            ->expectsOutputToContain('Emails are really sent')
            ->assertFailed();
    }

    public function test_it_passes_when_everything_is_configured(): void
    {
        config()->set('app.url', 'https://app.example.test');
        config()->set('app.name', 'WatNexus');
        config()->set('mail.default', 'smtp');
        config()->set('mail.from.address', 'hello@app.example.test');
        config()->set('queue.default', 'database');
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.app_id', 'app-1');
        config()->set('services.whatsapp.app_secret', 'secret');
        config()->set('services.whatsapp.oauth_config_id', 'cfg-1');
        config()->set('services.whatsapp.webhook_verify_token', 'verify-me');
        Cache::forever('watnexus:scheduler-heartbeat', now()->toIso8601String());

        Http::fake([
            'https://graph.example.test/*/app-1/subscriptions*' => Http::response(['data' => [[
                'object' => 'whatsapp_business_account', 'active' => true,
                'fields' => collect(['messages', 'message_template_status_update', 'history', 'smb_app_state_sync', 'smb_message_echoes'])->map(fn ($f) => ['name' => $f, 'version' => 'v1.0'])->all(),
            ]]]),
            'https://graph.example.test/*' => Http::response(['id' => 'app-1', 'name' => 'WatNexus']),
            'https://app.example.test/api/v1/webhooks/whatsapp*' => Http::response('watnexus-check-123'),
        ]);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Meta accepts the App ID and App Secret (WatNexus)')
            ->expectsOutputToContain('Meta webhook fields subscribed')
            ->expectsOutputToContain("Webhook URL answers Meta's verification")
            ->assertSuccessful();
    }

    public function test_missing_coexistence_webhook_fields_only_warn(): void
    {
        $this->configureForFieldCheck(['messages', 'message_template_status_update']);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Not subscribed: history, smb_app_state_sync, smb_message_echoes')
            ->assertSuccessful();
    }

    public function test_missing_messages_webhook_field_fails(): void
    {
        $this->configureForFieldCheck(['message_template_status_update', 'history', 'smb_app_state_sync', 'smb_message_echoes']);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Not subscribed: messages')
            ->assertFailed();
    }

    protected function configureForFieldCheck(array $fields): void
    {
        config()->set('app.url', 'https://app.example.test');
        config()->set('app.name', 'WatNexus');
        config()->set('mail.default', 'smtp');
        config()->set('mail.from.address', 'hello@app.example.test');
        config()->set('queue.default', 'database');
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.app_id', 'app-1');
        config()->set('services.whatsapp.app_secret', 'secret');
        config()->set('services.whatsapp.oauth_config_id', 'cfg-1');
        config()->set('services.whatsapp.webhook_verify_token', 'verify-me');
        Cache::forever('watnexus:scheduler-heartbeat', now()->toIso8601String());

        Http::fake([
            'https://graph.example.test/*/app-1/subscriptions*' => Http::response(['data' => [[
                'object' => 'whatsapp_business_account', 'fields' => array_map(fn ($f) => ['name' => $f], $fields),
            ]]]),
            'https://graph.example.test/*' => Http::response(['id' => 'app-1', 'name' => 'WatNexus']),
            'https://app.example.test/api/v1/webhooks/whatsapp*' => Http::response('watnexus-check-123'),
        ]);
    }

    public function test_it_reports_rejected_meta_credentials(): void
    {
        config()->set('services.whatsapp.api_url', 'https://graph.example.test');
        config()->set('services.whatsapp.app_id', 'app-1');
        config()->set('services.whatsapp.app_secret', 'wrong');
        config()->set('services.whatsapp.webhook_verify_token', null);

        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400)]);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Invalid OAuth access token')
            ->assertFailed();
    }

    public function test_rejected_webhook_signatures_are_reported(): void
    {
        config()->set('services.whatsapp.app_secret', 'right-secret');

        $this->postJson('/api/v1/webhooks/whatsapp', ['entry' => []], ['X-Hub-Signature-256' => 'sha256=wrong'])->assertStatus(403);

        $this->artisan('watnexus:check --offline')
            ->expectsOutputToContain('Incoming messages are being REJECTED')
            ->assertFailed();
    }

    public function test_an_account_without_the_app_subscribed_is_fixed(): void
    {
        $company = \App\Models\Company::create(['name' => 'Acme', 'status' => 'active']);
        \App\Models\WhatsAppAccount::create(['company_id' => $company->id, 'business_account_id' => 'waba-1', 'name' => 'Acme WABA', 'status' => 'connected', 'access_token' => 'tok']);
        Http::fake([
            'https://graph.example.test/*/waba-1/subscribed_apps' => fn ($request) => $request->method() === 'GET'
                ? Http::response(['data' => [['whatsapp_business_api_data' => ['id' => 'someone-else']]]])
                : Http::response(['success' => true]),
        ]);
        $this->configureForFieldCheck(['messages', 'message_template_status_update', 'history', 'smb_app_state_sync', 'smb_message_echoes']);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Acme WABA was not sending messages to WatNexus — fixed now')
            ->assertSuccessful();

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/waba-1/subscribed_apps'));
    }
}
