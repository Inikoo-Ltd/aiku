<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 19 Nov 2024 11:09:35 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\Ses;

use App\Actions\Comms\DispatchedEmail\UpdateDispatchedEmail;
use App\Actions\Comms\EmailAddress\ProcessGetSesClient;
use App\Actions\Comms\EmailAddress\Traits\AwsClient;
use App\Actions\Comms\EmailCopy\StoreEmailCopy;
use App\Actions\Comms\Outbox\Hydrators\OutboxHydrateDispatchedEmails;
use App\Enums\Comms\DispatchedEmail\DispatchedEmailStateEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Models\Comms\DispatchedEmail;
use Aws\Exception\AwsException;
use Aws\Ses\SesClient;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use Sentry;

class SendSesEmail
{
    use AsAction;
    use AwsClient;

    private const THROTTLE_BACKOFF_BASE_MICROSECONDS = 50000;

    private const THROTTLE_BACKOFF_CAP_MICROSECONDS = 2000000;

    private const THROTTLE_BACKOFF_JITTER_MICROSECONDS = 50000;

    private const REUSE_SECONDS = 20;

    private const MAX_ATTEMPTS = 12;

    /** @var array<int, array{expires_at: float, candidates: array<int, array{key: string, secret: string, region: string, level: string}>}> */
    private static array $credentialCandidatesByOutbox = [];

    /** @var array<string, array{last_used_at: float, client: SesClient}> */
    private static array $sesClients = [];

    public mixed $message;

    // reference: AWS SES error codes
    // https://docs.aws.amazon.com/ses/latest/APIReference/CommonErrors.html
    // https://docs.aws.amazon.com/ses/latest/dg/troubleshoot-error-messages.html
    // https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-troubleshooting.html
    private const array CREDENTIAL_ERROR_CODES = [
        'IncompleteSignature',
        'InvalidClientTokenId',
        'MessageRejected',
        'SignatureDoesNotMatch',
        'ExpiredTokenException',
        'AccessDeniedException',
        'NotAuthorized',
        'UnrecognizedClientException'
    ];

