<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 22:27:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\Traits\BroadcastsMobileRecordChanges;
use App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateQuantityInLocations;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Helpers\NaturalLanguage;
use App\Models\Billables\Packaging;
use App\Models\Catalogue\Shop;
use App\Models\Comms\DispatchedEmail;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\GoodsIn\Sowing;
use App\Models\Helpers\Address;
use App\Models\Helpers\Feedback;
use App\Models\HumanResources\Employee;
use App\Models\Inventory\PickedBay;
use App\Models\Inventory\PickingSession;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasAddresses;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InCustomer;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use App\Models\Traits\HasSearch;
use App\Models\Traits\SendsWorkNotifications;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\Dispatching\DeliveryNote
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property int $warehouse_id
 * @property int $shop_id
 * @property int $customer_id
 * @property int|null $customer_client_id
 * @property string $reference
 * @property DeliveryNoteTypeEnum $type
 * @property DeliveryNoteStateEnum $state
 * @property bool $handled_in_aurora
 * @property bool|null $can_dispatch
 * @property bool|null $restocking
 * @property string|null $email
 * @property string|null $phone
 * @property bool $delivery_locked
 * @property int|null $address_id
 * @property int|null $delivery_country_id
 * @property int|null $weight actual weight, grams
 * @property int $number_stocks
 * @property int $number_picks
 * @property bool $has_out_of_stocks
 * @property numeric $picking_percentage
 * @property numeric $packing_percentage
 * @property int|null $picker_id Main picker
 * @property int|null $packer_id Main packer
 * @property Carbon $date
 * @property string|null $queued_at
 * @property string|null $handling_at
 * @property string|null $handling_blocked_at
 * @property Carbon|null $packed_at
 * @property string|null $finalised_at
 * @property Carbon|null $dispatched_at
 * @property Carbon|null $cancelled_at
 * @property string|null $start_picking
 * @property string|null $end_picking
 * @property string|null $start_packing
 * @property string|null $end_packing
 * @property string|null $picking_on_hold_time Time when picking was put on hold (seconds)
 * @property string|null $packing_on_hold_time Time when packing was put on hold (seconds)
 * @property array<array-key, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $fetched_at
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $deleted_at
 * @property string|null $source_id
 * @property bool $is_vip Indicate if the delivery note is for a VIP customer
 * @property int|null $as_organisation_id Indicate if the delivery note is for an organisation in this group
 * @property int|null $as_employee_id Indicate if the delivery note is for an employee
 * @property int $estimated_weight grams
 * @property int $effective_weight Used for UI tables (e.g. sorting), effective_weight=estimated_weight if weight is null, grams
 * @property array<array-key, mixed>|null $parcels
 * @property int|null $estimated_boxes
 * @property array<array-key, mixed>|null $boxes_estimate
 * @property int|null $platform_id
 * @property int|null $customer_sales_channel_id
 * @property int|null $picker_user_id
 * @property int|null $packer_user_id
 * @property int $number_items current number of items
 * @property int $number_items_state_unassigned
 * @property int $number_items_state_queued
 * @property int $number_items_state_handling
 * @property int $number_items_state_handling_blocked
 * @property int $number_items_state_packed
 * @property int $number_items_state_finalised
 * @property int $number_items_state_dispatched
 * @property int $number_items_state_cancelled
 * @property int $number_items_state_out_of_stock
 * @property int $number_items_state_no_dispatched
 * @property int $number_items_handled
 * @property int $number_items_need_packing
 * @property int $number_items_packed
 * @property int $number_items_done
 * @property bool $is_picked
 * @property bool $is_packed
 * @property string|null $customer_notes
 * @property string|null $public_notes
 * @property string|null $internal_notes
 * @property string|null $shipping_notes
 * @property numeric|null $quantity_picked
 * @property numeric|null $quantity_packed
 * @property int|null $collection_address_id
 * @property bool $is_premium_dispatch
 * @property bool|null $has_extra_packing
 * @property bool|null $has_gift_message
 * @property string|null $company_name recipient company name
 * @property string|null $contact_name recipient contact name
 * @property bool $is_cash_on_delivery
 * @property int|null $shipping_zone_schema_id
 * @property int|null $shipping_zone_id
 * @property bool|null $has_insurance
 * @property ShopTypeEnum|null $shop_type
 * @property string|null $tracking_number for search purposes
 * @property array<array-key, mixed> $shipping_data for UI purposes
 * @property bool $is_shipping_by_external
 * @property Carbon|null $picked_at
 * @property Carbon|null $packing_at
 * @property int $number_items_state_picked
 * @property int $number_items_state_packing
 * @property string|null $sort_picker Used only for UI tables sorting
 * @property string|null $sort_packer Used only for UI tables sorting
 * @property string|null $sort_trolleys Used only for UI tables sorting
 * @property string|null $sort_picked_bays Used only for UI tables sorting
 * @property int $number_items_waiting_warehouse
 * @property int $number_items_waiting_crm
 * @property bool $is_returned
 * @property int $total_skos
 * @property int $total_units
 * @property bool $is_bypass_platform_update
 * @property string|null $private_warehouse_note
 * @property int $number_items_composition_dirty
 * @property-read Address|null $address
 * @property-read Collection<int, Address> $addresses
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Customer|null $customer
 * @property-read CustomerClient|null $customerClient
 * @property-read CustomerSalesChannel|null $customerSalesChannel
 * @property-read Address|null $deliveryAddress
 * @property-read Collection<int, \App\Models\Dispatching\DeliveryNoteItem> $deliveryNoteItems
 * @property-read Collection<int, DispatchedEmail> $dispatchedEmails
 * @property-read Collection<int, Feedback> $feedbacks
 * @property-read Collection<int, Address> $fixedAddresses
 * @property-read Group|null $group
 * @property-read Collection<int, Order> $orders
 * @property-read Organisation $organisation
 * @property-read Employee|null $packer
 * @property-read User|null $packerUser
 * @property-read Collection<int, \App\Models\Dispatching\Packing> $packings
 * @property-read Collection<int, PickedBay> $pickedBays
 * @property int|null $packing_bench_id
 * @property-read \App\Models\Dispatching\PackingBench|null $packingBench
 * @property-read Employee|null $picker
 * @property-read User|null $pickerUser
 * @property-read Collection<int, PickingSession> $pickingSessions
 * @property-read Collection<int, \App\Models\Dispatching\Trolley> $pickingSessionTrolleys
 * @property-read Collection<int, \App\Models\Dispatching\Picking> $pickings
 * @property-read Platform|null $platform
 * @property-read Collection<int, ReturnDeliveryNote> $returnedDeliveryNote
 * @property-read Collection<int, \App\Models\Dispatching\Shipment> $shipments
 * @property-read Shop|null $shop
 * @property-read Collection<int, Sowing> $sowings
 * @property-read Collection<int, \App\Models\Dispatching\Trolley> $trolleys
 * @property-read Warehouse|null $warehouse
 * @method static Builder<static>|DeliveryNote newModelQuery()
 * @method static Builder<static>|DeliveryNote newQuery()
 * @method static Builder<static>|DeliveryNote onlyTrashed()
 * @method static Builder<static>|DeliveryNote query()
 * @method static Builder<static>|DeliveryNote withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|DeliveryNote withoutTrashed()
 * @mixin Eloquent
 */
