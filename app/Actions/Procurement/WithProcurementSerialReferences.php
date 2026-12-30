<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026 14:10:00 British Summer Time, Sheffield, UK
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement;

use App\Actions\Helpers\SerialReference\GetSerialReference;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Helpers\SerialReference;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;

trait WithProcurementSerialReferences
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function procurementSerialReferenceRules(): array
    {
        $rules = [];
        foreach ([SerialReferenceModelEnum::PURCHASE_ORDER, SerialReferenceModelEnum::STOCK_DELIVERY] as $model) {
            $rules[$model->value.'_reference_format'] = ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]*%\d*d[A-Za-z0-9_-]*$/'];
            $rules[$model->value.'_last_number']      = ['sometimes', 'required', 'integer', 'min:0'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $modelData
     * @return array<string, mixed>
     */
    protected function updateProcurementSerialReferences(OrgSupplier|OrgAgent $parent, array $modelData): array
    {
        foreach ([SerialReferenceModelEnum::PURCHASE_ORDER, SerialReferenceModelEnum::STOCK_DELIVERY] as $model) {
            $modelData = $this->updateProcurementSerialReference($parent, $model, $modelData);
        }

        return $modelData;
    }

    /**
     * @param  array<string, mixed>  $modelData
     * @return array<string, mixed>
     */
    private function updateProcurementSerialReference(OrgSupplier|OrgAgent $parent, SerialReferenceModelEnum $model, array $modelData): array
    {
        $formatField     = $model->value.'_reference_format';
        $lastNumberField = $model->value.'_last_number';
        $hasFormat       = Arr::has($modelData, $formatField);
        $hasLastNumber   = Arr::has($modelData, $lastNumberField);
        $format          = Arr::pull($modelData, $formatField);
        $lastNumber      = Arr::pull($modelData, $lastNumberField);

        if ($hasFormat && !$format) {
            $parent->serialReferences()->where('model', $model)->delete();

            return $modelData;
        }

        if (!$hasFormat && !$hasLastNumber) {
            return $modelData;
        }

        $serialReference = $this->parentSerialReference($parent, $model) ?? $parent->serialReferences()->make([
            'model'           => $model,
            'organisation_id' => $parent->organisation_id,
            'format'          => $this->defaultSerialReference($parent, $model)->format,
        ]);

        if ($hasFormat) {
            $serialReference->format = $format;
        }
        if ($hasLastNumber) {
            $serialReference->serial = $lastNumber;
        }
        $serialReference->save();

        return $modelData;
    }

    public function nextPurchaseOrderReference(OrgSupplier|OrgAgent|OrgPartner $parent): string
    {
        return $this->nextProcurementReference($parent, SerialReferenceModelEnum::PURCHASE_ORDER);
    }

    public function nextStockDeliveryReference(OrgSupplier|OrgAgent|OrgPartner $parent): string
    {
        return $this->nextProcurementReference($parent, SerialReferenceModelEnum::STOCK_DELIVERY);
    }

    public function newProcurementReference(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): string
    {
        if (!$this->parentSerialReference($parent, $model) && $this->isNumberedBySupplier($parent, $model)) {
            $this->supplierSerialReference($parent)->save();
        }

        $serialReference = $this->parentSerialReference($parent, $model);
        $container       = $serialReference ? $parent : $parent->organisation;
        $suffix          = $this->organisationSuffix($parent, $model, $serialReference);

        do {
            $reference = GetSerialReference::run(container: $container, modelType: $model).$suffix;
        } while ($this->procurementReferenceIsUsed($parent, $model, $reference));

        return $reference;
    }

    /**
     * A new number from the agent's series that no order and no group of orders (AWIndo-248-UK-SA, AWIndo-241_UK_NS) uses.
     */
    protected function newPurchaseOrderMainNumber(OrgAgent $orgAgent): string
    {
        do {
            $mainNumber = $this->newProcurementReference($orgAgent, SerialReferenceModelEnum::PURCHASE_ORDER);
            $isShared   = PurchaseOrder::withTrashed()
                ->where('organisation_id', $orgAgent->organisation_id)
                ->whereRaw("starts_with(translate(lower(reference), '_ ', '--'), ?)", [strtr(mb_strtolower($mainNumber), '_ ', '--').'-'])
                ->exists();
        } while ($isShared);

        return $mainNumber;
    }

    protected function isAutomaticPurchaseOrderReference(OrgAgent $orgAgent, string $reference): bool
    {
        return preg_match('/^'.$this->purchaseOrderNumberPattern($orgAgent).'$/i', $reference) === 1;
    }

    /**
     * AWIndo-241-UK for AWIndo-241-UK-WDI and for the hand typed AWIndo-241_UK_NS, null for an order without a supplier code.
     */
    protected function mainNumberOfPurchaseOrderReference(OrgAgent $orgAgent, string $reference): ?string
    {
        if (!preg_match('/^'.$this->purchaseOrderNumberPattern($orgAgent).'[-_].*[a-z0-9]/i', $reference, $matches)) {
            return null;
        }

        return sprintf($this->purchaseOrderSerialReference($orgAgent)->format, (int) $matches[1]).$this->purchaseOrderNumberSuffix($orgAgent);
    }

    private function purchaseOrderNumberPattern(OrgAgent $orgAgent): string
    {
        $numbering = $this->purchaseOrderSerialReference($orgAgent)->format.$this->purchaseOrderNumberSuffix($orgAgent);
        [$before, $after] = preg_split('/%\d*d/', $numbering, 2);
        $anySeparator     = fn (string $text) => preg_replace('/\\\\-|_/', '[-_]', preg_quote($text, '/'));

        return $anySeparator($before).'(\d+)'.$anySeparator($after);
    }

    private function purchaseOrderSerialReference(OrgAgent $orgAgent): SerialReference
    {
        return $this->parentSerialReference($orgAgent, SerialReferenceModelEnum::PURCHASE_ORDER) ?? $this->defaultSerialReference($orgAgent, SerialReferenceModelEnum::PURCHASE_ORDER);
    }

    private function purchaseOrderNumberSuffix(OrgAgent $orgAgent): string
    {
        return $this->organisationSuffix($orgAgent, SerialReferenceModelEnum::PURCHASE_ORDER, $this->parentSerialReference($orgAgent, SerialReferenceModelEnum::PURCHASE_ORDER))
            .(app()->environment('staging') ? '-test' : '');
    }

    private function nextProcurementReference(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): string
    {
        $parentSerialReference = $this->parentSerialReference($parent, $model);
        $serialReference       = $parentSerialReference ?? $this->defaultSerialReference($parent, $model);
        $suffix                = $this->organisationSuffix($parent, $model, $this->isNumberedBySupplier($parent, $model) ? $serialReference : $parentSerialReference);

        $serial = $serialReference->serial;
        do {
            $reference = sprintf($serialReference->format, ++$serial).$suffix;
        } while ($this->procurementReferenceIsUsed($parent, $model, $reference));

        return $reference;
    }

    /**
     * The agent, and a supplier without an agent, see every organisation's orders side by side, so a format that ends at the number
     * (AWIndia%05d, PP-%04d) gets the organisation code (AWIndia00095-ES, PP-0014-ES).
     */
    private function organisationSuffix(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model, ?SerialReference $serialReference): string
    {
        $isNumberedAcrossOrganisations = $parent instanceof OrgAgent || $this->isNumberedBySupplier($parent, $model);

        if (!$isNumberedAcrossOrganisations || $model !== SerialReferenceModelEnum::PURCHASE_ORDER || !$serialReference || !preg_match('/%\d*d$/', $serialReference->format)) {
            return '';
        }

        return '-'.$this->organisationReferenceLabel($parent->organisation);
    }

    /**
     * Ancient Wisdom (GB) orders read UK, as the agents' own formats (AWIndo-%03d-UK) and the old Aurora references (PP-019_UK) do.
     */
    private function organisationReferenceLabel(Organisation $organisation): string
    {
        $code = strtoupper($this->referenceSafe($organisation->code));

        return $organisation->country?->code === 'GB' && $code !== 'AROMA' ? 'UK' : $code;
    }

    private function procurementReferenceIsUsed(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model, string $reference): bool
    {
        if ($model === SerialReferenceModelEnum::STOCK_DELIVERY) {
            return StockDelivery::query()->where('organisation_id', $parent->organisation_id)->where('reference', $reference)->exists();
        }

        return PurchaseOrder::withTrashed()
            ->where('organisation_id', $parent->organisation_id)
            ->where(fn ($query) => $query->where('reference', $reference)->orWhere('agent_order_reference', $reference))
            ->exists();
    }

    private function parentSerialReference(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): ?SerialReference
    {
        if ($parent instanceof OrgPartner) {
            return null;
        }

        return $parent->serialReferences()->where('model', $model)->first();
    }

    private function defaultSerialReference(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): SerialReference
    {
        return $this->isNumberedBySupplier($parent, $model) ? $this->supplierSerialReference($parent) : $this->organisationSerialReference($parent, $model);
    }

    private function isNumberedBySupplier(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): bool
    {
        return $parent instanceof OrgSupplier && !$parent->org_agent_id && $model === SerialReferenceModelEnum::PURCHASE_ORDER;
    }

    /**
     * SUPPLIERCODE-0001, carrying on from the supplier's last Aurora number (BrowFarm-003 is followed by Browfarm-0004).
     */
    private function supplierSerialReference(OrgSupplier $orgSupplier): SerialReference
    {
        $auroraPurchaseOrders = $orgSupplier->purchaseOrders()->withTrashed()->whereNotNull('source_id');

        $lastAuroraReference = (clone $auroraPurchaseOrders)->orderByDesc('created_at')->orderByDesc('id')->value('reference');

        $lastAuroraNumber = preg_match('/(\d+)\D*$/', (string) $lastAuroraReference, $matches) ? (int) $matches[1] : null;

        $serial = $lastAuroraNumber !== null && $lastAuroraNumber <= 9999 ? $lastAuroraNumber : $auroraPurchaseOrders->count();

        return $orgSupplier->serialReferences()->make([
            'model'           => SerialReferenceModelEnum::PURCHASE_ORDER,
            'organisation_id' => $orgSupplier->organisation_id,
            'format'          => $this->referenceSafe($orgSupplier->supplier()->withTrashed()->value('code')).'-%04d',
            'serial'          => $serial,
        ]);
    }

    private function referenceSafe(?string $text): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $text);
    }

    private function organisationSerialReference(OrgSupplier|OrgAgent|OrgPartner $parent, SerialReferenceModelEnum $model): SerialReference
    {
        return $parent->organisation->serialReferences()->where('model', $model)->firstOrFail();
    }

    /**
     * @param  array{name: string, parameters: mixed}  $updateRoute
     * @return array<int, array<string, mixed>>
     */
    protected function procurementSerialReferenceSections(OrgSupplier|OrgAgent $parent, array $updateRoute): array
    {
        return [
            $this->procurementSerialReferenceSection(
                $parent,
                SerialReferenceModelEnum::PURCHASE_ORDER,
                $updateRoute,
                __('Purchase order numbers'),
                __('Order number format'),
                __('Last order number'),
                __('Next order number'),
                'Camacho-%04d_UK'
            ),
            $this->procurementSerialReferenceSection(
                $parent,
                SerialReferenceModelEnum::STOCK_DELIVERY,
                $updateRoute,
                __('Stock delivery numbers'),
                __('Delivery number format'),
                __('Last delivery number'),
                __('Next delivery number'),
                'Camacho-D%04d_UK'
            ),
        ];
    }

    /**
     * @param  array{name: string, parameters: mixed}  $updateRoute
     * @return array<string, mixed>
     */
    private function procurementSerialReferenceSection(
        OrgSupplier|OrgAgent $parent,
        SerialReferenceModelEnum $model,
        array $updateRoute,
        string $title,
        string $formatLabel,
        string $lastNumberLabel,
        string $nextLabel,
        string $example
    ): array {
        $serialReference = $this->parentSerialReference($parent, $model);

        return [
            'label'  => $title,
            'title'  => $title,
            'icon'   => 'fal fa-hashtag',
            'fields' => [
                $model->value.'_reference_format' => [
                    'type'               => 'input',
                    'label'              => $formatLabel,
                    'information'        => __('Put %04d where the number goes, e.g. :example. Only letters, numbers, - and _. Leave empty for the default numbering.', ['example' => $example]),
                    'value'              => $serialReference?->format,
                    'updateRoute'        => $updateRoute,
                    'revisit_after_save' => true,
                ],
                $model->value.'_last_number' => [
                    'type'               => 'input',
                    'label'              => $lastNumberLabel,
                    'information'        => $nextLabel.': '.$this->nextProcurementReference($parent, $model),
                    'value'              => $serialReference?->serial,
                    'options'            => ['inputType' => 'number'],
                    'updateRoute'        => $updateRoute,
                    'revisit_after_save' => true,
                ],
            ],
        ];
    }
}
