<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A printer as a print station's computer names it. Linked to the PrintNode printer it takes over
 * from, which is also where its jobs go when the station does not take them.
 *
 * @property int $id
 * @property int $group_id
 * @property int $print_station_id
 * @property string $name
 * @property bool $is_default
 * @property bool $is_connected
 * @property array<string, array{0: int|null, 1: int|null}> $papers paper name => [width, height] in tenths of a millimetre
 * @property int|null $printnode_printer_id
 * @property bool $is_enabled
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read PrintStation $station
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PrintStationJob> $jobs
 */
class PrintStationPrinter extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'papers' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'is_default'   => 'boolean',
            'is_connected' => 'boolean',
            'is_enabled'   => 'boolean',
            'papers'       => 'array',
        ];
    }

    /**
     * The station printer that prints in place of this PrintNode printer right now: switched on,
     * still plugged in, and on a station that has been heard from in the last seconds.
     */
    public static function takingOverFrom(int $printNodePrinterId): ?self
    {
        $printer = self::where('printnode_printer_id', $printNodePrinterId)
            ->where('is_enabled', true)
            ->where('is_connected', true)
            ->with('station')
            ->first();

        return $printer?->station->isOnline() ? $printer : null;
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(PrintStation::class, 'print_station_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(PrintStationJob::class);
    }
}
