<?php

namespace Tests\Feature\Auth;

use App\Helpers\NotificationHelper;
use App\Mail\Mail as NotificationMail;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EmailLogAuthLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_link_is_mailed_but_not_logged(): void
    {
        Mail::fake();
        config(['settings.mail_disable' => false]);
        $user = User::factory()->create();

        NotificationHelper::passwordResetNotification($user, ['url' => url(route('password.reset', [
            'token' => Password::createToken($user),
            'email' => $user->email,
        ], false))]);

        Mail::assertQueued(NotificationMail::class, fn (NotificationMail $mail) => str_contains($mail->render(), '/password/reset/'));

        foreach (EmailLog::where('user_id', $user->id)->pluck('body') as $body) {
            $this->assertStringNotContainsString('/password/reset/', $body);
        }
    }

    public function test_verification_link_is_mailed_but_not_logged(): void
    {
        Mail::fake();
        config(['settings.mail_disable' => false]);
        $user = User::factory()->create(['email_verified_at' => null]);

        NotificationHelper::emailVerificationNotification($user);

        Mail::assertQueued(NotificationMail::class, fn (NotificationMail $mail) => str_contains($mail->render(), 'signature='));

        foreach (EmailLog::where('user_id', $user->id)->pluck('body') as $body) {
            $this->assertStringNotContainsString('signature=', $body);
        }
    }
}
