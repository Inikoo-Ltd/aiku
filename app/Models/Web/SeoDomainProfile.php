<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * Technologies and WHOIS of a domain from DataForSEO Domain Analytics (INI-682).
 *
 * @property int $id
 * @property string $domain
 * @property array<string, array<string, array<int, string>>>|null $technologies
 * @property \Illuminate\Support\Carbon|null $technologies_date
 * @property string|null $registrar
 * @property \Illuminate\Support\Carbon|null $registered_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $whois_changed_at
 * @property \Illuminate\Support\Carbon|null $whois_date
 */
class SeoDomainProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'technologies'      => 'array',
            'technologies_date' => 'date',
            'registered_at'     => 'datetime',
            'expires_at'        => 'datetime',
            'whois_changed_at'  => 'datetime',
            'whois_date'        => 'date',
        ];
    }
}
