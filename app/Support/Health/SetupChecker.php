<?php

namespace App\Support\Health;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Production readiness checks shared by `php artisan watnexus:check`
 * and the super admin System health page.
 *
 * Each result: ['section' => string, 'status' => ok|warning|failed, 'label' => string, 'fix' => ?string]
 */
class SetupChecker
{
    /** @var array<int, array{section: string, status: string, label: string, fix: ?string}> */
    protected array $results = [];

    protected string $currentSection = '';

    protected bool $offline = false;

    protected ?string $mailTo = null;

    /**
     * @return array<int, array{section: string, status: string, label: string, fix: ?string}>
     */
    public function run(bool $offline = false, ?string $mailTo = null): array
    {
        $this->results = [];
        $this->offline = $offline;
        $this->mailTo = $mailTo;

        $this->section('Application');
        $this->checkApp();

        $this->section('Database');
        $databaseOk = $this->checkDatabase();

        $this->section('Email');
        $this->checkMail();

        $this->section('Background processing');
        if ($databaseOk) {
            $this->checkQueue();
        }
        $this->checkScheduler();

        $this->section('WhatsApp / Meta');
        $this->checkWhatsAppConfig();

        $this->checkWebhookSignatures();

        if (! $offline) {
            $this->checkMetaApp();
            $this->checkWebhook();
            if ($databaseOk) {
                $this->checkAccountSubscriptions();
            }
        }

        if ($databaseOk) {
            $this->checkConnectedAccounts();
        }

        return $this->results;
    }

    protected function checkApp(): void
    {
        $this->result(filled(config('app.key')), 'Application key is set', 'Run: php artisan key:generate');

        $url = (string) config('app.url');
        $this->result(
            str_starts_with($url, 'https://') && ! str_contains($url, 'localhost'),
            "APP_URL is a public HTTPS address ({$url})",
            'Set APP_URL=https://your-domain in .env (Meta requires HTTPS), then php artisan config:clear',
            warnOnly: app()->environment('local')
        );

        if (app()->environment('production')) {
            $this->result(! config('app.debug'), 'APP_DEBUG is off in production', 'Set APP_DEBUG=false — debug pages expose secrets');
        }

        $this->result(
            config('app.name') !== 'Laravel',
            'APP_NAME is set ('.config('app.name').')',
            'Set APP_NAME=WatNexus in .env (shown in emails)',
            warnOnly: true
        );

        $this->result(
            is_file(public_path('build/manifest.json')),
            'Frontend assets are built',
            'Run: npm ci && npm run build'
        );

        $this->result(
            is_link(public_path('storage')) || is_dir(public_path('storage')),
            'Public storage link exists (company logos)',
            'Run: php artisan storage:link',
            warnOnly: true
        );
    }

