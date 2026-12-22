<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** A broken mail server (e.g. SMTP host that no longer resolves) must never turn into a 500. */
class MailFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function failMail(): void
    {
        // sendEmailVerificationNotification() / notify() go through the ChannelManager.
        $this->app->instance(Dispatcher::class, new class
        {
            public function send(...$args)
            {
                throw new RuntimeException('SMTP host not found');
            }

            public function sendNow(...$args)
            {
                throw new RuntimeException('SMTP host not found');
            }
        });
    }

    public function test_resending_verification_when_mail_is_down_shows_a_message_not_a_500(): void
    {
        $user = User::factory()->unverified()->create();
        $this->failMail();

        $this->actingAs($user)->from('/email/verify')->post('/email/verification-notification')
            ->assertRedirect('/email/verify')
            ->assertSessionHas('status', 'verification-link-failed');

        $this->actingAs($user)->withSession(['status' => 'verification-link-failed'])->get('/email/verify')
            ->assertOk()->assertSee('couldn', false);
    }

    public function test_password_reset_when_mail_is_down_shows_an_error_not_a_500(): void
    {
        $user = User::factory()->create();
        $this->failMail();

        $this->from('/forgot-password')->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors('email');
    }
}
