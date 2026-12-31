<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-17h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Http\Middleware;

use App\Models\Dispatching\TintaComputer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTintaIsAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(TintaComputer::areAvailable(), 404);

        return $next($request);
    }
}
