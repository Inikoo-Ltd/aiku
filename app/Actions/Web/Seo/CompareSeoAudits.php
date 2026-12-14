<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoAudit;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * How the figures of an audit moved since an earlier audit of the same site (INI-686). Scores from
 * different formula versions are not comparable, so a change of version is flagged.
 */
class CompareSeoAudits
{
    use AsObject;

    /**
     * @return array{previous_audit_id: int, previous_date: string|null, formula_changed: bool, figures: array<string, array{current: float|int|null, previous: float|int|null, change: float|int|null}>}
     */
    public function handle(SeoAudit $current, SeoAudit $previous): array
    {
        $now    = $current->figures['site'] ?? [];
        $before = $previous->figures['site'] ?? [];

        return [
            'previous_audit_id' => $previous->id,
            'previous_date'     => $previous->finished_at?->toDateString(),
            'formula_changed'   => $current->formula_version !== null && $previous->formula_version !== null && $current->formula_version !== $previous->formula_version,
            'figures'           => collect(TakeSeoAuditSnapshot::SITE_FIGURES)->mapWithKeys(fn (string $figure) => [$figure => [
                'current'  => $now[$figure] ?? null,
                'previous' => $before[$figure] ?? null,
                'change'   => isset($now[$figure], $before[$figure]) ? round($now[$figure] - $before[$figure], 2) : null,
            ]])->all(),
        ];
    }
}
