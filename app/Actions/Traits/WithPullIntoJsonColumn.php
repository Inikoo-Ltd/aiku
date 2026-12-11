<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Thu, 06 Aug 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Traits;

use Illuminate\Support\Arr;

trait WithPullIntoJsonColumn
{
    /**
     * @param array<string, mixed> $modelData
     * @param string               $column
     * @param array<int, string>   $fields
     * @param bool                 $clearsEmpty an empty value is saved as null, so a field emptied on an edit form is cleared instead of keeping its old value
     *
     * @return array<string, mixed>
     */
    protected function pullIntoJsonColumn(array $modelData, string $column, array $fields, bool $clearsEmpty = false): array
    {
        foreach ($fields as $field) {
            if (!array_key_exists($field, $modelData)) {
                continue;
            }

            $value = Arr::pull($modelData, $field);

            if ($value === null || $value === '') {
                if ($clearsEmpty) {
                    $modelData[$column][$field] = null;
                }

                continue;
            }

            $modelData[$column][$field] = $value;
        }

        return $modelData;
    }
}
