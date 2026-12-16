<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Helpers;

use App\Models\Web\Webpage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Translatable\HasTranslations;

/**
 * A video file on the video bucket (HELP-5131), v/<md5>.mp4 with its poster beside it as .jpg.
 *
 * @property int $id
 * @property string $key
 * @property int|null $size
 * @property string|null $vimeo_id
 * @property string|null $title
 * @property string|null $description
 * @property int|null $duration_seconds
 * @property array<string, string>|null $title_i8n
 * @property array<string, string>|null $description_i8n
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @mixin \Eloquent
 */
class HostedVideo extends Model
{
    use HasTranslations;

    public const string SOURCE_LANGUAGE = 'en';

    protected $guarded = [];

    public array $translatable = ['title_i8n', 'description_i8n'];

    /**
     * The blog pages showing this video, one per website it was published to (HELP-5255).
     */
    public function webpages(): MorphMany
    {
        return $this->morphMany(Webpage::class, 'model');
    }

    /**
     * HELP-5315: the title and text for a page in that language, or null when nobody wrote them yet, so a page is
     * never given the English text by mistake.
     *
     * @return array{title: string|null, description: string|null}|null
     */
    public function textIn(string $languageCode): ?array
    {
        if ($languageCode === self::SOURCE_LANGUAGE) {
            return ['title' => $this->title, 'description' => $this->description];
        }

        $title = $this->getTranslation('title_i8n', $languageCode, false);

        return $title ? ['title' => $title, 'description' => $this->getTranslation('description_i8n', $languageCode, false) ?: null] : null;
    }
}
