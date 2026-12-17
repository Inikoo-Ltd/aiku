<?php

namespace App\Http\Resources\Web;

use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property int $product_category_id
 * @property WebsiteFeaturedLineAudienceEnum $audience
 * @property WebsiteFeaturedLineReasonEnum $reason
 * @property int $position
 * @property bool $is_pinned
 * @property bool $is_removed
 * @property mixed $until
 * @property string $family_code
 * @property string $family_name
 * @property string|null $family_url
 * @property string|null $changed_by
 */
class WebsiteFeaturedLinesResource extends JsonResource
{
    public function toArray($request): array
    {
        $audience = $this->audience instanceof \BackedEnum ? $this->audience->value : $this->audience;
        $reason   = $this->reason instanceof \BackedEnum ? $this->reason->value : $this->reason;

        return [
            'id'                  => $this->id,
            'product_category_id' => $this->product_category_id,
            'audience'            => $audience,
            'audience_label'      => WebsiteFeaturedLineAudienceEnum::labels()[$audience] ?? $audience,
            'reason'              => $reason,
            'reason_label'        => WebsiteFeaturedLineReasonEnum::labels()[$reason] ?? $reason,
            'position'            => $this->position,
            'is_pinned'           => (bool) $this->is_pinned,
            'is_removed'          => (bool) $this->is_removed,
            'until'               => $this->until?->toDateString(),
            'family_code'         => $this->family_code,
            'family_name'         => $this->family_name,
            'family_url'          => $this->family_url,
            'changed_by'          => $this->changed_by,
        ];
    }
}
