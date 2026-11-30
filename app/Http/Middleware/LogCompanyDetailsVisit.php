<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\CRM\Customer;
use App\Models\CRM\CustomerCompanyDetailsLog;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Records every request to the company details link (HELP-4976) with how it ended. It runs on terminate, which Laravel
 * calls even when an earlier middleware refused the request, so a changed or expired link, an expired session (419), too
 * many attempts (429) and a crash are recorded too. The status comes from the exception, since in production the handler
 * answers a visitor who is not logged in with a redirect to the login page. The link's signature and the IP address are never kept. Rows per IP
 * are capped, since the link rejects visitors only after this route is reached.
 */
class LogCompanyDetailsVisit
{
    public const string OUTCOME = 'company_details_outcome';
    public const string REASON = 'company_details_reason';
    public const string INPUT = 'company_details_input';
    public const string CHANGES = 'company_details_changes';
    public const string REGISTERED = 'company_details_registered';

    private const int MAX_ROWS_PER_MINUTE = 60;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            RateLimiter::attempt('company-details-log:'.$request->ip(), self::MAX_ROWS_PER_MINUTE, fn () => $this->record($request, $response));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function record(Request $request, Response $response): void
    {
        $customer   = $request->route('customer');
        $customerId = $customer instanceof Customer ? $customer->id : filter_var($customer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if (!$customerId || !Customer::withTrashed()->whereKey($customerId)->exists()) {
            return;
        }

        $exception = $response->exception ?? null;
        $status    = match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof ModelNotFoundException => 404,
            $exception === null || $exception instanceof ValidationException || $exception instanceof TokenMismatchException => $response->getStatusCode(),
            default => max(500, $response->getStatusCode()),
        };

        [$event, $reason] = match (true) {
            $exception instanceof ValidationException => [CustomerCompanyDetailsLog::SAVE_REFUSED, $request->attributes->get(self::REASON, 'invalid_input')],
            $status === 403 => [CustomerCompanyDetailsLog::LINK_REJECTED, URL::signatureHasNotExpired($request) ? 'link_changed' : 'link_expired'],
            $status === 404 => [CustomerCompanyDetailsLog::LINK_REJECTED, 'not_found'],
            $status === 419 || $exception instanceof TokenMismatchException => [CustomerCompanyDetailsLog::ERROR, 'session_expired'],
            $status === 429 => [CustomerCompanyDetailsLog::ERROR, 'too_many_attempts'],
            $status >= 400 => [CustomerCompanyDetailsLog::ERROR, 'http_'.$status],
            $request->isMethod('HEAD') => [CustomerCompanyDetailsLog::LINK_CHECKED, null],
            $request->attributes->has(self::OUTCOME) => [$request->attributes->get(self::OUTCOME), $request->attributes->get(self::REASON)],
            default => [CustomerCompanyDetailsLog::ERROR, 'redirected_elsewhere'],
        };

        CustomerCompanyDetailsLog::create([
            'customer_id' => $customerId,
            'event'       => $event,
            'reason'      => $reason,
            'data'        => array_filter([
                'method'     => $request->method(),
                'status'     => $status,
                'input'      => $request->isMethod('POST') ? $this->input($request) : null,
                'changes'    => $request->attributes->get(self::CHANGES),
                'registered' => $request->attributes->get(self::REGISTERED),
                'messages'   => $exception instanceof ValidationException ? $exception->errors() : null,
                'exception'  => $status >= 500 && $exception ? class_basename($exception).': '.Str::limit($exception->getMessage(), 300) : null,
                'user_agent' => Str::limit(mb_scrub((string)$request->userAgent()), 250),
            ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function input(Request $request): array
    {
        return collect($request->attributes->get(self::INPUT) ?? $request->only(['ico', 'dic', 'vat_number']))
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => str_replace("\0", '', mb_scrub(Str::limit($value, 64))))
            ->all();
    }
}
