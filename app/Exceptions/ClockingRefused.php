<?php

/*
 * Author: Louis Perez <https://github.com/louis-perez>
 * Created: Wed, 30 Dec 2026
 */

namespace App\Exceptions;

use App\Actions\Helpers\MessageForPeople;
use Exception;
use Throwable;

/**
 * A clocking that was turned down for a reason the person can act on. Its text is always written for people,
 * however long it is with the name of the site in it.
 */
class ClockingRefused extends Exception
{
    public static function messageFor(Throwable $exception, bool $report = true): string
    {
        return $exception instanceof self
            ? $exception->getMessage()
            : MessageForPeople::of($exception, report: $report);
    }
}
