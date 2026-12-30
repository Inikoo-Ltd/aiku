<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One print sent to a print station. A job is printed once at most: the station and the fall back to
 * PrintNode both take it with moveFrom(), and only one of them can win.
 *
 * @property int $id
 * @property int $group_id
 * @property int $print_station_printer_id
 * @property int $printnode_printer_id
 * @property string $title
 * @property PrintStationJobStateEnum $state
 * @property string|null $pdf_base64
 * @property array<string, mixed> $options
 * @property string|null $error
 * @property \Illuminate\Support\Carbon|null $claimed_at
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read PrintStationPrinter $printer
 */
class PrintStationJob extends Model
{
    protected $guarded = [];

    protected $hidden = ['pdf_base64'];

    protected $attributes = [
        'options' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'state'       => PrintStationJobStateEnum::class,
            'options'     => 'array',
            'claimed_at'  => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Moves the job to another state only if it is still in the expected one, in a single statement,
     * so two callers racing for the same job cannot both win.
     *
     * @param  array<string, mixed>  $changes
     */
    public function moveFrom(PrintStationJobStateEnum $from, PrintStationJobStateEnum $to, array $changes = []): bool
    {
        $won = self::whereKey($this->id)->where('state', $from)->update(['state' => $to] + $changes) === 1;

        if ($won) {
            $this->refresh();
        }

        return $won;
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(PrintStationPrinter::class, 'print_station_printer_id');
    }
}
