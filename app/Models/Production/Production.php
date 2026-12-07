<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 06 May 2024 12:17:53 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Enums\Inventory\Warehouse\WarehouseStateEnum;
use App\Models\Analytics\AikuSection;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Inventory\Location;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Role;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $code
 * @property string $name
 * @property WarehouseStateEnum $state
 * @property array<array-key, mixed> $settings
 * @property array<array-key, mixed> $data
 * @property string|null $opened_at
 * @property string|null $closed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property array<array-key, mixed> $sources
 * @property int|null $factory_location_id
 * @property-read Location|null $factoryLocation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, AikuSection> $aikuScopedSections
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\Artefact> $artefacts
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\JobOrder> $jobOrders
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\ManufactureTask> $manufactureTasks
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\ManufacturePayBand> $payBands
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Production\RawMaterial> $rawMaterials
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Role> $roles
 * @property-read \App\Models\Production\ProductionStats|null $stats
 * @property-read \Illuminate\Database\Eloquent\Collection<int, StockDelivery> $stockDeliveries
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Production withoutTrashed()
 * @mixin \Eloquent
 */
class Production extends Model implements Auditable
{
    use HasSlug;
    use SoftDeletes;
    use HasHistory;
    use InOrganisation;

    protected $casts = [
        'state'    => WarehouseStateEnum::class,
        'data'     => 'array',
        'settings' => 'array',
        'sources'  => 'array',
    ];

    protected $attributes = [
        'data'     => '{}',
        'settings' => '{}',
        'sources'  => '{}',
    ];

    protected $guarded = [];

    protected array $auditInclude = [
        'code',
        'name',
        'state',
        'factory_location_id',
    ];

    public const array DEFAULT_MIX_BATCH_SIZES_KG = [25, 50, 56.4];

    /**
     * @return array<int, float>
     */
    public function mixBatchSizesKg(): array
    {
        return array_map('floatval', $this->settings['mix_batch_sizes_kg'] ?? self::DEFAULT_MIX_BATCH_SIZES_KG);
    }

    /**
     * Artisans type the batch code and expiry date of each raw material when they finish a step (HELP-4699).
     */
    public function recordsRawMaterialBatches(): bool
    {
        return (bool) ($this->settings['records_raw_material_batches'] ?? false);
    }

    public function sendsPrePickShortfallsToProduce(): bool
    {
        return (bool) ($this->settings['pre_pick_shortfalls_to_produce'] ?? false);
    }

    /**
     * A one-person factory (Spain, INI-231): the To produce board has no Preparing or Assigned lane, and
     * a card dragged from Backlog to Producing becomes a job order for whoever dragged it.
     */
    public function doneNotReceivedDays(): int
    {
        return (int) ($this->settings['done_not_received_days'] ?? 3);
    }

    /**
     * The minutes of an artisan's shift a day plan fills (HELP-5028).
     */
    public function dayPlanProductiveMinutes(): int
    {
        return (int) ($this->settings['day_plan_productive_minutes'] ?? 450);
    }

    /**
     * Artisans only see and start the steps of an approved day plan (HELP-5028). Off unless the production manager turns it on.
     */
    public function releasesByDayPlan(): bool
    {
        return (bool) ($this->settings['releases_by_day_plan'] ?? false);
    }

    /**
     * Goods received from a job order enter stock at what their recipe costs (INI-633). Off where recipes can not be trusted.
     */
    public function booksReceiptsAtRecipeCost(): bool
    {
        return (bool) ($this->settings['receipts_at_recipe_cost'] ?? false);
    }

    public function hasSimpleBoard(): bool
    {
        return (bool) ($this->settings['simple_board'] ?? false);
    }

    public const array DEFAULT_DEVELOPMENT_REVIEW = [
        'min_sessions'        => 5,
        'min_artisans'        => 2,
        'min_hours'           => 4,
        'min_session_minutes' => 10,
        'idle_weeks'          => 4,
        'reviewer_ids'        => [],
    ];

