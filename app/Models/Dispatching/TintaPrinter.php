<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A printer as Tinta's computer names it. Linked to the PrintNode printer it takes over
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
 * @property string|null $paper
 * @property bool $shrink_to_fit
 * @property \Illuminate\Support\Carbon|null $switched_at
 * @property bool|null $test_worked
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read TintaComputer $station
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TintaJob> $jobs
 */
class TintaPrinter extends Model
{
    protected $table = 'print_station_printers';

    protected $guarded = [];

    protected $attributes = [
        'papers'        => '{}',
        'shrink_to_fit' => true,
        'is_enabled'    => false,
    ];

    protected function casts(): array
    {
        return [
            'is_default'    => 'boolean',
            'is_connected'  => 'boolean',
            'is_enabled'    => 'boolean',
            'papers'        => 'array',
            'shrink_to_fit' => 'boolean',
            'switched_at'   => 'datetime',
            'test_worked'   => 'boolean',
        ];
    }

    /**
     * OneNote, PDF writers and the like: in the printer list of every computer, and nothing comes out of them.
     */
    public static function isVirtual(string $name): bool
    {
        return preg_match('/onenote|print to pdf|pdf ?creator|pdfwriter|adobe pdf|xps document|^(microsoft )?fax$/i', $name) === 1;
    }

    /**
     * The station printer that prints in place of this PrintNode printer right now: switched on,
     * still plugged in, and on a station that has been heard from in the last seconds.
     */
    public static function takingOverFrom(int $printNodePrinterId): ?self
    {
        if (!TintaComputer::areAvailable()) {
            return null;
        }

        $printer = self::where('printnode_printer_id', $printNodePrinterId)
            ->where('is_enabled', true)
            ->where('is_connected', true)
            ->with('station')
            ->first();

        return $printer?->station->isOnline() ? $printer : null;
    }

    /**
     * Whether this PrintNode printer now comes out of a computer that somebody keeps to themselves, or of a
     * warehouse this person does not work in.
     */
    public static function isClosedTo(User $user, int $printNodePrinterId): bool
    {
        if (!TintaComputer::areAvailable()) {
            return false;
        }

        $station = self::where('printnode_printer_id', $printNodePrinterId)->where('is_enabled', true)->with('station')->first()?->station;

        return $station !== null && !$station->isOpenTo($user);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(TintaComputer::class, 'print_station_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(TintaJob::class, 'print_station_printer_id');
    }
}