    /**
     * @param array<int, array{content: string, filename: string}> $attachments
     * @param array<int, string> $cc sent a copy only in production, a test send never reaches them
     */
    public function handle(string $subject, string $emailHtmlBody, DispatchedEmail $dispatchedEmail, string $sender, ?string $unsubscribeUrl = null, ?string $senderName = null, bool $isTest = false, bool $debug = false, array $attachments = [], ?string $replyTo = null, array $cc = []): DispatchedEmail
    {
        if ($dispatchedEmail->state != DispatchedEmailStateEnum::READY) {
            return $dispatchedEmail;
        }

        if ($debug) {
            print "Start sending email to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
        }
        $addresses = self::deliverableAddresses((string) $dispatchedEmail->emailAddress?->email);
        $emailTo   = array_shift($addresses);
        if ($addresses && !in_array($dispatchedEmail->outbox?->code, [OutboxCodeEnum::PASSWORD_REMINDER, OutboxCodeEnum::WEB_USER_REGISTRATION], true)) {
            $cc = [...$cc, ...$addresses];
        }

        $actuallySend = false;
        if (app()->isProduction()) {
            $actuallySend = true;
        } elseif (!$isTest && $this->isPasswordResetSentToRecipientOutsideProduction($dispatchedEmail)) {
            $actuallySend = true;
        } elseif (config('app.send_email_in_non_production_env') || $isTest) {
            $actuallySend = true;

            $emailTo = config('app.test_email_to_address');
            if (!$emailTo) {
                $actuallySend = false;
            }
        }


        if (!$actuallySend) {
            UpdateDispatchedEmail::run(
                $dispatchedEmail,
                [
                    'state'   => DispatchedEmailStateEnum::SENT,
                    'sent_at' => now(),
                ]
            );

            UpdateDispatchedEmail::run(
                $dispatchedEmail,
                [
                    'state' => DispatchedEmailStateEnum::DELIVERED,
                ]
            );


            return $dispatchedEmail;
        }

        if (!app()->isProduction()) {
            $subject       = $this->markSubjectAsNotProduction($subject);
            $emailHtmlBody = $this->markHtmlBodyAsNotProduction($emailHtmlBody);
        }

        $emailData = $this->getEmailData(
            $subject,
            $sender,
            $emailTo,
            $emailHtmlBody,
            $unsubscribeUrl,
            $senderName,
            $attachments,
            $replyTo,
            app()->isProduction() && !$isTest ? $cc : []
        );


        if ($debug) {
            print "Start try to send  process to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
        }

        $credentialCandidates = $this->getCredentialCandidates($dispatchedEmail->outbox_id);
        $sent                 = false;

        foreach ($credentialCandidates as $candidateIndex => $credentials) {
            $sesClient = $this->getReusableSesClient($credentials);
            $attempt   = 0;

            do {
                try {
                    if ($debug) {
                        print "Start try to send   attempt $attempt  Start  to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
                    }

                    $rawEmail = $this->getRawEmail($emailData);
                    $result   = $sesClient->sendRawEmail($rawEmail);

                    if ($debug) {
                        print "Start try to send  attempt $attempt  End  to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
                    }

                    $dispatchedEmail = UpdateDispatchedEmail::run(
                        $dispatchedEmail,
                        [
                            'state'   => DispatchedEmailStateEnum::SENT,
                            'sent_at' => now(),
                            'ses_id'  => $isTest ? null : Arr::get($result, 'MessageId'),
                        ]
                    );

                    $this->sendCopy($sesClient, $rawEmail, $emailData['Destination']['CcAddresses']);

                    if (!$isTest && $this->keepsCopy($dispatchedEmail)) {
                        StoreEmailCopy::make()->action($dispatchedEmail, [
                            'subject' => $subject,
                            'body'    => $emailHtmlBody
                        ]);
                    }

                    if ($debug) {
                        print "Post  attempt $attempt    to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
                    }

                    $sent = true;
                } catch (AwsException $e) {
                    if ($e->getAwsErrorCode() == 'Throttling' && $attempt < self::MAX_ATTEMPTS - 1) {
                        $attempt++;
                        usleep($this->throttleBackoffMicroseconds($attempt));
                        continue;
                    }

                    Sentry::captureException($e);

                    $isCredentialError = in_array($e->getAwsErrorCode(), self::CREDENTIAL_ERROR_CODES, true);
                    if ($isCredentialError && $candidateIndex < count($credentialCandidates) - 1) {
                        break;
                    }

                    UpdateDispatchedEmail::run(
                        $dispatchedEmail,
                        [
                            'state'       => DispatchedEmailStateEnum::ERROR,
                            'data->error' =>
                                [
                                    'code'             => $e->getAwsErrorCode(),
                                    'msg'              => $e->getAwsErrorMessage(),
                                    'attempt'          => $attempt,
                                    'credential_level' => $credentials['level'],
                                ],
                        ]
                    );

                    $sent = null;
                    break;
                } catch (Exception $e) {
                    UpdateDispatchedEmail::run(
                        $dispatchedEmail,
                        [
                            'state'       => DispatchedEmailStateEnum::ERROR,
                            'is_error'    => true,
                            'date'        => now(),
                            'data->error' =>
                                [
                                    'msg' => $e->getMessage(),
                                ],
                        ]
                    );

                    $sent = null;
                    break;
                }

                break;
            } while ($attempt < self::MAX_ATTEMPTS);

            if ($sent === true || $sent === null) {
                break;
            }
        }


        if ($debug) {
            print "Finish  to {$dispatchedEmail->emailAddress?->email} ".now()->toDateTimeString()."\n";
        }
        OutboxHydrateDispatchedEmails::dispatch($dispatchedEmail->outbox_id)->delay(900);


        return $dispatchedEmail;
    }

