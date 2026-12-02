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
            'https://graph.example.test/*' => Http::response(['id' => 'app-1', 'name' => 'WatNexus']),
            'https://app.example.test/api/v1/webhooks/whatsapp*' => Http::response('watnexus-check-123'),
        ]);

        $this->artisan('watnexus:check')
            ->expectsOutputToContain('Meta accepts the App ID and App Secret (WatNexus)')
            ->expectsOutputToContain("Webhook URL answers Meta's verification")
            ->assertSuccessful();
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
}
