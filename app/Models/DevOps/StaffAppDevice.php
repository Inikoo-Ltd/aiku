<?php

/*
 * Author Louis Perez
 * Created on 09-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Models\DevOps;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One device a staff member uses a staff app on (Pika, Hiru or Verba on Android, iOS, Windows, macOS or Linux):
 * its name, system, app version and IP the last time it was seen, for the Devops > Apps userbase.
 */
class StaffAppDevice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
