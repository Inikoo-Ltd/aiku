<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Procurement\SupplierPlanReview\GetSupplierPlanReviews;
use App\Actions\Procurement\SupplierPlanReview\StoreSupplierPlanVersion;
use App\Actions\SupplyChain\SupplierAgreement\AcceptSupplierAgreement;
use App\Actions\SupplyChain\SupplierShareLink\RequestSupplierPortalPlanReview;
use App\Actions\SupplyChain\SupplierShareLink\StoreSupplierShareLink;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalDetails;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderPlan;
use App\Actions\SupplyChain\SupplierSubmission\EscalateOverdueSupplierPlanningNotes;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanLineDecisionEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\SupplierPlanReview;
use App\Models\Procurement\SupplierPlanVersion;
use App\Models\SupplyChain\SupplierShareLink;
use App\Models\SupplyChain\SupplierAgreementVersion;
use App\Models\SupplyChain\SupplierPortalContact;
use App\Models\SysAdmin\Guest;
use App\Notifications\SupplierPlanReviewedNotification;
use App\Notifications\SupplierPlanReviewNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Support/ProcurementHelpers.php';

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->group        = group();
    $this->adminGuest   = createAdminGuest($this->group);
    $this->stocks       = createStocks($this->group);
    $this->stock        = $this->stocks[0];
    $this->orgStocks    = createOrgStocks($this->organisation, $this->stocks);
});

/**
 * The supplier's plan as if the forecast expected 120 units of its product from this organisation in about ten days.
 */
function expectOrderFromPlan(OrgSupplier $orgSupplier, int $supplierProductId): void
{
    app()->instance(GetSupplierPortalOrderPlan::class, new class ($orgSupplier->id, $supplierProductId) extends GetSupplierPortalOrderPlan {
        public function __construct(private readonly int $orgSupplierId, private readonly int $supplierProductId)
        {
        }

        public function orgSupplierEstimates(OrgSupplier $orgSupplier): Collection
        {
            if ($orgSupplier->id !== $this->orgSupplierId) {
                return collect();
            }

            return collect([$this->supplierProductId => [
                'supplier_product_id' => $this->supplierProductId,
                'org_supplier_id'     => $orgSupplier->id,
                'status'              => 'estimate',
                'reason'              => null,
                'flags'               => ['lead_time_estimated'],
                'order_on'            => now()->startOfDay()->addDays(10),
                'order_from'          => now()->startOfDay()->addDays(7),
                'order_to'            => now()->startOfDay()->addDays(14),
                'units_low'           => 90.0,
                'units'               => 120.0,
                'units_high'          => 150.0,
                'assumptions'         => ['lead_days' => 9, 'lead_is_default' => true, 'daily_usage_skos' => 1.5, 'held_skos' => 20.0, 'packed_in' => 10, 'shares' => 1, 'forecast_source' => 'ets', 'forecast_at' => now()->toDateString(), 'out_of_season' => false],
            ]]);
        }
    });
}

/**
 * @return array{0: OrgSupplier, 1: \App\Models\SupplyChain\SupplierProduct, 2: SupplierShareLink}
 */
function planReviewFixture(object $test): array
{
    [$orgSupplier, $supplierProduct] = independentOrgSupplierFixture($test);
    $orgSupplier->update(['buyer_user_id' => $test->adminGuest->getUser()->id]);
    $url  = StoreSupplierShareLink::make()->handle($orgSupplier->supplier, ['days' => 7])['url'];
    $link = SupplierShareLink::findLiveByToken(basename($url));
    expectOrderFromPlan($orgSupplier, $supplierProduct->id);

    return [$orgSupplier->fresh(), $supplierProduct, $link];
}

afterEach(function () {
    app()->forgetInstance(GetSupplierPortalOrderPlan::class);
});

test('INI-277 a supplier asks each organisation once for a buyer review, however often it clicks', function () {
    [$orgSupplier, , $link] = planReviewFixture($this);
    Notification::fake();

    $first  = RequestSupplierPortalPlanReview::make()->handle($link, now()->addDays(5)->toDateString(), 'Fabric must be ordered soon');
    $second = RequestSupplierPortalPlanReview::make()->handle($link, null, null);

    $review = SupplierPlanReview::where('org_supplier_id', $orgSupplier->id)->sole();
    expect($first)->toHaveCount(1)
        ->and($second)->toHaveCount(0)
        ->and($review->state)->toBe(SupplierPlanReviewStateEnum::AWAITING_REVIEW)
        ->and($review->request_note)->toBe('Fabric must be ordered soon')
        ->and($review->respond_by->toDateString())->toBe(now()->addDays(5)->toDateString());

    Notification::assertSentTo($this->adminGuest->getUser(), SupplierPlanReviewNotification::class);
    Notification::assertSentTimes(SupplierPlanReviewNotification::class, 1);
});

