<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * Weights of the audit scores for one formula version (INI-684).
 *
 * @property int $id
 * @property string $formula_version
 * @property array $config
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoScoreConfig query()
 * @mixin \Eloquent
 */
class SeoScoreConfig extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['config' => 'array'];
    }

    /** The newest formula version, the one new audits are scored with */
    public static function current(): self
    {
        return static::orderByDesc('id')->firstOrFail();
    }
}