    /**
     * When a step of a product in development has enough recorded work to propose its target (HELP-4636).
     *
     * @return array{min_sessions: int, min_artisans: int, min_hours: float, min_session_minutes: float, idle_weeks: int, reviewer_ids: array<int, int>}
     */
    public function developmentReviewSettings(): array
    {
        $settings = array_merge(self::DEFAULT_DEVELOPMENT_REVIEW, $this->settings['development_review'] ?? []);

        return [
            'min_sessions'        => (int) $settings['min_sessions'],
            'min_artisans'        => (int) $settings['min_artisans'],
            'min_hours'           => (float) $settings['min_hours'],
            'min_session_minutes' => (float) $settings['min_session_minutes'],
            'idle_weeks'          => (int) $settings['idle_weeks'],
            'reviewer_ids'        => array_map('intval', $settings['reviewer_ids']),
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('code')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(64);
    }

    public function generateTags(): array
    {
        return [
            'production'
        ];
    }

    public function stats(): HasOne
    {
        return $this->hasOne(ProductionStats::class);
    }

    public function roles(): MorphMany
    {
        return $this->morphMany(Role::class, 'scope');
    }

    /**
     * Who may set this production up through an AI assistant: group admins, organisation admins,
     * R&D of this production, and the shop admins and shopkeepers of the organisation's shops,
     * who sell what it makes.
     */
    public function canBeSetUpBy(User $user, bool $toEdit = true): bool
    {
        setPermissionsTeamId($user->group_id);

        return $user->authTo([
            'sysadmin.edit',
            'org-supervisor.'.$this->organisation_id,
            "productions_rd.{$this->id}.".($toEdit ? 'edit' : 'view'),
            ...Shop::where('organisation_id', $this->organisation_id)->pluck('id')->map(fn (int $shopId) => "products.{$shopId}.edit"),
        ]);
    }

    /**
     * Where the warehouse brings materials for the day's production. Stock there stays stock:
     * production uses it up first, customer orders pick it only after the warehouse shelves.
     */
    public function factoryLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'factory_location_id');
    }

    public function materialRequests(): HasMany
    {
        return $this->hasMany(ProductionMaterialRequest::class);
    }

    public function rawMaterials(): HasMany
    {
        return $this->hasMany(RawMaterial::class);
    }

    public function manufactureTasks(): HasMany
    {
        return $this->hasMany(ManufactureTask::class);
    }

    public function payBands(): HasMany
    {
        return $this->hasMany(ManufacturePayBand::class);
    }

    /**
     * Artisans are paid by speed bands only where the production has pay bands (AWA). Without them (AWGp, HELP-4492)
     * output is measured against the target but no pay, Guru or payroll is worked out.
     */
    public function paysBySpeed(): bool
    {
        return once(fn () => $this->payBands()->exists());
    }

    /**
     * Development work on no job order (HELP-4648) is offered only where a Development rate is in force to pay it.
     */
    public function paysDevelopment(): bool
    {
        return ManufacturePayBand::effectiveAt($this->id, now())->where('code', 'D')->exists();
    }

    public function artefactFamilies(): HasMany
    {
        return $this->hasMany(ArtefactFamily::class);
    }

    public function artefactDepartments(): HasMany
    {
        return $this->hasMany(ArtefactDepartment::class);
    }

    public function workAreas(): HasMany
    {
        return $this->hasMany(WorkArea::class);
    }

    public function dropPoints(): HasMany
    {
        return $this->hasMany(ProductionDropPoint::class)->orderBy('position')->orderBy('id');
    }

    public function artefacts(): HasMany
    {
        return $this->hasMany(Artefact::class);
    }

    public function jobOrders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    public function stockDeliveries(): MorphMany
    {
        return $this->morphMany(StockDelivery::class, 'parent');
    }

    public function aikuScopedSections(): MorphToMany
    {
        return $this->morphToMany(AikuSection::class, 'model', 'aiku_scoped_sections');
    }


}