test('INI-277 publishing a review keeps the system estimate beside the answer, supersedes the version before and creates no purchase order', function () {
    [$orgSupplier, $supplierProduct, $link] = planReviewFixture($this);
    Notification::fake();
    RequestSupplierPortalPlanReview::make()->handle($link, null, null);
    $purchaseOrdersBefore = PurchaseOrder::where('parent_type', 'OrgSupplier')->where('parent_id', $orgSupplier->id)->count();
    $buyer                = $this->adminGuest->getUser();

    $first = StoreSupplierPlanVersion::make()->action($orgSupplier, ['decision' => 'reviewed', 'publish' => true], $buyer);
    $second = StoreSupplierPlanVersion::make()->action($orgSupplier, [
        'decision'       => 'reviewed',
        'next_review_on' => now()->addMonth()->toDateString(),
        'publish'        => true,
        'lines'          => [[
            'supplier_product_id' => $supplierProduct->id,
            'decision'            => 'amended',
            'units'               => 200,
            'order_from'          => now()->addDays(20)->toDateString(),
            'order_to'            => now()->addDays(30)->toDateString(),
            'supplier_feedback'   => 'We add the Christmas range',
            'internal_note'       => 'Kristy agreed with Tomas',
        ]],
    ], $buyer);

    $line = $second->lines()->sole();
    expect($first->fresh()->state)->toBe(SupplierPlanVersionStateEnum::SUPERSEDED)
        ->and($first->lines()->sole()->decision)->toBe(SupplierPlanLineDecisionEnum::ACCEPTED)
        ->and((float) $first->lines()->sole()->units)->toBe(120.0)
        ->and($second->state)->toBe(SupplierPlanVersionStateEnum::PUBLISHED)
        ->and($second->number)->toBe(2)
        ->and($line->decision)->toBe(SupplierPlanLineDecisionEnum::AMENDED)
        ->and((float) $line->estimate_units)->toBe(120.0)
        ->and((float) $line->units)->toBe(200.0)
        ->and($line->estimate_assumptions['lead_days'])->toBe(9)
        ->and($orgSupplier->planReview->fresh()->state)->toBe(SupplierPlanReviewStateEnum::REVIEWED)
        ->and($orgSupplier->planReview->fresh()->published_version_id)->toBe($second->id)
        ->and(PurchaseOrder::where('parent_type', 'OrgSupplier')->where('parent_id', $orgSupplier->id)->count())->toBe($purchaseOrdersBefore);

    $shown = GetSupplierPlanReviews::make()->reviewedLines($orgSupplier->supplier)->get($orgSupplier->id.'-'.$supplierProduct->id);
    expect($shown['planned_units'])->toBe(200)
        ->and($shown['feedback'])->toBe('We add the Christmas range')
        ->and($shown)->not->toHaveKey('internal_note')
        ->and($shown['previous'])->toMatchArray(['units' => 120, 'decision' => 'accepted']);

    expect(fn () => StoreSupplierPlanVersion::make()->action($orgSupplier, [
        'decision' => 'reviewed',
        'lines'    => [['supplier_product_id' => $supplierProduct->id, 'decision' => 'declined']],
    ], $buyer))->toThrow(ValidationException::class);
    expect(fn () => StoreSupplierPlanVersion::make()->action($orgSupplier, ['decision' => 'deferred', 'publish' => true], $buyer))->toThrow(ValidationException::class);
    expect(SupplierPlanVersion::where('supplier_plan_review_id', $second->supplier_plan_review_id)->where('state', SupplierPlanVersionStateEnum::PUBLISHED)->sole()->id)->toBe($second->id);
});

test('INI-277 a purchase order submitted after publishing is taken off the reviewed quantity, never counted twice', function () {
    [$orgSupplier, $supplierProduct] = planReviewFixture($this);
    Notification::fake();
    StoreSupplierPlanVersion::make()->action($orgSupplier, ['decision' => 'reviewed', 'publish' => true], $this->adminGuest->getUser());

    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, PurchaseOrder::factory()->definition());
    StorePurchaseOrderTransaction::make()->action($purchaseOrder, $supplierProduct->historicSupplierProduct, $this->orgStocks[0], ['quantity_ordered' => 50]);
    $purchaseOrder->updateQuietly(['submitted_at' => now()->addMinute()]);

    $shown = GetSupplierPlanReviews::make()->reviewedLines($orgSupplier->supplier)->get($orgSupplier->id.'-'.$supplierProduct->id);
    expect($shown['planned_units'])->toBe(120)
        ->and($shown['ordered_units'])->toBe(50)
        ->and($shown['remaining_units'])->toBe(70)
        ->and($shown['orders'][0]['reference'])->toBe($purchaseOrder->reference);
});

