<?php

namespace App\Actions\Web\WebBlock\Iris;

use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteFeaturedLines;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsObject;

class GetIrisAutoBanner
{
    use AsObject;

    public const string TYPE = 'auto-banner';

    /**
     * The automatic homepage banner (HELP-5338): the website's featured lines for the audience. Also
     * what a hand-made homepage banner becomes once nobody changed or confirmed it for 7 days.
     */
    public function handle(Webpage $webpage, array $webBlock, bool $isLoggedIn): ?array
    {
        $audience = $isLoggedIn ? WebsiteFeaturedLineAudienceEnum::LOGGED_IN : WebsiteFeaturedLineAudienceEnum::LOGGED_OUT;
        $lines    = GetWebsiteFeaturedLines::run($webpage->website, $audience);

        if (!$lines) {
            return null;
        }

        return [
            'id'        => Arr::get($webBlock, 'id'),
            'type'      => self::TYPE,
            'structure' => [
                ...(array) (Arr::get($webBlock, 'type') === self::TYPE ? Arr::get($webBlock, 'web_block.layout.data.fieldValue', []) : []),
                'lines' => $lines,
            ],
        ];
    }
}
