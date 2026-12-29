<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\Procurement\OrgSupplierProducts\NotifyPurchasingOfSupplierProductAvailability;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SupplyChain\SupplierSubmission\SupplierCannotMakeReasonEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Helpers\Language;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\User;
use App\Notifications\SupplierProductAvailabilityChangedNotification;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the purchasing leads of every organisation that buys the product, and whoever last ordered it there, that the
 * supplier or its agent says it can no longer be made, with the reason, and again when the report is withdrawn because
 * it can be made again. Same people as an availability change.
 */
class NotifyPurchasingOfSupplierCannotMake
{
    use AsAction;
    use Localizable;

    public function handle(SupplierSubmission $submission, ?User $reportedBy, bool $withdrawn = false): int
    {
        $supplierProduct = $submission->supplierProduct;
        if (!$supplierProduct) {
            return 0;
        }

        $orgSupplierProducts = $supplierProduct->orgSupplierProducts()
            ->whereHas('organisation', fn ($query) => $query->where('type', '!=', OrganisationTypeEnum::AGENT))
            ->with('organisation')
            ->get();

        $notified = [];
        foreach ($orgSupplierProducts as $orgSupplierProduct) {
            foreach (NotifyPurchasingOfSupplierProductAvailability::make()->purchasingLeads($orgSupplierProduct, $reportedBy) as $user) {
                if (isset($notified[$user->id])) {
                    continue;
                }
                $locale = Language::find($user->language_id)?->code ?: config('app.locale');
                $this->withLocale($locale, function () use ($submission, $supplierProduct, $orgSupplierProduct, $user, $withdrawn) {
                    $title = $withdrawn
                        ? __(':code: the supplier can make it again', ['code' => $supplierProduct->code])
                        : __(":code: supplier can't make it any more", ['code' => $supplierProduct->code]);
                    $body  = $withdrawn
                        ? __(':who withdrew the report: :report', ['who' => $submission->data['withdrawn_by_name'] ?? '', 'report' => self::summary($submission)])
                        : self::summary($submission);

                    NotifyUserOnChosenChannels::run(
                        $user,
                        UserNotificationEnum::SUPPLIER_PRODUCT_AVAILABILITY,
                        new SupplierProductAvailabilityChangedNotification($orgSupplierProduct, $title, $body),
                        $title,
                        $body,
                        route('grp.supply-chain.supplier_submissions.show', $submission->id)
                    );
                });
                $notified[$user->id] = true;
            }
        }

        return count($notified);
    }

    /**
     * The red note of an ordering list: the report, with its link for whoever may open it.
     *
     * @return array{summary: string, url: string|null}
     */
    public static function note(SupplierSubmission $submission): array
    {
        $user = request()->user();

        return [
            'summary' => self::summary($submission),
            'url'     => $user instanceof User && DecideSupplierSubmission::canView($user, $submission)
                ? route('grp.supply-chain.supplier_submissions.show', $submission->id)
                : null,
        ];
    }

    /**
     * "Supplier said on 3 Mar 2027 they can no longer make this: Moulds or tooling. Moulds broken."
     */
    public static function summary(SupplierSubmission $submission): string
    {
        $data   = $submission->data ?? [];
        $reason = SupplierCannotMakeReasonEnum::tryFrom((string) ($data['cannot_make_reason'] ?? ''));
        $who    = $data['reported_by_name'] ?? null;

        return trim(($who
            ? __(':who (agent) said on :date the supplier can no longer make this', ['who' => $who, 'date' => $submission->submitted_at?->toFormattedDateString()])
            : __('Supplier said on :date they can no longer make this', ['date' => $submission->submitted_at?->toFormattedDateString()]))
            .': '.implode('. ', array_filter([$reason ? SupplierCannotMakeReasonEnum::labels()[$reason->value] : null, $data['note'] ?? null])));
    }
}
