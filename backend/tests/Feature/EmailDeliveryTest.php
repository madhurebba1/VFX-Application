<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Keep the in-memory schema, but skip the wrapping transaction so
     * afterCommit() verification jobs can land in the jobs table.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function refreshTestDatabase(): void
    {
        $connection = (string) config('database.default');

        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
            $this->app[\Illuminate\Contracts\Console\Kernel::class]->setArtisan(null);
            RefreshDatabaseState::$migrated = true;
        }

        if (isset(RefreshDatabaseState::$inMemoryConnections[$connection])) {
            DB::connection($connection)->setPdo(RefreshDatabaseState::$inMemoryConnections[$connection]);
        } else {
            RefreshDatabaseState::$inMemoryConnections[$connection] = DB::connection($connection)->getPdo();
        }

        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
    }

    public function test_registration_dispatches_verification_notification_without_verifying_the_account(): void
    {
        Notification::fake();

        $registered = $this->register('dispatch@example.com')->assertCreated();
        $user = User::query()->where('email', 'dispatch@example.com')->firstOrFail();

        $this->assertInstanceOf(ShouldQueue::class, new VerifyEmailNotification);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse((bool) $registered->json('data.user.email_verified_at'));
        $registered->assertJsonMissingPath('data.mail');
        $this->assertStringNotContainsString('MAIL_PASSWORD', (string) $registered->getContent());
    }

    public function test_queued_verification_email_is_not_treated_as_delivered_until_the_worker_sends_it(): void
    {
        $this->useDatabaseQueue();
        $this->useArrayMailer();

        $this->register('queued@example.com')->assertCreated();
        $user = User::query()->where('email', 'queued@example.com')->firstOrFail();

        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringContainsString('VerifyEmailNotification', (string) DB::table('jobs')->value('payload'));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseCount('failed_jobs', 0);

        $this->artisan('queue:work', [
            '--once' => true,
            '--stop-when-empty' => true,
        ])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('Verify your RebbaStudio email', $messages[0]->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('expires in 60 minutes', $messages[0]->toString());
        $this->assertNull($user->fresh()->email_verified_at);

        $verifyUrl = $this->verificationUrlFromMail((string) $messages[0]->getOriginalMessage()->getHtmlBody());
        $this->get($verifyUrl)->assertRedirect(rtrim((string) config('app.frontend_url'), '/').'/verify-email?status=verified');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_smtp_failure_records_a_failed_job_and_leaves_the_account_unverified(): void
    {
        $this->useDatabaseQueue();
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.username' => 'smtp-test-user',
            'mail.mailers.smtp.password' => 'smtp-test-password-not-real',
            'mail.mailers.smtp.timeout' => 1,
            'mail.from.address' => 'noreply@example.com',
            'mail.from.name' => 'RebbaStudio',
        ]);
        Mail::purge('smtp');
        Mail::forgetMailers();

        $registered = $this->register('smtp-fail@example.com')->assertCreated();
        $user = User::query()->where('email', 'smtp-fail@example.com')->firstOrFail();

        $this->assertDatabaseCount('jobs', 1);
        $this->assertNull($user->email_verified_at);

        $this->artisan('queue:work', [
            '--once' => true,
            '--tries' => 1,
            '--stop-when-empty' => true,
        ]);

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertStringNotContainsString('smtp-test-password-not-real', (string) $registered->getContent());
        $this->assertStringNotContainsString(
            'smtp-test-password-not-real',
            (string) DB::table('failed_jobs')->value('exception'),
        );
    }

    public function test_resend_queues_another_verification_email_without_verifying_the_account(): void
    {
        $this->useDatabaseQueue();
        $this->useArrayMailer();

        $registered = $this->register('resend@example.com')->assertCreated();
        $user = User::query()->where('email', 'resend@example.com')->firstOrFail();
        $token = $registered->json('data.token');

        $this->assertDatabaseCount('jobs', 1);
        $this->assertNull($user->email_verified_at);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('data.verified', false)
            ->assertJsonPath('message', 'Verification email queued. If it does not arrive, resend it from this page.');

        $this->assertDatabaseCount('jobs', 2);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());

        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertCount(2, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertNull($user->fresh()->email_verified_at);

        $signed = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $this->getJson($signed)->assertOk()->assertJsonPath('data.verified', true);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    private function useDatabaseQueue(): void
    {
        config(['queue.default' => 'database']);
        $this->app->forgetInstance('queue');
        $this->app->forgetInstance('queue.connection');
    }

    private function useArrayMailer(): void
    {
        config([
            'mail.default' => 'array',
            'mail.from.address' => 'noreply@example.com',
            'mail.from.name' => 'RebbaStudio',
        ]);
        Mail::purge('array');
        Mail::forgetMailers();
    }

    /**
     * @return \Illuminate\Testing\TestResponse<\Illuminate\Http\JsonResponse>
     */
    private function register(string $email)
    {
        return $this->postJson('/api/v1/auth/register', [
            'name' => 'Mail Tester',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'freelancer',
            'can_hire' => false,
            'can_provide_services' => true,
        ]);
    }

    private function verificationUrlFromMail(string $raw): string
    {
        $decoded = html_entity_decode($raw, ENT_QUOTES);
        preg_match('#https?://[^"\s]+/api/v1/auth/email/verify/\d+/[a-f0-9]+\?[^"\s]+#', $decoded, $matches);
        $this->assertNotEmpty($matches, 'The verification email should contain a signed verification URL.');

        return $matches[0];
    }
}
