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
 * @property string|null $master_text the English master text an AI translation was made from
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

    /** The AI wrote it outside a master edit: a new page, or the translate from master button. */
    public const string SOURCE_MACHINE_TRANSLATION = 'machine_translation';

    public const string SOURCE_USER = 'user';

    public const string SOURCE_RESTORE = 'restore';

    public const string SOURCE_SYSTEM = 'system';

    public const array MASTER_SOURCES = [self::SOURCE_MASTER, self::SOURCE_AI_TRANSLATION];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    /**
     * The fields somebody restored from the history. Master edits leave them alone from then
     * on, also when the person went on editing them.
     *
     * @return array<int, string>
     */
    public static function restoredFields(Product|ProductCategory $model): array
    {
        return self::where('model_type', $model->getMorphClass())
            ->where('model_id', $model->id)
            ->whereIn('source', [self::SOURCE_RESTORE, ...self::MASTER_SOURCES])
            ->orderBy('id')
            ->pluck('source', 'field')
            ->filter(fn (string $source) => $source === self::SOURCE_RESTORE)
            ->keys()
            ->all();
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
