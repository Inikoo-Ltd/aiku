<?php

/*
 * Author Louis Perez
 * Created on 16-10-2026-01h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Costing\SyncProductDevelopmentCosting;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentChecklistItem;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;

class RecordProductDevelopmentActivity
{
    public const string STAGE_MOVED = 'stage_moved';

    public const string SKUS_ADDED = 'skus_added';

    public const string INFORMATION_COPIED = 'information_copied';

    public const string MEMBERS_ADDED = 'members_added';

    public const string MEMBERS_REMOVED = 'members_removed';

    public const string FILES_UPLOADED = 'files_uploaded';

    public const string SUPPLIER_PRODUCT_LINKED = 'supplier_product_linked';

    public const string DESIGN_VERSION_STARTED = 'design_version_started';

    public const string DESIGN_SUBMITTED = 'design_submitted';

    public const string DESIGN_APPROVED = 'design_approved';

    public const string DESIGN_CHANGES_REQUESTED = 'design_changes_requested';

    public const string SIGNED_OFF = 'signed_off';

    public const string REMINDERS_SENT = 'reminders_sent';

    public const string PURCHASE_ORDER_LINKED = 'purchase_order_linked';

    public const string PURCHASE_ORDER_CREATED = 'purchase_order_created';

    public const string PURCHASE_ORDER_UNLINKED = 'purchase_order_unlinked';

    public const string DESIGN_ROUND_SKIPPED = 'design_round_skipped';

    public const string DESIGN_ROUND_UNSKIPPED = 'design_round_unskipped';

    public const string SIGN_OFF_WITHDRAWN = 'sign_off_withdrawn';

    public const string SKU_BRIEF_CHANGED = 'sku_brief_changed';

    public const string SKU_SIZE_CHANGED = 'sku_size_changed';

    public const string FILE_REMOVED = 'file_removed';

    public const string DESIGN_SECTION_ADDED = 'design_section_added';

    public const string DESIGN_SECTION_CHANGED = 'design_section_changed';

    public const string DESIGN_SECTION_REMOVED = 'design_section_removed';

    public const string ARTWORK_UPLOADED = 'artwork_uploaded';

    public const string ARTWORK_SUBMITTED = 'artwork_submitted';

    public const string ARTWORK_COMPLIANCE_OK = 'artwork_compliance_ok';

    public const string ARTWORK_APPROVED = 'artwork_approved';

    public const string ARTWORK_CHANGES_REQUIRED = 'artwork_changes_required';

    public const string SAMPLE_JOB_CREATED = 'sample_job_created';

    public const string COMPONENT_ADDED = 'component_added';

    public const string COMPONENT_CHANGED = 'component_changed';

    public const string COMPONENT_REMOVED = 'component_removed';

    public const string COMPONENT_APPROVED = 'component_approved';

    public const string COMPONENT_PURCHASE_CONFIRMED = 'component_purchase_confirmed';

    public const string PACKAGING_SENT_TO_RECIPE = 'packaging_sent_to_recipe';

    public const string COMPONENT_PURCHASE_ORDER_LINKED = 'component_purchase_order_linked';

    public const string COMPONENT_PURCHASE_ORDER_UNLINKED = 'component_purchase_order_unlinked';

    public const string SAMPLE_STARTED = 'sample_started';

    public const string FORMULATION_ADDED = 'formulation_added';

    public const string SAMPLE_READY = 'sample_ready';

    public const string TRIAL_RUN_FORMULATED = 'trial_run_formulated';

    public const string SAMPLE_APPROVED = 'sample_approved';

    public const string SAMPLE_CANCELLED = 'sample_cancelled';

    public const string SAMPLE_CHANGES_REQUIRED = 'sample_changes_required';

    public const string PACKAGING_SAMPLE_APPROVED = 'packaging_sample_approved';

    public const string PACKAGING_SAMPLE_CHANGES_REQUIRED = 'packaging_sample_changes_required';

    public const string ARTWORK_TRADE_UNIT_CREATED = 'artwork_trade_unit_created';

    public const string ARTWORK_TRADE_UNIT_LINKED = 'artwork_trade_unit_linked';

    public const string ARTWORK_PRICE_SET = 'artwork_price_set';

    public const string ARTWORK_ORDERED = 'artwork_ordered';

    public const string CANCELLED = 'cancelled';

    public const string CONVERTED_TO_IN_HOUSE = 'converted_to_in_house';

    public const string CONVERTED_TO_SOURCED = 'converted_to_sourced';

    public const string CHECKLIST_VALUES_SET = 'checklist_values_set';

    public const string CHECKLIST_NOT_APPLICABLE = 'checklist_not_applicable';

    public const string COSTING_CHANGED = 'costing_changed';

    public const string COSTING_APPROVED = 'costing_approved';

    public const string COSTING_REOPENED = 'costing_reopened';

    public const string COSTING_OUT_OF_DATE = 'costing_out_of_date';

    public const array COSTING_EVENTS = [self::COSTING_CHANGED, self::COSTING_APPROVED, self::COSTING_REOPENED, self::COSTING_OUT_OF_DATE];

    public const array EVENTS_WITHOUT_COST = [
        ...self::COSTING_EVENTS,
        self::STAGE_MOVED,
        self::MEMBERS_ADDED,
        self::MEMBERS_REMOVED,
        self::FILES_UPLOADED,
        self::FILE_REMOVED,
        self::SIGNED_OFF,
        self::SIGN_OFF_WITHDRAWN,
        self::REMINDERS_SENT,
        self::SKU_BRIEF_CHANGED,
        self::PURCHASE_ORDER_LINKED,
        self::PURCHASE_ORDER_CREATED,
        self::PURCHASE_ORDER_UNLINKED,
        self::COMPONENT_PURCHASE_CONFIRMED,
        self::COMPONENT_PURCHASE_ORDER_LINKED,
        self::COMPONENT_PURCHASE_ORDER_UNLINKED,
        self::ARTWORK_ORDERED,
    ];

    /**
     * One entry per field with the value each SKU had and has now, kept raw so the reader sees them in their own language.
     *
     * @param Collection<int, array{item: ProductDevelopmentChecklistItem, operation: string, reason: string|null, old: mixed, new: mixed}> $changes
     */
    public static function checklistChanges(ProductDevelopment $productDevelopment, Collection $changes): void
    {
        $changes->groupBy(fn (array $change) => $change['item']->key.'|'.$change['operation'].'|'.$change['reason'])
            ->each(function (Collection $group) use ($productDevelopment) {
                $first           = $group->first();
                $isNotApplicable = $first['operation'] === UpdateProductDevelopmentChecklistItem::NOT_APPLICABLE;
                $bySku           = fn (string $side) => $group->mapWithKeys(fn (array $change) => [(string) $change['item']->item?->tradeUnit?->code => $change[$side]])->all();

                self::record(
                    $productDevelopment,
                    $isNotApplicable ? self::CHECKLIST_NOT_APPLICABLE : self::CHECKLIST_VALUES_SET,
                    $isNotApplicable ? [] : ['values' => $bySku('old')],
                    [
                        'label'        => $first['item']->label,
                        'target_field' => $first['item']->target_field,
                        ...$isNotApplicable ? ['reason' => $first['reason'], 'skus' => array_keys($bySku('new'))] : ['values' => $bySku('new')],
                    ]
                );
            });
    }

    public static function valueChanged(mixed $old, mixed $new): bool
    {
        return is_numeric($old) && is_numeric($new) ? (float) $old !== (float) $new : $old != $new;
    }

    /**
     * Most of what is done in an in-house development can move its cost, so its costing is checked after the entry. The
     * events that cannot are left out: a cost that moved by itself would be put down to whoever uploaded a file next.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    public static function record(ProductDevelopment $productDevelopment, string $event, array $old, array $new): void
    {
        $productDevelopment->auditEvent     = $event;
        $productDevelopment->isCustomEvent  = true;
        $productDevelopment->auditCustomOld = $old;
        $productDevelopment->auditCustomNew = $new;
        Event::dispatch(new AuditCustom($productDevelopment));
        $productDevelopment->isCustomEvent  = false;
        $productDevelopment->auditCustomOld = $productDevelopment->auditCustomNew = [];

        if (!in_array($event, self::EVENTS_WITHOUT_COST, true) && SyncProductDevelopmentCosting::isFor($productDevelopment)) {
            SyncProductDevelopmentCosting::dispatch($productDevelopment, auth()->user() instanceof User ? auth()->id() : null)->afterCommit();
        }
    }
}
