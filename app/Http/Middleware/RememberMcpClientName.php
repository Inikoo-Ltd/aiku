<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 15 Oct 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Request as McpRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The name an assistant announces when it connects, kept so what it saves can be told apart per
 * assistant. laravel/mcp 1.x keeps no sessions and answers an unknown method with 404, which a
 * client holding a session id reads as "session gone, connect again", so no session id is given
 * here: the name is kept for the access token the assistant connected with. An assistant on the
 * 2026-07-28 protocol never connects first and names itself with every request instead.
 */
class RememberMcpClientName
{
    public static function key(?string $accessToken): ?string
    {
        return filled($accessToken) ? 'mcp:client:'.hash('sha256', $accessToken) : null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $key  = self::key($request->bearerToken());
        $name = self::cleaned($request->json('params.clientInfo.name'));
        if ($key && $name !== null && $request->json('method') === 'initialize' && $response->getStatusCode() === 200) {
            Cache::put($key, $name, now()->addDays(30));
        }

        return $response;
    }

    public static function nameFor(McpRequest $request): ?string
    {
        $key = self::key(request()->bearerToken());

        return self::cleaned($request->meta()[MetaKey::CLIENT_INFO->value]['name'] ?? null)
            ?? ($key ? Cache::get($key) : null);
    }

    private static function cleaned(mixed $name): ?string
    {
        return is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 100) : null;
    }
}
