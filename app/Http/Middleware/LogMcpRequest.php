<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\SysAdmin\McpRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LogMcpRequest
{
    /**
     * Verba tools carry what staff write to each other (INI-427), and mcp_requests is read by the SysAdmin and HR
     * screens and the SQL tiers: for any tool name mentioning verba (misspelt ones included) only these keys are kept.
     */
    public const array VERBA_LOGGED_ARGUMENTS = [
        'conversation', 'before', 'thread_ts', 'from', 'to', 'limit', 'reply_to', 'confirm', 'pattern', 'colour', 'mode', 'style',
        'wallpaper_conversation', 'star', 'unstar', 'welcome_seen', 'shows_to', 'hidden', 'aiku_to',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('mcp_request_start', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $payload = json_decode($request->getContent(), true);

            if (Arr::get($payload, 'method') !== 'tools/call') {
                return;
            }

            $user = $request->user();
            if (!$user) {
                return;
            }

            $error = $this->responseError($response->getContent() ?: '');

            McpRequest::create([
                'group_id'    => $user->group_id,
                'user_id'     => $user->id,
                'tool'        => $tool = (string) Arr::get($payload, 'params.name', 'unknown'),
                'arguments'   => self::loggedArguments($tool, (array) Arr::get($payload, 'params.arguments', [])),
                'is_error'    => $error !== null,
                'error'       => $error,
                'duration_ms' => (int) ((microtime(true) - $request->attributes->get('mcp_request_start', microtime(true))) * 1000),
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to log MCP request', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function loggedArguments(string $tool, array $arguments): array
    {
        return match (true) {
            str_contains(strtolower($tool), 'verba') => Arr::only($arguments, self::VERBA_LOGGED_ARGUMENTS),
            $tool === 'bank-transactions-tool'       => Arr::except($arguments, ['search']),
            default                                  => $arguments,
        };
    }

    /**
     * Tool-level failures set isError with the message in content[].text; protocol
     * failures such as calling a tool the user does not have come back as a top-level
     * JSON-RPC error object. Responses may be plain JSON or an SSE stream of data: lines.
     */
    protected function responseError(string $content): ?string
    {
        foreach (preg_split('/\R/', $content) as $line) {
            $line = preg_replace('/^data:\s*/', '', trim($line));
            $decoded = json_decode($line, true);
            if (!is_array($decoded)) {
                continue;
            }
            if (isset($decoded['error'])) {
                return mb_substr((string) Arr::get($decoded, 'error.message', json_encode($decoded['error'])), 0, 2000);
            }
            if (Arr::get($decoded, 'result.isError')) {
                return mb_substr((string) Arr::get($decoded, 'result.content.0.text', 'error'), 0, 2000);
            }
        }

        return null;
    }
}
