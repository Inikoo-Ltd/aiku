<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Jul 2025 11:35:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Portfolio;

use App\Actions\Dropshipping\Ebay\Product\UpdateEbayOffer;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyProductVariant;
use App\Actions\Dropshipping\Wix\Product\UpdateWixProduct;
use App\Actions\Dropshipping\WooCommerce\Product\UpdateWooProduct;
use App\Actions\Retina\Ebay\PublishRetinaEbayPortfolio;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Helpers\PlatformResponseFormatter;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Portfolio;
use App\Traits\SanitizeInputs;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateAndUploadRetinaPortfolioToCurrentChannel extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;
    use AsAction;
    use SanitizeInputs;

    private ?string $shopifyPriceRefusal = null;

    private ?string $wooPriceRefusal = null;

    public function handle(Portfolio $portfolio, array $modelData, $isDraft = false): void
    {
        $pricingType  = Arr::pull($modelData, 'pricing_type');
        $pricingValue = Arr::pull($modelData, 'pricing_value');

        if ($pricingType === 'not_follow') {
            data_set($modelData, 'settings.pricing.type', 'not_follow');
            data_set($modelData, 'settings.pricing.value', null);
            data_set($modelData, 'settings.pricing_opt_out', true);
        } elseif ($pricingType !== null && $pricingValue !== null) {
            $basePrice = $portfolio->item instanceof Product ? $portfolio->item->dropshippingBasePrice() : 0;

            $customerPrice = $pricingType === 'percent'
                ? round($basePrice * (1 + $pricingValue / 100), 2)
                : round($basePrice + $pricingValue, 2);

            if ($customerPrice <= 0) {
                throw ValidationException::withMessages([
                    'pricing_value' => __('This adjustment takes the price to zero or below.')
                ]);
            }

            data_set($modelData, 'customer_price', (string) $customerPrice);
            data_set($modelData, 'settings.pricing.type', $pricingType);
            data_set($modelData, 'settings.pricing.value', $pricingValue);
        }

        $setsPrice = Arr::has($modelData, 'customer_price');
        if ($setsPrice) {
            data_set($modelData, 'settings.pricing_opt_out', true);
        }

        $beforeSave = $portfolio->only(['customer_price', 'selling_price', 'margin', 'customer_product_name', 'customer_description', 'platform_handle', 'settings']);

        $portfolio = UpdatePortfolio::run($portfolio, $modelData);

        if ($isDraft && $portfolio->platform->type === PlatformTypeEnum::EBAY && Arr::get($portfolio->data, 'is_platform_draft')) {
            $this->updateEbayChannel($portfolio, $beforeSave, $setsPrice, publishDraft: false);
        } elseif (! $isDraft) {
            match ($portfolio->platform->type) {
                PlatformTypeEnum::EBAY => $this->updateEbayChannel($portfolio, $beforeSave, $setsPrice),
                PlatformTypeEnum::WOOCOMMERCE => $this->updateWooChannel($portfolio, $beforeSave, $setsPrice),
                PlatformTypeEnum::SHOPIFY => $this->updateShopifyChannel($portfolio, $beforeSave, $setsPrice),
                PlatformTypeEnum::WIX => UpdateWixProduct::run($portfolio, ...self::changedTexts($portfolio, $beforeSave)),
                default => null
            };
        }
    }

    /**
     * When eBay refuses the update the portfolio goes back to what it was, so My Products never shows a price eBay does not have.
     */
    public function updateEbayChannel(Portfolio $portfolio, array $beforeSave, bool $setsPrice = false, bool $publishDraft = true): void
    {
        if ($ebayError = UpdateEbayOffer::run($portfolio, withTitle: true, withPrice: $setsPrice)) {
            $portfolio->forceFill($beforeSave)->save();

            throw ValidationException::withMessages([
                'title' => __('eBay did not accept the change, so nothing was saved: :reason', ['reason' => $ebayError])
            ]);
        }

        if ($publishDraft && Arr::get($portfolio->data, 'is_platform_draft')) {
            $ebayError = PublishRetinaEbayPortfolio::run($portfolio)->upload_warning;
        }

        if ($ebayError) {
            throw ValidationException::withMessages([
                'title' => __('Saved, but eBay did not accept the change: :reason', ['reason' => $ebayError])
            ]);
        }
    }

    /**
     * Compared with what was saved before, not with wasChanged(): the variant update saves the portfolio again. The edit
     * dialog shows our text where the portfolio has none and always posts both texts back, reformatted by the editor and
     * the sanitizer, so a text counts as changed only when its words differ from what the dialog showed, and only the
     * text that changed is sent: a price edit never rewrites a title or description the merchant changed in Shopify.
     * Formatting alone (bold, links, lists) is not a change and is not sent. The price goes only when one was set, never
     * on a "Do not follow" save, which keeps the price the merchant has in Shopify.
     */
    public function updateShopifyChannel(Portfolio $portfolio, array $beforeSave, bool $setsPrice = false): void
    {
        [$titleChanged, $descriptionChanged] = self::changedTexts($portfolio, $beforeSave);

        [$priced, $priceMessage] = $setsPrice ? UpdateShopifyProductVariant::run($portfolio) : [true, ''];

        if ($portfolio->platform_product_id && ($titleChanged || $descriptionChanged)) {
            UpdateShopifyProduct::run($portfolio, $titleChanged, $descriptionChanged);
        }

        $this->shopifyPriceRefusal = !$priced && $portfolio->platform_product_id ? $priceMessage : null;
    }

    /**
     * Only what this save changed goes to the store: the price when a price was set (never on a "Do not follow" save,
     * which keeps the price the merchant set in WooCommerce), and a text only when its words changed.
     */
    public function updateWooChannel(Portfolio $portfolio, array $beforeSave, bool $setsPrice): void
    {
        [$titleChanged, $descriptionChanged] = self::changedTexts($portfolio, $beforeSave);

        $fields = array_keys(array_filter([
            'regular_price' => $setsPrice,
            'name'          => $titleChanged,
            'description'   => $descriptionChanged,
        ]));

        if (!$fields) {
            return;
        }

        $update = UpdateWooProduct::make();
        $update->handle($portfolio, $fields);

        $this->wooPriceRefusal = $update->priceRefusal;
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    public static function changedTexts(Portfolio $portfolio, array $beforeSave): array
    {
        $item = $portfolio->item;

        $shownName        = fn (?string $name) => $name ?? $item?->name ?? $portfolio->item_name ?? $portfolio->item_code;
        $shownDescription = fn (?string $description) => $description ?? $item?->description;

        return [
            self::readableText($shownName($portfolio->customer_product_name)) !== self::readableText($shownName(Arr::get($beforeSave, 'customer_product_name'))),
            self::readableText($shownDescription($portfolio->customer_description)) !== self::readableText($shownDescription(Arr::get($beforeSave, 'customer_description'))),
        ];
    }

    public static function readableText(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('>', '> ', (string) $html)), ENT_QUOTES | ENT_HTML5)));
    }

    public function rules(): array
    {
        return [
            'customer_product_name' => ['sometimes', 'string', 'max:255'],
            'customer_price' => ['sometimes', 'string', 'numeric', 'gt:0'],
            'customer_description' => ['sometimes', 'string', 'max:10000'],
            'pricing_type' => ['sometimes', 'required', Rule::in(['percent', 'fixed', 'not_follow'])],
            'pricing_value' => ['exclude_if:pricing_type,not_follow', 'required_with:pricing_type', 'numeric', 'gte:-100'],
        ];
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->setSanitizeFields([
            'title',
            'price',
        ]);
        $this->sanitizeInputs();
        $this->sanitizeHtml('description');

        $this->set('customer_product_name', $request->input('title'));
        if ($request->filled('price')) {
            $this->set('customer_price', (string) $request->input('price'));
        }
        $this->set('customer_description', $request->input('description'));
    }

    public function asController(Portfolio $portfolio, ActionRequest $request): void
    {
        $this->enableSanitize();
        $this->initialisation($request);
        $isUnlistedOnEbay = $portfolio->platform->type === PlatformTypeEnum::EBAY && !UpdateEbayOffer::isOnEbay($portfolio);
        $setsPrice = Arr::has($this->validatedData, 'customer_price') || Arr::has($this->validatedData, 'pricing_type');

        try {
            $this->handle($portfolio, $this->validatedData);
            $this->throwIfShopifyRefusedPrice();
        } catch (ValidationException $e) {
            if ($setsPrice) {
                self::recordPriceRefusal($portfolio, collect($e->errors())->flatten()->first());
            }

            throw $e;
        }

        if ($setsPrice) {
            self::recordPriceRefusal($portfolio, null);
        }

        if ($isUnlistedOnEbay) {
            throw ValidationException::withMessages([
                'title' => __('Saved, but not published: this product is not on eBay yet. Press Create new product to list it.')
            ]);
        }
    }

    /**
     * Prices the portfolio and sends it to the store, keeping the store's refusal on the portfolio (data.price_refusal),
     * where My Products shows it even on connected products, and clearing it once a later price is accepted.
     */
    public function updatePrice(Portfolio $portfolio, array $modelData, bool $isDraft = false): ?string
    {
        try {
            $this->handle($portfolio, $modelData, $isDraft);
            $this->throwIfShopifyRefusedPrice();
            $refusal = null;
        } catch (ValidationException $e) {
            $refusal = collect($e->errors())->flatten()->first();
        }

        if (!$isDraft) {
            self::recordPriceRefusal($portfolio, $refusal);
        }

        return $refusal;
    }

    /**
     * Kept apart from errors_response, which My Products hides on connected products because most of them still carry
     * an old upload error.
     */
    public static function recordPriceRefusal(Portfolio $portfolio, ?string $refusal): void
    {
        $portfolio->refresh();

        if (Arr::get($portfolio->data, 'price_refusal') === $refusal) {
            return;
        }

        $data = $portfolio->data ?? [];
        if ($refusal === null) {
            Arr::forget($data, 'price_refusal');
        } else {
            $data['price_refusal'] = $refusal;
        }

        $portfolio->update(['data' => $data]);
    }

    public function throwIfShopifyRefusedPrice(): void
    {
        if ($this->shopifyPriceRefusal !== null) {
            $refusal = PlatformResponseFormatter::make()->format($this->shopifyPriceRefusal);
            $reason  = implode('. ', array_filter([rtrim((string) $refusal['message'], '.'), $refusal['hint']])) ?: $this->shopifyPriceRefusal;

            throw ValidationException::withMessages([
                'price' => __('Saved, but Shopify did not accept the price: :reason', ['reason' => $reason])
            ]);
        }

        if ($this->wooPriceRefusal !== null) {
            throw ValidationException::withMessages([
                'price' => __('Saved, but the price was not sent to WooCommerce: :reason', ['reason' => $this->wooPriceRefusal])
            ]);
        }
    }

    public function asDraft(Portfolio $portfolio, ActionRequest $request): void
    {
        $this->enableSanitize();
        $this->initialisation($request);
        $this->handle($portfolio, $this->validatedData, true);
    }

    public string $commandSignature = 'UpdateAndUploadRetinaPortfolioToCurrentChannel {portfolio_id}';

    public function asCommand(Command $command): void
    {
        $portfolio = Portfolio::find($command->argument('portfolio_id'));

        $this->handle($portfolio, [
            'customer_price' => '999'
        ]);
    }
}
