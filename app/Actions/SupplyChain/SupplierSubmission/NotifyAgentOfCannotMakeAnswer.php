<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Helpers\Language;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\User;
use App\Notifications\SupplierCannotMakeAnsweredNotification;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the agent's person who reported that a product can no longer be made what procurement answered, as long as
 * they can still open the product in the agent's organisation. A supplier's own report is answered on its page.
 */
class NotifyAgentOfCannotMakeAnswer
{
    use AsAction;
    use Localizable;

    public function handle(SupplierSubmission $submission): bool
    {
        $isWithdrawn = $submission->state === SupplierSubmissionStateEnum::NOT_PROCEEDING && isset($submission->data['withdrawn_at']);
        if (!$submission->isCannotMakeReportOfAgent() || $isWithdrawn) {
            return false;
        }

        $supplierProduct   = $submission->supplierProduct;
        $agentOrganisation = $supplierProduct?->supplier?->agent?->organisation;
        $reporter          = User::where('status', true)->find($submission->data['reported_by_user_id'] ?? null);
        if (!$agentOrganisation || !$reporter || $reporter->id === $submission->decided_by_user_id || !$reporter->authTo("procurement.$agentOrganisation->id.view")) {
            return false;
        }

        $this->withLocale(Language::find($reporter->language_id)?->code ?: config('app.locale'), function () use ($submission, $supplierProduct, $agentOrganisation, $reporter) {
            $title = __(':code: purchasing answered your report: :answer', [
                'code'   => $supplierProduct->code,
                'answer' => SupplierSubmissionStateEnum::cannotMakeLabels()[$submission->state->value],
            ]);
            $body = $submission->feedback ?: NotifyPurchasingOfSupplierCannotMake::summary($submission);

            NotifyUserOnChosenChannels::run(
                $reporter,
                UserNotificationEnum::SUPPLIER_CANNOT_MAKE_ANSWERED,
                new SupplierCannotMakeAnsweredNotification($supplierProduct, $agentOrganisation->slug, $title, $body),
                $title,
                $body,
                route('grp.org.agent.org_supplier_products.show', [$agentOrganisation->slug, $supplierProduct->slug])
            );
        });

        return true;
    }
}
