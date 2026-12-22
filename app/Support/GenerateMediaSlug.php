<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Spatie\Sluggable\SlugOptions;

/**
 * Pasted pictures are nearly all called image.png, img.jpg or image001.png, and one lookup per
 * taken number meant some 2,200 lookups for each new "image", more with every upload. Doubling
 * until a number is free and then halving back finds the same next number (the one after the last
 * taken, when the taken ones run from 1 without gaps) in a few dozen lookups, and only ever
 * returns a slug it saw free.
 */
class GenerateMediaSlug extends GenerateSlugWithIndexLookups
{
    public function makeUnique(string $slug, Model $model, SlugOptions $options): string
    {
        $isTaken = fn (string $candidate): bool => $this->otherRecordExistsWithSlug($candidate, $model, $options);

        if ($slug !== '' && !$isTaken($slug)) {
            return $slug;
        }

        $numbered = fn (int $number): string => $slug.$options->slugSeparator.$number;

        $free = 1;
        while ($isTaken($numbered($free))) {
            $free *= 2;
        }

        $taken = intdiv($free, 2);
        while ($free - $taken > 1) {
            $middle = intdiv($taken + $free, 2);
            if ($isTaken($numbered($middle))) {
                $taken = $middle;
            } else {
                $free = $middle;
            }
        }

        return $numbered($free);
    }
}
