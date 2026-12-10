<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Helpers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * What an error may say to the person who hit it: validation messages, HTTP refusals below 500 and plain sentences
 * our own code throws. Database errors, PHP errors, missing models and anything that reads like code become a plain
 * fallback, so SQL, hosts, paths and class names never reach users; pass $report to keep the hidden error in Sentry.
 */
class MessageForPeople
{
    private const string TECHNICAL_TEXT = '/SQLSTATE|Exception|Stack trace|Connection:|SQL:|\.php\b|vendor\/|member function|on null\b|Undefined (array key|variable|index|offset|property)|Attempt to read property|Class "|\b(select|insert into|update|delete from)\b .+\b(from|set|where|values)\b|\bline \d+\b/i';

    public static function of(Throwable $exception, ?string $fallback = null, bool $report = false): string
    {
        $fallback ??= __('Something went wrong. Please try again.');
        $message  = self::candidate($exception);

        if ($message !== null && self::isPlain($message)) {
            return $message;
        }

        if ($report) {
            report($exception);
        }

        return $fallback;
    }

    public static function isPlain(string $message): bool
    {
        return $message !== '' && mb_strlen($message) <= 240 && !preg_match(self::TECHNICAL_TEXT, $message);
    }

    private static function candidate(Throwable $exception): ?string
    {
        if ($exception instanceof ValidationException) {
            $first = collect($exception->errors())->flatten()->first();

            return is_string($first) ? $first : null;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode() < 500 ? $exception->getMessage() : null;
        }

        if ($exception instanceof \Error || $exception instanceof PDOException || $exception instanceof ModelNotFoundException) {
            return null;
        }

        return $exception->getMessage();
    }
}
