<?php

namespace App\Modules\Shared\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Sends email through Azure Communication Services, signed in as the VM, so there is no SMTP password.
 */
class AzureMailTransport extends AbstractTransport
{
    private const RESOURCE = 'https://communication.azure.com';

    private const API_VERSION = '2023-03-31';

    public function __construct(private readonly AzureIdentity $identity, private readonly string $endpoint)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        if ($email->getAttachments() !== []) {
            throw new TransportException('Email dengan lampiran belum didukung lewat Azure.');
        }

        try {
            $response = Http::withToken($this->identity->token(self::RESOURCE))
                // The same id on every try, so a retry never sends the email twice.
                ->withHeaders(['Operation-Id' => (string) Str::uuid()])
                ->timeout(20)
                ->retry([500, 2000], when: fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()))
                ->post(rtrim($this->endpoint, '/').'/emails:send?api-version='.self::API_VERSION, [
                    'senderAddress' => $message->getEnvelope()->getSender()->getAddress(),
                    'content' => array_filter([
                        'subject' => $email->getSubject(),
                        'plainText' => $email->getTextBody(),
                        'html' => $email->getHtmlBody(),
                    ]),
                    'recipients' => array_filter([
                        'to' => $this->addresses($email->getTo()),
                        'cc' => $this->addresses($email->getCc()),
                        'bcc' => $this->addresses($email->getBcc()),
                    ]),
                    'replyTo' => $this->addresses($email->getReplyTo()),
                    'userEngagementTrackingDisabled' => true,
                ])
                ->throw();
        } catch (Throwable $exception) {
            throw new TransportException('Azure menolak email: '.$exception->getMessage(), previous: $exception);
        }

        $message->setMessageId((string) $response->json('id'));
    }

    /**
     * @param  array<Address>  $addresses
     * @return list<array{address: string, displayName: string}>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $address): array => [
            'address' => $address->getAddress(),
            'displayName' => $address->getName(),
        ], $addresses));
    }

    public function __toString(): string
    {
        return 'azure';
    }
}
