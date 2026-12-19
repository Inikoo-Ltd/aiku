<?php

namespace App\Actions\Dispatching\DeliveryNote\Json;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithReturnsAuthorisation;
use App\Actions\Search\WithTypesenseApi;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Http\Resources\Dispatching\DeliveryNote\DeliveryNotesForSelectResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Services\QueryBuilder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use Throwable;

class GetDeliveryNoteValidForReturn extends OrgAction
{
    use WithReturnsAuthorisation;
    use WithTypesenseApi;

    protected const int HITS_LIMIT = 30;

    protected const int MIN_TEXT_MATCH_LENGTH = 3;

    /**
     * What is written on a returned box is handwritten, partial or both, so the index arm
     * tolerates typos from five characters on while the SQL arm still catches fragments
     * ("0706" inside "GB550706") that an index can never reach. Neighbouring matches coming
     * along is fine: the operator confirms against the label.
     */
    public const array SEARCH_TUNING = [
        'typo_tokens_threshold' => 2,
        'min_len_1typo'         => 5,
        'min_len_2typo'         => 8,
        'num_typos'             => 2,
    ];

    public function handle(Warehouse $warehouse): Paginator
    {
        $term = request()->input('filter.global', '');
        $term = is_array($term) ? implode(' ', $term) : (string) $term;
        $ids  = $this->indexHits($term, $warehouse->organisation_id);

        $organisationId = $warehouse->organisation_id;

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) use ($ids, $organisationId) {

            $exactRefSearch = null;

            if (str_starts_with($value, 'ref:')) {
                $value = substr($value, 4);

                [$exactRefSearch, $value] = array_pad(
                    preg_split('/\s+/', $value, 2),
                    2,
                    ''
                );
            }

            $value = is_array($value) ? implode(' ', $value) : $value;

            if ($exactRefSearch) {
                $query->where('delivery_notes.reference', $exactRefSearch);
            }

            $query->where(function ($query) use ($value, $ids, $organisationId) {
                if ($ids) {
                    $query->whereIn('delivery_notes.id', $ids);
                }

                if (mb_strlen(trim($value)) >= self::MIN_TEXT_MATCH_LENGTH) {
                    $query->orWhereIn('delivery_notes.id', self::textMatches($value, $organisationId));
                }
            });
        });

        $query = QueryBuilder::for(DeliveryNote::class);
        $query->leftJoin('shops', 'delivery_notes.shop_id', '=', 'shops.id');
        $query->leftJoin('customers', 'delivery_notes.customer_id', '=', 'customers.id');

        $query->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED);
        $query->where('delivery_notes.organisation_id', $warehouse->organisation_id);
        $query->whereNotExists(function ($openReturns) {
            $openReturns->selectRaw('1')->from('return_delivery_notes')
                ->whereColumn('return_delivery_notes.delivery_note_id', 'delivery_notes.id')
                ->whereIn('return_delivery_notes.state', [ReturnDeliveryNoteStateEnum::RECEIVED, ReturnDeliveryNoteStateEnum::RETURNING])
                ->whereNull('return_delivery_notes.deleted_at');
        });
        $query->whereExists(function ($returnableItems) {
            $returnableItems->selectRaw('1')->from('delivery_note_items')
                ->whereColumn('delivery_note_items.delivery_note_id', 'delivery_notes.id')
                ->whereRaw('delivery_note_items.quantity_dispatched > coalesce(delivery_note_items.quantity_returned, 0)');
        });

        $query->where('shops.is_aiku', true);

        if ($ids) {
            $query->orderByRaw('array_position(ARRAY['.implode(',', $ids).']::bigint[], delivery_notes.id) NULLS LAST');
        }

        $selectColumns = [
            'delivery_notes.id',
            'delivery_notes.reference',
            'delivery_notes.date',
            'delivery_notes.slug',
            'delivery_notes.contact_name',
            'delivery_notes.company_name',
            'delivery_notes.tracking_number',
            'customers.name as customer_name',
            'customers.reference as customer_reference',
        ];

        return $query
            ->defaultSort('-delivery_notes.date')
            ->select($selectColumns)
            ->allowedFilters([$globalSearch])
            ->simplePaginate(QueryBuilder::recordsPerPage(null, tableName: request()->route()->getName()))
            ->withQueryString();
    }

    /**
     * Each source is matched on its own and only the matching ids meet the returnable checks:
     * filtering after joining every dispatched note to its items and address took 10-20 s.
     */
    public static function textMatches(string $value, int $organisationId): Builder
    {
        $dispatched = fn () => DeliveryNote::query()
            ->where('delivery_notes.organisation_id', $organisationId)
            ->where('delivery_notes.state', DeliveryNoteStateEnum::DISPATCHED);

        $byNote = $dispatched()->select('delivery_notes.id')
            ->where(fn ($query) => $query->whereWith('delivery_notes.reference', $value)
                ->orWhereWith('delivery_notes.tracking_number', $value)
                ->orWhereWith('delivery_notes.contact_name', $value)
                ->orWhereWith('delivery_notes.company_name', $value));

        $byCustomer = $dispatched()->select('delivery_notes.id')
            ->join('customers', 'customers.id', '=', 'delivery_notes.customer_id')
            ->where(fn ($query) => $query->whereWith('customers.reference', $value)
                ->orWhereWith('customers.name', $value)
                ->orWhereWith('customers.company_name', $value)
                ->orWhereWith('customers.contact_name', $value));

        $byAddress = $dispatched()->select('delivery_notes.id')
            ->join('addresses', 'addresses.id', '=', 'delivery_notes.address_id')
            ->where(fn ($query) => $query->whereWith('addresses.address_line_1', $value)
                ->orWhereWith('addresses.address_line_2', $value)
                ->orWhereWith('addresses.locality', $value)
                ->orWhereWith('addresses.postal_code', $value));

        $byOrder = Order::query()->select('delivery_note_order.delivery_note_id')
            ->join('delivery_note_order', 'delivery_note_order.order_id', '=', 'orders.id')
            ->where(fn ($query) => $query->whereWith('orders.reference', $value)
                ->orWhereWith('orders.customer_reference', $value)
                ->orWhereWith('orders.external_id', $value)
                ->orWhereWith('orders.tracking_number', $value));

        $byShipment = Shipment::query()->select('model_has_shipments.model_id')
            ->join('model_has_shipments', 'model_has_shipments.shipment_id', '=', 'shipments.id')
            ->where('model_has_shipments.model_type', (new DeliveryNote())->getMorphClass())
            ->where(fn ($query) => $query->whereWith('shipments.tracking', $value)
                ->orWhereWith('shipments.reference', $value));

        return $byNote->union($byCustomer)->union($byAddress)->union($byOrder)->union($byShipment);
    }

    /**
     * @return array<int, int>
     */
    public function indexHits(string $query, int $organisationId): array
    {
        if (config('scout.driver') !== 'typesense' || trim($query) === '') {
            return [];
        }

        try {
            $response = $this->typesenseClient()
                ->post($this->typesenseUrl().'/multi_search', ['searches' => [self::searchParameters($query, $organisationId)]])
                ->throw();

            if ($error = $response->json('results.0.error')) {
                logger()->warning("Typesense return delivery note search failed: $error");

                return [];
            }

            return array_values(array_unique(array_map('intval', Arr::pluck($response->json('results.0.hits', []), 'document.id'))));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function searchParameters(string $query, int $organisationId): array
    {
        return array_merge(
            [
                'collection'             => (new DeliveryNote())->searchableAs(),
                'q'                      => $query,
                'query_by'               => 'reference,tracking,order_references,customer_reference,company_name,contact_name,customer_name,address',
                'filter_by'              => 'organisation_id:='.$organisationId.' && state:='.DeliveryNoteStateEnum::DISPATCHED->value,
                'per_page'               => self::HITS_LIMIT,
                'page'                   => 1,
                'prioritize_exact_match' => true,
                'prefix'                 => true,
                'enable_synonyms'        => false,
                'enable_overrides'       => false,
            ],
            self::SEARCH_TUNING
        );
    }

    public function jsonResponse(Paginator $deliveryNotes): AnonymousResourceCollection
    {
        return DeliveryNotesForSelectResource::collection($deliveryNotes);
    }

    public function asController(Warehouse $warehouse, ActionRequest $request): Paginator
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($warehouse);
    }
}
