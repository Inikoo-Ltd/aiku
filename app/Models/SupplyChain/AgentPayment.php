<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 09 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\SupplyChain;

use App\Enums\Procurement\PurchaseOrder\PurchaseOrderPaymentMethodEnum;
use App\Models\Accounting\BankTransaction;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Enums\SupplyChain\DepositRequest\DepositRequestItemKindEnum;
use App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Helpers\Media;
use App\Models\Helpers\Currency;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A line of an agent's ledger for one client organisation, in the agent's currency. Money in is a transfer the
 * client sends (optionally against a container, where it is taken off the container's invoice together with the
 * deposits applied to it) or a supplier's refund; money out is what the agent spends from the client's funds.
 * The client's wallet with the agent is the sum of the lines.
 *
 * @property int $id
 * @property int $group_id
 * @property int $agent_id
 * @property int $organisation_id
 * @property AgentPaymentTypeEnum $type
 * @property int|null $stock_delivery_id
 * @property int|null $purchase_order_id
 * @property int|null $supplier_id
 * @property string|null $original_amount
 * @property int|null $original_currency_id
 * @property int|null $deposit_request_id
 * @property int|null $org_stock_id the SKO a packaging line belongs to
 * @property bool $needs_review
 * @property string|null $review_reason
 * @property array<string, mixed> $data
 * @property \Illuminate\Support\Carbon|null $date
 * @property string $amount
 * @property int $currency_id
 * @property string|null $reference
 * @property string|null $notes
 * @property PurchaseOrderPaymentMethodEnum|null $method
 * @property int|null $media_id
 * @property int|null $bank_transaction_id the client's bank line this transfer was matched to, standing as its bank statement
 * @property int|null $created_by
 */
class AgentPayment extends Model implements Auditable
{
    use InGroup;
    use SoftDeletes;
    use HasHistory;

    protected array $auditInclude = [
        'amount',
        'type',
        'date',
        'method',
        'reference',
        'notes',
    ];

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function transformAudit(array $data): array
    {
        $typeLabels   = AgentPaymentTypeEnum::labels();
        $methodLabels = PurchaseOrderPaymentMethodEnum::labels();
        $humanise     = fn (string $key, mixed $value): mixed => match ($key) {
            'type'   => $typeLabels[$value instanceof \BackedEnum ? $value->value : $value] ?? $value,
            'method' => $value ? ($methodLabels[$value instanceof \BackedEnum ? $value->value : $value] ?? $value) : $value,
            'date'   => $value ? Carbon::parse($value)->format('j M Y') : $value,
            default  => $value,
        };

        foreach (['old_values', 'new_values'] as $side) {
            $values = [];
            foreach ($this->auditInclude as $key) {
                if (array_key_exists($key, $data[$side] ?? [])) {
                    $values[$key] = $humanise($key, $data[$side][$key]);
                }
            }
            $data[$side] = $values;
        }

        if (($data['event'] ?? null) === 'created') {
            unset($data['new_values']['type'], $data['new_values']['reference']);
        }

        return $data;
    }

    public function generateTags(): array
    {
        return ['procurement'];
    }

    protected $guarded = [];

