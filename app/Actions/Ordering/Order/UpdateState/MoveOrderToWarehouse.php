<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UpdateState;

use App\Actions\Dispatching\CrossDispatch\GetCrossDispatchCoverage;
use App\Actions\Dispatching\CrossDispatch\RaiseCrossDispatchDeliveryNote;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Dispatching\DeliveryNote\UpdateDeliveryNoteDeliveryAddress;
use App\Actions\Dispatching\DeliveryNote\UpdateState\CancelDeliveryNote;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchRefusalEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Catalogue\Product;
use App\Models\Ordering\Order;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class MoveOrderToWarehouse extends OrgAction
{
    use WithOrderingEditAuthorisation;

    private const array ADDRESS_FIELDS = ['address_line_1', 'address_line_2', 'sorting_code', 'postal_code', 'locality', 'dependent_locality', 'administrative_area', 'country_id'];

    private const array CARRIED_FIELDS = ['email', 'phone', 'company_name', 'contact_name', 'customer_notes', 'public_notes', 'internal_notes', 'private_warehouse_note', 'shipping_notes'];

    /**
     * INI-484. Staff send a whole order to another company's warehouse, or bring it back home: the note nobody has
     * touched is cancelled and a new one raised in one transaction, so a refusal leaves everything as it was. The note
     * and its lines are locked before they are checked, because cancelling takes no lock of its own. What staff changed
     * on the old note (address, contact, notes) goes onto the new one, and the customer gets no second confirmation.
     * Bringing it home works with the direction switched off, and is refused while a hold of its own
     * keeps it from home's warehouse: the order would ship from neither and lose what staff corrected on the note.
     *
     * @throws \Throwable
     */
    public function handle(Order $order, Organisation $target, ?User $user = null): DeliveryNote
    {
        $liveNotes = $this->liveNotes($order);
        $locks     = [];

        try {
            foreach ($liveNotes as $liveNote) {
                $lock = StoreShipment::lockFor($liveNote);
                if (!$lock->get()) {
                    throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::SHIPMENT_EXISTS->value]]);
                }
                $locks[] = $lock;
            }

            return $this->move($order, $target, $user, $liveNotes->pluck('id'));
        } finally {
            foreach ($locks as $lock) {
                $lock->release();
            }
        }
    }

    /**
     * @param  Collection<int, int>  $noteIds
     *
     * @throws \Throwable
     */
    private function move(Order $order, Organisation $target, ?User $user, Collection $noteIds): DeliveryNote
    {
        return DB::transaction(function () use ($order, $target, $user, $noteIds) {
            DeliveryNote::whereIn('id', $noteIds)->orderBy('id')->lockForUpdate()->get();
            DeliveryNoteItem::whereIn('delivery_note_id', $noteIds)->orderBy('id')->lockForUpdate()->get();
            $order = Order::lockForUpdate()->findOrFail($order->id);

            $notes   = $this->liveNotes($order);
            $refusal = $notes->pluck('id')->all() === $noteIds->all() ? $this->refusal($order, $notes) : CrossDispatchRefusalEnum::ORDER_STATE;
            if ($refusal) {
                throw ResolveCrossDispatch::refusal([['reason' => $refusal->value]]);
            }

            /** @var DeliveryNote|null $note */
            $note      = $notes->first();
            $goingHome = $target->id === $order->organisation_id;
            if ($note ? $note->organisation_id === $target->id : $goingHome) {
                throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::SAME_ORGANISATION->value]]);
            }

            if ($note) {
                CancelDeliveryNote::make()->action($note, $user);
                $order = Order::findOrFail($order->id);
            }

            if ($goingHome) {
                $newNote = SendOrderToWarehouse::make()->action($order, [], moved: true);
            } else {
                if ($order->at_gate_at) {
                    $order->update(['at_gate_at' => null]);
                }
                $newNote = RaiseCrossDispatchDeliveryNote::run($order, $target, (bool) $note);
            }

            if (!$newNote) {
                throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::ORDER_HELD->value]]);
            }

            if ($note) {
                $this->carryOver($note, $newNote);
            }

            return $newNote;
        });
    }

    /**
     * What the order page offers: where the order ships from when that is not home, and the warehouses that can take it
     * whole now. Null when no direction is switched on and the order is at home.
     *
     * @return array{ships_from: string|null, moves: list<array{name: string, home: bool, route: array{method: string, name: string, parameters: array<string, int>}}>, line_moves: list<array{name: string, transaction_ids: array<int, int>, lines: list<array{id: int, code: string, name: string, quantity: float}>, route: array{method: string, name: string, parameters: array<string, int>}}>}|null
     */
    public function options(Order $order): ?array
    {
        if (!ResolveCrossDispatch::shopTypeTakesPart($order->shop->type) || !in_array($order->state, [OrderStateEnum::SUBMITTED, OrderStateEnum::IN_WAREHOUSE], true)) {
            return null;
        }

        $notes = $this->liveNotes($order);
        /** @var DeliveryNote|null $crossNote */
        $crossNote = $notes->first(fn (DeliveryNote $note) => $note->isCrossDispatch());
        $moves     = [];
        if (!$this->refusal($order, $notes)) {
            $targets = Organisation::whereIn('id', array_keys(GetCrossDispatchCoverage::run($order)))
                ->where('id', '!=', $crossNote?->organisation_id ?? 0)
                ->orderBy('id')
                ->get()
                ->reject(fn (Organisation $organisation) => $notes->contains(fn (DeliveryNote $note) => $this->crossesForbiddenBorder($order->organisation_id, $organisation, $note->deliveryAddress?->country_code)))
                ->reject(fn (Organisation $organisation) => ResolveCrossDispatch::make()->shippingRefusal($order, $organisation));
            $moves = collect($crossNote ? [$order->organisation] : [])->concat($targets)->map(fn (Organisation $organisation) => [
                'name'  => $organisation->name,
                'home'  => $organisation->id === $order->organisation_id,
                'route' => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.order.state.move-to-warehouse',
                    'parameters' => ['order' => $order->id, 'organisation' => $organisation->id],
                ],
            ])->all();
        }

        $lineMoves = [];
        if (!$crossNote && $notes->isNotEmpty() && !MoveOrderLinesToOtherWarehouse::orderRefusal($order) && !$this->refusal($order, $notes)) {
            $directions = OrgPartner::where('organisation_id', $order->organisation_id)->get()->filter(fn (OrgPartner $orgPartner) => $orgPartner->isCrossDispatchEnabled());
            $lineMoves  = Organisation::whereIn('id', $directions->pluck('partner_id'))
                ->orderBy('id')
                ->get()
                ->reject(fn (Organisation $organisation) => $notes->contains(fn (DeliveryNote $note) => $this->crossesForbiddenBorder($order->organisation_id, $organisation, $note->deliveryAddress?->country_code)))
                ->map(fn (Organisation $organisation) => [
                    'name'            => $organisation->name,
                    'transaction_ids' => ResolveCrossDispatch::make()->movableLines($order, $organisation),
                    'route'           => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.state.move-lines-to-warehouse',
                        'parameters' => ['order' => $order->id, 'organisation' => $organisation->id],
                    ],
                ])
                ->filter(fn (array $move) => $move['transaction_ids'])
                ->values()
                ->all();

            $lines = DB::table('transactions')
                ->join('products', 'products.id', 'transactions.model_id')
                ->whereIn('transactions.id', collect($lineMoves)->pluck('transaction_ids')->flatten()->unique())
                ->orderBy('transactions.id')
                ->where('transactions.is_gift', false)
                ->get(['transactions.id', 'products.id as product_id', 'products.code', 'products.name', 'transactions.quantity_ordered', 'transactions.quantity_bonus'])
                ->keyBy('id');
            $images = Product::whereIn('id', $lines->pluck('product_id'))->get()->mapWithKeys(fn (Product $product) => [$product->id => $product->imageSources(48, 48)]);
            foreach ($lineMoves as $index => $lineMove) {
                $lineMoves[$index]['lines'] = collect($lineMove['transaction_ids'])->filter(fn (int $id) => $lines->has($id))->map(fn (int $id) => [
                    'id'              => $id,
                    'code'            => $lines[$id]->code,
                    'name'            => $lines[$id]->name,
                    'quantity'        => (float) $lines[$id]->quantity_ordered + (float) $lines[$id]->quantity_bonus,
                    'image_thumbnail' => $images[$lines[$id]->product_id] ?? null,
                ])->values()->all();
            }
            $lineMoves = array_values(array_filter($lineMoves, fn (array $lineMove) => $lineMove['lines']));
        }

        return $crossNote || $moves || $lineMoves ? ['ships_from' => $crossNote?->organisation->name, 'moves' => $moves, 'line_moves' => $lineMoves] : null;
    }

    /** @return Collection<int, DeliveryNote> */
    public function liveNotes(Order $order): Collection
    {
        return $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->orderBy('delivery_notes.id')->get();
    }

    /**
     * @param  Collection<int, DeliveryNote>  $notes
     */
    public function refusal(Order $order, Collection $notes): ?CrossDispatchRefusalEnum
    {
        /** @var DeliveryNote|null $note */
        $note = $notes->first();

        return match (true) {
            !ResolveCrossDispatch::shopTypeTakesPart($order->shop->type) => CrossDispatchRefusalEnum::SHOP_TYPE,
            $notes->contains(fn (DeliveryNote $note) => $note->type === DeliveryNoteTypeEnum::REPLACEMENT) => CrossDispatchRefusalEnum::REPLACEMENT,
            $notes->count() === 1 && !in_array($note->state, [DeliveryNoteStateEnum::UNASSIGNED, DeliveryNoteStateEnum::QUEUED], true) => CrossDispatchRefusalEnum::PICKED,
            $notes->count() > 1,
            $order->isLockedInAurora(),
            $order->state !== ($note ? OrderStateEnum::IN_WAREHOUSE : OrderStateEnum::SUBMITTED) => CrossDispatchRefusalEnum::ORDER_STATE,
            !$note && (Arr::has($order->data ?? [], SendOrderToWarehouse::OTHER_WAREHOUSE_HOLD) || SendOrderToWarehouse::make()->officeHoldReason($order)) => CrossDispatchRefusalEnum::ORDER_HELD,
            !$note => null,
            $note->pickings()->exists(),
            $note->deliveryNoteItems()->where(fn ($query) => $query->where('quantity_picked', '>', 0)->orWhere('quantity_waiting_warehouse', '>', 0)->orWhere('quantity_waiting_crm', '>', 0))->exists() => CrossDispatchRefusalEnum::PICKED,
            $note->shipments()->exists() => CrossDispatchRefusalEnum::SHIPMENT_EXISTS,
            default => null,
        };
    }

    /**
     * A correction made on the note alone is not on the order, so a note raised again from the order would ship to the
     * old address. The customs rule was checked on the order's address, so it is checked again on the one that ships.
     */
    public function carryOver(DeliveryNote $from, DeliveryNote $to): void
    {
        $address = fn (DeliveryNote $note) => Arr::only($note->deliveryAddress?->getAttributes() ?? [], self::ADDRESS_FIELDS);
        if ($from->deliveryAddress && $to->deliveryAddress && $address($from) != $address($to)) {
            UpdateDeliveryNoteDeliveryAddress::make()->handle($to, ['address' => $address($from)]);
            $to = $to->fresh();
        }

        if (
            $to->isCrossDispatch()
            && $this->crossesForbiddenBorder($to->shop->organisation_id, $to->organisation, $to->deliveryAddress?->country_code)
        ) {
            throw ResolveCrossDispatch::refusal([['reason' => CrossDispatchRefusalEnum::CUSTOMS_CROSSING->value]]);
        }

        $to->update($from->only(self::CARRIED_FIELDS));
    }

    private function crossesForbiddenBorder(int $orderingOrganisationId, Organisation $dispatcher, ?string $countryCode): bool
    {
        return ResolveCrossDispatch::crossesCustomsBorderBetween(ResolveCrossDispatch::warehouseCountryCode($dispatcher), $countryCode)
            && !ResolveCrossDispatch::direction($orderingOrganisationId, $dispatcher->id)?->crossDispatchSettings()['allow_customs_crossing'];
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, Organisation $organisation, ActionRequest $request): DeliveryNote
    {
        $this->initialisationFromShop($order->shop, $request);

        try {
            return $this->handle($order, $organisation, $request->user());
        } catch (ValidationException $exception) {
            $refusal = json_decode(Arr::first($exception->errors()['refusals'] ?? []) ?? '', true);

            throw ValidationException::withMessages(['cross_dispatch' => $this->plainReason(Arr::get($refusal, 'reason'))]);
        }
    }

    public function plainReason(?string $reason): string
    {
        return match ($reason) {
            'picked'            => __('The warehouse has already started this order.'),
            'shipment_exists'   => __('This order already has a shipping label.'),
            'order_held'        => __('This order is on hold.'),
            'not_enough_stock'  => __('There is not enough stock there.'),
            'same_organisation' => __('This order is already there.'),
            'customs_crossing'  => __('The delivery address is across a customs border from there.'),
            'shop_type'         => __('Orders of this shop can not be sent from there.'),
            'shipping_over_limit' => __('Shipping from there costs more than the limit allowed for the value of these goods.'),
            'no_carrier_rate'   => __('There is no carrier rate from there for this parcel, so the shipping limit can not be checked.'),
            'all_lines'         => __('These are all the lines of the order: move the whole order instead.'),
            'to_produce'        => __('A line is on the To Produce list here: it is being made for this order.'),
            'gift'              => __('Free gifts stay with the order.'),
            'channel_order'     => __('Orders from a sales channel or marketplace can not be sent in parts.'),
            'shipping_tbc'      => __('Enter the shipping agreed with the customer first.'),
            'paid_on_invoice'   => __('This order is paid when it is invoiced, so it can not be sent in parts.'),
            'nothing_to_dispatch' => __('There is nothing on this order to send from there.'),
            default             => __('This order can not be moved.'),
        };
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
