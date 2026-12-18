<?php

namespace App\Models\Production;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection;

/**
 * App\Models\Production\ArtefactManufactureTask
 *
 * @property int $id
 * @property int $artefact_id
 * @property int $manufacture_task_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $position
 * @property numeric $units_per_artefact
 * @property numeric|null $standard_rate
 * @property float|null $mix_batch_kg
 * @property bool $blocks_later_steps
 * @property bool $is_in_development
 * @property string|null $label
 * @property string|null $unit_name
 * @property array<int, int>|null $waits_for
 * @property-read \App\Models\Production\Artefact|null $artefact
 * @property-read \App\Models\Production\ManufactureTask|null $manufactureTask
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\RecipeStepRawMaterial> $rawMaterials
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ArtefactManufactureTask newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ArtefactManufactureTask newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ArtefactManufactureTask query()
 * @mixin \Eloquent
 */

class ArtefactManufactureTask extends Pivot
{
    protected $table = 'artefacts_manufacture_tasks';

    public $incrementing = true;

    protected $guarded = [];

    protected $casts = [
        'mix_batch_kg'       => 'float',
        'blocks_later_steps' => 'boolean',
        'is_in_development'  => 'boolean',
        'waits_for'          => 'array',
    ];

    /**
     * A step added or taken off changes the work, so a product in development starts collecting its timings again (HELP-4636).
     */
    protected static function booted(): void
    {
        $stamp = fn (ArtefactManufactureTask $step) => Artefact::whereKey($step->artefact_id)->update(['recipe_changed_at' => now()]);
        static::created($stamp);
        static::deleted($stamp);
    }

    /**
     * The same task can be in a recipe more than once, told apart by its label (Mixing – Red, Mixing – Blue).
     */
    public static function stepName(string $taskName, ?string $label): string
    {
        return $label ? $taskName.' – '.$label : $taskName;
    }

    /**
     * What tells a step apart from the others of its recipe when recipes are sent or copied by task.
     */
    public static function key(int|string $manufactureTaskId, ?string $label): string
    {
        return $manufactureTaskId.'|'.mb_strtolower(trim((string) $label));
    }

    public function stepKey(): string
    {
        return self::key($this->manufacture_task_id, $this->label);
    }

    /**
     * Which mix a kg step makes (HELP-4562): one mix serves every line whose step has the same task and
     * label, the same batch size and the same raw materials per kg. A labelled step (Mixing – Light Blue)
     * is shared by every product using it; an unlabelled step is the product's own mix, shared only by
     * that product's lines, since most recipes list no raw materials to tell their mixes apart.
     */
    public function mixPoolKey(): string
    {
        $kgPerArtefact = (float) $this->units_per_artefact ?: 1;
        $composition   = $this->rawMaterials
            ->sortBy('raw_material_id')
            ->map(fn (RecipeStepRawMaterial $rawMaterial) => $rawMaterial->raw_material_id.':'.round((float) $rawMaterial->quantity_per_unit / $kgPerArtefact, 4))
            ->implode(',');

        $sharedBy = trim((string) $this->label) === '' ? 'artefact:'.$this->artefact_id : 'label';

        return $this->stepKey().'|'.(float) $this->mix_batch_kg.'|'.md5($composition).'|'.$sharedBy;
    }

    public function name(): string
    {
        return self::stepName($this->manufactureTask->name, $this->label);
    }

    /**
     * An artefact is one unit of its SKO, so a step counted in units that asks for the SKO's whole pack
     * per artefact counts the pack twice: jobs, SKOs received and raw materials all end up off by the
     * pack size (BOUL family, 20 Oct 2026). Steps recorded in kg are weights, never packs.
     */
    public static function countsSkoPackAgain(Artefact $artefact, bool $isRecordedInKg, float|int|string|null $unitsPerArtefact): bool
    {
        return !$isRecordedInKg && $artefact->packedIn() > 1 && (float) $unitsPerArtefact === (float) $artefact->packedIn();
    }

    /**
     * @param  Collection<int, Artefact>  $artefacts
     */
    public static function skoPackCountedAgainMessage(Collection $artefacts): string
    {
        return __('An artefact is one unit of its SKO, and the SKO already packs several: :artefacts. Counting that many per artefact counts the pack twice, so the job quantities, the SKOs received and the raw materials used would all be off by that much. Give the step per unit, usually 1.', [
            'artefacts' => $artefacts->map(fn (Artefact $artefact) => __(':code (:packed_in per SKO)', ['code' => $artefact->code, 'packed_in' => $artefact->packedIn()]))->implode(', '),
        ]);
    }

    /**
     * How many artefacts one unit of the step holds, when the step is counted in packs (a tray of 8
     * has units_per_artefact 0.125); null when the step is counted in artefacts or parts of one.
     */
    public static function packSize(float|string|null $unitsPerArtefact): ?int
    {
        $unitsPerArtefact = (float) $unitsPerArtefact;

        return $unitsPerArtefact > 0 && $unitsPerArtefact < 1 ? (int) round(1 / $unitsPerArtefact) : null;
    }

    /**
     * A pack step is typed as a rounded fraction (0.1667 for a box of six, 0.3333 for a pack of three).
     * The pack is what is meant, so 60 artefacts are 10 boxes and not 10.002.
     */
    public static function exactUnits(float|string|null $unitsPerArtefact): float
    {
        $unitsPerArtefact = (float) $unitsPerArtefact;
        $packSize         = self::packSize($unitsPerArtefact);

        return $packSize && abs($unitsPerArtefact - 1 / $packSize) <= 0.00005 ? 1 / $packSize : $unitsPerArtefact;
    }

    public static function stepQuantity(float|int|string $artefacts, float|string|null $unitsPerArtefact): float
    {
        return round((float) $artefacts * self::exactUnits($unitsPerArtefact), 3);
    }

    public static function artefactsIn(float|int|string $stepQuantity, float|string|null $unitsPerArtefact): float
    {
        return self::wholeArtefacts((float) $stepQuantity, self::exactUnits($unitsPerArtefact));
    }

    /**
     * Step quantities are kept to three decimals, so 655 artefacts in trays of 36 are stored as 18.194 trays,
     * which is 654.98: a quantity that is what a whole number of artefacts is stored as counts as that number.
     */
    public static function wholeArtefacts(float $stepQuantity, float $units): float
    {
        $artefacts = $stepQuantity / $units;
        $nearest   = round($artefacts);

        return round($nearest * $units, 3) === round($stepQuantity, 3) ? $nearest : floor(round($artefacts, 3));
    }

    /**
     * @return Collection<int, int> pack size by recipe step id, only for steps counted in packs
     */
    public static function packSizes(): Collection
    {
        return self::where('units_per_artefact', '<', 1)
            ->whereNotIn('manufacture_task_id', ManufactureTask::where('is_recorded_in_kg', true)->select('id'))
            ->get(['id', 'units_per_artefact'])
            ->mapWithKeys(fn (self $step) => [$step->id => self::packSize($step->units_per_artefact)]);
    }

    public function artefact(): BelongsTo
    {
        return $this->belongsTo(Artefact::class);
    }

    public function manufactureTask(): BelongsTo
    {
        return $this->belongsTo(ManufactureTask::class);
    }

    public function rawMaterials(): HasMany
    {
        return $this->hasMany(RecipeStepRawMaterial::class, 'artefact_manufacture_task_id');
    }
}
