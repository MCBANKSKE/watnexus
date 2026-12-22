<?php

namespace App\Providers;

use App\Models\Conversation;
use App\Models\Message;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use App\Support\Realtime\Live;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CompanyContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Chat attachments: WhatsApp accepts video/audio/documents up to 16 MB.

        $this->configureRateLimiting();
        $this->configureLiveUpdates();
        $this->configureEmails();
    }

    /** WatNexus wording for Laravel's built-in emails (the layout lives in resources/views/vendor/mail). */
    protected function configureEmails(): void
    {
        VerifyEmail::toMailUsing(function ($notifiable, string $url) {
            $first = trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: '');

            return (new MailMessage)
                ->subject('Confirm your email to start using WatNexus')
                ->greeting($first !== '' ? "Welcome to WatNexus, {$first}!" : 'Welcome to WatNexus!')
                ->line('You\'re one step away from replying to your customers on WhatsApp with your whole team. Please confirm that this is your email address.')
                ->action('Confirm my email', $url)
                ->line('This link expires in '.config('auth.verification.expire', 60).' minutes. If you didn\'t create a WatNexus account, you can ignore this email.');
        });
    }

    /**
     * Open chat screens update instantly when messages arrive, are sent or
     * change status. Campaign sends are left out (thousands at once); their
     * chats refresh on the next poll.
     */
    protected function configureLiveUpdates(): void
    {
        $push = function (Message $message) {
            if (empty($message->metadata['campaign_id'])) {
                Live::inbox($message->company_id, $message->conversation_id);
            }
        };

        Message::created($push);
        Message::updated(fn ($m) => $m->wasChanged(['status', 'read_at']) ? $push($m) : null);
        Conversation::updated(fn ($c) => $c->wasChanged(['status', 'unread_count', 'assigned_to'])
            ? Live::inbox($c->company_id, $c->id, 'conversation') : null);
    }

    /**
     * Configure the named rate limiters used by the API.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)
                ->by($this->limiterKey($request))
                ->response(function (Request $request, array $headers) {
                    return ApiResponse::error(
                        'Too many requests. Please slow down.',
                        429
                    )->withHeaders($headers);
                });
        });

        // Mobile app: per signed-in user; sign-in attempts per email + IP.
        RateLimiter::for('mobile', fn (Request $request) => Limit::perMinute(240)
            ->by('mobile:'.($request->user()?->id ?: $request->ip()))
            ->response(fn (Request $request, array $headers) => ApiResponse::error('Too many requests. Please slow down.', 429)->withHeaders($headers)));

        RateLimiter::for('mobile-login', fn (Request $request) => Limit::perMinute(6)
            ->by('mobile-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response(fn (Request $request, array $headers) => ApiResponse::error('Too many sign-in attempts. Try again in a minute.', 429)->withHeaders($headers)));

        RateLimiter::for('otp', function (Request $request) {
            return Limit::perMinute(20)
                ->by($this->limiterKey($request))
                ->response(function (Request $request, array $headers) {
                    return ApiResponse::error(
                        'Too many requests. Please slow down.',
                        429
                    )->withHeaders($headers);
                });
        });
    }

    /**
     * Build a stable limiter key from the authenticated company or IP.
     */
    protected function limiterKey(Request $request): string
    {
        $company = $request->attributes->get('company');

        if ($company) {
            return 'company:'.$company->getKey();
        }

        return 'ip:'.($request->ip() ?? 'unknown');
    }
}