    /**
     * Staff typed several addresses, or one with a stray space, into the single email field of a customer and SES
     * refuses both (INI-825). A space is only dropped around the @ or before a dot. An address beside a loose word
     * is left out: in "john smith@acme.com" or "john,smith@acme.com" the mailbox smith@ could be somebody else's.
     * With no address left the value is returned as it is, so SES still reports the error.
     *
     * @return non-empty-array<int, string>
     */
    public static function deliverableAddresses(string $email): array
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [$email];
        }

        $tidied = (string) preg_replace(
            ['/\s*@\s*/u', '/\s+(?=\.)/u', '/(@[^\s,;\/@]+)\s*\/+\s*/u'],
            ['@', '', '$1,'],
            $email
        );

        $words = preg_split('/[\s,;]+/u', $tidied, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        $addresses = collect($words)
            ->filter(fn (string $word, int $position) => filter_var($word, FILTER_VALIDATE_EMAIL)
                && str_contains($words[$position - 1] ?? '@', '@')
                && str_contains($words[$position + 1] ?? '@', '@'))
            ->unique(fn (string $address) => strtolower($address))
            ->values()
            ->all();

        return $addresses ?: [$email];
    }

    /**
     * A bulk send asks for the same outbox's credentials once per recipient; reading the outbox and
     * its shop again for each one is two queries per email. A credential change is picked up within
     * REUSE_SECONDS.
     *
     * @return array<int, array{key: string, secret: string, region: string, level: string}>
     */
    public function getCredentialCandidates(?int $outboxId): array
    {
        if (!$outboxId) {
            return ProcessGetSesClient::run($outboxId);
        }

        $cached = self::$credentialCandidatesByOutbox[$outboxId] ?? null;
        if ($cached && $cached['expires_at'] > microtime(true)) {
            return $cached['candidates'];
        }

        $candidates = ProcessGetSesClient::run($outboxId);

        self::$credentialCandidatesByOutbox[$outboxId] = [
            'expires_at' => microtime(true) + self::REUSE_SECONDS,
            'candidates' => $candidates,
        ];

        return $candidates;
    }

    /**
     * A new SesClient opens a new TLS connection to SES, so every email paid for a handshake.
     * Back-to-back sends reuse the client and its warm connection; one idle for REUSE_SECONDS is
     * replaced so a send never rides a connection SES may already have closed.
     */
    public function getReusableSesClient(array $credentials): SesClient
    {
        $now      = microtime(true);
        $cacheKey = hash('sha256', $credentials['region']."\0".$credentials['key']."\0".$credentials['secret']);

        self::$sesClients = array_filter(self::$sesClients, fn (array $entry) => $now - $entry['last_used_at'] < self::REUSE_SECONDS);

        $client = self::$sesClients[$cacheKey]['client'] ?? $this->buildSesClient($credentials);

        self::$sesClients[$cacheKey] = [
            'last_used_at' => $now,
            'client'       => $client,
        ];

        return $client;
    }

    /**
     * The copy is its own SES message, outside the configuration set, so a bounce, complaint or open
     * from a copied address never lands on the recipient's dispatched email.
     *
     * @param array<int, string> $cc
     */
    public function sendCopy(SesClient $sesClient, array $rawEmail, array $cc): void
    {
        if (!$cc) {
            return;
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                $sesClient->sendRawEmail([...Arr::except($rawEmail, 'ConfigurationSetName'), 'Destinations' => $cc]);

                return;
            } catch (AwsException $e) {
                if ($e->getAwsErrorCode() != 'Throttling' || $attempt == self::MAX_ATTEMPTS) {
                    Sentry::captureException($e);

                    return;
                }

                usleep($this->throttleBackoffMicroseconds($attempt));
            }
        }
    }

    public function markSubjectAsNotProduction(string $subject): string
    {
        return '⚠️ ['.strtoupper(app()->environment()).' - TEST EMAIL] '.$subject;
    }

    public function markHtmlBodyAsNotProduction(string $emailHtmlBody): string
    {
        $banner = '<div style="background:#dc2626;color:#ffffff;border:6px solid #7f1d1d;padding:24px;margin:0 0 24px 0;font-family:Arial,sans-serif;font-size:18px;line-height:1.5;text-align:center;">'
            .'<strong style="font-size:28px;letter-spacing:1px;">TEST EMAIL FROM '.strtoupper(app()->environment()).'</strong><br>'
            .'<div style="font-size:34px;font-weight:bold;font-family:Courier New,monospace;margin:12px 0;">'.e(config('app.domain')).'</div>'
            .'Test websites start with <strong style="font-size:22px;">canary.</strong> (for example canary.aw-dropship.com)<br><br>'
            .'This email comes from our test copy of the website, not the live site. '
            .'Links open the test copy, and nothing you do there changes your real account or orders.'
            .'</div>';

        $bodyOpened = preg_replace('/(<body[^>]*>)/i', '$1'.$banner, $emailHtmlBody, 1, $replacements);

        return $replacements ? $bodyOpened : $banner.$emailHtmlBody;
    }

    public function isPasswordResetSentToRecipientOutsideProduction(DispatchedEmail $dispatchedEmail): bool
    {
        return config('app.send_password_reset_to_recipient_in_non_production_env')
            && $dispatchedEmail->outbox?->code === OutboxCodeEnum::PASSWORD_REMINDER;
    }

    /** Every email listed on an order keeps its copy, so CS see on the order its subject and what the customer got (HELP-4580) */
    public function keepsCopy(DispatchedEmail $dispatchedEmail): bool
    {
        return in_array($dispatchedEmail->outbox?->code, [
            OutboxCodeEnum::DELIVERY_CONFIRMATION,
            OutboxCodeEnum::ORDER_CONFIRMATION,
            OutboxCodeEnum::CREDIT_BALANCE_NOTIFICATION_FOR_CUSTOMER,
            OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER,
            OutboxCodeEnum::RENTAL_AGREEMENT,
            OutboxCodeEnum::SEND_PURCHASE_ORDER_TO_SUPPLIER,
            OutboxCodeEnum::CHANNEL_ORDER_ON_HOLD,
            OutboxCodeEnum::PRE_ORDER_UPDATE,
        ], true);
    }

    /** Exponential backoff with jitter, capped so the whole retry run stays well under the queue retry_after. */
    public function throttleBackoffMicroseconds(int $attempt): int
    {
        return (int)min(pow(2, $attempt) * self::THROTTLE_BACKOFF_BASE_MICROSECONDS, self::THROTTLE_BACKOFF_CAP_MICROSECONDS)
            + rand(0, self::THROTTLE_BACKOFF_JITTER_MICROSECONDS);
    }

    public function getEmailData($subject, $sender, $to, $emailHtmlBody, $unsubscribeUrl = null, ?string $senderName = null, array $attachments = [], ?string $replyTo = null, array $cc = []): array
    {
        $message = [
            'Message' => [
                'Subject' => [
                    'Data' => $subject,
                ]
            ]
        ];

        $message['Message']['Body']['Html'] = [
            'Data' => $emailHtmlBody
        ];


        $headers = [];
        if ($unsubscribeUrl) {
            data_set($headers, 'List-Unsubscribe', '<'.$unsubscribeUrl.'>');
            data_set($headers, 'List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }


        return [
            'Source'      => $sender,
            'SourceName'  => $senderName,
            'Destination' => [
                'ToAddresses' => [
                    $to
                ],
                'CcAddresses' => array_values(array_udiff($cc, [$to], 'strcasecmp')),
            ],
            'Message'     => $message['Message'],
            'Headers'     => $headers,
            'Attachments' => $attachments,
            'ReplyTo'     => $replyTo,
        ];
    }

    /**
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function getRawEmail(array $emailData): array
    {
        $mail = new PHPMailer();

        $mail->addAddress($emailData['Destination']['ToAddresses'][0]);
        $mail->setFrom($emailData['Source'], $emailData['SourceName'] ?? '');

        foreach (Arr::get($emailData, 'Destination.CcAddresses', []) as $ccAddress) {
            $mail->addCC($ccAddress);
        }

        if (Arr::get($emailData, 'ReplyTo')) {
            $mail->addReplyTo($emailData['ReplyTo']);
        }

        foreach (Arr::get($emailData, 'Headers', []) as $key => $header) {
            $mail->addCustomHeader($key, $header);
        }

        foreach (Arr::get($emailData, 'Attachments', []) as $attachment) {
            $mail->addStringAttachment($attachment['content'], $attachment['filename']);
        }

        $mail->isHTML();
        $mail->Subject = $emailData['Message']['Subject']['Data'];
        $mail->CharSet = 'UTF-8';

        $mail->Body    = $emailData['Message']['Body']['Html']['Data'];
        $mail->XMailer = null;


        $mail->preSend();

        $rawData = [
            'Source'       => $emailData['Source'],
            'Destinations' => $emailData['Destination']['ToAddresses'],
            'RawMessage'   => [
                'Data' => $mail->getSentMIMEMessage(),
            ]
        ];

        if (config('services.ses.configuration_set')) {
            data_set($rawData, 'ConfigurationSetName', config('services.ses.configuration_set'));
        }


        return $rawData;
    }


}
