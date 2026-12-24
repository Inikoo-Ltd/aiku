<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\SupplierPlanReview;

use App\Actions\SupplyChain\SupplierPortalContact\UI\ShowSupplierPortalLogin;
use App\Actions\SupplyChain\SupplierShareLink\NotifyPurchasingOfSupplierOrderProposal;
use App\Actions\SupplyChain\SupplierShareLink\StoreSupplierShareLink;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Helpers\Language;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\Procurement\SupplierPlanVersion;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierAgreementAcceptance;
use App\Models\SupplyChain\SupplierPortalContact;
use App\Models\SysAdmin\User;
use App\Notifications\SupplierPlanReviewedNotification;
use App\Notifications\SupplierPlanReviewNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Traits\Localizable;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Who hears about a review of a supplier's plan. A request goes to the buyer set on the organisation's supplier page,
 * or to the organisation's procurement supervisors when none is set or the buyer left. A published version that
 * changed something goes to the supplier (the contact who asked, otherwise every authorised contact, each with a fresh
 * link) and to the organisation's other buyers of the supplier. A request nobody answered goes to the people of the
 * supplier page settings (EscalateOverdueSupplierPlanningNotes).
 */
class NotifyOfSupplierPlanReview
{
    use AsObject;
    use Localizable;

    public const int LINK_DAYS = 7;

    /**
     * @var array<int, string>
     */
    private array $languageCodes = [];