class DeliveryNote extends Model implements Auditable
{
    use BroadcastsMobileRecordChanges;
    use SoftDeletes;
    use HasSlug;
    use HasFactory;
    use InCustomer;
    use HasAddresses;
    use HasHistory;
    use HasSearch;
    use SendsWorkNotifications;
    public const array STAFF_NOTE_FIELDS = ['private_warehouse_note', 'shipping_notes'];

    public const string WAITING_SINCE_SQL = 'coalesce(delivery_notes.handling_blocked_at, delivery_notes.handling_at, delivery_notes.date)';

    /**
     * A note goes to a partner when its customer is an account of a partner organisation of the seller,
     * in any shop (customers.as_organisation_id), the test PutDeliveryNotesOnPartnerShipment consolidates by.
     */
    public const string IS_PARTNER_CUSTOMER_SQL = 'exists (select 1 from customers partner_customers join org_partners partner_links on partner_links.organisation_id = partner_customers.as_organisation_id where partner_customers.id = delivery_notes.customer_id and partner_links.partner_id = delivery_notes.organisation_id)';

    public function waitingSince(): ?Carbon
    {
        $since = $this->handling_blocked_at ?? $this->handling_at ?? $this->date;

        return $since ? Carbon::parse($since) : null;
    }

    protected $casts = [
        'handled_in_aurora'       => 'boolean',
        'data'                    => 'array',
        'parcels'                 => 'array',
        'boxes_estimate'          => 'array',
        'state'                   => DeliveryNoteStateEnum::class,
        'type'                    => DeliveryNoteTypeEnum::class,
        'shop_type'               => ShopTypeEnum::class,
        'date'                    => 'datetime',
        'shipping_data'           => 'array',
        'order_submitted_at'      => 'datetime',
        'assigned_at'             => 'datetime',
        'picking_at'              => 'datetime',
        'picked_at'               => 'datetime',
        'packing_at'              => 'datetime',
        'packed_at'               => 'datetime',
        'dispatched_at'           => 'datetime',
        'cancelled_at'            => 'datetime',
        'fetched_at'              => 'datetime',
        'last_fetched_at'         => 'datetime',
        'is_shipping_by_external' => 'boolean',
        'is_returned'             => 'boolean'
    ];

