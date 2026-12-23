<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 22:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Audits\Redactors\PasswordRedactor;
use App\Models\Helpers\Address;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Events\AuditCustom;
use OwenIt\Auditing\Resolvers\UserResolver;

/**
 * Settings live in a json column that the automatic audit leaves out, so whoever writes them records the change here.
 */
trait WithSettingsHistory
{
    /**
     * Replaces the whole settings column and records every key added, changed or removed.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $otherColumns
     */
    protected function updateSettings(Model $model, array $settings, array $otherColumns = []): void
    {
        $previousSettings = $model->getOriginal('settings');

        $model->update([...$otherColumns, 'settings' => $settings]);

        $this->recordSettingsChange($model, $previousSettings, $settings);
    }

    /**
     * @param array<string, mixed>|null $previousSettings
     * @param array<string, mixed>|null $settings
     */
    protected function recordSettingsChange(Model $model, ?array $previousSettings, ?array $settings): void
    {
        $this->recordJsonChanges(
            $model,
            $this->dotJsonLeaves(['settings' => $previousSettings ?? []]),
            $this->dotJsonLeaves(['settings' => $settings ?? []])
        );
    }

    /**
     * Like Arr::dot but list arrays stay whole leaf values, so a shrinking
     * list replaces the stored list instead of overwriting only its first
     * indexes with arrow updates.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    protected function dotJsonLeaves(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $fullKey = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if ($this->isJsonObject($value)) {
                $result += $this->dotJsonLeaves($value, $fullKey);
            } else {
                $result[$fullKey] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $oldLeaves
     * @param array<string, mixed> $newLeaves
     */
    protected function recordJsonChanges(mixed $model, array $oldLeaves, array $newLeaves): void
    {
        if (!$model instanceof Auditable) {
            return;
        }

        $auditOld = [];
        $auditNew = [];
        foreach (array_keys($oldLeaves + $newLeaves) as $key) {
            $oldValue = $oldLeaves[$key] ?? null;
            $newValue = $newLeaves[$key] ?? null;

            if (json_encode($this->comparableJson($oldValue)) === json_encode($this->comparableJson($newValue))) {
                continue;
            }

            if (preg_match(PasswordRedactor::SECRET_KEY_PATTERN, $key)) {
                if (!$this->isSecretSetByStaff($key)) {
                    continue;
                }
                $oldValue = blank($oldValue) ? null : PasswordRedactor::redact($oldValue);
                $newValue = blank($newValue) ? null : PasswordRedactor::redact($newValue).' (changed)';
            }

            $auditOld[$key] = $this->withoutNestedSecrets($oldValue);
            $auditNew[$key] = $this->withoutNestedSecrets($newValue);
        }

        if ($auditNew === []) {
            return;
        }

        $model->auditEvent     = 'updated';
        $model->isCustomEvent  = true;
        $model->auditCustomOld = $auditOld;
        $model->auditCustomNew = $auditNew;
        Event::dispatch(new AuditCustom($model));
        $model->isCustomEvent  = false;
        $model->auditCustomOld = [];
        $model->auditCustomNew = [];
    }

    /**
     * An address is a record of its own without history, so the settings page that changes one records it on its owner.
     * The country is read from its id, because the code is not always kept up to date with it.
     *
     * @return array<string, string|null>
     */
    protected function addressLeaves(string $label, ?Address $address): array
    {
        if (!$address) {
            return [];
        }

        $fields = [...Arr::except($address->getFields(), ['country_code', 'country_id']), 'country' => $address->getCountryName()];

        return Arr::mapWithKeys($fields, fn (?string $value, string $field) => ["$label.$field" => filled($value) ? $value : null]);
    }

    protected function recordImageChange(Model $model, string $label, ?Media $previousImage, ?Media $image): void
    {
        $describe = fn (?Media $media) => $media ? "$media->name (#$media->id)" : null;

        $this->recordJsonChanges($model, [$label => $describe($previousImage)], [$label => $describe($image)]);
    }

    private function isJsonObject(mixed $value): bool
    {
        return is_array($value) && $value !== [] && !array_is_list($value);
    }

    /**
     * An empty list is stored as null and jsonb reorders object keys, neither of which is a change.
     */
    private function comparableJson(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if ($value === []) {
            return null;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item) => $this->comparableJson($item), $value);
    }

    /**
     * Tokens our code refreshes by itself (jobs, and the logins of customers' stores under settings.credentials)
     * would fill the history, so a secret is recorded only when a member of staff is saving it.
     */
    private function isSecretSetByStaff(string $key): bool
    {
        return str_starts_with($key, 'settings.')
            && !str_starts_with($key, 'settings.credentials.')
            && !str_ends_with($key, 'expires_at')
            && $this->isSavedByStaff();
    }

    private function isSavedByStaff(): bool
    {
        return UserResolver::resolve() instanceof User;
    }

    private function withoutNestedSecrets(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && preg_match(PasswordRedactor::SECRET_KEY_PATTERN, $key)
                ? PasswordRedactor::redact($item)
                : $this->withoutNestedSecrets($item);
        }

        return $value;
    }
}
