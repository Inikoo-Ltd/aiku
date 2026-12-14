<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SupplyChain\Supplier\SupplierArchiveReasonEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Helpers\Language;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\User;
use App\Notifications\SupplierArchiveNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Tells procurement of each buying organisation whose org supplier an archive switched off or whose drafts it
 * cancelled, or whose org supplier an unarchive switched back on: the procurement supervisors, the buyer of the
 * last submitted order with the supplier and the buyers of the cancelled drafts, never the person who did it, and
 * only people who can still open the supplier there. A notice that fails to send is reported and never undoes or
 * blocks the archive. Each person gets one notice in their own language, listing the
 * cancelled drafts of all their organisations. Agent organisations are not told. The approval of a suggestion runs
 * in a job with no signed-in user, so the permission team is set from the supplier's group.
 */
class NotifyBuyersOfSupplierArchive
{
    use AsAction;
    use Localizable;

    /**
     * @var array<int, string>
     */
    private array $languageCodes = [];

    /**
     * @param Collection<int, OrgSupplier> $orgSuppliers switched off by the archive, or back on by the unarchive
     * @param Collection<int, PurchaseOrder> $cancelledPurchaseOrders drafts the archive cancelled
     */
    public function handle(Supplier $supplier, bool $archived, ?SupplierArchiveReasonEnum $reason, ?string $note, ?User $actedBy, ?User $suggestedBy, Collection $orgSuppliers, Collection $cancelledPurchaseOrders): int
    {
        try {
            return $this->notify($supplier, $archived, $reason, $note, $actedBy, $suggestedBy, $orgSuppliers, $cancelledPurchaseOrders);
        } catch (Throwable $exception) {
            Sentry::captureException($exception);

            return 0;
        }
    }

    /**
     * @param Collection<int, OrgSupplier> $orgSuppliers
     * @param Collection<int, PurchaseOrder> $cancelledPurchaseOrders
     */
    private function notify(Supplier $supplier, bool $archived, ?SupplierArchiveReasonEnum $reason, ?string $note, ?User $actedBy, ?User $suggestedBy, Collection $orgSuppliers, Collection $cancelledPurchaseOrders): int
    {
        setPermissionsTeamId($supplier->group_id);

        $organisationIds = $orgSuppliers->pluck('organisation_id')->merge($cancelledPurchaseOrders->pluck('organisation_id'))->unique()->all();
        $orgSuppliers    = $supplier->orgSuppliers()
            ->whereIn('organisation_id', $organisationIds)
            ->whereHas('organisation', fn ($query) => $query->where('type', '!=', OrganisationTypeEnum::AGENT))
            ->with('organisation')
            ->orderBy('organisation_id')
            ->get();
        $cancelledPurchaseOrders = PurchaseOrder::whereIn('id', $cancelledPurchaseOrders->pluck('id'))->with('organisation')->orderBy('reference')->get();

        $recipients = [];
        foreach ($orgSuppliers as $orgSupplier) {
            $organisationId = $orgSupplier->organisation_id;
            $cancelled      = $cancelledPurchaseOrders->where('organisation_id', $organisationId);

            foreach ($this->recipients($supplier, $organisationId, $cancelled, $actedBy) as $user) {
                $recipients[$user->id] ??= ['user' => $user, 'org_supplier' => $orgSupplier, 'organisation_ids' => []];
                $recipients[$user->id]['organisation_ids'][] = $organisationId;
            }
        }

        foreach ($recipients as ['user' => $user, 'org_supplier' => $orgSupplier, 'organisation_ids' => $userOrganisationIds]) {
            $cancelled = $cancelledPurchaseOrders->whereIn('organisation_id', $userOrganisationIds)->values();

            try {
                $this->withLocale($this->userLocale($user), function () use ($supplier, $archived, $reason, $note, $actedBy, $suggestedBy, $orgSupplier, $cancelled, $user) {
                    $title = $archived
                        ? __(':supplier archived', ['supplier' => $supplier->full_name])
                        : __(':supplier is active again', ['supplier' => $supplier->full_name]);
                    $body  = $this->body($archived, $reason, $note, $actedBy, $suggestedBy, $cancelled);

                    $notification = new SupplierArchiveNotification($orgSupplier, $archived, $title, $body, $cancelled, $this->body($archived, $reason, $note, $actedBy, $suggestedBy, collect()));

                    NotifyUserOnChosenChannels::run($user, UserNotificationEnum::SUPPLIER_ARCHIVED, $notification, $title, $body, $notification->url());
                });
            } catch (Throwable $exception) {
                Sentry::captureException($exception);
            }
        }

        return count($recipients);
    }

    /**
     * @param Collection<int, PurchaseOrder> $cancelled
     */
    private function body(bool $archived, ?SupplierArchiveReasonEnum $reason, ?string $note, ?User $actedBy, ?User $suggestedBy, Collection $cancelled): string
    {
        $actedByName = DeactivateSupplier::userName($actedBy);

        $parts = array_filter([
            $actedByName ? ($archived ? __('Archived by :user', ['user' => $actedByName]) : __('Unarchived by :user', ['user' => $actedByName])) : null,
            $reason ? __('Reason: :reason', ['reason' => SupplierArchiveReasonEnum::labels()[$reason->value]]) : null,
            $note,
            $suggestedBy ? __('Suggested by :user', ['user' => DeactivateSupplier::userName($suggestedBy)]) : null,
            $cancelled->isNotEmpty() ? __('Draft purchase orders cancelled: :references', ['references' => $cancelled->pluck('reference')->implode(', ')]) : null,
        ]);

        return implode('. ', $parts);
    }

    /**
     * @param Collection<int, PurchaseOrder> $cancelled
     *
     * @return Collection<int, User>
     */
    private function recipients(Supplier $supplier, int $organisationId, Collection $cancelled, ?User $actedBy): Collection
    {
        $permissions = Permission::where('name', "org-supervisor.$organisationId.procurement")->pluck('name')->all();
        $lastBuyerId = PurchaseOrder::where('supplier_id', $supplier->id)
            ->where('organisation_id', $organisationId)
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->value('buyer_id');
        $buyerIds    = $cancelled->pluck('buyer_id')->push($lastBuyerId)->filter()->unique()->values()->all();

        if (!$permissions && !$buyerIds) {
            return collect();
        }

        return User::where('status', true)
            ->where(fn ($query) => $query
                ->whereIn('users.id', $buyerIds)
                ->when($permissions, fn ($query) => $query->orWhereIn('users.id', User::permission($permissions)->select('users.id'))))
            ->when($actedBy, fn ($query) => $query->where('users.id', '!=', $actedBy->id))
            ->get()
            ->filter(fn (User $user) => $user->authTo("procurement.$organisationId.view"))
            ->values();
    }

    private function userLocale(User $user): string
    {
        return $this->languageCodes[$user->language_id] ??= Language::find($user->language_id)?->code ?: config('app.locale');
    }
}