    public function requested(SupplierPlanReview $review): int
    {
        $review->loadMissing(['orgSupplier.buyer', 'orgSupplier.organisation', 'supplier']);

        return $this->send($review, $this->buyers($review), UserNotificationEnum::SUPPLIER_PLAN_REVIEW_REQUESTED);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    public function overdue(SupplierPlanReview $review, Collection $users): int
    {
        $review->loadMissing(['orgSupplier.organisation', 'supplier']);

        return $this->send($review, $users, UserNotificationEnum::SUPPLIER_PLANNING_OVERDUE);
    }

    public function published(SupplierPlanVersion $version, ?User $publisher): int
    {
        $review = $version->review()->with(['orgSupplier.buyer', 'orgSupplier.organisation', 'supplier', 'group'])->first();

        $staff = $this->buyers($review)->reject(fn (User $user) => $user->id === $publisher?->id);
        $this->send($review, $staff, UserNotificationEnum::SUPPLIER_PLAN_REVIEW_PUBLISHED, $version);

        return $this->tellSupplier($review, $version);
    }

    /**
     * @return Collection<int, User>
     */
    public function buyers(SupplierPlanReview $review): Collection
    {
        $orgSupplier = $review->orgSupplier;
        $buyer       = $orgSupplier->buyer;
        if ($buyer && $buyer->status && $buyer->authTo("procurement.$orgSupplier->organisation_id.view")) {
            return collect([$buyer]);
        }

        return NotifyPurchasingOfSupplierOrderProposal::make()->recipients($orgSupplier);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(SupplierPlanReview $review, Collection $users, UserNotificationEnum $event, ?SupplierPlanVersion $version = null): int
    {
        foreach ($users as $user) {
            $this->withLocale($this->userLocale($user), function () use ($review, $user, $event, $version) {
                [$title, $body, $why] = $this->texts($review, $event, $version);

                NotifyUserOnChosenChannels::run(
                    $user,
                    $event,
                    new SupplierPlanReviewNotification($review, $title, $body, $why),
                    $title,
                    $body,
                    SupplierPlanReviewNotification::url($review)
                );
            });
        }

        return $users->count();
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function texts(SupplierPlanReview $review, UserNotificationEnum $event, ?SupplierPlanVersion $version): array
    {
        $supplier     = $review->supplier->officialName();
        $organisation = $review->orgSupplier->organisation->name;
        $respondBy    = $review->respond_by ? __(' It asks for an answer by :date.', ['date' => $review->respond_by->toDateString()]) : '';
        $note         = $review->request_note ? ' '.__('Its note: :note', ['note' => rtrim($review->request_note, '. ')]).'.' : '';

        return match ($event) {
            UserNotificationEnum::SUPPLIER_PLANNING_OVERDUE => [
                __(':supplier: plan review for :organisation still not answered', ['supplier' => $supplier, 'organisation' => $organisation]),
                __(':supplier asked :organisation on :date to review its plan for next orders, and no buyer has published an answer yet.', ['supplier' => $supplier, 'organisation' => $organisation, 'date' => $review->requested_at?->toDateString()]).$respondBy,
                __('You get this email because you are set to hear about supplier planning nobody has answered.'),
            ],
            UserNotificationEnum::SUPPLIER_PLAN_REVIEW_PUBLISHED => [
                __(':supplier: plan for :organisation reviewed', ['supplier' => $supplier, 'organisation' => $organisation]),
                __(':user published version :number of the plan for next orders of :supplier for :organisation. The supplier sees it on its page.', [
                    'user'         => $version?->publishedBy?->contact_name ?? $version?->publishedBy?->username ?? '',
                    'number'       => $version?->number,
                    'supplier'     => $supplier,
                    'organisation' => $organisation,
                ]),
                __('You get this email because you buy from this supplier or lead purchasing in this organisation.'),
            ],
            default => [
                __(':supplier asks :organisation to review its plan for next orders', ['supplier' => $supplier, 'organisation' => $organisation]),
                __(':supplier asks the buyer of :organisation to review the system estimate of what we may order from it, so it can plan materials and capacity: accept, amend, defer or decline each product, then publish.', ['supplier' => $supplier, 'organisation' => $organisation]).$respondBy.$note,
                __('You get this email because you are the buyer of this supplier, or lead purchasing in this organisation.'),
            ],
        };
    }

    private function tellSupplier(SupplierPlanReview $review, SupplierPlanVersion $version): int
    {
        $requester = $review->supplier_portal_contact_id ? SupplierPortalContact::authorised()->find($review->supplier_portal_contact_id) : null;
        $contacts  = $requester ? collect([$requester]) : SupplierPortalContact::authorised()->where('supplier_id', $review->supplier_id)->get();
        $locale    = $this->supplierLocale($review->supplier);

        [$title, $body] = $this->withLocale($locale, fn () => $this->supplierTexts($review, $version));

        foreach ($contacts as $contact) {
            $link = StoreSupplierShareLink::make()->handle($review->supplier, [
                'days'                       => self::LINK_DAYS,
                'supplier_portal_contact_id' => $contact->id,
            ]);

            Notification::route('mail', $contact->email)->notify(
                (new SupplierPlanReviewedNotification($title, $body, $link['url'].'?tab=order_plan', $review->group->name))->locale($locale)
            );
        }

        return $contacts->count();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function supplierTexts(SupplierPlanReview $review, SupplierPlanVersion $version): array
    {
        $organisation = $review->orgSupplier->organisation->name;
        $title        = $version->decision === SupplierPlanReviewStateEnum::DEFERRED
            ? __(':organisation deferred its review of your plan for next orders', ['organisation' => $organisation])
            : __(':organisation reviewed your plan for next orders', ['organisation' => $organisation]);
        $body = collect([
            $version->decision === SupplierPlanReviewStateEnum::DEFERRED
                ? __('The buyer of :organisation will look at the plan again later.', ['organisation' => $organisation])
                : __('The buyer of :organisation checked what we may order from you and answered each product on your Plan for next orders page.', ['organisation' => $organisation]),
            $version->supplier_message,
            $version->next_review_on ? __('Next review: :date.', ['date' => $version->next_review_on->toDateString()]) : null,
        ])->filter()->map(fn (string $part) => preg_match('/[.!?。！？।]$/u', $part = trim($part)) ? $part : $part.'.')->implode(' ');

        return [$title, $body];
    }

    /**
     * The language the supplier last read the portal in when it accepted our agreement, else the usual one in its country.
     */
    private function supplierLocale(Supplier $supplier): string
    {
        return SupplierAgreementAcceptance::where('supplier_id', $supplier->id)->whereNotNull('locale')->latest('accepted_at')->latest('id')->value('locale')
            ?? ShowSupplierPortalLogin::LANGUAGE_BY_COUNTRY[$supplier->address?->country_code]
            ?? 'en';
    }

    private function userLocale(User $user): string
    {
        return $this->languageCodes[$user->language_id] ??= Language::find($user->language_id)?->code ?: config('app.locale');
    }
}