    protected $attributes = [
        'data'          => '{}',
        'parcels'        => '{}',
        'shipping_data'  => '{}',
        'boxes_estimate' => '{}',
    ];

    protected $guarded = [];

    public function generateTags(): array
    {
        return ['dispatching'];
    }

    public function searchIndexShouldBeUpdated(): bool
    {
        return $this->wasRecentlyCreated
            || $this->wasChanged([
                'organisation_id',
                'shop_id',
                'customer_id',
                'state',
                'reference',
                'email',
                'phone',
                'company_name',
                'contact_name',
                'tracking_number',
                'address_id',
                'date',
            ]);
    }

    public function toSearchableArray(): array
    {
        return [
            'id'              => (string)$this->id,
            'organisation_id' => $this->organisation_id,
            'shop_id'         => $this->shop_id,
            'customer_id'     => $this->customer_id,
            'state'           => $this->state->value,
            'reference'       => $this->reference,
            'email'           => (string)$this->email,
            'phone'           => (string)$this->phone,
            'company_name'    => (string)$this->company_name,
            'contact_name'    => (string)$this->contact_name,
            'tracking'        => (string)$this->tracking_number,
            'customer_name'   => (string)$this->customer?->name,
            'customer_reference' => (string)$this->customer?->reference,
            'order_references' => $this->orders()->get()->flatMap(fn (Order $order) => [
                $order->reference,
                $order->customer_reference,
                $order->external_id,
            ])->filter()->values()->all(),
            'address'         => trim(implode(' ', array_filter([
                $this->address?->address_line_1,
                $this->address?->address_line_2,
                $this->address?->locality,
                $this->address?->postal_code,
            ]))),
            'date'            => is_string($this->date) ? Carbon::parse($this->date)->timestamp : $this->date->timestamp,
        ];
    }

