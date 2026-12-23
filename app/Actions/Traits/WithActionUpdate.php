<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 12 Jul 2023 13:31:30 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Transfers\AuroraCatalogueGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

trait WithActionUpdate
{
    use AsAction;
    use WithAttributes;
    use WithSettingsHistory;

    protected function extractJson($modelData, $field = ['data']): array
    {
        $data = [];
        foreach ($this->dotJsonLeaves(Arr::only($modelData, $field)) as $key => $value) {
            if (is_array($value) && count($value) == 0) {
                $value = null;
            }

            if (str_contains($key, '.') || $value) {
                $data[str_replace('.', '->', $key)] = $value;
            }

        }

        return $data;
    }

    protected function update($model, $modelData, $jsonFields = [])
    {
        if (AuroraCatalogueGuard::blocksUpdate($model)) {
            return $model;
        }

        $newLeaves = $this->dotJsonLeaves(Arr::only($modelData, $jsonFields));
        $oldLeaves = [];
        foreach (array_keys($newLeaves) as $dottedKey) {
            $oldLeaves += $this->dotJsonLeaves([$dottedKey => data_get($model, $dottedKey)]);
        }

        $replacesSettings = is_array($modelData['settings'] ?? null) && !in_array('settings', (array) $jsonFields) && $this->isSavedByStaff();
        $previousSettings = $replacesSettings ? $model->getOriginal('settings') : null;

        $model->update(array_merge(
            Arr::except($modelData, $jsonFields),
            $this->extractJson($modelData, $jsonFields)
        ));

        $this->recordJsonChanges($model, $oldLeaves, $newLeaves);
        if ($replacesSettings) {
            $this->recordSettingsChange($model, $previousSettings, $modelData['settings']);
        }

        return $model;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
