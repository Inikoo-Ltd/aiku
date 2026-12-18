<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Catalogue;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One text a shop product or family held in one of its text fields (HELP-5350). A master push
 * that has not been looked at by the webmaster has no checked_at; review_reason says why it
 * needs a look beyond the push itself, for example that the text could not be localised.
 *
 * @property int $id
 * @property int $shop_id
 * @property string $model_type
 * @property int $model_id
 * @property string $field
 * @property string|null $text
 * @property string $source
 * @property int|null $user_id
 * @property string|null $review_reason
 * @property \Illuminate\Support\Carbon|null $checked_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CatalogueTextVersion extends Model
{
    public const string SOURCE_EARLIER = 'earlier';

    public const string SOURCE_MASTER = 'master';

    public const string SOURCE_AI_TRANSLATION = 'ai_translation';

    public const string SOURCE_USER = 'user';

    public const string SOURCE_RESTORE = 'restore';

    public const string SOURCE_SYSTEM = 'system';

    public const array MASTER_SOURCES = [self::SOURCE_MASTER, self::SOURCE_AI_TRANSLATION];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
