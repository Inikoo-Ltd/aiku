<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Iris\ProductionCalculator;

use App\Actions\Chat\ChatSession\SendChatMessage;
use App\Actions\Chat\ChatSession\StoreChatEvent;
use App\Actions\Chat\ChatSession\StoreOfflineMessage;
use App\Actions\IrisAction;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Events\BroadcastChatListEvent;
use App\Models\Chat\ChatLabel;
use App\Models\Chat\ChatSession;
use App\Models\CRM\WebUser;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;

/**
 * The own-brand enquiry form (HELP-5066) opens a conversation in the shop's customer service
 * inbox, as the website's leave-a-message form does, with the files attached. The estimate is
 * worked out again here from the calculator settings, never taken from the form, and goes to
 * staff as an internal note: the customer's own message never carries prices.
 */
class StoreIrisProductionEnquiry extends IrisAction
{
    public const array SELLS_THROUGH = ['online_shop', 'marketplaces', 'physical_shop', 'markets_fairs'];
    public const array FRAGRANCE = ['library', 'new'];
    public const array LABELS = ['plain', 'print_artwork', 'own'];
    public const array PACKAGING = ['own', 'own_supplier', 'aw_source'];
    public const string LABEL = 'Own-brand';

    /**
     * @return array{session: ChatSession, estimate: array<string, mixed>}
     */
    public function handle(Website $website, array $modelData, ?WebUser $webUser): array
    {
        $calculatorInput = [
            ...Arr::only($modelData, ['product_type', 'designs', 'pieces']),
            'is_new' => (bool) Arr::get($modelData, 'is_new', false) || Arr::get($modelData, 'fragrance') === 'new',
        ];
        $staffEstimate   = CalculateIrisProductionEstimate::make()->handle($website, $calculatorInput, true);
        $files           = Arr::pull($modelData, 'attachments', []);
        $details         = Arr::except($modelData, ['website_url']);

        $session = StoreOfflineMessage::make()->handle($website->shop, [
            'trusted_web_user_id' => $webUser?->id,
            'sender_type'         => $webUser ? ChatSenderTypeEnum::USER->value : ChatSenderTypeEnum::GUEST->value,
            'name'                => $details['contact_name'],
            'email'               => $details['email'],
            'message'             => $this->message($details, $staffEstimate),
            'attachments'         => $files,
            'language_id'         => $website->shop->language_id,
        ]);

        StoreChatEvent::make()->internalNote($session, $this->staffNote($staffEstimate));
        $label = ChatLabel::firstOrCreate(
            ['organisation_id' => $website->organisation_id, 'name' => self::LABEL],
            ['group_id' => $website->group_id, 'colour' => '#7c3aed']
        );
        $session->labels()->syncWithoutDetaching([$label->id => ['created_at' => now()]]);
        BroadcastChatListEvent::dispatch(null, $session);
        $metadata     = $session->metadata ?? [];
        $ownSubject   = blank($metadata['email_subject'] ?? null) || $metadata['email_subject'] === __('Your message to :shop', ['shop' => $website->shop->name]);
        $session->update(['metadata' => array_merge($metadata, [
            'production_enquiry' => Arr::except($details, ['is_new']),
        ], $ownSubject ? ['email_subject' => __('Own-brand enquiry: :business', ['business' => $details['business']])] : [])]);

        return [
            'session'  => $session,
            'estimate' => $webUser ? $staffEstimate : CalculateIrisProductionEstimate::make()->handle($website, $calculatorInput, false),
        ];
    }

    private function staffNote(array $estimate): string
    {
        $money = fn (float $amount) => Number::currency($amount, $estimate['currency_code']);

        $lines = [
            __('Own-brand enquiry: :level, :designs × :pieces :product', [
                'level'   => self::levelLabels()[$estimate['level']],
                'designs' => $estimate['designs'],
                'pieces'  => $estimate['pieces'],
                'product' => CalculateIrisProductionEstimate::productTypeLabels()[$estimate['product_type']],
            ]),
            __('Estimate (final price confirmed by the team)').': '.$money($estimate['estimate_low']).' – '.$money($estimate['estimate_high'])
                .($estimate['development_fee_total'] > 0 ? ' '.__('including development fee :fee, deducted from the first order', ['fee' => $money($estimate['development_fee_total'])]) : ''),
        ];

        if ($estimate['needs_bespoke_for_new']) {
            $lines[] = __('Asked for a new fragrance or mould below Fully bespoke (needs :pieces pieces per design).', ['pieces' => $estimate['bespoke_pieces_minimum']]);
        }

        return implode("\n", $lines);
    }