    protected array $auditInclude = [
        'reference',
        'type',
        'net_amount',
        'currency_id',
        'grp_exchange',
        'org_exchange',
        'total_amount',
        'state',
        'assigned_at',
        'picking_at',
        'picked_at',
        'packing_at',
        'packed_at',
        'dispatched_at',
        'cancelled_at',
        'parcels',
        'shipping_notes',
        'customer_notes',
        'internal_notes',
        'private_warehouse_note',
        'packing_bench_id'
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('reference')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        $hydrateOrgStocksToBePicked = function (DeliveryNote $deliveryNote) {
            foreach ($deliveryNote->deliveryNoteItems()->whereNotNull('org_stock_id')->distinct()->pluck('org_stock_id') as $orgStockId) {
                OrgStockHydrateQuantityInLocations::dispatch($orgStockId)->delay(2);
            }
        };

        static::updated(function (DeliveryNote $deliveryNote) use ($hydrateOrgStocksToBePicked) {
            if ($deliveryNote->wasChanged('state')) {
                $hydrateOrgStocksToBePicked($deliveryNote);
            }
        });
        static::deleted($hydrateOrgStocksToBePicked);
        static::restored($hydrateOrgStocksToBePicked);
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'delivery_note_order')->withTimestamps();
    }


    public function deliveryNoteItems(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class);
    }

    /**
     * The one answer to "is something on this note still holding it", asked the same way by every
     * transition and every screen. A line blocks while it waits on the warehouse or on CRM, or
     * while a quantity that moved under the picker still has work outstanding on it. A line over
     * picked is not blocking: the trim at the end of picking settles that one. A line finished, or
     * finished short, is not blocking either, whatever flags it still carries: what blocks is work,
     * never a flag on its own.
     */
    public function blockingItems(): HasMany
    {
        return $this->deliveryNoteItems()
            ->where('state', '!=', DeliveryNoteItemStateEnum::CANCELLED)
            ->where(function ($query) {
                $query->where('has_waiting_warehouse', true)
                    ->orWhere('has_waiting_crm', true)
                    ->orWhere(function ($query) {
                        $query->where('is_dirty', true)
                            ->where('is_handled', false)
                            ->whereColumn('quantity_picked', '<=', 'quantity_required');
                    })
                    ->orWhere(fn ($query) => $this->whereBeyondCompleteSets($query));
            });
    }

    /**
     * Parts of a set sold only complete (HELP-3548) picked, or still to pick, beyond what a finished
     * part allows: the bulb and cable in the tote, or not yet picked, while the lamp was not found.
     * They block the note until they are put back or marked not picked in one go (HELP-3703).
     */
    public function incompleteSetItems(): HasMany
    {
        return $this->deliveryNoteItems()
            ->where('state', '!=', DeliveryNoteItemStateEnum::CANCELLED)
            ->where(fn ($query) => $this->whereBeyondCompleteSets($query));
    }

    public function hasIncompleteSets(): bool
    {
        return $this->incompleteSetItems()->exists();
    }

    private function whereBeyondCompleteSets($query): void
    {
        $query->where('delivery_note_items.quantity_required', '>', 0)
            ->whereColumn('delivery_note_items.quantity_picked', '<=', 'delivery_note_items.quantity_required')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('delivery_note_items as part')
                    ->join('transactions', 'transactions.id', 'part.transaction_id')
                    ->join('products', 'products.id', 'transactions.model_id')
                    ->where('transactions.model_type', 'Product')
                    ->where('products.is_indivisible', true)
                    ->whereColumn('part.delivery_note_id', 'delivery_note_items.delivery_note_id')
                    ->whereColumn('part.transaction_id', 'delivery_note_items.transaction_id')
                    ->where('part.state', '!=', DeliveryNoteItemStateEnum::CANCELLED->value)
                    ->where('part.is_handled', true)
                    ->where('part.quantity_required', '>', 0)
                    ->whereRaw('(delivery_note_items.quantity_required - coalesce(delivery_note_items.quantity_not_picked, 0)) * part.quantity_required - greatest(part.quantity_required - coalesce(part.quantity_not_picked, 0), 0) * delivery_note_items.quantity_required > 0.0001 * part.quantity_required * delivery_note_items.quantity_required');
            });
    }

    public function hasBlockingItems(): bool
    {
        return $this->blockingItems()->exists();
    }

    public function unprintedLeaflets(): HasMany
    {
        return $this->leaflets()
            ->printable()
            ->whereNotIn('state', [
                DeliveryNoteLeafletStateEnum::PRINTED,
                DeliveryNoteLeafletStateEnum::INCLUDED,
            ]);
    }


    public function hasUnprintedLeaflets(): bool
    {
        if (!$this->shop?->hasPackagingAndInserts()) {
            return false;
        }

        return $this->unprintedLeaflets()->exists();
    }

    /**
     * HELP-4622. A note where every line was marked not picked was packed, dispatched and
     * invoiced at zero (or for its shipping alone), while the payment went back to the
     * customer's balance. Notes handled in Aurora never record picks here.
     */
    public function hasNothingPicked(?SupportCollection $quantitiesPicked = null): bool
    {
        if ($this->type !== DeliveryNoteTypeEnum::ORDER || $this->source_id) {
            return false;
        }

        $quantitiesPicked ??= $this->deliveryNoteItems()->pluck('quantity_picked');

        return $quantitiesPicked->isNotEmpty()
            && $quantitiesPicked->every(fn ($quantityPicked) => (float) $quantityPicked <= 0);
    }

    public static function nothingPickedMessage(): string
    {
        return __('Nothing was picked in this delivery note. Pick the items, or ask customer services to cancel the order so the payment goes back to the customer.');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * INI-484. The note is worked in another company's warehouse than the shop the order was placed in:
     * the note, its lines, picks and shipments belong to the dispatching company, the shop and customer stay the ordering company's.
     */
    public function isCrossDispatch(): bool
    {
        $organisationId     = $this->crossDispatchOrganisationId();
        $shopOrganisationId = match (true) {
            !array_key_exists('shop_id', $this->attributes) => Shop::whereKey($this->newQueryWithoutScopes()->whereKey($this->getKey())->select('shop_id'))->value('organisation_id'),
            $this->shopLoadedWithoutOrganisation()          => Shop::whereKey($this->shop_id)->value('organisation_id'),
            default                                         => $this->shop?->organisation_id,
        };

        return $organisationId !== null && $shopOrganisationId !== null && (int) $organisationId !== (int) $shopOrganisationId;
    }

    private function shopLoadedWithoutOrganisation(): bool
    {
        return $this->relationLoaded('shop') && $this->shop && !array_key_exists('organisation_id', $this->shop->getAttributes());
    }

    /**
     * The note's company even when the note was loaded without that column, so a partial select never reads as cross dispatched or as home by accident.
     */
    public function crossDispatchOrganisationId(): ?int
    {
        $organisationId = array_key_exists('organisation_id', $this->attributes)
            ? $this->attributes['organisation_id']
            : $this->newQueryWithoutScopes()->whereKey($this->getKey())->value('organisation_id');

        return $organisationId === null ? null : (int) $organisationId;
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'address_id');
    }

    public function picker(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'picker_id');
    }

    public function pickerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picker_user_id');
    }

    public function packer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'packer_id');
    }

    public function packerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'packer_user_id');
    }

    public function fixedAddresses(): MorphToMany
    {
        return $this->morphToMany(Address::class, 'model', 'model_has_fixed_addresses')->withTimestamps();
    }

    public function feedbacks(): MorphMany
    {
        return $this->morphMany(Feedback::class, 'origin');
    }

    public function shipments(): MorphToMany
    {
        return $this->morphToMany(Shipment::class, 'model', 'model_has_shipments');
    }

    public function dispatchedEmails(): MorphToMany
    {
        return $this->morphToMany(DispatchedEmail::class, 'model', 'model_has_dispatched_emails')->withTimestamps();
    }

    public function pickings(): HasMany
    {
        return $this->hasMany(Picking::class);
    }

    public function packaging(): BelongsTo
    {
        return $this->belongsTo(Packaging::class);
    }

    public function leaflets(): HasMany
    {
        return $this->hasMany(DeliveryNoteLeaflet::class);
    }

    public function packings(): HasMany
    {
        return $this->hasMany(Packing::class);
    }

    public function sowings(): HasMany
    {
        return $this->hasMany(Sowing::class);
    }

    public function customerClient(): BelongsTo
    {
        return $this->belongsTo(CustomerClient::class);
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function customerSalesChannel(): BelongsTo
    {
        return $this->belongsTo(CustomerSalesChannel::class);
    }

    public function pickingSessions(): BelongsToMany
    {
        return $this->belongsToMany(
            PickingSession::class,
            'picking_session_has_delivery_notes',
            'delivery_note_id',
            'picking_session_id'
        );
    }

    public function trolleys(): BelongsToMany
    {
        return $this->belongsToMany(Trolley::class, 'delivery_note_has_trolleys');
    }

    public function pickingSessionTrolleys(): BelongsToMany
    {
        return $this->belongsToMany(
            Trolley::class,
            'picking_session_has_delivery_notes',
            'delivery_note_id',
            'picking_session_id',
            'id',
            'picking_session_id'
        );
    }

    /**
     * The trolleys holding this note's goods: its own, and those of the picking session it is picked in.
     *
     * @return Collection<int, Trolley>
     */
    public function trolleysInUse(): Collection
    {
        return $this->trolleys->concat($this->pickingSessionTrolleys)->unique('id')->sortBy('name')->values();
    }

    /**
     * @return array<int, array{id: int, slug: string, name: string, is_picking_session_trolley: bool}>
     */
    public function trolleysInUseForDisplay(): array
    {
        return $this->trolleysInUse()->map(fn (Trolley $trolley) => [
            'id'                         => $trolley->id,
            'slug'                       => $trolley->slug,
            'name'                       => $trolley->name,
            'is_picking_session_trolley' => $trolley->picking_session_id !== null,
        ])->all();
    }

    public function pickedBays(): BelongsToMany
    {
        return $this->belongsToMany(PickedBay::class, 'picked_bay_has_delivery_notes');
    }

    public function packingBench(): BelongsTo
    {
        return $this->belongsTo(PackingBench::class)->withTrashed();
    }

    public function getBestWeight(): string
    {
        $parcelWeights = array_map(fn ($parcel) => (float) ($parcel['weight'] ?? 0), $this->parcels ?? []);
        $weight        = array_sum($parcelWeights) * 1000;

        $hasUnweighedBoxes = in_array(0.0, $parcelWeights, true);
        $boxesLeftAtOldDefaultKg = array_filter($parcelWeights, fn ($parcelWeight) => $parcelWeight != 1.0) === [];
        if ($hasUnweighedBoxes || $boxesLeftAtOldDefaultKg) {
            $weight = max($weight, (float) $this->estimated_weight);
        }

        return NaturalLanguage::make()->weight($weight);
    }

    /**
     * Carriers need a weight on every box: the boxes the packer did not weigh share what the estimate (grams) leaves after
     * the weighed ones, or go as 1 kg each when nothing is left or there is no estimate (pallet returns).
     */
    public static function parcelsWithCarrierWeights(mixed $parcels, int|float|null $estimatedWeight): array
    {
        $parcels        = is_array($parcels) ? $parcels : [];
        $isUnweighed    = fn (mixed $parcel) => is_array($parcel) && (float) ($parcel['weight'] ?? 0) <= 0;
        $unweighedBoxes = count(array_filter($parcels, $isUnweighed));
        if ($unweighedBoxes === 0) {
            return $parcels;
        }

        $weighedKg = array_sum(array_map(fn (mixed $parcel) => is_array($parcel) ? (float) ($parcel['weight'] ?? 0) : 0, $parcels));
        $leftKg    = (float) $estimatedWeight / 1000 - $weighedKg;
        $kgPerBox  = $leftKg > 0 ? max(round($leftKg / $unweighedBoxes, 3), 0.001) : 1.0;

        return array_map(fn (mixed $parcel) => $isUnweighed($parcel) ? array_merge($parcel, ['weight' => $kgPerBox]) : $parcel, $parcels);
    }

    public function hasDangerousGoods(): bool
    {
        return $this->deliveryNoteItems()
            ->whereHas('orgStock.tradeUnits', function ($query) {
                $query->whereNotNull('un_number')->where('un_number', '<>', 'None');
            })
            ->exists();
    }

    public function getNumberParcels(): int
    {
        // AIKU-13ZJ Fallback needed
        return count($this->parcels ?? []);
    }

    public function returnedDeliveryNote(): HasMany
    {
        return $this->hasMany(ReturnDeliveryNote::class);
    }


    public function isLockedInAurora(): bool
    {
        return $this->handled_in_aurora && !in_array($this->state, [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED]);
    }

    /**
     * The note, its PDFs and its lines are read by the staff of its warehouse (dispatching,
     * fulfilment, returns, goods in), the order and CRM staff of its shop, the fulfilment staff of
     * a fulfilment shop, and the organisation's admins, warehouse viewers and accountants, who open
     * it from orders and invoices.
     */
    public function canBeViewedBy(User $user): bool
    {
        $permissions = [
            "dispatching.$this->warehouse_id.view",
            "supervisor-dispatching.$this->warehouse_id",
            "fulfilment.$this->warehouse_id.view",
            "supervisor-fulfilment.$this->warehouse_id",
            "returns.$this->warehouse_id",
            "incoming.$this->warehouse_id.view",
            "supervisor-incoming.$this->warehouse_id",
            "orders.$this->shop_id.view",
            "orders.$this->shop_id.edit",
            "crm.$this->shop_id.view",
            "org-admin.$this->organisation_id",
            "warehouses-view.$this->organisation_id",
            "accounting.$this->organisation_id.view",
        ];

        if ($this->shop?->fulfilment) {
            $permissions[] = "fulfilment-shop.{$this->shop->fulfilment->id}.view";
        }

        return $user->authTo($permissions);
    }

    /**
     * Picking, packing, finalising and dispatching from the warehouse screens: warehouse dispatch,
     * fulfilment and returns staff. Customer service book shipments through canBeShippedBy().
     */
    public function canBeWorkedOnBy(User $user): bool
    {
        return $user->authTo([
            "dispatching.$this->warehouse_id.edit",
            "supervisor-dispatching.$this->warehouse_id",
            "fulfilment.$this->warehouse_id.edit",
            "returns.$this->warehouse_id",
            "org-admin.$this->organisation_id",
        ]);
    }

    public function canBeReturnedBy(User $user): bool
    {
        return $this->state == DeliveryNoteStateEnum::DISPATCHED
            && $this->canBeWorkedOnBy($user)
            && !$this->returnedDeliveryNote()->whereIn('state', [ReturnDeliveryNoteStateEnum::RECEIVED, ReturnDeliveryNoteStateEnum::RETURNING])->exists()
            && $this->deliveryNoteItems()->whereRaw('quantity_dispatched > coalesce(quantity_returned, 0)')->exists();
    }

    public function canBeShippedBy(User $user): bool
    {
        return $this->canBeWorkedOnBy($user) || $user->authTo("orders.$this->shop_id.edit");
    }

    /**
     * HELP-5165. An important shipping rule locks the shipper, and dispatch supervisors and
     * customer services may override it: once a parcel left with another carrier, the note must
     * still record it. Every override is audited as shipper_lock_override.
     */
    public function canOverrideShipperRuleBy(User $user): bool
    {
        return $user->authTo([
            "supervisor-dispatching.$this->warehouse_id",
            "org-admin.$this->organisation_id",
            "crm.$this->shop_id.edit",
        ]);
    }

    public function canBeNotedBy(User $user): bool
    {
        return $this->canBeShippedBy($user);
    }

    /**
     * PRE-73. The channel (eBay, Shopify) gets the tracking once, at dispatch, so a shipment
     * swapped afterwards never reaches it. A wrong label is corrected by undispatching first.
     */
    public function areShipmentsLocked(): bool
    {
        return $this->state === DeliveryNoteStateEnum::DISPATCHED;
    }

    public function canCorrectTracking(): bool
    {
        return $this->state === DeliveryNoteStateEnum::DISPATCHED && $this->canTrackingFollow();
    }

    /**
     * HELP-5383. The tracking may be given or corrected after dispatch only where we are the ones telling the customer.
     * Every sales channel DispatchOrder sends the tracking to gets it once, so those notes stay as dispatched.
     */
    public function canTrackingFollow(): bool
    {
        return $this->shop->type !== ShopTypeEnum::EXTERNAL
            && $this->orders->isNotEmpty()
            && $this->orders->every(
                fn (Order $order) => !$order->isFromAnkorstore()
                    && in_array($order->customerSalesChannel?->platform?->type, [null, PlatformTypeEnum::MANUAL], true)
            );
    }

    /**
     * PRE-77. Once a shipment exists the label already carries the old address.
     */
    public function isDeliveryAddressEditable(): bool
    {
        return $this->deliveryAddress !== null
            && !in_array($this->state, [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED], true)
            && !$this->shipments()->exists();
    }

    /**
     * INI-484 C3. A note worked in another company's warehouse is also undone by the ordering shop's order supervisors.
     */
    public function canBeUndispatchedBy(User $user): bool
    {
        return $user->authTo([
            "supervisor-dispatching.$this->warehouse_id",
            "org-admin.$this->organisation_id",
            ...($this->isCrossDispatch() ? ["supervisor-orders.$this->shop_id"] : []),
        ]);
    }

    public function canBeCancelledBy(User $user): bool
    {
        return $user->authTo([
            "supervisor-dispatching.$this->warehouse_id",
            "org-admin.$this->organisation_id",
            "orders.$this->shop_id.edit",
            "crm.$this->shop_id.edit",
        ]);
    }

    /**
     * HELP-4265. A customer can drop lines from a replacement after it was sent to the warehouse.
     * Once packing starts the lines are in boxes, so only the whole note can be cancelled from there.
     */
    public function itemsCanBeCancelledBy(User $user): bool
    {
        return $this->type === DeliveryNoteTypeEnum::REPLACEMENT
            && in_array($this->state, [
                DeliveryNoteStateEnum::UNASSIGNED,
                DeliveryNoteStateEnum::QUEUED,
                DeliveryNoteStateEnum::HANDLING,
                DeliveryNoteStateEnum::HANDLING_BLOCKED,
                DeliveryNoteStateEnum::PICKED,
            ])
            && $this->canBeCancelledBy($user);
    }
}
