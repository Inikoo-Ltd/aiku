<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Enums\Dispatching\PrintStationJob\PrintStationJobKindEnum;
use App\Enums\Dispatching\PrintStationJob\PrintStationJobStateEnum;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One print sent to a print station. A job is printed once at most: the station and the fall back to
 * PrintNode both take it with moveFrom(), and only one of them can win.
 *
 * @property int $id
 * @property int $group_id
 * @property int $print_station_printer_id
 * @property int|null $printnode_printer_id null for a test label, which never falls back
 * @property int|null $user_id who asked for it
 * @property PrintStationJobKindEnum|null $kind
 * @property bool $printnode_failed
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
 * @property-read User|null $user
 */
class PrintStationJob extends Model
{
    public const string NO_ANSWER = 'The station took this job and never said whether it was printed';

    public const string CANCELLED = 'Cancelled on the computer';

    protected $guarded = [];

    protected $hidden = ['pdf_base64'];

    protected $attributes = [
        'options' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'state'            => PrintStationJobStateEnum::class,
            'kind'             => PrintStationJobKindEnum::class,
            'options'          => 'array',
            'printnode_failed' => 'boolean',
            'claimed_at'       => 'datetime',
            'finished_at'      => 'datetime',
        ];
    }

    /**
     * What became of the print, in words for the people who print. The error column holds the words of the station and
     * of PrintNode and is never shown.
     *
     * @return array{tone: 'none'|'ok'|'warn'|'off', text: string, is_final: bool}
     */
    public function outcome(): array
    {
        $station = $this->printer->station->name;
        $why     = $this->claimed_at === null
            ? __('not taken in :seconds seconds', ['seconds' => PrintStation::FALL_BACK_AFTER_SECONDS])
            : __('the station could not print');

        [$tone, $text, $isFinal] = match (true) {
            $this->state === PrintStationJobStateEnum::DONE                                                     => ['ok', __('Sent to the printer'), true],
            $this->state === PrintStationJobStateEnum::FELL_BACK && $this->printnode_failed                     => ['off', __('Did not print: PrintNode failed too'), true],
            $this->state === PrintStationJobStateEnum::FELL_BACK                                                => ['warn', __('Sent through PrintNode: :why', ['why' => $why]), true],
            $this->isCancelled()                                                                                => ['off', __('Cancelled on the computer'), true],
            $this->hasNoAnswer()                                                                                => ['off', __('No answer, check the printer'), true],
            $this->state === PrintStationJobStateEnum::FAILED && $this->finished_at !== null                    => ['off', __('Did not print: :why', ['why' => $why]), true],
            $this->state === PrintStationJobStateEnum::QUEUED                                                   => ['none', __('Waiting for :station', ['station' => $station]), false],
            default                                                                                             => ['none', __('Taken by :station', ['station' => $station]), false],
        };

        return ['tone' => $tone, 'text' => $text, 'is_final' => $isFinal];
    }

    public function isCancelled(): bool
    {
        return $this->state === PrintStationJobStateEnum::FAILED && $this->error === self::CANCELLED;
    }

    public function hasNoAnswer(): bool
    {
        return ($this->state === PrintStationJobStateEnum::FAILED && $this->error === self::NO_ANSWER)
            || ($this->state === PrintStationJobStateEnum::CLAIMED && $this->claimed_at?->lt(now()->subMinutes(PrintStation::FORGET_CLAIMED_AFTER_MINUTES)));
    }

    public function scopeProblems(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereIn('print_station_jobs.state', [PrintStationJobStateEnum::FELL_BACK, PrintStationJobStateEnum::FAILED])
            ->orWhere(fn (Builder $query) => $query
                ->where('print_station_jobs.state', PrintStationJobStateEnum::CLAIMED)
                ->where('print_station_jobs.claimed_at', '<', now()->subMinutes(PrintStation::FORGET_CLAIMED_AFTER_MINUTES))));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
