<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026 14:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Helpers\Images\ShortenWebsiteImageUrls;
use App\Models\Web\Website;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront pages already link their images on the website's own domain (ShortenWebsiteImageUrls),
 * but the json the page loads afterwards (logged-in family listings, load more, search) still
 * carried imgproxy urls on the media host. A visitor whose network cannot reach that host saw the
 * page images but blank product thumbnails (PRE-193). Every storefront image now comes from the
 * domain the visitor is already on.
 */
class ShortenIrisJsonImageUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $website = $request->input('website');
        if (!$response instanceof JsonResponse || !$website instanceof Website || !$response->isSuccessful()) {
            return $response;
        }

        $data = $response->getData(true);
        if (!is_array($data)) {
            return $response;
        }

        $shortened = ShortenWebsiteImageUrls::run($data, $website, $request->getSchemeAndHttpHost());
        if ($shortened !== $data) {
            $response->setData($shortened);
        }

        return $response;
    }
}
