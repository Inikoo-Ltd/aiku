<?php

use App\Support\GenerateSlugWithIndexLookups;
use Spatie\Sluggable\Actions\BuildSelfHealingRouteKeyAction;
use Spatie\Sluggable\Actions\ExtractIdentifierFromSelfHealingRouteKeyAction;

return [
    'actions' => [
        'generate_slug'                                  => GenerateSlugWithIndexLookups::class,
        'build_self_healing_route_key'                   => BuildSelfHealingRouteKeyAction::class,
        'extract_identifier_from_self_healing_route_key' => ExtractIdentifierFromSelfHealingRouteKeyAction::class,
    ],
];
