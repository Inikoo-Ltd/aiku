<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services\Gmail;

use Illuminate\Http\Client\RequestException;

/**
 * Job middleware: a Gmail call refused for going too fast puts the job back on the queue for a
 * minute or two instead of failing it. A request Gmail calls invalid, such as a mail with a mistyped
 * address, is refused again every time, so it fails at once. Any other failure is thrown as before.
 */
class ReleaseWhenGmailRateLimited
{
    public function handle(object $job, callable $next): void
    {
        try {
            $next($job);
        } catch (RequestException $exception) {
            if (GmailClient::isRateLimited($exception->response)) {
                $job->release(random_int(60, 120));

                return;
            }

            if ($exception->response->status() !== 400 || $exception->response->json('error.status') !== 'INVALID_ARGUMENT') {
                throw $exception;
            }

            report($exception);
            $job->fail($exception);
        }
    }
}