    protected function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
            $this->good('Connected to the database ('.DB::connection()->getDriverName().')');
        } catch (Throwable $e) {
            $this->bad('Cannot connect to the database', 'Check DB_* settings in .env. Error: '.$e->getMessage());

            return false;
        }

        try {
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles($migrator->paths() ?: [database_path('migrations')]);
            $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = array_diff(array_keys($files), $ran);

            $this->result(
                empty($pending),
                'All migrations have run',
                count($pending).' pending migration(s). Run: php artisan migrate --force'
            );
        } catch (Throwable $e) {
            $this->bad('Could not read migrations', $e->getMessage());
        }

        if (Schema::hasTable('roles')) {
            $this->result(
                Role::where('name', 'super_admin')->exists(),
                'Roles are seeded',
                'Run: php artisan db:seed --class=RoleSeeder (and SuperAdminSeeder for the platform admin)',
                warnOnly: true
            );
        }

        return true;
    }

    protected function checkMail(): void
    {
        $mailer = (string) config('mail.default');

        $this->result(
            ! in_array($mailer, ['log', 'array'], true),
            "Emails are really sent (MAIL_MAILER={$mailer})",
            'Users cannot verify their email. Set MAIL_MAILER=smtp with MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS'
        );

        $from = (string) config('mail.from.address');
        $this->result(
            filled($from) && ! str_ends_with($from, '@example.com'),
            "Sender address is set ({$from})",
            'Set MAIL_FROM_ADDRESS to an address on your domain',
            warnOnly: true
        );

        if ($to = $this->mailTo) {
            try {
                Mail::raw('This is a test email from `php artisan watnexus:check`. Email sending works.', function ($m) use ($to) {
                    $m->to($to)->subject(config('app.name').' test email');
                });
                $this->good("Test email sent to {$to} — check the inbox (and spam)");
            } catch (Throwable $e) {
                $this->bad('Sending the test email failed', $e->getMessage());
            }
        }
    }

    protected function checkQueue(): void
    {
        $connection = (string) config('queue.default');

        if ($connection === 'sync') {
            $this->caution('QUEUE_CONNECTION=sync: messages are sent during the web request (slow, no retries)', 'Use QUEUE_CONNECTION=database (or redis) and run php artisan queue:work');

            return;
        }

        if ($connection === 'database' && Schema::hasTable('jobs')) {
            $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->subMinutes(2)->getTimestamp())->min('available_at');
            $pending = DB::table('jobs')->count();

            $this->result(
                $oldest === null,
                "Queue worker is processing jobs ({$pending} waiting)",
                'Jobs have been waiting for more than 2 minutes — the queue worker is not running. Start it permanently: php artisan queue:work --tries=1 --timeout=1800 (Supervisor/systemd)'
            );
        } else {
            $this->good("Queue connection: {$connection} (make sure php artisan queue:work is running)");
        }

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            $this->result(
                $failed === 0,
                'No failed jobs in the last 24 hours',
                "{$failed} job(s) failed in the last 24h. Inspect: php artisan queue:failed",
                warnOnly: true
            );
        }
    }

    protected function checkScheduler(): void
    {
        $beat = Cache::get('watnexus:scheduler-heartbeat');
        $fresh = $beat && Carbon::parse($beat)->gt(now()->subMinutes(3));

        $this->result(
            $fresh,
            'Scheduler is running'.($beat ? ' (last run '.Carbon::parse($beat)->diffForHumans().')' : ''),
            'Scheduled campaigns and template sync will not run. Add a cron entry: * * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1 (or run php artisan schedule:work)',
            warnOnly: true
        );
    }

    protected function checkWhatsAppConfig(): void
    {
        $vars = [
            'WHATSAPP_APP_ID' => config('services.whatsapp.app_id'),
            'WHATSAPP_APP_SECRET' => config('services.whatsapp.app_secret'),
            'WHATSAPP_OAUTH_CONFIG_ID' => config('services.whatsapp.oauth_config_id'),
            'WHATSAPP_WEBHOOK_VERIFY_TOKEN' => config('services.whatsapp.webhook_verify_token'),
        ];

        foreach ($vars as $name => $value) {
            $this->result(filled($value), "{$name} is set", "Add {$name} to .env, then php artisan config:clear");
        }

        $this->good('Graph API version: '.config('services.whatsapp.graph_version').' (match the version shown in Meta → Webhooks)');
    }

    protected function checkMetaApp(): void
    {
        $appId = config('services.whatsapp.app_id');
        $secret = config('services.whatsapp.app_secret');

        if (! $appId || ! $secret) {
            return;
        }

        try {
            $base = rtrim(config('services.whatsapp.api_url'), '/').'/'.config('services.whatsapp.graph_version');
            $response = Http::timeout(15)->get($base.'/'.$appId, [
                'fields' => 'id,name',
                'access_token' => $appId.'|'.$secret,
            ]);

            $this->result(
                $response->successful(),
                'Meta accepts the App ID and App Secret ('.($response->json('name') ?? 'app').')',
                'Meta rejected the credentials: '.($response->json('error.message') ?? $response->body()).' — copy them again from App settings → Basic'
            );

            if ($response->successful()) {
                $this->checkWebhookFields($base, $appId, $secret);
            }
        } catch (Throwable $e) {
            $this->bad('Could not reach Meta (graph.facebook.com)', $e->getMessage());
        }
    }

    /** The webhook fields WatNexus needs, including the WhatsApp Business app (coexistence) ones. */
    public const WEBHOOK_FIELDS = ['messages', 'message_template_status_update', 'history', 'smb_app_state_sync', 'smb_message_echoes', 'calls'];

    protected function checkWebhookFields(string $base, string $appId, string $secret): void
    {
        try {
            $response = Http::timeout(15)->get($base.'/'.$appId.'/subscriptions', ['access_token' => $appId.'|'.$secret]);
        } catch (\Throwable) {
            return;
        }

        if (! $response->successful()) {
            return;
        }

        $subscription = collect($response->json('data', []))->firstWhere('object', 'whatsapp_business_account');
        $fields = collect($subscription['fields'] ?? [])->map(fn ($f) => is_array($f) ? ($f['name'] ?? null) : $f)->filter()->all();
        $missing = array_values(array_diff(self::WEBHOOK_FIELDS, $fields));

        $this->result(
            $subscription !== null && $missing === [],
            'Meta webhook fields subscribed ('.implode(', ', self::WEBHOOK_FIELDS).')',
            $subscription === null
                ? 'No WhatsApp webhook is set up on the Meta app. In Meta → WhatsApp → Configuration, set the callback URL and subscribe to: '.implode(', ', self::WEBHOOK_FIELDS)
                : 'Not subscribed: '.implode(', ', $missing).'. In Meta → WhatsApp → Configuration → Webhook fields, click Subscribe next to each. (history, smb_app_state_sync and smb_message_echoes are needed to import chats, contacts and phone-app messages for QR-connected numbers; calls is needed for WhatsApp voice calls.)',
            warnOnly: $subscription !== null && array_diff($missing, ['history', 'smb_app_state_sync', 'smb_message_echoes', 'calls']) === [],
        );
    }

    protected function checkWebhook(): void
    {
        $token = config('services.whatsapp.webhook_verify_token');

        if (! $token) {
            return;
        }

        $url = rtrim((string) config('app.url'), '/').'/api/v1/webhooks/whatsapp';

        try {
            $response = Http::timeout(15)->get($url, [
                'hub.mode' => 'subscribe',
                'hub.verify_token' => $token,
                'hub.challenge' => 'watnexus-check-123',
            ]);

            $this->result(
                $response->successful() && trim($response->body()) === 'watnexus-check-123',
                "Webhook URL answers Meta's verification ({$url})",
                "The webhook did not return the challenge (HTTP {$response->status()}). Is the site deployed at APP_URL and reachable over HTTPS? Is the verify token the same in Meta and .env?"
            );
        } catch (Throwable $e) {
            $this->bad("Could not reach {$url}", $e->getMessage().' — check APP_URL, DNS and HTTPS');
        }

        if (Schema::hasTable('webhook_events')) {
            $last = DB::table('webhook_events')->max('created_at');
            $this->result(
                $last !== null,
                'Webhook events have been received'.($last ? ' (last: '.Carbon::parse($last)->diffForHumans().')' : ''),
                'No events yet. In Meta → WhatsApp → Configuration subscribe to "messages" and click Test. Note: apps in Development mode only receive test events.',
                warnOnly: true
            );

            $stuck = DB::table('webhook_events')->where('status', 'received')->where('created_at', '<=', now()->subMinutes(5))->count();
            $this->result(
                $stuck === 0,
                'Webhook events are being processed',
                "{$stuck} event(s) waiting for more than 5 minutes — start the queue worker",
                warnOnly: true
            );
        }
    }

    /** Meta sends webhooks, but WatNexus rejects them because the app secret doesn't match. */
    protected function checkWebhookSignatures(): void
    {
        $badAt = Cache::get('watnexus:webhook-bad-signature-at');
        $goodAt = Cache::get('watnexus:webhook-good-at');

        if (! $badAt) {
            return;
        }

        $bad = Carbon::parse($badAt);
        $recent = $bad->gt(now()->subDay()) && (! $goodAt || $bad->gt(Carbon::parse($goodAt)));

        $this->result(
            ! $recent,
            'Meta webhooks are accepted (last rejected '.$bad->diffForHumans().')',
            'Incoming messages are being REJECTED: their signature does not match WHATSAPP_APP_SECRET ('
                .Cache::get('watnexus:webhook-bad-signature', 0).' rejected so far, last '.$bad->diffForHumans()
                .'). Copy the App Secret again from Meta → App settings → Basic for the same app that has the webhook, put it in .env, then php artisan config:clear.'
        );
    }

    /** Each WhatsApp Business Account must have this app subscribed, or Meta sends its messages nowhere. */
    protected function checkAccountSubscriptions(): void
    {
        if (! Schema::hasTable('whatsapp_accounts') || ! config('services.whatsapp.app_id')) {
            return;
        }

        $base = rtrim(config('services.whatsapp.api_url'), '/').'/'.config('services.whatsapp.graph_version');
        $appId = (string) config('services.whatsapp.app_id');

        \App\Models\WhatsAppAccount::withoutGlobalScopes()->whereNotNull('business_account_id')->get()
            ->each(function ($account) use ($base, $appId) {
                $name = $account->name ?: $account->business_account_id;

                try {
                    $response = Http::timeout(15)->withToken((string) $account->access_token)
                        ->get($base.'/'.$account->business_account_id.'/subscribed_apps');
                } catch (Throwable $e) {
                    return;
                }

                if (! $response->successful()) {
                    $this->bad(
                        "Cannot check webhooks for {$name}",
                        'Meta says: '.($response->json('error.message') ?? 'HTTP '.$response->status()).' — the access token may have expired. Reconnect this number in WhatsApp → Connect WhatsApp.'
                    );

                    return;
                }

                $subscribed = collect($response->json('data', []))
                    ->contains(fn ($app) => (string) ($app['whatsapp_business_api_data']['id'] ?? $app['id'] ?? '') === $appId);

                if ($subscribed) {
                    $this->good("{$name} sends its messages to WatNexus");

                    return;
                }

                // Fix it on the spot: subscribe our app to this WABA.
                $fix = Http::timeout(15)->withToken((string) $account->access_token)
                    ->post($base.'/'.$account->business_account_id.'/subscribed_apps');

                $fix->successful() && $fix->json('success')
                    ? $this->caution("{$name} was not sending messages to WatNexus — fixed now", 'New messages will arrive from now on. Messages sent before this are not re-delivered by Meta.')
                    : $this->bad("{$name} is not sending messages to WatNexus", 'Meta refused to subscribe: '.($fix->json('error.message') ?? 'HTTP '.$fix->status()).'. Reconnect the number in WhatsApp → Connect WhatsApp.');
            });
    }

    protected function checkConnectedAccounts(): void
    {
        if (! Schema::hasTable('whatsapp_phone_numbers')) {
            return;
        }

        $companies = DB::table('companies')->count();
        $connected = DB::table('whatsapp_phone_numbers')->where('status', 'connected')->count();
        $approved = DB::table('message_templates')->where('status', 'approved')->count();

        $this->good("{$companies} company(ies), {$connected} connected WhatsApp number(s), {$approved} approved template(s)");

        if ($companies > 0 && $connected === 0) {
            $this->caution('No WhatsApp number is connected yet', 'Log in to the dashboard → Connect WhatsApp');
        }
    }

    // ------------------------------------------------------------------

    protected function section(string $title): void
    {
        $this->currentSection = $title;
    }

    protected function result(bool $ok, string $label, string $fix, bool $warnOnly = false): void
    {
        if ($ok) {
            $this->good($label);
        } elseif ($warnOnly) {
            $this->caution($label, $fix);
        } else {
            $this->bad($label, $fix);
        }
    }

    protected function good(string $label): void
    {
        $this->push('ok', $label, null);
    }

    protected function caution(string $label, string $fix): void
    {
        $this->push('warning', $label, $fix);
    }

    protected function bad(string $label, string $fix): void
    {
        $this->push('failed', $label, $fix);
    }

    protected function push(string $status, string $label, ?string $fix): void
    {
        $this->results[] = ['section' => $this->currentSection, 'status' => $status, 'label' => $label, 'fix' => $fix];
    }
}