    private function message(array $details, array $estimate): string
    {
        $pick = fn (array $labels, ?string $value) => $value ? ($labels[$value] ?? $value) : '-';

        return implode("\n", [
            __('Own-brand enquiry'),
            '',
            __('1. About you'),
            __('Name').': '.$details['contact_name'],
            __('Business').': '.$details['business'],
            __('Email').': '.$details['email'],
            __('Country').': '.$details['country'],
            __('Sells through').': '.(implode(', ', array_map(fn ($value) => self::sellsThroughLabels()[$value], Arr::get($details, 'sells_through', []))) ?: '-'),
            '',
            __('2. What I want'),
            __('Level').': '.self::levelLabels()[$estimate['level']],
            __('Product').': '.CalculateIrisProductionEstimate::productTypeLabels()[$estimate['product_type']],
            __('Designs × pieces').': '.$estimate['designs'].' × '.$estimate['pieces'],
            __('New fragrance or mould').': '.($estimate['is_new'] ? __('Yes') : __('No')),
            '',
            __('3. The product'),
            __('Fragrance').': '.$pick(self::fragranceLabels(), Arr::get($details, 'fragrance')),
            __('Shape').': '.(Arr::get($details, 'shape') ?: '-'),
            __('Colour').': '.(Arr::get($details, 'colour') ?: '-'),
            __('Description').': '.(Arr::get($details, 'product_description') ?: '-'),
            '',
            __('4. Labels').': '.$pick(self::labelLabels(), Arr::get($details, 'labels')),
            __('5. Packaging').': '.$pick(self::packagingLabels(), Arr::get($details, 'packaging')),
            '',
            __('6. Timing and files'),
            __('Target launch date').': '.(Arr::get($details, 'launch_date') ?: '-'),
            __('Notes').': '.(Arr::get($details, 'notes') ?: '-'),
        ]);
    }

    public static function levelLabels(): array
    {
        return [
            CalculateIrisProductionEstimate::WHITE_LABEL => __('White label'),
            CalculateIrisProductionEstimate::LIBRARY     => __('Made from our library'),
            CalculateIrisProductionEstimate::BESPOKE     => __('Fully bespoke'),
        ];
    }

    public static function sellsThroughLabels(): array
    {
        return [
            'online_shop'   => __('Online shop'),
            'marketplaces'  => __('Marketplaces'),
            'physical_shop' => __('Physical shop'),
            'markets_fairs' => __('Markets / fairs'),
        ];
    }

    public static function fragranceLabels(): array
    {
        return ['library' => __('From the library'), 'new' => __('New fragrance')];
    }

    public static function labelLabels(): array
    {
        return [
            'plain'         => __('Plain labels from AW'),
            'print_artwork' => __('AW prints the customer\'s artwork'),
            'own'           => __('Customer supplies own labels'),
        ];
    }

    public static function packagingLabels(): array
    {
        return [
            'own'          => __('Customer supplies packaging'),
            'own_supplier' => __('Customer has a supplier'),
            'aw_source'    => __('AW to source packaging'),
        ];
    }

    public function rules(): array
    {
        return [
            ...CalculateIrisProductionEstimate::inputRules(),
            'contact_name'        => ['required', 'string', 'max:255'],
            'business'            => ['required', 'string', 'max:255'],
            'email'               => ['required', 'email', 'max:255'],
            'country'             => ['required', 'string', 'max:100'],
            'sells_through'       => ['sometimes', 'array'],
            'sells_through.*'     => ['string', Rule::in(self::SELLS_THROUGH)],
            'fragrance'           => ['sometimes', 'nullable', Rule::in(self::FRAGRANCE)],
            'shape'               => ['sometimes', 'nullable', 'string', 'max:255'],
            'colour'              => ['sometimes', 'nullable', 'string', 'max:255'],
            'product_description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'labels'              => ['required', Rule::in(self::LABELS)],
            'packaging'           => ['required', Rule::in(self::PACKAGING)],
            'launch_date'         => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes'               => ['sometimes', 'nullable', 'string', 'max:2000'],
            'attachments'         => ['sometimes', 'array', 'max:5'],
            'attachments.*'       => [File::types(SendChatMessage::ATTACHMENT_TYPES)->max(SendChatMessage::MAX_CUSTOMER_FILE_BYTES / 1024)],
            'website_url'         => ['prohibited'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'attachments.max'        => __('You can attach up to 5 files.'),
            'attachments.*'          => __('Files must be images, PDF, Word, Excel, CSV, ZIP or video, up to 10 MB each.'),
            'website_url.prohibited' => __('We could not send your enquiry. Please reload the page and try again.'),
        ];
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisation($request);

        if ($refusal = SendChatMessage::make()->customerUploadRefusal($request)) {
            abort($refusal['code'], $refusal['message']);
        }

        /** @var WebUser|null $webUser */
        $webUser = $this->signedInCustomerId() ? $request->user() : null;

        return $this->handle($this->website, $this->validatedData, $webUser);
    }

    /**
     * @param array{session: ChatSession, estimate: array<string, mixed>} $result
     */
    public function jsonResponse(array $result): array
    {
        return [
            'estimate' => $result['estimate'],
        ];
    }
}
