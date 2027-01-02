<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services\Gmail;

use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GmailClient
{
    /**
     * Drive is read because mail is not always where the pictures are: anything over Gmail's
     * attachment limit is sent as a Drive link instead, and the photograph a customer is
     * talking about then lives there. A mailbox connected before this scope existed keeps
     * working and simply has no Drive access until it is reconnected.
     */
    public const string SCOPES = 'https://www.googleapis.com/auth/gmail.modify https://www.googleapis.com/auth/drive.readonly';

    private const string OAUTH_AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const string OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string API_BASE_URL = 'https://gmail.googleapis.com/gmail/v1/';

    private const string DRIVE_BASE_URL = 'https://www.googleapis.com/drive/v3/';

    private const int RETRY_MILLISECONDS = 1000;

    public function __construct(private readonly Shop|Organisation $owner, private readonly string $settingsKey, private readonly string $cacheKey)
    {
    }

    public static function isShopMailboxUsable(Shop $shop): bool
    {
        return filled(Arr::get($shop->settings, 'gmail.email')) && blank(Arr::get($shop->settings, 'gmail.revoked_at'));
    }

    public static function procurementMailbox(Organisation $organisation): ?string
    {
        return blank(Arr::get($organisation->settings, 'procurement.gmail.revoked_at'))
            ? Arr::get($organisation->settings, 'procurement.gmail.email') ?: null
            : null;
    }

    public static function forShop(Shop $shop): ?self
    {
        if (blank(Arr::get($shop->settings, 'gmail.refresh_token')) || filled(Arr::get($shop->settings, 'gmail.revoked_at'))) {
            return null;
        }

        return new self($shop, 'gmail', (string) $shop->id);
    }

    public static function forProcurement(Organisation $organisation): ?self
    {
        if (blank(Arr::get($organisation->settings, 'procurement.gmail.refresh_token')) || filled(Arr::get($organisation->settings, 'procurement.gmail.revoked_at'))) {
            return null;
        }

        return new self($organisation, 'procurement.gmail', 'procurement-'.$organisation->id);
    }

    public static function forAccountsPayable(Organisation $organisation): ?self
    {
        if (blank(Arr::get($organisation->settings, 'accounts_payable.gmail.refresh_token')) || filled(Arr::get($organisation->settings, 'accounts_payable.gmail.revoked_at'))) {
            return null;
        }

        return new self($organisation, 'accounts_payable.gmail', 'accounts-payable-'.$organisation->id);
    }

    public static function authorizationUrl(string $state, string $redirectUri): string
    {
        return self::OAUTH_AUTH_URL.'?'.http_build_query([
            'client_id'              => config('services.gmail.client_id'),
            'redirect_uri'           => $redirectUri,
            'response_type'          => 'code',
            'scope'                  => self::SCOPES,
            'access_type'            => 'offline',
            'prompt'                 => 'consent',
            'state'                  => $state,
            'include_granted_scopes' => 'true',
        ]);
    }

    public static function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->post(self::OAUTH_TOKEN_URL, [
            'client_id'     => config('services.gmail.client_id'),
            'client_secret' => config('services.gmail.client_secret'),
            'code'          => $code,
            'redirect_uri'  => $redirectUri,
            'grant_type'    => 'authorization_code',
        ])->throw();

        return $response->json();
    }

    public function accessToken(): string
    {
        return Cache::remember("gmail-access-token:{$this->cacheKey}", now()->addMinutes(50), function () {
            $refreshToken = Crypt::decryptString((string) Arr::get($this->owner->settings, $this->settingsKey.'.refresh_token'));

            $response = self::retrying(Http::asForm())->post(self::OAUTH_TOKEN_URL, [
                'client_id'     => config('services.gmail.client_id'),
                'client_secret' => config('services.gmail.client_secret'),
                'refresh_token' => $refreshToken,
                'grant_type'    => 'refresh_token',
            ]);

            if ($response->json('error') === 'invalid_grant') {
                $this->markRevoked();
            }

            return $response->throw()->json('access_token');
        });
    }

    /**
     * Google refuses a refresh token for good once it is revoked or expired, so the mailbox is
     * left alone until someone reconnects it (the callback writes the connection afresh).
     */
    private function markRevoked(): void
    {
        $this->owner->refresh();
        $settings = $this->owner->settings ?? [];
        if (!Arr::has($settings, $this->settingsKey)) {
            return;
        }
        data_set($settings, $this->settingsKey.'.revoked_at', now()->toIso8601String());
        $this->owner->updateQuietly(['settings' => $settings]);
    }

    public function profile(): array
    {
        return $this->get('users/me/profile')->json();
    }

    /**
     * @return array{message_ids: array<int, string>, history_id: string}
     *
     * @throws GmailHistoryExpiredException
     */
    public function listHistory(string $startHistoryId, ?string $labelId = 'INBOX'): array
    {
        $messageIds = [];
        $historyId  = $startHistoryId;
        $pageToken  = null;

        do {
            $query = array_filter([
                'startHistoryId' => $startHistoryId,
                'historyTypes'   => 'messageAdded',
                'labelId'        => $labelId,
            ]);

            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }

            $response = $this->request()->get(self::API_BASE_URL.'users/me/history', $query);

            if ($response->status() === 404) {
                throw new GmailHistoryExpiredException("Gmail history $startHistoryId has expired for {$this->cacheKey}");
            }

            $response->throw();

            foreach ($response->json('history', []) as $historyRecord) {
                foreach (Arr::get($historyRecord, 'messagesAdded', []) as $messageAdded) {
                    if (! $labelId || in_array($labelId, Arr::get($messageAdded, 'message.labelIds', []), true)) {
                        $messageIds[] = Arr::get($messageAdded, 'message.id');
                    }
                }
            }

            $pageToken = $response->json('nextPageToken');

            if ($response->json('historyId')) {
                $historyId = $response->json('historyId');
            }
        } while ($pageToken);

        return [
            'message_ids' => array_values(array_unique($messageIds)),
            'history_id'  => $historyId,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function listInboxMessageIds(string $query = 'in:inbox newer_than:1d', int $maxResults = 50): array
    {
        $response = $this->get('users/me/messages', [
            'q'          => $query,
            'maxResults' => $maxResults,
        ]);

        return array_map(
            static fn (array $message) => $message['id'],
            $response->json('messages', [])
        );
    }

    /**
     * One page of the message ids a search finds, newest first, and where the next page starts.
     *
     * @return array{ids: array<int, string>, next: string|null}
     */
    public function listMessageIds(string $query, ?string $pageToken = null, int $maxResults = 500): array
    {
        $response = $this->get('users/me/messages', array_filter([
            'q'          => $query,
            'maxResults' => $maxResults,
            'pageToken'  => $pageToken,
        ]));

        return [
            'ids'  => array_map(static fn (array $message) => $message['id'], $response->json('messages', [])),
            'next' => $response->json('nextPageToken'),
        ];
    }

    /**
     * Several messages fetched side by side, within one mailbox's rate limit. A message Gmail
     * refused comes back null, a rate limit as the string 'rate_limited', so the caller can wait.
     * Given headers, only those headers are fetched (format metadata): a few hundred bytes instead
     * of the whole mail, for deciding whether the mail is worth reading at all.
     *
     * @param  array<int, string>  $messageIds
     * @param  array<int, string>  $onlyHeaders
     * @return array<string, array<string, mixed>|string|null>
     */
    public function getMessages(array $messageIds, array $onlyHeaders = []): array
    {
        $token     = $this->accessToken();
        $query     = $onlyHeaders
            ? 'format=metadata&'.implode('&', array_map(fn (string $header) => 'metadataHeaders='.rawurlencode($header), $onlyHeaders))
            : 'format=full';
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $messageId) => $pool->as($messageId)->withToken($token)->timeout(60)->get(self::API_BASE_URL."users/me/messages/$messageId?$query"),
            $messageIds
        ));

        return collect($responses)->map(fn ($response) => match (true) {
            $response instanceof Response && $response->successful()                            => $onlyHeaders ? $response->json() : $this->withLargeBodiesOrRefusal($response->json()),
            $response instanceof Response && self::isRateLimited($response)                     => 'rate_limited',
            default                                                                            => null,
        })->all();
    }

    /**
     * Gmail asking us to slow down: a 429, a 403 whose reason or message says a rate limit or quota
     * (a 403 for anything else, like a missing scope, never gets better by waiting), or its backend
     * briefly failing.
     */
    public static function isRateLimited(Response $response): bool
    {
        return match ($response->status()) {
            429, 500, 503 => true,
            403           => in_array($response->json('error.errors.0.reason'), ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded'], true)
                || $response->json('error.status') === 'RESOURCE_EXHAUSTED'
                || str_contains((string) $response->json('error.message'), 'Quota exceeded'),
            default       => false,
        };
    }

    public function getMessage(string $messageId): array
    {
        return $this->withLargeBodies($this->get("users/me/messages/$messageId", ['format' => 'full'])->json());
    }

    /**
     * Large bodies are left in Gmail: a long thread is mostly mail already taken in, so the caller
     * passes only what it is going to read through withLargeBodies.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getThreadMessages(string $threadId): array
    {
        return $this->get("users/me/threads/$threadId", ['format' => 'full'])->json('messages', []);
    }

    /**
     * Gmail leaves a large body out of the message the way it leaves out an attached file: an
     * attachmentId and no data. A customer whose mail client quoted the whole thread under every
     * reply sent 6 MB text parts, and each of their mails was saved blank. A body part has no
     * filename, which keeps an attached .txt or .html file where it is.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function withLargeBodies(array $raw): array
    {
        if (isset($raw['payload'])) {
            $raw['payload'] = $this->withLargeBody((string) Arr::get($raw, 'id'), $raw['payload']);
        }

        return $raw;
    }

    /**
     * In a batch a body Gmail refuses answers like a refused message, so the caller can wait.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|string|null
     */
    private function withLargeBodiesOrRefusal(array $raw): array|string|null
    {
        try {
            return $this->withLargeBodies($raw);
        } catch (RequestException $exception) {
            return self::isRateLimited($exception->response) ? 'rate_limited' : null;
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function withLargeBody(string $messageId, array $part): array
    {
        $attachmentId = Arr::get($part, 'body.attachmentId');

        if ($attachmentId
            && ! Arr::get($part, 'body.data')
            && Arr::get($part, 'filename', '') === ''
            && in_array(Arr::get($part, 'mimeType'), ['text/plain', 'text/html'], true)) {
            try {
                $part['body']['data'] = $this->get("users/me/messages/$messageId/attachments/$attachmentId")->json('data');
            } catch (RequestException $exception) {
                // A body Gmail no longer finds is not a deleted mail: the mail still comes in, without it.
                if ($exception->response->status() !== 404) {
                    throw $exception;
                }
            }
        }

        foreach (Arr::get($part, 'parts', []) as $index => $child) {
            $part['parts'][$index] = $this->withLargeBody($messageId, $child);
        }

        return $part;
    }

    public function getAttachment(string $messageId, string $attachmentId): string
    {
        return GmailMessageParser::decodeData((string) $this->get("users/me/messages/$messageId/attachments/$attachmentId")->json('data'));
    }

    /**
     * What the file is, before deciding whether to take it. Null when the sender never shared it
     * with us, or when the mailbox was connected before we asked for Drive: the link stays in the
     * message either way, which is what the sender sent.
     *
     * @return array{name: string, mimeType: string, size: int}|null
     */
    public ?string $lastDriveError = null;

    public function driveFile(string $fileId): ?array
    {
        $response = $this->request()
            ->get(self::DRIVE_BASE_URL."files/$fileId", ['fields' => 'name,mimeType,size']);

        if (! $response->successful()) {
            $this->lastDriveError = $response->status().' '.$response->json('error.message', $response->body());

            Log::warning('Drive file not readable', [
                'shop'    => $this->owner->slug,
                'file_id' => $fileId,
                'error'   => $this->lastDriveError,
            ]);

            return null;
        }

        return [
            'name'     => (string) $response->json('name', $fileId),
            'mimeType' => (string) $response->json('mimeType', 'application/octet-stream'),
            'size'     => (int) $response->json('size', 0),
        ];
    }

    public function driveFileContents(string $fileId): string
    {
        return $this->request()
            ->throw()
            ->get(self::DRIVE_BASE_URL."files/$fileId", ['alt' => 'media'])
            ->body();
    }

    public function send(string $rawRfc822, ?string $threadId = null): array
    {
        $payload = ['raw' => rtrim(strtr(base64_encode($rawRfc822), '+/', '-_'), '=')];

        if ($threadId) {
            $payload['threadId'] = $threadId;
        }

        // A mail with attachments can be 25MB of upload; the default 30 seconds gave up on ones
        // Gmail went on to send, and the retry mailed them again. For the same reason only a connection
        // that failed before the mail left is tried again here.
        return Http::withToken($this->accessToken())
            ->timeout(180)
            ->retry(3, self::RETRY_MILLISECONDS, self::neverReachedGmail(...), throw: false)
            ->throw()
            ->post(self::API_BASE_URL.'users/me/messages/send', $payload)
            ->json();
    }

    /**
     * Label the message and take it out of the inbox: once it is in Aiku the mailbox has nothing
     * left to do with it, and an inbox that keeps every handled mail unread confuses whoever opens it.
     *
     * @param  array<int, string>  $priorLabelIds  the message's labels as they were read, so a
     *                                             wrong import can be undone from the log
     */
    public function fileAway(string $messageId, string $labelName, array $priorLabelIds = [], bool $markRead = true): void
    {
        $labelId = $this->labelId($labelName);

        // Written down before it is taken away: an import that should never have happened
        // leaves mail read that nobody read, and nothing else remembers which of them were
        // unread. The line is what a restore reads back.
        Log::info('gmail-file-away', [
            'shop'       => $this->owner->slug,
            'message'    => $messageId,
            'label'      => $labelName,
            'was_unread' => in_array('UNREAD', $priorLabelIds, true),
            'was_inbox'  => in_array('INBOX', $priorLabelIds, true),
        ]);

        $this->request()
            ->throw()
            ->post(self::API_BASE_URL."users/me/messages/$messageId/modify", [
                'addLabelIds'    => [$labelId],
                'removeLabelIds' => array_merge(
                    $markRead ? ['INBOX', 'UNREAD'] : ['INBOX'],
                    in_array('SPAM', $priorLabelIds, true) ? ['SPAM'] : []
                ),
            ]);
    }

    /**
     * Back into the inbox, unread, for a person to see in Gmail itself: what aiku held and then
     * could not bring into the customer service inbox must not stay hidden under a label.
     */
    public function returnToInbox(string $messageId): void
    {
        $this->request()
            ->throw()
            ->post(self::API_BASE_URL."users/me/messages/$messageId/modify", ['addLabelIds' => ['INBOX', 'UNREAD']]);
    }

    private function labelId(string $labelName): string
    {
        return Cache::remember(
            "gmail-label:{$this->cacheKey}:$labelName",
            now()->addDay(),
            function () use ($labelName) {
                $labels = $this->get('users/me/labels')->json('labels', []);

                foreach ($labels as $label) {
                    if ($label['name'] === $labelName) {
                        return $label['id'];
                    }
                }

                return $this->post('users/me/labels', [
                    'name'                  => $labelName,
                    'labelListVisibility'   => 'labelShow',
                    'messageListVisibility' => 'show',
                ])->json('id');
            }
        );
    }

    private function get(string $path, array $query = []): Response
    {
        return $this->request()->throw()->get(self::API_BASE_URL.$path, $query);
    }

    private function post(string $path, array $payload = []): Response
    {
        return $this->request()->throw()->post(self::API_BASE_URL.$path, $payload);
    }

    private function request(): PendingRequest
    {
        return self::retrying(Http::withToken($this->accessToken()));
    }

    private static function retrying(PendingRequest $request): PendingRequest
    {
        return $request->retry(3, self::RETRY_MILLISECONDS, self::isBriefFailure(...), throw: false);
    }

    /**
     * A dropped connection or a backend error, gone a second later. A timeout is not: people wait for
     * some of these calls, and the next fetch of the mailbox asks again. Neither is a rate limit,
     * which ReleaseWhenGmailRateLimited and the fetch wait out.
     */
    private static function isBriefFailure(Throwable $exception): bool
    {
        return ($exception instanceof ConnectionException && ! str_starts_with($exception->getMessage(), 'cURL error 28'))
            || ($exception instanceof RequestException && in_array($exception->response->status(), [500, 502, 503], true));
    }

    /**
     * Name not resolved, no connection, or the TLS handshake failed: nothing of the request was sent.
     */
    private static function neverReachedGmail(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException && preg_match('/^cURL error (6|7|35):/', $exception->getMessage()) === 1;
    }
}