    protected $attributes = [
        'data' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'date'   => 'date',
            'type'         => AgentPaymentTypeEnum::class,
            'needs_review' => 'boolean',
            'data'         => 'array',
            'method' => PurchaseOrderPaymentMethodEnum::class,
        ];
    }

    public const string RECORDED_BY_CLIENT = 'client';

    public const int MONEY_REQUEST_TRANSFER_DAYS = 3;

    public const string NOT_PAID_YET = 'not_paid_yet';

    /**
     * When a transfer the client sent against a money request should reach the agent's bank.
     */
    public function expectedArrival(): ?Carbon
    {
        if ($this->deposit_request_id === null || $this->type !== AgentPaymentTypeEnum::TRANSFER_RECEIVED) {
            return null;
        }

        return $this->date?->copy()->addDays(self::MONEY_REQUEST_TRANSFER_DAYS);
    }

    /**
     * A line copied from the agent's sheet before it was paid: it stays out of the client's balance until it gets a date.
     */
    public function isNotPaidYet(): bool
    {
        return $this->date === null && (bool) ($this->data[self::NOT_PAID_YET] ?? false);
    }

    /**
     * Leaves out the lines that are not paid yet, as the client's balance does.
     */
    public static function countedInBalance(Builder $query): void
    {
        $query->where(fn ($query) => $query->whereNotNull('agent_payments.date')
            ->orWhereRaw("coalesce(agent_payments.data->>'".self::NOT_PAID_YET."', 'false') <> 'true'"));
    }

    /**
     * What the history of its purchase order keeps when this payment leaves it.
     *
     * @return array{payment_id: int, type: string, date: string|null, amount: string, reference: string|null, media_id: int|null}
     */
    public function auditSummary(): array
    {
        return [
            'payment_id' => $this->id,
            'type'       => $this->type->value,
            'date'       => $this->date?->toDateString(),
            'amount'     => $this->amount,
            'reference'  => $this->reference,
            'media_id'   => $this->media_id,
        ];
    }

    /**
     * A payment the client recorded itself, against a container or a money request: only the client removes it.
     */
    public function isRecordedByClient(): bool
    {
        return ($this->data['recorded_by'] ?? null) === self::RECORDED_BY_CLIENT;
    }

    /**
     * Whether a money request not cancelled or rejected asks the client for this line: as an expense of its own, or,
     * for a charge on a container, through the container's shipment line. Such a line keeps its type, order,
     * container and existence, or the client would be asked for it again or never credited.
     */
    public function isAskedForInMoneyRequest(): bool
    {
        return in_array($this->id, self::idsAskedForInMoneyRequest([$this]), true);
    }

    /**
     * @param  iterable<self>  $agentPayments
     *
     * @return list<int>
     */
    public static function idsAskedForInMoneyRequest(iterable $agentPayments): array
    {
        $agentPayments = collect($agentPayments);
        if ($agentPayments->isEmpty()) {
            return [];
        }

        $liveItems = fn () => DB::table('deposit_request_items')
            ->join('deposit_requests', 'deposit_requests.id', 'deposit_request_items.deposit_request_id')
            ->whereNotIn('deposit_requests.state', [DepositRequestStateEnum::CANCELLED->value, DepositRequestStateEnum::REJECTED->value]);

        $requestedIds = $liveItems()
            ->whereIn('deposit_request_items.agent_payment_id', $agentPayments->pluck('id')->all())
            ->pluck('deposit_request_items.agent_payment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $isContainerCharge   = fn (self $agentPayment): bool => $agentPayment->stock_delivery_id !== null && $agentPayment->type->isCharge();
        $charges             = $agentPayments->filter($isContainerCharge);
        $requestedContainers = $charges->isEmpty() ? [] : $liveItems()
            ->where('deposit_request_items.kind', DepositRequestItemKindEnum::SHIPMENT->value)
            ->whereIn('deposit_request_items.stock_delivery_id', $charges->pluck('stock_delivery_id')->unique()->all())
            ->pluck('deposit_request_items.stock_delivery_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $agentPayments
            ->filter(fn (self $agentPayment) => in_array($agentPayment->id, $requestedIds, true)
                || ($isContainerCharge($agentPayment) && in_array((int) $agentPayment->stock_delivery_id, $requestedContainers, true)))
            ->pluck('id')
            ->values()
            ->all();
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function stockDelivery(): BelongsTo
    {
        return $this->belongsTo(StockDelivery::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function orgStock(): BelongsTo
    {
        return $this->belongsTo(OrgStock::class);
    }

    public function depositRequest(): BelongsTo
    {
        return $this->belongsTo(DepositRequest::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function originalCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'original_currency_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function bankStatement(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }
}
