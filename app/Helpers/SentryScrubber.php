<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 16 Nov 2026 13:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Helpers;

use Sentry\Breadcrumb;
use Sentry\Event;

/**
 * Fio's API takes the account token in the URL path (fioapi.fio.cz/v1/rest/periods/{token}/...), and Sentry records
 * the URL of every outgoing request in breadcrumbs and tracing spans. Staff messages are kept out of error reports too.
 */
class SentryScrubber
{
    public static function redact(string $text): string
    {
        return preg_replace('#(fioapi\.fio\.cz/v1/rest/[\w-]+/)[^/\s]+#', '$1***', $text);
    }

    /**
     * What people write in Verba, or have polished, never leaves in an error report or a performance trace: the request
     * body and the values of the functions that were running are taken out.
     */
    public static function beforeSend(Event $event): Event
    {
        self::removeSignInToken($event);
        if (!self::isPrivate($event)) {
            return $event;
        }
        self::removeWhatWasSent($event);

        $stacktraces = [$event->getStacktrace(), ...array_map(fn ($exception) => $exception->getStacktrace(), $event->getExceptions())];
        foreach (array_filter($stacktraces) as $stacktrace) {
            foreach ($stacktrace->getFrames() as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $url = $breadcrumb->getMetadata()['url'] ?? null;

        return is_string($url) ? $breadcrumb->withMetadata('url', self::redact($url)) : $breadcrumb;
    }

    /**
     * Sentry adds the request, with its body, to a performance trace too.
     */
    public static function beforeSendTransaction(Event $event): Event
    {
        self::removeSignInToken($event);
        if (self::isPrivate($event)) {
            self::removeWhatWasSent($event);
        }
        foreach ($event->getSpans() as $span) {
            if ($span->getDescription() !== null) {
                $span->setDescription(self::redact($span->getDescription()));
            }
            $url = $span->getData('url');
            if (is_string($url)) {
                $span->setData(['url' => self::redact($url)]);
            }
        }

        return $event;
    }

    private static function isPrivate(Event $event): bool
    {
        return (bool) preg_match('#/(vx|json/writing-quality|api/mobile/verba|api/mobile/chat)(/|\?|$)#', (string) ($event->getRequest()['url'] ?? ''));
    }

    private static function removeSignInToken(Event $event): void
    {
        $request = $event->getRequest();
        if (is_array($request['data'] ?? null)) {
            unset($request['data']['google_access_token']);
        }
        foreach (array_intersect(['url', 'query_string'], array_keys($request)) as $key) {
            $request[$key] = preg_replace('/(google_access_token=)[^&#]*/', '$1***', (string) $request[$key]);
        }
        $event->setRequest($request);
    }

    private static function removeWhatWasSent(Event $event): void
    {
        $request = $event->getRequest();
        unset($request['data']);
        if (isset($request['headers'])) {
            $request['headers'] = array_filter($request['headers'], fn ($name) => strtolower((string) $name) !== 'x-notes-proof', ARRAY_FILTER_USE_KEY);
        }
        $event->setRequest($request);
    }
}
