<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-27 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\SupplierShareLink;

use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Helpers\Language;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\SupplierOrderProposal;
use App\Models\SysAdmin\User;
use App\Notifications\SupplierOrderProposalNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsAction;
use NumberFormatter;
use Spatie\Permission\Models\Permission;

/**
 * Tells the purchasing leads of the organisation, David Hardy and Tomas Belan, that the supplier proposed lines to
 * order from its portal. They open the Shopping page the lines wait on: the supplier's own, or its agent's for a
 * supplier through an agent. The portal has no signed-in user, so the permission team is set before reading roles.
 * Lines offered with another price or MOQ are a volume quote (SUPPLIER_VOLUME_QUOTE), and one still waiting after the
 * supplier page settings' planning escalation days goes to the people chosen there (overdue).
 */
class NotifyPurchasingOfSupplierOrderProposal
{
    use AsAction;
    use Localizable;

    /**
     * @param  Collection<int, SupplierOrderProposal>  $proposals  lines of one org supplier
     */
    public function handle(Collection $proposals): int
    {
        /** @var SupplierOrderProposal|null $first */
        $first = $proposals->first();
        if (!$first) {
            return 0;
        }

        $orgSupplier = $first->orgSupplier()->with(['organisation', 'supplier.currency', 'orgAgent'])->first();
        $recipients  = $this->recipients($orgSupplier);
        $event       = $proposals->contains(fn (SupplierOrderProposal $proposal) => $proposal->offersNewTerms())
            ? UserNotificationEnum::SUPPLIER_VOLUME_QUOTE
            : UserNotificationEnum::SUPPLIER_ORDER_PROPOSAL;

        return $this->send($orgSupplier, $proposals, $recipients, $event, __('You get this email because you lead purchasing in this organisation.'));
    }

    /**
     * @param  Collection<int, SupplierOrderProposal>  $proposals  lines of one org supplier offered with another price or MOQ, still waiting
     * @param  Collection<int, User>  $users
     */
    public function overdue(Collection $proposals, Collection $users): int
    {
        /** @var SupplierOrderProposal|null $first */
        $first = $proposals->first();
        if (!$first) {
            return 0;
        }

        $orgSupplier = $first->orgSupplier()->with(['organisation', 'supplier.currency', 'orgAgent'])->first();

        return $this->send($orgSupplier, $proposals, $users, UserNotificationEnum::SUPPLIER_PLANNING_OVERDUE, __('You get this email because you are set to hear about supplier planning nobody has answered.'));
    }

    /**
     * @param  Collection<int, SupplierOrderProposal>  $proposals
     * @param  Collection<int, User>  $users
     */
    private function send(OrgSupplier $orgSupplier, Collection $proposals, Collection $users, UserNotificationEnum $event, string $why): int
    {
        $route = self::shoppingRoute($orgSupplier);
        $value = $proposals->sum(fn (SupplierOrderProposal $proposal) => (float) $proposal->quantity_units * (float) ($proposal->proposed_unit_cost ?? $proposal->unit_cost));

        foreach ($users as $user) {
            $this->withLocale($this->userLocale($user), function () use ($orgSupplier, $proposals, $value, $user, $route, $event, $why) {
                [$title, $body] = $this->texts($orgSupplier, $proposals, $value, $event);

                NotifyUserOnChosenChannels::run(
                    $user,
                    $event,
                    new SupplierOrderProposalNotification($orgSupplier, $title, $body, $why, $route),
                    $title,
                    $body,
                    route($route['name'], $route['parameters'])
                );
            });
        }

        return $users->count();
    }

    /**
     * @param  Collection<int, SupplierOrderProposal>  $proposals
     *
     * @return array{0: string, 1: string}
     */
    private function texts(OrgSupplier $orgSupplier, Collection $proposals, float $value, UserNotificationEnum $event): array
    {
        $replacements = [
            'supplier'     => $orgSupplier->supplier->officialName(),
            'count'        => $proposals->count(),
            'amount'       => $this->money($value, $orgSupplier->supplier->currency?->code ?? 'GBP'),
            'organisation' => $orgSupplier->organisation->name,
            'offers'       => $proposals->filter(fn (SupplierOrderProposal $proposal) => $proposal->offersNewTerms())->count(),
            'date'         => $proposals->min('created_at')?->toDateString(),
        ];

        return match ($event) {
            UserNotificationEnum::SUPPLIER_VOLUME_QUOTE => [
                trans_choice(':supplier proposes :count line to order, with a new price or MOQ|:supplier proposes :count lines to order, with new prices or MOQ', $proposals->count(), $replacements),
                trans_choice(':supplier proposes :count line worth :amount for :organisation, and offers another price or MOQ on it. Accepting the line accepts its price and MOQ for every organisation; reject it, with a reason the supplier reads, if the price is too high.|:supplier proposes :count lines worth :amount for :organisation, and offers another price or MOQ on :offers of them. Accepting a line accepts its price and MOQ for every organisation; reject it, with a reason the supplier reads, if the price is too high.', $proposals->count(), $replacements),
            ],
            UserNotificationEnum::SUPPLIER_PLANNING_OVERDUE => [
                __(':supplier: price or MOQ offer for :organisation still not answered', $replacements),
                trans_choice(':supplier offered on :date another price or MOQ with :count proposed line for :organisation, and no buyer has accepted or rejected it yet.|:supplier offered on :date another price or MOQ with :count proposed lines for :organisation, and no buyer has accepted or rejected them yet.', $proposals->count(), $replacements),
            ],
            default => [
                trans_choice(':supplier proposes :count line to order|:supplier proposes :count lines to order', $proposals->count(), $replacements),
                trans_choice(':supplier proposes :count line worth :amount for :organisation: a product that will run short before a new order can arrive or within the months it chose. Accept it onto the draft purchase order or reject it.|:supplier proposes :count lines worth :amount for :organisation: products that will run short before a new order can arrive or within the months it chose. Accept them onto the draft purchase order or reject them.', $proposals->count(), $replacements),
            ],
        };
    }

    /**
     * @return array{name: string, parameters: list<string>}
     */
    public static function shoppingRoute(OrgSupplier $orgSupplier): array
    {
        return $orgSupplier->orgAgent
            ? ['name' => 'grp.org.procurement.org_agents.show.shopping.dashboard', 'parameters' => [$orgSupplier->organisation->slug, $orgSupplier->orgAgent->slug]]
            : ['name' => 'grp.org.procurement.org_suppliers.show.shopping.dashboard', 'parameters' => [$orgSupplier->organisation->slug, $orgSupplier->slug]];
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(OrgSupplier $orgSupplier): Collection
    {
        setPermissionsTeamId($orgSupplier->group_id);

        $permissions = Permission::whereIn('name', ["org-supervisor.$orgSupplier->organisation_id.procurement"])->pluck('name')->all();
        $leads       = $permissions
            ? User::where('status', true)->whereIn('id', User::permission($permissions)->select('users.id'))->get()
            : collect();

        return $leads
            ->concat(User::where('group_id', $orgSupplier->group_id)->where('status', true)->whereIn('username', NotifyPurchasingOfSupplierDepositRequest::ALWAYS_TOLD_USERNAMES)->whereNotIn('id', $leads->pluck('id'))->get())
            ->filter(fn (User $user) => $user->authTo("procurement.$orgSupplier->organisation_id.view"))
            ->values();
    }

    private function userLocale(User $user): string
    {
        return Language::find($user->language_id)?->code ?: config('app.locale');
    }

    private function money(float $amount, string $currencyCode): string
    {
        return (new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY))->formatCurrency($amount, $currencyCode);
    }
}
