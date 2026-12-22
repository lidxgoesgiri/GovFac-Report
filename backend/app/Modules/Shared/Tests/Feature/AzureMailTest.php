<?php

namespace App\Modules\Shared\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AzureMailTest extends TestCase
{
    private const SEND = 'https://email.test/emails:send?api-version=2023-03-31';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'azure',
            'mail.mailers.azure.endpoint' => 'https://email.test/',
            'mail.from' => ['address' => 'DoNotReply@contoh.azurecomm.net', 'name' => 'Benahi'],
        ]);
    }

    private function send(): void
    {
        (new AnonymousNotifiable)->route('mail', ['budi@contoh.id' => 'Budi'])->notifyNow(new class extends Notification
        {
            /**
             * @return list<string>
             */
            public function via(): array
            {
                return ['mail'];
            }

            public function toMail(): MailMessage
            {
                return (new MailMessage)->subject('Atur ulang password')->line('Klik tautan ini.');
            }
        });
    }

    public function test_an_email_is_sent_with_the_server_identity(): void
    {
        Http::fake([
            'http://169.254.169.254/*' => Http::response(['access_token' => 'token-server']),
            self::SEND => Http::response(['id' => 'kirim-1', 'status' => 'Running'], 202),
        ]);

        $this->send();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEND
            && $request->hasHeader('Authorization', 'Bearer token-server')
            && $request['senderAddress'] === 'DoNotReply@contoh.azurecomm.net'
            && $request['recipients'] === ['to' => [['address' => 'budi@contoh.id', 'displayName' => 'Budi']]]
            && $request['content']['subject'] === 'Atur ulang password'
            && str_contains($request['content']['html'], 'Klik tautan ini.')
            && str_contains($request['content']['plainText'], 'Klik tautan ini.')
            && $request['userEngagementTrackingDisabled'] === true);
    }

    public function test_a_retry_after_an_outage_keeps_the_same_operation_id(): void
    {
        Http::fake([
            'http://169.254.169.254/*' => Http::response(['access_token' => 'token-server']),
            self::SEND => Http::sequence()->push('', 503)->push(['id' => 'kirim-1'], 202),
        ]);

        $this->send();

        $ids = Http::recorded(fn (Request $request): bool => $request->url() === self::SEND)->map(fn (array $pair): string => $pair[0]->header('Operation-Id')[0]);
        $this->assertCount(2, $ids);
        $this->assertCount(1, $ids->unique());
    }

    public function test_a_refused_email_fails_loudly(): void
    {
        Http::fake([
            'http://169.254.169.254/*' => Http::response(['access_token' => 'token-server']),
            self::SEND => Http::response(['error' => ['code' => 'TooManyRequests']], 429),
        ]);

        $this->expectException(TransportException::class);

        $this->send();
    }
}
