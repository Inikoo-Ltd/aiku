<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\EInvoice;

use App\Actions\Accounting\Traits\AuthorizesAccountingEdit;
use App\Actions\OrgAction;
use App\Enums\Accounting\BankPayee\BankPayeeCategoryEnum;
use App\Models\Accounting\BankPayee;
use App\Models\Accounting\BankPayeeTaxId;
use App\Models\Accounting\ReceivedEInvoice;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Says who a received document is from as a vendor with a cost category, so it counts in the organisation's running
 * costs. Given once per supplier VAT number in the organisation: every document of this organisation with that number,
 * received before or after, gets the same vendor; other organisations keep their own. A vendor typed here is a payee
 * of this organisation's invoices only (key invoice:{organisation}:{name}): it never matches a bank line, so it never
 * changes how Bank outgoing or Profit and loss classify payments. Who may read the organisation's sensitive
 * information can instead pick a payee its banks paid; everyone else works only on stock documents and stock vendors.
 */
class SetReceivedEInvoiceVendor extends OrgAction
{
    use AuthorizesAccountingEdit;

    /**
     * Staff and customer refunds are people: never the vendor of an invoice.
     */
    public const array CATEGORIES = [
        BankPayeeCategoryEnum::SERVICES,
        BankPayeeCategoryEnum::OTHER,
        BankPayeeCategoryEnum::BANK_FEES,
        BankPayeeCategoryEnum::TAX,
        BankPayeeCategoryEnum::SUPPLIERS,
        BankPayeeCategoryEnum::OWN_COMPANIES,
    ];

    private ?User $user = null;

    public function handle(ReceivedEInvoice $receivedEInvoice, array $modelData): ReceivedEInvoice
    {
        return DB::transaction(function () use ($receivedEInvoice, $modelData) {
            $receivedEInvoice = ReceivedEInvoice::lockForUpdate()->findOrFail($receivedEInvoice->id);
            $organisation     = $receivedEInvoice->organisation;
            $taxId            = ResolveReceivedEInvoice::taxId($receivedEInvoice);

            if ($modelData['clear'] ?? false) {
                $payee = null;
            } elseif ($modelData['bank_payee_id'] ?? null) {
                $payee = BankPayee::where('group_id', $organisation->group_id)->find($modelData['bank_payee_id']);
                if (!$payee || !in_array($payee->category, self::CATEGORIES, true) || !self::canPick($payee, $organisation, $this->user)) {
                    throw ValidationException::withMessages(['bank_payee_id' => __('Choose a vendor')]);
                }
            } else {
                $name = trim((string) ($modelData['name'] ?? ''));
                $key  = BankPayee::normalise($name);
                if ($key === null) {
                    throw ValidationException::withMessages(['name' => __('Give the vendor a name')]);
                }
                if (!isset($modelData['category'])) {
                    throw ValidationException::withMessages(['category' => __('Choose what it is for')]);
                }
                $this->refuseTypedVendorOutsideStock($organisation, self::invoiceKey($organisation, $key), BankPayeeCategoryEnum::from($modelData['category']));
                $payee = BankPayee::updateOrCreate(
                    ['group_id' => $organisation->group_id, 'key' => self::invoiceKey($organisation, $key)],
                    ['name' => $name, 'category' => BankPayeeCategoryEnum::from($modelData['category']), 'source' => 'invoice', 'created_by' => $this->user?->id]
                );
            }

            if ($taxId) {
                if ($payee) {
                    BankPayeeTaxId::updateOrCreate(
                        ['organisation_id' => $organisation->id, 'tax_id' => $taxId],
                        ['group_id' => $organisation->group_id, 'bank_payee_id' => $payee->id, 'created_by' => $this->user?->id]
                    );
                } else {
                    BankPayeeTaxId::where('organisation_id', $organisation->id)->where('tax_id', $taxId)->delete();
                }
                $receivedEInvoice->update(['supplier_tax_id' => $taxId]);
            }

            ReceivedEInvoice::where('organisation_id', $organisation->id)
                ->where(fn ($query) => $taxId ? $query->where('supplier_tax_id', $taxId) : $query->where('id', $receivedEInvoice->id))
                ->update(['bank_payee_id' => $payee?->id]);

            return $receivedEInvoice->refresh();
        });
    }

    /**
     * Without the organisation's sensitive information a typed vendor is a stock vendor, and never one that already
     * exists as anything else: filing a landlord as a supplier would open every document filed under it.
     */
    private function refuseTypedVendorOutsideStock(Organisation $organisation, string $key, BankPayeeCategoryEnum $category): void
    {
        if (!$this->user || $this->user->canSeeSensitiveInformation($organisation)) {
            return;
        }

        if (!in_array($category, ReceivedEInvoice::STOCK_VENDOR_CATEGORIES, true)) {
            throw ValidationException::withMessages(['category' => __('Choose what it is for')]);
        }

        $existing = BankPayee::where('group_id', $organisation->group_id)->where('key', $key)->first();
        if ($existing && !in_array($existing->category, ReceivedEInvoice::STOCK_VENDOR_CATEGORIES, true)) {
            throw ValidationException::withMessages(['name' => __('Choose a vendor')]);
        }
    }

    public static function invoiceKey(Organisation $organisation, string $key): string
    {
        return "invoice:$organisation->id:$key";
    }

    /**
     * A vendor already given to this organisation's documents or typed here can be picked, and a payee this
     * organisation's banks paid only by who may read its sensitive information. Everyone else picks stock vendors only.
     */
    public static function canPick(BankPayee $payee, Organisation $organisation, ?User $user): bool
    {
        $seesSensitive = !$user || $user->canSeeSensitiveInformation($organisation);
        if (!$seesSensitive && !in_array($payee->category, ReceivedEInvoice::STOCK_VENDOR_CATEGORIES, true)) {
            return false;
        }

        if (!$user || str_starts_with($payee->key, "invoice:$organisation->id:")
            || ReceivedEInvoice::where('organisation_id', $organisation->id)->where('bank_payee_id', $payee->id)->exists()) {
            return true;
        }

        return $seesSensitive
            && DB::table('bank_transactions')->where('organisation_id', $organisation->id)->where('payee_key', $payee->key)->exists();
    }

    public function rules(): array
    {
        return [
            'clear'         => ['sometimes', 'boolean'],
            'bank_payee_id' => ['sometimes', 'nullable', 'integer'],
            'name'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'category'      => ['sometimes', 'nullable', Rule::in(array_map(fn (BankPayeeCategoryEnum $category) => $category->value, self::CATEGORIES))],
        ];
    }

    public function action(ReceivedEInvoice $receivedEInvoice, array $modelData): ReceivedEInvoice
    {
        $this->asAction = true;
        $this->initialisation($receivedEInvoice->organisation, $modelData);

        return $this->handle($receivedEInvoice, $this->validatedData);
    }

    public function asController(Organisation $organisation, ReceivedEInvoice $receivedEInvoice, ActionRequest $request): ReceivedEInvoice
    {
        $this->user = $request->user();
        $this->initialisation($organisation, $request);
        abort_unless($receivedEInvoice->organisation_id === $organisation->id, 404);
        abort_unless($receivedEInvoice->canBeReadBy($request->user()), 403);

        return $this->handle($receivedEInvoice, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, bank_payee_id: int|null}
     */
    public function jsonResponse(ReceivedEInvoice $receivedEInvoice): array
    {
        return ['id' => $receivedEInvoice->id, 'bank_payee_id' => $receivedEInvoice->bank_payee_id];
    }
}
