<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\SysAdmin\Group;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Shop videos moved from Vimeo to our own hosting (HELP-5131, INI-699). While the group's "Allow Vimeo videos" switch is
 * off, no new Vimeo video can be saved; Vimeo videos already saved keep playing and can be saved unchanged until
 * INI-698 swaps them, so a page that still holds one can still be edited.
 */
class VimeoVideos
{
    public static function areAllowed(?Group $group = null): bool
    {
        $group ??= group();

        return (bool) Arr::get($group?->settings ?? [], 'videos.allow_vimeo', false);
    }

    /**
     * @return array<int, string>
     */
    public static function ids(mixed $value): array
    {
        $text = is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES);

        preg_match_all('#vimeo\.com/(?:[^\s"\'<>?]*?/)?(\d{6,})#i', str_replace('\/', '/', $text), $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * A staff save of a workshop block. The workshop fills department, family and product blocks with catalogue data
     * (the page's own video, its family's, its department's) and sends it back with every save, and a block may take
     * a video another block of the page already shows, so all of those count as already there.
     */
    public static function rejectNewOnWebpage(?Webpage $webpage, array $modelData): void
    {
        if (!$webpage || !Arr::has($modelData, 'layout') || self::areAllowed()) {
            return;
        }

        $model = $webpage->model;

        self::rejectNew(
            [
                $webpage->webBlocks()->pluck('web_blocks.layout')->all(),
                data_get($model, 'video_url'),
                data_get($model, 'desc_video_url'),
                $model instanceof Product ? $model->family?->desc_video_url : null,
                $model instanceof Product || $model instanceof ProductCategory ? $model->department?->desc_video_url : null,
            ],
            $modelData['layout'],
            'layout'
        );
    }

    public static function rejectNew(mixed $before, mixed $after, string $field): void
    {
        if (self::areAllowed()) {
            return;
        }

        if (array_diff(self::ids($after), self::ids($before)) !== []) {
            throw ValidationException::withMessages([
                $field => __('Vimeo videos are no longer used. Upload the video instead.'),
            ]);
        }
    }
}