test('INI-277 a review request nobody answered escalates once to the people of the supplier page settings', function () {
    [$orgSupplier, , $link] = planReviewFixture($this);
    $staff = $this->adminGuest->getUser();
    $this->group->update(['settings' => array_replace_recursive($this->group->settings ?? [], ['supplier_portal' => ['planning_escalation' => ['days' => 3, 'user_ids' => [$staff->id]]]])]);
    Notification::fake();
    RequestSupplierPortalPlanReview::make()->handle($link, null, null);
    $review        = SupplierPlanReview::where('org_supplier_id', $orgSupplier->id)->sole();
    $countSent     = fn () => Notification::sent($staff, SupplierPlanReviewNotification::class, fn (SupplierPlanReviewNotification $notification) => $notification->review->is($review))->count();
    $requestCount  = $countSent();

    $this->travel(4)->days();
    EscalateOverdueSupplierPlanningNotes::run($this->group->fresh());
    EscalateOverdueSupplierPlanningNotes::run($this->group->fresh());

    expect($review->fresh()->data['escalated_for'])->toBe($review->requested_at->toIso8601String());
    expect($countSent() - $requestCount)->toBe(1);
});

test('INI-277 the supplier page lists the buyer and the purchasing contacts set on the organisation supplier', function () {
    [$orgSupplier] = planReviewFixture($this);
    $colleague     = StoreGuest::make()->action($this->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();
    $colleague->updateQuietly(['status' => true]);
    $orgSupplier->update(['purchasing_contact_user_ids' => [$colleague->id]]);
    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, PurchaseOrder::factory()->definition());
    $purchaseOrder->updateQuietly(['submitted_at' => now(), 'buyer_id' => null]);

    $contacts = GetSupplierPortalDetails::make()->purchasingContacts($orgSupplier->supplier)->pluck('user_id')->sort()->values()->all();
    expect($contacts)->toBe(collect([$this->adminGuest->getUser()->id, $colleague->id])->sort()->values()->all());
});

test('INI-277 the supplier reads the answer in the language it accepted our agreement in, else in the one of its country, never in the language of the buyer who published', function () {
    [$orgSupplier] = planReviewFixture($this);
    $supplier      = $orgSupplier->supplier;
    $supplier->address->updateQuietly(['country_code' => 'ID']);
    SupplierPortalContact::where('supplier_id', $supplier->id)->delete();
    SupplierPortalContact::create(['group_id' => $supplier->group_id, 'supplier_id' => $supplier->id, 'email' => 'supplier@example.com']);
    Notification::fake();

    app()->setLocale('sk');
    StoreSupplierPlanVersion::make()->action($orgSupplier, ['decision' => 'reviewed', 'publish' => true], $this->adminGuest->getUser());

    Notification::assertSentTo(
        new AnonymousNotifiable(),
        SupplierPlanReviewedNotification::class,
        fn (SupplierPlanReviewedNotification $notification) => $notification->locale === 'id' && str_contains($notification->title, 'telah meninjau rencana')
    );
    expect(app()->getLocale())->toBe('sk');

    foreach (['id' => 2, 'en' => 1] as $locale => $daysAgo) {
        $agreement = SupplierAgreementVersion::create(['group_id' => $supplier->group_id, 'version' => 280 - $daysAgo, 'title' => 'Agreement', 'body' => 'Text', 'state' => 'draft']);
        $this->travel(-$daysAgo)->days();
        AcceptSupplierAgreement::make()->handle($supplier, $agreement, ['supplier_legal_name' => 'Supplier', 'authorised_person' => 'Person', 'position' => 'Owner', 'locale' => $locale]);
        $this->travelBack();
    }
    Notification::fake();
    StoreSupplierPlanVersion::make()->action($orgSupplier, ['decision' => 'deferred', 'supplier_message' => 'Later', 'publish' => true], $this->adminGuest->getUser());

    Notification::assertSentTo(
        new AnonymousNotifiable(),
        SupplierPlanReviewedNotification::class,
        fn (SupplierPlanReviewedNotification $notification) => $notification->locale === 'en' && str_contains($notification->title, 'deferred its review of your plan for next orders')
    );
    app()->setLocale('en');
});
