<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Inventory\OrgStock;
use App\Notifications\DiscontinueSuggestionRejectedNotification;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;
use App\Models\Goods\Stock;
use App\Models\Inventory\OrgStockDiscontinueSuggestion;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Supply Chain Manager turns down the pending suggestions to discontinue a product, saying why.
 * They drop off Suggested to discontinue; a suggestion made after this counts again. Each SKO's
 * history records it and the people who asked are told why.
 */
class RejectStockDiscontinueSuggestions extends OrgAction
{
    public function handle(Stock $stock, User $user, array $modelData): int
    {
        $reason      = trim($modelData['reason']);
        $suggestions = OrgStockDiscontinueSuggestion::where('stock_id', $stock->id)->whereNull('rejected_at')->get();

        if ($suggestions->isEmpty()) {
            return 0;
        }

        OrgStockDiscontinueSuggestion::whereIn('id', $suggestions->pluck('id'))->update([
            'rejected_at'         => now(),
            'rejected_by_user_id' => $user->id,
            'rejection_reason'    => $reason,
        ]);

        foreach (OrgStock::whereIn('id', $suggestions->pluck('org_stock_id')->unique())->get() as $orgStock) {
            $orgStock->auditEvent     = 'discontinue_suggestions_rejected';
            $orgStock->isCustomEvent  = true;
            $orgStock->auditCustomOld = ['discontinue_suggestions' => $suggestions->where('org_stock_id', $orgStock->id)->count()];
            $orgStock->auditCustomNew = ['discontinue_suggestions' => 0, 'reason' => $reason, 'rejected_by' => $user->username];

            Event::dispatch(new AuditCustom($orgStock));
        }

        $voters = User::whereIn('id', $suggestions->pluck('user_id')->filter()->unique()->reject(fn (int $id) => $id === $user->id))
            ->where('status', true)
            ->get();

        foreach ($voters as $voter) {
            $previousLocale = app()->getLocale();
            app()->setLocale($voter->language?->code ?: 'en');

            try {
                $notification = new DiscontinueSuggestionRejectedNotification($stock, $user->contact_name ?: $user->username, $reason);
                NotifyUserOnChosenChannels::run($voter, UserNotificationEnum::DISCONTINUE_SUGGESTION_REJECTED, $notification, $notification->title(), $notification->body(), route('grp.dashboard.show'));
            } finally {
                app()->setLocale($previousLocale);
            }
        }

        return $suggestions->count();
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return DiscontinueOrgStocks::canChangeGroupStatus($request->user());
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    public function asController(Stock $stock, ActionRequest $request): RedirectResponse
    {
        $this->initialisationFromGroup($stock->group, $request);
        $this->handle($stock, $request->user(), $this->validatedData);

        return back();
    }

    public function action(Stock $stock, User $user, array $modelData): int
    {
        $this->asAction = true;
        $this->initialisationFromGroup($stock->group, $modelData);

        return $this->handle($stock, $user, $this->validatedData);
    }
}
