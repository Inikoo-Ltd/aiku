<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Http\Middleware;

use App\Actions\Api\Group\Auth\MobilePhone;
use App\Actions\DevOps\StaffApps\RecordStaffAppDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordStaffAppDeviceMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        rescue(fn () => MobilePhone::remember($request));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($response->getStatusCode() < 400) {
            RecordStaffAppDevice::fromRequest($request);
        }
    }
}
