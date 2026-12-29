<?php

/*
 * Author Louis Perez
 * Created on 16-10-2026-00h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\UI;

use App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundStatusEnum;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentArtworks;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn;
use App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentChecklistItemStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentTargetFieldEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentChecklistItem;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\Goods\ProductDevelopmentStage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class GetProductDevelopmentOverview
{
    use AsAction;

    public const array ROLE_CARDS = [
        ProductDevelopmentMemberRoleEnum::BUYER,
        ProductDevelopmentMemberRoleEnum::AGENT,
        ProductDevelopmentMemberRoleEnum::PURCHASING,
        ProductDevelopmentMemberRoleEnum::COMPLIANCE,
        ProductDevelopmentMemberRoleEnum::DESIGNER,
    ];

    private bool $canSeeCosts = true;

    private function isHiddenCost(ProductDevelopmentChecklistItem $item): bool
    {
        return !$this->canSeeCosts && (bool) ProductDevelopmentTargetFieldEnum::tryFrom((string) $item->target_field)?->isCost();
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(ProductDevelopment $productDevelopment, bool $canSeeCosts = true, ?User $viewer = null): array
    {
        $this->canSeeCosts = $canSeeCosts;
        $productDevelopment->loadMissing(['stages', 'items.tradeUnit', 'items.supplierProduct']);
        $checklistItems = $productDevelopment->checklistItems()->with('item.tradeUnit')->get();
        $required       = $checklistItems->where('required', true);

        return [
            'strip'      => $this->strip($productDevelopment, $required),
            'roles'      => $this->roleCards($productDevelopment, $required),
            'products'   => $this->products($productDevelopment, $required),
            'waiting_on' => $productDevelopment->status === ProductDevelopmentStatusEnum::CANCELLED ? [] : $this->waitingOn($productDevelopment, $required, $viewer),
        ];
    }

    /**
     * @param Collection<int, ProductDevelopmentChecklistItem> $items
     *
     * @return array{done: int, total: int, missing: int}
     */
    private function tally(Collection $items): array
    {
        $missing = $items->filter(fn (ProductDevelopmentChecklistItem $item) => $item->state === ProductDevelopmentChecklistItemStateEnum::MISSING)->count();

        return ['done' => $items->count() - $missing, 'total' => $items->count(), 'missing' => $missing];
    }

    /**
     * The designer's work, open from day one: the concept, then one artwork per SKU in each design section.
     *
     * @return array{done: int, total: int, missing: int}
     */
    private function designTally(ProductDevelopment $productDevelopment): array
    {
        $done = ProductDevelopmentDesignRounds::isSettled($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT) ? 1 : 0;

        return $this->sumTallies(['done' => $done, 'total' => 1, 'missing' => 1 - $done], $this->artworkTally($productDevelopment));
    }

    /**
     * How many artworks, one per SKU in each design section, are approved.
     *
     * @return array{done: int, total: int, missing: int}
     */
    private function artworkTally(ProductDevelopment $productDevelopment): array
    {
        $itemIds = $productDevelopment->items()->pluck('id');
        $total   = $productDevelopment->designSections()->count() * $itemIds->count();
        $done    = $productDevelopment->artworks()->whereIn('product_development_item_id', $itemIds)->where('status', ProductDevelopmentArtworkStatusEnum::APPROVED->value)->count();

        return ['done' => $done, 'total' => $total, 'missing' => $total - $done];
    }

    /**
     * @param array{done: int, total: int, missing: int} ...$tallies
     *
     * @return array{done: int, total: int, missing: int}
     */
    private function sumTallies(array ...$tallies): array
    {
        return [
            'done'    => array_sum(array_column($tallies, 'done')),
            'total'   => array_sum(array_column($tallies, 'total')),
            'missing' => array_sum(array_column($tallies, 'missing')),
        ];
    }

    /**
     * How many SKUs of an in-house development have an approved sample.
     *
     * @return array{done: int, total: int, missing: int}
     */
    private function sampleTally(ProductDevelopment $productDevelopment): array
    {
        $total = $productDevelopment->items->count();
        $done  = ProductDevelopmentRecipes::approvedItemCount($productDevelopment);

        return ['done' => $done, 'total' => $total, 'missing' => $total - $done];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function strip(ProductDevelopment $productDevelopment, Collection $required): array
    {
        $stageLabels = ProductDevelopmentStageEnum::labels();
        $segments    = [];

        foreach ($productDevelopment->stages as $stage) {
            /** @var ProductDevelopmentStage $stage */
            $tally = match (true) {
                $stage->stage === ProductDevelopmentStageEnum::FORMULATION => $this->sampleTally($productDevelopment),
                $stage->stage === ProductDevelopmentStageEnum::ARTWORK => $this->artworkTally($productDevelopment),
                $stage->stage !== ProductDevelopmentStageEnum::CONCEPT && $stage->position <= ProductDevelopmentStageEnum::specsPosition() => $this->tally($required->where('role', $stage->role)),
                default => null,
            };

            $isStopped = $productDevelopment->status === ProductDevelopmentStatusEnum::CANCELLED
                && !in_array($stage->state, [ProductDevelopmentStageStateEnum::COMPLETED, ProductDevelopmentStageStateEnum::SKIPPED], true);

            $state = match (true) {
                !$isStopped => $this->stageState($productDevelopment, $stage, $tally),
                $stage->state === ProductDevelopmentStageStateEnum::IN_PROGRESS => 'cancelled',
                default => 'stopped',
            };

            $segments[] = [
                'id'        => $stage->id,
                'key'       => $stage->stage->value,
                'phase'     => $stage->stage->phase(),
                'phase_label' => ProductDevelopmentStageEnum::phaseLabels()[$stage->stage->phase()],
                'number'    => $stage->position.($stage->sub_position ?? ''),
                'label'     => $stageLabels[$stage->stage->value],
                'state'     => $state,
                'is_late'   => in_array($state, ['not_started', 'in_progress', 'awaiting_approval'], true) && !$this->isTallyComplete($tally) && $stage->due_at?->isPast() && !$stage->due_at->isToday(),
                'due_at'    => $isStopped ? null : $stage->due_at?->toDateString(),
                'progress'  => $isStopped ? null : $tally,
                'components' => !$isStopped && $stage->stage === ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION && $stage->state === ProductDevelopmentStageStateEnum::PENDING
                    ? ProductDevelopmentComponentArrival::of($productDevelopment)
                    : null,
            ];
        }

        return $segments;
    }

    /**
     * HELP-5300: what is really going on in a stage. Teams work on every stage up to Artwork side by side, so those
     * are never locked, whatever stage the development is on; the sign-offs and purchasing are, until it gets there.
     *
     * @param array{done: int, total: int, missing: int}|null $tally
     */
    private function stageState(ProductDevelopment $productDevelopment, ProductDevelopmentStage $stage, ?array $tally): string
    {
        if ($stage->state->isClosed()) {
            return $stage->state->value;
        }

        $isPending = $stage->state === ProductDevelopmentStageStateEnum::PENDING;

        return match (true) {
            $isPending && $this->isDoneEarly($productDevelopment, $stage->stage, $tally) => 'done_early',
            $isPending && $stage->position >= ProductDevelopmentStageEnum::FINAL_APPROVAL->position() => 'locked',
            !$this->isTallyComplete($tally) && $this->isAwaitingApproval($productDevelopment, $stage->stage) => 'awaiting_approval',
            $this->isStarted($productDevelopment, $stage->stage, $tally) => 'in_progress',
            default => 'not_started',
        };
    }

    /**
     * @param array{done: int, total: int, missing: int}|null $tally
     */
    private function isTallyComplete(?array $tally): bool
    {
        return $tally !== null && $tally['missing'] === 0;
    }

    /**
     * The sign-offs and purchasing have no tally: they are locked until the development reaches them, and started then.
     *
     * @param array{done: int, total: int, missing: int}|null $tally
     */
    private function isStarted(ProductDevelopment $productDevelopment, ProductDevelopmentStageEnum $stage, ?array $tally): bool
    {
        return match ($stage) {
            ProductDevelopmentStageEnum::CONCEPT => ProductDevelopmentDesignRounds::hasAnyVersion($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT),
            ProductDevelopmentStageEnum::FORMULATION => $productDevelopment->samples()->exists(),
            ProductDevelopmentStageEnum::ARTWORK => ProductDevelopmentArtworks::hasAnyArtwork($productDevelopment),
            default => $tally === null || $tally['done'] > 0,
        };
    }

    /**
     * HELP-5300: the stage's work is done and waits for someone to approve it.
     */
    private function isAwaitingApproval(ProductDevelopment $productDevelopment, ProductDevelopmentStageEnum $stage): bool
    {
        return match ($stage) {
            ProductDevelopmentStageEnum::CONCEPT => ProductDevelopmentDesignRounds::latest($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT)?->status === ProductDevelopmentDesignRoundStatusEnum::IN_REVIEW,
            ProductDevelopmentStageEnum::FORMULATION => $productDevelopment->samples()->where('status', ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW->value)->exists(),
            ProductDevelopmentStageEnum::ARTWORK => $productDevelopment->artworks()->where('status', ProductDevelopmentArtworkStatusEnum::IN_REVIEW->value)->exists(),
            ProductDevelopmentStageEnum::FINAL_APPROVAL => !SignOffProductDevelopment::isFullySigned($productDevelopment),
            default => false,
        };
    }

    /**
     * HELP-5300: a stage not reached yet whose work was already done alongside the earlier ones, such as packaging
     * ordered before the final approval.
     *
     * @param array{done: int, total: int, missing: int}|null $tally
     */
    private function isDoneEarly(ProductDevelopment $productDevelopment, ProductDevelopmentStageEnum $stage, ?array $tally): bool
    {
        return match ($stage) {
            ProductDevelopmentStageEnum::CONCEPT => ProductDevelopmentDesignRounds::isSettled($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT),
            ProductDevelopmentStageEnum::ARTWORK_TO_SUPPLIER => $productDevelopment->purchaseOrders()->exists() || $productDevelopment->componentPurchaseOrders()->exists(),
            ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION => false,
            default => $tally !== null && $tally['total'] > 0 && $tally['missing'] === 0,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function roleCards(ProductDevelopment $productDevelopment, Collection $required): array
    {
        $roleLabels   = ProductDevelopmentMemberRoleEnum::labels();
        $lastReminder = $this->lastReminder($productDevelopment);

        $roles = $productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE
            ? [ProductDevelopmentMemberRoleEnum::BUYER, ProductDevelopmentMemberRoleEnum::PRODUCTION, ProductDevelopmentMemberRoleEnum::COMPLIANCE, ProductDevelopmentMemberRoleEnum::DESIGNER]
            : self::ROLE_CARDS;

        return collect($roles)->map(function (ProductDevelopmentMemberRoleEnum $role) use ($productDevelopment, $required, $roleLabels, $lastReminder) {
            $tally = match ($role) {
                ProductDevelopmentMemberRoleEnum::DESIGNER => $this->designTally($productDevelopment),
                ProductDevelopmentMemberRoleEnum::PRODUCTION => $this->sumTallies($this->tally($required->where('role', $role)), $this->sampleTally($productDevelopment)),
                default => $this->tally($required->where('role', $role)),
            };

            return [
                'role'          => $role->value,
                'label'         => $roleLabels[$role->value],
                'reminded'      => $lastReminder && in_array($role->value, $lastReminder['roles'], true) ? ['at' => $lastReminder['at'], 'by' => $lastReminder['by']] : null,
                'missing_items' => $this->missingItems($productDevelopment, $role, $required),
                ...$tally,
            ];
        })->values()->all();
    }

    /**
     * What a role still has to do, one row per item with the SKUs it is missing on and where to fill it in.
     *
     * @return array<int, array{label: string, skus: string, tab: string, target: string}>
     */
    private function missingItems(ProductDevelopment $productDevelopment, ProductDevelopmentMemberRoleEnum $role, Collection $required): array
    {
        if ($role === ProductDevelopmentMemberRoleEnum::DESIGNER) {
            return $this->missingDesignWork($productDevelopment);
        }

        $rows = $required
            ->filter(fn (ProductDevelopmentChecklistItem $item) => $item->role === $role && $item->state === ProductDevelopmentChecklistItemStateEnum::MISSING && !$this->isHiddenCost($item))
            ->groupBy('key')
            ->map(function (Collection $items) {
                /** @var ProductDevelopmentChecklistItem $first */
                $first = $items->first();

                return [
                    'label'  => $first->label,
                    'skus'   => $this->skuList($items->map(fn (ProductDevelopmentChecklistItem $item) => $item->item?->tradeUnit?->code)),
                    'tab'    => $first->role === ProductDevelopmentMemberRoleEnum::COMPLIANCE ? 'compliance' : ($first->level->value === 'family' ? 'brief' : 'products'),
                    'target' => 'pd-check-'.$first->id,
                ];
            })
            ->values();

        if ($role === ProductDevelopmentMemberRoleEnum::PRODUCTION && $productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE) {
            $approved = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::approvedItems($productDevelopment)->pluck('product_development_items.id');
            $waiting  = $productDevelopment->items->reject(fn (ProductDevelopmentItem $item) => $approved->contains($item->id));
            if ($waiting->isNotEmpty()) {
                $rows->push([
                    'label'  => __('Approved trial run'),
                    'skus'   => $this->skuList($waiting->map(fn (ProductDevelopmentItem $item) => $item->tradeUnit?->code)),
                    'tab'    => 'formulation',
                    'target' => 'pd-formulation',
                ]);
            }
        }

        return $rows->all();
    }

    /**
     * @return array<int, array{label: string, skus: string, tab: string, target: string}>
     */
    private function missingDesignWork(ProductDevelopment $productDevelopment): array
    {
        $rows = [];
        if (!ProductDevelopmentDesignRounds::isSettled($productDevelopment, ProductDevelopmentDesignRoundEnum::CONCEPT)) {
            $rows[] = ['label' => __('Approved concept'), 'skus' => '', 'tab' => 'design', 'target' => 'pd-design'];
        }

        $items    = $productDevelopment->items;
        $approved = $productDevelopment->artworks()->where('status', ProductDevelopmentArtworkStatusEnum::APPROVED->value)->get(['design_section_id', 'product_development_item_id']);
        foreach ($productDevelopment->designSections()->orderBy('position')->get() as $section) {
            $done    = $approved->where('design_section_id', $section->id)->pluck('product_development_item_id');
            $waiting = $items->reject(fn (ProductDevelopmentItem $item) => $done->contains($item->id));
            if ($waiting->isNotEmpty()) {
                $rows[] = [
                    'label'  => __('Approved :section artwork', ['section' => $section->name]),
                    'skus'   => $this->skuList($waiting->map(fn (ProductDevelopmentItem $item) => $item->tradeUnit?->code)),
                    'tab'    => 'design',
                    'target' => 'pd-design',
                ];
            }
        }

        return $rows;
    }

    private function skuList(Collection $codes): string
    {
        $codes = $codes->filter()->unique()->values();

        return $codes->count() > 3 ? __(':codes and :count more', ['codes' => $codes->take(3)->implode(', '), 'count' => $codes->count() - 3]) : $codes->implode(', ');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function products(ProductDevelopment $productDevelopment, Collection $required): array
    {
        $stageLabel = ProductDevelopmentStageEnum::positionLabel($productDevelopment->current_position, $productDevelopment->kind);
        $specsRole  = ProductDevelopmentStageEnum::PRODUCT_SPECS->roleFor($productDevelopment->kind);

        return $productDevelopment->items->map(function (ProductDevelopmentItem $item) use ($required, $stageLabel, $specsRole) {
            $itemRequired = $required->where('product_development_item_id', $item->id);

            return [
                'id'               => $item->id,
                'code'             => $item->tradeUnit->code,
                'name'             => $item->tradeUnit->name,
                'route'            => [
                    'name'       => 'grp.trade_units.units.show',
                    'parameters' => ['tradeUnit' => $item->tradeUnit->slug],
                ],
                'supplier_product' => $item->supplierProduct?->code,
                'specs'            => $this->tally($itemRequired->where('role', $specsRole)),
                'compliance'       => $this->tally($itemRequired->where('role', ProductDevelopmentMemberRoleEnum::COMPLIANCE)),
                'label_status'     => $stageLabel,
                'still_missing'    => $itemRequired
                    ->filter(fn (ProductDevelopmentChecklistItem $checklistItem) => $checklistItem->state === ProductDevelopmentChecklistItemStateEnum::MISSING && !$this->isHiddenCost($checklistItem))
                    ->pluck('label')
                    ->values()
                    ->all(),
            ];
        })->values()->all();
    }

    /**
     * What waits on the viewer first, then what waits on others, each by due date.
     *
     * @return array<int, array<string, mixed>>
     */
    private function waitingOn(ProductDevelopment $productDevelopment, Collection $required, ?User $viewer): array
    {
        $waitingOn    = new ProductDevelopmentWaitingOn();
        $isMine       = $waitingOn->minePicker($productDevelopment, $viewer);
        $roleLabels   = ProductDevelopmentMemberRoleEnum::labels();
        $lastReminder = $this->lastReminder($productDevelopment);
        $roleDueAt    = $productDevelopment->stages
            ->groupBy(fn (ProductDevelopmentStage $stage) => $stage->role->value)
            ->map(fn (Collection $stages) => $stages->sortBy('position')->first()?->due_at);

        $workRows = collect($waitingOn->byRole($productDevelopment))
            ->flatMap(fn (array $roleRows, string $role) => collect($roleRows)
                ->reject(fn (array $row) => $row['kind'] === ProductDevelopmentWaitingOn::KIND_CHECKLIST)
                ->map(function (array $row) use ($role, $roleLabels, $roleDueAt, $lastReminder, $isMine) {
                    $dueAt = $roleDueAt->get($role);

                    return [
                        'label'    => $row['label'],
                        'role'     => $roleLabels[$role] ?? $role,
                        'is_mine'  => $isMine($role, $row['kind']),
                        'skus'     => $row['detail'] ?? '',
                        'due_at'   => $dueAt?->toDateString(),
                        'is_late'  => $dueAt?->isPast() && !$dueAt->isToday(),
                        'tab'      => $row['kind'] === ProductDevelopmentWaitingOn::KIND_SIGN_OFF ? 'brief' : 'design',
                        'target'   => $row['kind'] === ProductDevelopmentWaitingOn::KIND_SIGN_OFF ? 'pd-final-approval' : 'pd-design',
                        'reminded' => $lastReminder && in_array($role, $lastReminder['roles'], true),
                    ];
                }));

        return $required
            ->filter(fn (ProductDevelopmentChecklistItem $item) => $item->state === ProductDevelopmentChecklistItemStateEnum::MISSING && !$this->isHiddenCost($item))
            ->groupBy(fn (ProductDevelopmentChecklistItem $item) => $item->role->value.'|'.$item->key)
            ->map(function (Collection $items) use ($roleLabels, $roleDueAt, $lastReminder, $isMine) {
                /** @var ProductDevelopmentChecklistItem $first */
                $first = $items->first();
                $dueAt = $roleDueAt->get($first->role->value);
                $skus  = $items->map(fn (ProductDevelopmentChecklistItem $item) => $item->item?->tradeUnit?->code)->filter()->values();

                return [
                    'label'   => $first->label,
                    'role'    => $roleLabels[$first->role->value],
                    'is_mine' => $isMine($first->role->value, ProductDevelopmentWaitingOn::KIND_CHECKLIST),
                    'skus'    => $skus->count() > 3 ? __(':count SKUs', ['count' => $skus->count()]) : $skus->implode(', '),
                    'due_at'  => $dueAt?->toDateString(),
                    'is_late' => $dueAt?->isPast() && !$dueAt->isToday(),
                    'tab'     => $first->role === ProductDevelopmentMemberRoleEnum::COMPLIANCE ? 'compliance' : ($first->level->value === 'family' ? 'brief' : 'products'),
                    'target'  => 'pd-check-'.$first->id,
                    'reminded' => $lastReminder && in_array($first->role->value, $lastReminder['roles'], true),
                ];
            })
            ->values()
            ->concat($workRows)
            ->sortBy(fn (array $row) => $row['due_at'] ?? '9999-12-31')
            ->sortByDesc('is_mine')
            ->values()
            ->all();
    }

    /**
     * The last "Send reminders": when, by whom and which roles it went to.
     *
     * @return array{at: string, by: string, roles: array<int, string>}|null
     */
    private function lastReminder(ProductDevelopment $productDevelopment): ?array
    {
        $sent = Arr::get($productDevelopment->data ?? [], 'reminders_sent');
        if (!$sent) {
            return null;
        }

        return [
            'at'    => $sent['at'],
            'by'    => $sent['by'] ?? '',
            'roles' => $sent['role_keys'] ?? array_keys(array_intersect(ProductDevelopmentMemberRoleEnum::labels(), $sent['roles'] ?? [])),
        ];
    }
}
