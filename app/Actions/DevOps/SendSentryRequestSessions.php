<?php

/*
 * Author: Raul Perusquia
 * Created: Sat, 02 Jan 2027 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps;

use App\Http\Middleware\CountSentryRequestSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry\Dsn;
use Throwable;

/**
 * Posts the per-minute request totals counted by CountSentryRequestSession to Sentry as aggregated
 * sessions, one envelope per release. What Sentry accepted is forgotten, what it did not accept is sent
 * again on the next run until it expires.
 */
class SendSentryRequestSessions
{
    use AsAction;

    public const int LOOK_BACK_MINUTES = 60;

    public string $commandSignature = 'sentry:send-request-sessions';
    public string $commandDescription = 'Send the request session totals to Sentry for Crash Free Sessions';

    public function handle(): int
    {
        if (empty(config('sentry.dsn'))) {
            return 0;
        }

        [$bucketsByRelease, $keysByRelease] = $this->collectCompletedMinutes();

        $sent = 0;
        foreach ($bucketsByRelease as $release => $buckets) {
            if ($this->send((string) $release, $buckets)) {
                $sent += array_sum(array_column($buckets, 'exited')) + array_sum(array_column($buckets, 'crashed'));
                foreach ($keysByRelease[$release] as $key) {
                    Redis::hdel($key, $release.'|exited', $release.'|crashed');
                }
            }
        }

        return $sent;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $command->info("Sent {$this->handle()} request sessions to Sentry");

        return 0;
    }

    /**
     * @return array{0: array<string, array<int, array<string, int|string>>>, 1: array<string, array<int, string>>}
     */
    private function collectCompletedMinutes(): array
    {
        $bucketsByRelease = [];
        $keysByRelease    = [];
        $currentMinute    = now('UTC')->startOfMinute();

        for ($minutesAgo = self::LOOK_BACK_MINUTES; $minutesAgo >= 1; $minutesAgo--) {
            $minute = $currentMinute->copy()->subMinutes($minutesAgo);
            $key    = CountSentryRequestSession::key($minute);

            $countsByRelease = [];
            foreach (Redis::hgetall($key) as $field => $count) {
                $separator = strrpos($field, '|');
                if ($separator === false) {
                    continue;
                }

                $countsByRelease[substr($field, 0, $separator)][substr($field, $separator + 1)] = (int) $count;
            }

            foreach ($countsByRelease as $release => $counts) {
                $sessions = array_filter(['exited' => $counts['exited'] ?? 0, 'crashed' => $counts['crashed'] ?? 0]);
                if ($sessions) {
                    $bucketsByRelease[$release][] = ['started' => $minute->format('Y-m-d\TH:i:00\Z')] + $sessions;
                    $keysByRelease[$release][]    = $key;
                }
            }
        }

        return [$bucketsByRelease, $keysByRelease];
    }

    /**
     * @param array<int, array<string, int|string>> $buckets
     */
    private function send(string $release, array $buckets): bool
    {
        try {
            $dsn      = Dsn::createFromString(config('sentry.dsn'));
            $envelope = implode("\n", [
                json_encode(['sent_at' => now('UTC')->toRfc3339String()]),
                json_encode(['type' => 'sessions']),
                json_encode([
                    'aggregates' => $buckets,
                    'attrs'      => [
                        'release'     => $release,
                        'environment' => config('sentry.environment') ?: app()->environment(),
                    ],
                ]),
            ]);

            return Http::withHeaders([
                'X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=aiku-request-sessions/1.0, sentry_key='.$dsn->getPublicKey(),
            ])
                ->withBody($envelope, 'application/x-sentry-envelope')
                ->timeout(5)
                ->post($dsn->getEnvelopeApiEndpointUrl())
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
