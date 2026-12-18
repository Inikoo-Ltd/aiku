<?php

namespace App\Http\Resources\Web;

use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property int $id
 * @property string $name
 * @property string $state
 * @property string $device_scope
 * @property string|null $webpage_title
 * @property string|null $webpage_url
 * @property int $number_variants
 * @property int $number_visitors
 * @property mixed $started_at
 * @property mixed $stopped_at
 */
class WebpageAbTestsResource extends JsonResource
{
    public function toArray($request): array
    {
        $state       = $this->state instanceof \BackedEnum ? $this->state->value : $this->state;
        $deviceScope = $this->device_scope instanceof \BackedEnum ? $this->device_scope->value : $this->device_scope;

        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'state'           => $state,
            'state_label'     => WebpageAbTestStateEnum::labels()[$state] ?? $state,
            'device_scope'    => WebpageAbTestDeviceScopeEnum::labels()[$deviceScope] ?? $deviceScope,
            'webpage_title'   => $this->webpage_title,
            'webpage_url'     => $this->webpage_url,
            'number_variants' => $this->number_variants,
            'number_visitors' => $this->number_visitors,
            'started_at'      => $this->started_at,
            'stopped_at'      => $this->stopped_at,
        ];
    }
}
