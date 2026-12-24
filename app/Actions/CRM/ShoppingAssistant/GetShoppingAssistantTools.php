<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 11 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\ShoppingAssistant;

use App\Actions\Catalogue\Search\SearchCatalogueByMeaning;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\CRM\RangeAdvisor\GetChristmasBestSellers;
use App\Actions\CRM\RangeAdvisor\GetCustomerRangeGaps;
use App\Actions\CRM\RangeAdvisor\GetSegmentBestSellers;
use App\Actions\CRM\RangeAdvisor\RebuildRangeAdvisorSales;
use App\Actions\CRM\RangeAdvisor\WithRecommendableProducts;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\CRM\Customer\CustomerShopTypeEnum;
use App\Actions\Iris\Basket\StoreEcomBasketTransactions;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimForm;
use App\Actions\CRM\CustomerClaim\RejectCustomerClaim;
use App\Enums\CRM\CustomerClaim\CustomerClaimKindEnum;
use App\Enums\CRM\CustomerClaim\CustomerClaimStateEnum;
use App\Actions\Tasks\GetAikuAssistant;
use App\Actions\Tasks\StoreStaffTask;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Models\Tasks\StaffTask;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Goods\TradeUnit\TradeAttachmentScopeEnum;
use App\Helpers\NaturalLanguage;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\CRM\Customer\CustomerShopTypeSourceEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantAnswerKindEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantConversationStatusEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantEventTypeEnum;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantHandOverReasonEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Actions\Dispatching\Capacity\GetWarehouseCapacity;
use App\Actions\Dispatching\Capacity\IsWarehouseOverCapacity;
use App\Actions\Ordering\Order\UpdateOrderPremiumDispatch;
use App\Enums\CRM\ShoppingAssistant\ShoppingAssistantEntryPointEnum;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Chat\ChatKnowledgeEntry;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Enums\Comms\Mailshot\MailshotTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Models\Comms\Mailshot;
use App\Models\Comms\Outbox;
use App\Models\Comms\MailshotRecipient;
use Illuminate\Support\Str;
use App\Models\CRM\Customer;
use App\Models\CRM\CustomerClaim\CustomerClaim;
use App\Models\CRM\ShoppingAssistant\ShoppingAssistantConversation;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Web\Website;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Country;
use App\Models\Helpers\Address;
use App\Models\Helpers\TaxCategory;
use App\Actions\Helpers\TaxCategory\GetTaxCategory;
use App\Enums\Helpers\TaxCategories\TaxCategoryTypeEnum;
use App\Models\Discounts\Offer;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Helpers\DimensionsFormatter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Locale;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The tools the shopping assistant model may call, and their executor.
 *
 * What the model sees of a product is only its id, name, family name and id and a reason code (plus
 * the month it was last ordered, for the customer's own forgotten products). family_information
 * adds the family's own website description, so a question about a range is answered from our
 * text, and names that family so the answer can link to its page. Never codes or names of
 * other customers, buyer counts, revenue, segment sizes, prices, discounts or stock figures: the
 * payload is built field by field, never from the model's attributes.
 *
 * Every product a tool returns is live, in stock, priced and visible to the customer. search_products
 * also names, apart and without ids, the products asked for that are out of stock, so the customer
 * hears "out of stock" rather than "not found"; they can never be presented. A code typed for a product
 * we no longer sell names that product apart, without an id, and the meaning search runs on its name
 * instead of the code, so the alternatives are like the old product rather than a guess from the code.
 *
 * The best-seller tools take an optional kind of product ("soap"): only best sellers among the close
 * matches of a meaning search for it are kept, so "your best-selling soaps" is answerable.
 * present_products is never executed: AskShoppingAssistant reads its arguments as the final answer.
 *
 * add_to_basket puts one of each product in the customer's basket, only products already shown in
 * this conversation, or found by a tool in the same turn, and not yet in the basket, through the storefront's own bulk add, so stock,
 * visibility and order limits are checked the same way. clear_conversation hides the conversation
 * from the customer for good; the record stays for staff.
 *
 * better_price_options and big_order_lead serve a customer who wants a better price. The first
 * adds sentences written here: the customer's Gold Reward membership and until when, how to get it,
 * a member-price amnesty running in the shop, and the order size from which our team calls to talk
 * about terms. The second saves a planned order of at least that size as a lead for the
 * organisation's customer services team (StoreShoppingAssistantSalesLead); the model never sees the
 * threshold and never promises a discount.
 *
 * products_on_offer lists the products whose card discount is a sale running now (a category-offers
 * campaign such as Black Friday, never member prices), optionally of one kind; the model never gets a
 * sale name or a percentage.
 *
 * search_products with made_in lists the products made in one country (country of origin on the
 * product record), product_details adds each product's size, and shop_promotions says whether the
 * shop's free gift and sales run now or the day they ended: dates and sizes are lines written here.
 *
 * product_documents gives one product's public documents (SDS, IFRA, allergen declaration...) as
 * download links under the reply, and its CPNP number and ingredients as a sentence written here,
 * the same documents and details the product page shows.
 *
 * restock_information says when an out of stock product the customer names is expected back, from
 * what is on order (GetProductRestockEstimate), as a sentence written here with a half-month window,
 * only when the date is reliable. ask_purchasing_team, after the customer said yes, passes a
 * restock question with no reliable answer to the organisation's purchasing people
 * (StoreShoppingAssistantRestockQuestion); their answer reaches the customer by email.
 *
 * shop_information answers a general question about buying from the shop (payment, delivery rules,
 * returns, ordering, the account, terms) from the shop's knowledge base, found by meaning
 * (SearchShopKnowledge, with the customer's words and an English version): up to six texts, each with its id, and `sources` for the turn, which
 * AskShoppingAssistant checks the answer cites. With no text it tells the model to offer a person,
 * and when the search is not available it returns the tool error, so the model never answers a
 * shop question from its own knowledge.
 *
 * recent_emails_to_customer gives the newsletters and marketing emails this customer was sent in the
 * last RECENT_EMAIL_DAYS days (their mailshot_recipients rows), newest first, as plain text with the
 * date sent, so "the offer in your email" is answered from what they actually received. Each email
 * is a source the answer cites like a shop_information text, so its figures pass the number rule;
 * its id is the mailshot id negated, which never collides with a knowledge entry id.
 *
 * account_details gives the date the customer's account was opened and the credit on it, and on a
 * B2B shop that checkout uses that credit first (ShowRetinaEcomCheckout pays by balance before any
 * other method): INI-386, customers asked a guru when they registered and how to spend their credit.
 *
 * dispatch_times, shipping_cost, vat and account_details never give the model a figure: each returns a `fact`, a sentence
 * written here from our data in the shop's language, which AskShoppingAssistant puts under the
 * model's reply. Shipping is read from the customer's own basket, where the system has already
 * worked it out; nothing is estimated.
 */
class GetShoppingAssistantTools
{
    use AsAction;
    use WithRecommendableProducts;

    /**
     * Dropshipping customers have no basket to fill or ship: they add products to the portfolios of
     * their sales channels on the product cards, and each order is one of their own customers', so
     * there is no order size to talk terms about and no call from our team to offer.
     */
    public const array NOT_FOR_DROPSHIPPING = ['add_to_basket', 'shipping_cost', 'big_order_lead', 'better_price_options'];

    public const array ONLY_FOR_DROPSHIPPING = ['products_not_in_store', 'ebay_listing_problems'];

    /**
     * On WhatsApp out of hours (INI-611) Merlin only looks things up: no basket, lead, ticket,
     * note, purchasing question or memory, and nothing about the account beyond their orders.
     * No product lists or promotions either: WhatsApp shows no product cards, and the replay of
     * 30 Nov had six answers pointing at cards the customer would never see. A list of what is
     * allowed, so a tool added later stays off WhatsApp until it is added here.
     */
    public const array ON_WHATSAPP = [
        'product_details', 'product_documents', 'restock_information',
        'order_status', 'claim_status', 'dispatch_times', 'shipping_cost', 'vat', 'shop_information',
        self::PRESENT_PRODUCTS,
    ];

    /**
     * A fulfilment customer stores their own goods with us (INI-660): Merlin answers about their stock,
     * orders, deliveries and bill, and never offers our range. A list of what is allowed, like ON_WHATSAPP.
     */
    public const array ON_FULFILMENT = [
        ...GetShoppingAssistantFulfilmentTools::TOOLS,
        'shop_information', 'vat', 'clear_conversation', self::PRESENT_PRODUCTS,
    ];

    private const string ON_ORDER_NOTE = 'on_order_not_listed are items we have on order with our supplier that are not on the website yet (names cleaned, never to be shown). When one is the same kind of item the customer asked for, not just the same material, colour or theme, and none of the products found is that kind of item, call on_order_not_listed with the same query and never say we do not have it. Otherwise ignore them.';

    private const int MAX_NOT_IN_STORE = 10;

    public const int MAX_DETAILS = 20;

    public const int PRIORITY_AFTER_HOURS = 24;

    public const int PRIORITY_PER_DAY = 3;

    public const int MAX_BASKET_LINES = 30;

    public const string STUCK_ORDER_TASK_KIND = 'shopping_assistant_stuck_order';

    public const string BUSY_NOTE = 'Our warehouse is busier than usual and the line under your reply says so, written by the system. Be honest and calm about it, as something normal in busy weeks: no alarm and no repeated apologies.';

    public const string STUCK_ORDER_DEPARTMENT = 'customer-services';

    private const array ORDER_OPEN_STATES = [
        OrderStateEnum::SUBMITTED, OrderStateEnum::IN_WAREHOUSE, OrderStateEnum::HANDLING, OrderStateEnum::HANDLING_BLOCKED,
        OrderStateEnum::PICKED, OrderStateEnum::PACKING, OrderStateEnum::PACKED, OrderStateEnum::FINALISED,
    ];

    private const int OTHER_OPEN_ORDERS_NAMED = 5;

    private const int JUST_SENT_DAYS = 7;

    private const int NEAR_REFERENCE_MISSING = 2;

    private const int NEAR_REFERENCE_MIN_LENGTH = 6;

    private const int NEAR_REFERENCE_MIN_DIGITS = 4;

    public const array ENGINEER_TICKET_KINDS = ['bug', 'support', 'data_integrity'];

    public const string PRESENT_PRODUCTS = 'present_products';

    public const int MAX_LIMIT = 24;

    public const int DEFAULT_LIMIT = 12;

    public const string REPLY_LANGUAGE = 'reply_language';

    public const int USUAL_PER_GROUP = 8;

    public const int MAX_PER_GROUP = 12;

    public const int MAX_FOLLOW_UPS = 3;

    public const int MAX_OUT_OF_STOCK = 3;

    public const int SAME_NAME_MIN_LENGTH = 10;

    public const array PRICE_SORTS = ['cheapest', 'most_expensive'];

    private const int PRICE_SORT_POOL = 40;

    private const int MAX_DESCRIPTION = 1500;

    private const float PRICE_SORT_MARGIN = 0.12;

    private const int KIND_POOL = 600;

    private const float KIND_MARGIN = 0.06;

    public const int SHOP_PROFILE_MAX_LENGTH = 500;

    public const int RECENT_PROMOTION_DAYS = 45;

    /**
     * Offers end at the last second of a day, often written in UTC (2026-12-31 23:59:59Z), which is
     * the next morning in a shop east of UTC: the day shown is the one a few hours before the end.
     */
    private const int PROMOTION_END_MARGIN_HOURS = 3;

    private const array PROMOTION_KINDS = ['gift' => 'Free gift with your order', 'category-offers' => 'Sale on selected products'];

    private const array PROMOTION_KIND_NAMES = ['gift' => 'free_gift', 'category-offers' => 'sale'];

    public const float MAX_DENSITY = 25.0;

    private const array SIZE_SIDES = ['rectangular' => ['l', 'w', 'h'], 'sheet' => ['l', 'w'], 'cylinder' => ['h', 'w'], 'cilinder' => ['h', 'w'], 'sphere' => ['h'], 'string' => ['l']];

    public const int RECENT_EMAIL_DAYS = 30;

    private const int RECENT_EMAIL_LIMIT = 5;

    private const int RECENT_EMAIL_CHARACTERS = 6000;

    private const array SEGMENT_REASON_CODES = [
        RebuildRangeAdvisorSales::LEVEL_TYPE_AREA    => 'similar_shops_area',
        RebuildRangeAdvisorSales::LEVEL_TYPE_COUNTRY => 'similar_shops_country',
        RebuildRangeAdvisorSales::LEVEL_TYPE_GROUP   => 'similar_shops_group',
        RebuildRangeAdvisorSales::LEVEL_TYPE         => 'similar_shops',
        RebuildRangeAdvisorSales::LEVEL_AREA         => 'shops_area',
        RebuildRangeAdvisorSales::LEVEL_COUNTRY      => 'shops_country',
        RebuildRangeAdvisorSales::LEVEL_GROUP        => 'shops_group',
        RebuildRangeAdvisorSales::LEVEL_SHOP         => 'best_seller',
    ];

    /**
     * @return array<int, array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    public function definitions(bool $dropshipping = false, bool $hasSisterShop = false, bool $claimsEnabled = false, bool $whatsapp = false, bool $fulfilment = false): array
    {
        $excluded = $dropshipping ? self::NOT_FOR_DROPSHIPPING : self::ONLY_FOR_DROPSHIPPING;
        if (!$fulfilment) {
            array_push($excluded, ...GetShoppingAssistantFulfilmentTools::TOOLS);
        }
        if (!$hasSisterShop) {
            $excluded[] = 'sister_shop_products';
        }
        if (!$claimsEnabled) {
            $excluded[] = 'report_order_problem';
            $excluded[] = 'claim_status';
        }

        return array_values(array_map(
            fn (array $tool) => $tool['function']['name'] === self::PRESENT_PRODUCTS ? $tool : self::withReplyLanguage($tool),
            array_filter($this->everyDefinition(), fn (array $tool) => !in_array($tool['function']['name'], $excluded, true) && (!$whatsapp || in_array($tool['function']['name'], self::ON_WHATSAPP, true)) && (!$fulfilment || in_array($tool['function']['name'], self::ON_FULFILMENT, true)))
        ));
    }

    /**
     * Lines written by code under the reply (dispatch times, shipping costs, order lines) are written
     * when a tool runs, before the model has said which language it answers in: a customer writing
     * Spanish on an English website got them in English. Every tool but present_products takes the
     * language of the reply, and the conversation follows it before the tool runs.
     *
     * @param  array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}  $tool
     *
     * @return array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}
     */
    private static function withReplyLanguage(array $tool): array
    {
        $tool['function']['parameters']['properties'] = (array) $tool['function']['parameters']['properties'];
        $tool['function']['parameters']['properties'][self::REPLY_LANGUAGE] = [
            'type'        => 'string',
            'description' => 'The language code (ISO 639-1, e.g. es) of the language you will write your reply in.',
        ];

        return $tool;
    }

    /**
     * @return array<int, array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    private function everyDefinition(): array
    {
        $limit = [
            'type'        => 'integer',
            'minimum'     => 1,
            'maximum'     => self::MAX_LIMIT,
            'description' => 'How many products to return, default '.self::DEFAULT_LIMIT.'.',
        ];

        $kind = [
            'type'        => 'string',
            'description' => 'Only when the customer asks about one kind of product or one range ("soap", "tarot cards", "solid soap loaves"): in their words, to get only the best sellers of that kind.',
        ];

        $productIds = fn (string $description) => [
            'type'        => 'array',
            'items'       => ['type' => 'integer'],
            'maxItems'    => self::MAX_PER_GROUP,
            'description' => $description,
        ];

        return [
            ...GetShoppingAssistantFulfilmentTools::make()->definitions(),
            $this->tool(
                'search_products',
                'Search the catalogue for products matching what the customer is looking for. Use it whenever the customer names a product, a product code, a theme, an occasion or a kind of item. Returns products with id, name, family and why; exact_code_match marks the product whose code the customer typed and family_code_match the products of the family whose code they typed; matched_families names that family even when none of its products can be shown. It may also return out_of_stock: products we sell that match but cannot be ordered right now. With sort the matches come ordered by price; with sort and an empty query, the whole catalogue. A customer who wants products for their own label, private label or white label, or without our brand, is looking for our ranges named Unlabelled or White Label: search for those words with the kind of product ("unlabelled fragrance oil", "white label essential oil").',
                [
                    'query' => ['type' => 'string', 'description' => 'What the customer is looking for, in their words, never the country they want it made in. May be empty only together with sort or made_in.'],
                    'sort'  => ['type' => 'string', 'enum' => self::PRICE_SORTS, 'description' => 'Only when the customer asks for the cheapest or the most expensive: order the matches by price instead of by relevance.'],
                    'made_in' => ['type' => 'string', 'description' => 'Only when the customer wants products made in one country: its ISO 3166 two-letter code (GB for the United Kingdom). The query may then be empty, for every product made there.'],
                    'min_price' => ['type' => 'number', 'description' => 'Only when the customer gives a lowest price: products costing at least this, in the shop currency, as the price on the product card. The query may then be empty.'],
                    'max_price' => ['type' => 'number', 'description' => 'Only when the customer gives a highest price or a budget per product: products costing at most this, in the shop currency, as the price on the product card. The query may then be empty.'],
                    'limit' => $limit,
                ],
                ['query']
            ),
            $this->tool(
                'best_sellers_for_similar_shops',
                'Best sellers among the shops closest to this customer: the same kind of shop when we know theirs, otherwise every shop, nearby first. Each product\'s why says exactly which shops it is about. Use it when the customer asks what sells well, wants ideas, or is starting or refreshing their range; with kind when they ask for the best sellers of one kind of product. Returns the top of the ranking, best first, not a full list. Returns products with id, name, family and why. If the customer asks how close those shops are, where they are or which shops they are, answer it yourself and never pass it to our team: we never share which shops they are or where, to protect our customers\' privacy; the ranking combines many trade shops, with the nearest counting most, and a product is only in it when several different shops bought it, so it is never what one neighbouring shop buys; and offer to narrow it to shops like theirs if they tell you what kind of shop they run. Never give a distance, a radius, a town, a number of shops or anything else about other customers. If they insist, say plainly that we do not disclose it, and that their own shop\'s purchases are protected the same way; never hint or guess.',
                ['kind' => $kind, 'limit' => $limit]
            ),
            $this->tool(
                'best_sellers_last_christmas',
                'Products that sold mostly in the run-up to last Christmas (September to December) in this shop, whether or not their name says Christmas. These are our sales to retailers, not this customer\'s own sales: say they sold well last Christmas, never that they sold in the customer\'s shop. Use it whenever the customer asks about Christmas, festive or seasonal stock, Christmas gifts, a Christmas stall or fair, or what sells at Christmas; with kind when they ask about one kind of product. Returns the top of the ranking, best first, not a full list. Returns products with id, name, family and why.',
                ['kind' => $kind, 'limit' => $limit]
            ),
            $this->tool(
                'missing_from_range',
                'Products that sell well in the shops closest to this customer (the same kind of shop when we know theirs, otherwise every shop) but that this customer has never ordered and, on a dropshipping shop, does not list in their stores. Each product\'s why says exactly which shops it is about. Use it when the customer asks what they are missing or how to widen their range. Returns products with id, name, family and why.',
                ['limit' => $limit]
            ),
            $this->tool(
                'products_they_stopped_ordering',
                'Products this customer used to order but has not ordered in the last 12 months. Use it when the customer asks what to reorder or mentions products they had before. Returns products with id, name, family, why and last_ordered (year and month).',
                ['limit' => $limit]
            ),
            $this->tool(
                'save_shop_type',
                'Save the kind of shop the customer runs, when they tell you and it is not known yet. Call it at most once. Returns whether it was saved or was already known. Returns no products.',
                [
                    'shop_type' => ['type' => 'string', 'enum' => CustomerShopTypeEnum::values(), 'description' => 'The kind of shop the customer said they run.'],
                ],
                ['shop_type']
            ),
            $this->tool(
                'remember_about_shop',
                'Keep lasting facts the customer told you about their shop for later conversations: what they sell, where they sell (a shop, online, markets, events), who their customers are, their style or price level, ranges they want to try or never want. Pass the whole updated list, replacing what is remembered. Returns no products.',
                [
                    'facts' => ['type' => 'string', 'maxLength' => self::SHOP_PROFILE_MAX_LENGTH, 'description' => 'Short facts separated by "; ", in the language of the conversation, written as facts about the shop (e.g. "florist; also sells online; tourist customers; no incense"). No numbers, no names of people, nothing about payments or their account.'],
                ],
                ['facts']
            ),
            $this->tool(
                'add_to_basket',
                'Put products in the customer\'s basket, one of each, only when the customer asks you to. Without product_ids it adds every product of your previous answer. Only products shown in this conversation, or returned by a tool in this same turn, can be added: when the customer names a product to add, search for it first, then add it by its id. Returns the names added, already in the basket and those that could not be added. Returns no products.',
                [
                    'product_ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_PER_GROUP * 2, 'description' => 'Ids of shown products to add, when the customer asked for only some of them.'],
                    'same_quantities' => ['type' => 'boolean', 'description' => 'True when the customer wants to reorder: products they ordered before go in at the quantity of their last order.'],
                ]
            ),
            $this->tool(
                'family_information',
                'What we say about a product family (range) on the website: its description. Use it when the customer asks about a range or a product rather than asking for products: what it is, why it is special, what it is made of, how it is used. Take family_id from a product returned by another tool. The page adds a link to the family page under your reply. Returns no products.',
                [
                    'family_id' => ['type' => 'integer', 'description' => 'family_id of a product returned by another tool.'],
                ],
                ['family_id']
            ),
            $this->tool(
                'product_documents',
                'The public documents of one product and its compliance details: SDS (safety data sheet), IFRA certificate, allergen declaration, declaration of conformity, CPSR, test reports and how-to-use guides, plus its CPNP number, ingredients and countries of origin. Use it whenever the customer asks for any of these, for a product or a kind of product. The download links are added under your reply by the system, and with with_details so are the CPNP number and the ingredients; you get only which documents exist, never the ingredients themselves, so never say the ingredients list answers a question about a particular ingredient. Returns no products.',
                [
                    'query' => ['type' => 'string', 'description' => 'The product the customer asked about, by name or code, in their words.'],
                    'with_details' => ['type' => 'boolean', 'description' => 'true when they ask for the ingredients (INCI), the materials, the CPNP number, what is in it, or everything a label needs. false for anything else, such as only a safety data sheet or certificate, how to use it, who makes it or where it is made.'],
                ],
                ['query', 'with_details']
            ),
            $this->tool(
                'order_status',
                'Where one of the customer\'s own orders is: placed, in the warehouse, being picked or packed, waiting for the courier, ready to collect when they collect it themselves, dispatched (with the carrier and tracking) or cancelled. Use it when they ask where their order is, why it has not been dispatched yet, whether it was sent, or for its tracking. Pass the order or invoice number they wrote as reference (ours or their own); without one you get their oldest order not dispatched yet, else their latest, so never ask for the number first. It also says when an order waits for payment, and an order still waiting to be picked a day after it was placed may be moved to premium dispatch free of charge: only when the result gives priority. You get the state in words; the system adds a line under your reply with the order number, its date and the tracking. Returns no products.',
                [
                    'reference'  => ['type' => 'string', 'description' => 'The order, basket or invoice number the customer wrote, exactly as written, also when they call it a product. Leave it out when they gave none.'],
                    'with_items' => ['type' => 'boolean', 'description' => 'true when they ask what is in the order: whether a product is in it, was added to it or was sent, or how many of something they ordered. The system then lists the products of the order with their quantities under your reply.'],
                ]
            ),
            $this->tool(
                'report_order_problem',
                'Opens our claim form in the chat for one of the customer\'s own orders that arrived with items damaged, broken, leaking, missing, wrong or faulty, or a parcel that never arrived. The customer fills it in themselves: items, quantities, photos and whether they want credit, a replacement or the items in their next order. Pass the order or invoice number they wrote as reference; without one you get their last dispatched order. Never ask for photos or details in the chat when the form opens: the form asks. Returns no products.',
                ['reference' => ['type' => 'string', 'description' => 'The order or invoice number the customer wrote, exactly as written. Leave it out when they gave none.']]
            ),
            $this->tool(
                'claim_status',
                'What happened to the customer\'s own claims for damaged, missing or wrong items: received and waiting for our team, approved with what was done (credit to their balance, the replacement and whether it left our warehouse with its tracking, or the items free in their next order), or not accepted with the reason. Use it when they ask about a claim, a replacement, a credit for a problem or a return. Pass the claim or order number they wrote as reference; without one you get their latest claims. Returns no products.',
                ['reference' => ['type' => 'string', 'description' => 'The claim or order number the customer wrote, exactly as written. Leave it out when they gave none.']]
            ),
            $this->tool(
                'coming_soon',
                'The new ranges coming to our website that are not in stock yet: families whose new products are on order with our supplier or on a delivery not yet in our warehouse. Use it when the customer asks in general what is new, coming soon or arriving. The system lists the range names under your reply; it gives no dates, prices or quantities. It is never everything we have on order: an item missing from it may still be on order, so for a particular item use search_products. Returns no products.',
                []
            ),
            $this->tool(
                'ebay_listing_problems',
                'Why their products do not list on their own eBay channels, from what eBay answered our uploads: per channel whether it is connected, how many products are listed, drafts, refused or not sent yet, and for the latest refused products the cause and the fix. Call it first, before shop_information, whenever they ask about eBay listings, uploads, errors, drafts, limits or products missing from eBay. The system adds the lines under your reply; you get the causes only. Returns no products.',
                []
            ),
            $this->tool(
                'products_not_in_store',
                'The products the customer added to one of their sales channels that are not in their store yet: not sent to it, or not matched with a listing they already have there, so stock is not updated and orders for them cannot reach us. Use it when they ask which products are not linked, are missing from their store or do not sync, or why an order placed in their store did not arrive. The system adds the list under your reply; you get no names. Returns no products.',
                []
            ),
            $this->tool(
                'dispatch_times',
                'How quickly this shop dispatches orders right now: when an order placed today should go out, from how our warehouse is running this week, else the last 30 days. Use it when the customer asks how fast or how long orders take to be sent, dispatched or shipped out, or whether dispatch is delayed. Never for an order they already placed: order_status gives that order its own estimate. The sentence with the figure is added under your reply by the system; you get no figure. Returns no products.',
                []
            ),
            $this->tool(
                'account_details',
                'The customer\'s own account with us: the date it was opened and the credit on it, if any. Use it when the customer asks when they registered or opened their account, how much credit or balance they have with us, or how to use that credit. The sentences with the date and the amount are added under your reply by the system; you get no figure. Returns no products.',
                []
            ),
            $this->tool(
                'shipping_cost',
                'What shipping costs for the customer\'s current basket. Use it when the customer asks about shipping, postage, carriage or delivery cost. The sentence with the amount is added under your reply by the system; you get no figure. Returns no products.',
                []
            ),
            $this->tool(
                'vat',
                'The VAT (or other sales tax) we charge on an order delivered to a place, worked out live by the same rules as the checkout and the invoice: the customer\'s VAT number, recargo de equivalencia and special areas (Canarias, Ceuta, Melilla, Madeira, Azores). Use it for every question about VAT, IVA or tax: whether it is charged, the rate, on shipping, exemptions. With no country it answers for the customer\'s current basket, else their own address. The sentence is added under your reply by the system; you get no figure and never state a rate or exemption yourself. Returns no products.',
                [
                    'country_code' => ['type' => 'string', 'description' => 'Two-letter ISO code of the delivery country the customer asks about, when it is not simply their own address.'],
                    'postcode'     => ['type' => 'string', 'description' => 'The delivery postcode, or its first digits: needed for Spain (Canarias 35 and 38, Ceuta 51, Melilla 52) and Portugal (Madeira and Azores start with 9).'],
                ]
            ),
            $this->tool(
                'on_order_not_listed',
                'Tell the customer that what they asked for is on order with our supplier and not on the website yet. Use it only when search_products returned on_order_not_listed with an item that is the same kind of item the customer asked for. The system adds the sentence under your reply. Returns no products.',
                ['query' => ['type' => 'string', 'description' => 'The same query you gave search_products.']],
                ['query']
            ),
            $this->tool(
                'sister_shop_products',
                'Our sister shop\'s products of a kind this shop does not sell. Use it only after search_products found nothing that is what the customer asked for. Returns the names of the closest products there; they cannot be shown or added to the basket here. When they are what the customer asked for, call it again with matching true and the system adds a sentence with a link to them under your reply.',
                ['query' => ['type' => 'string', 'description' => 'What the customer is looking for, in a few words.'], 'matching' => ['type' => 'boolean', 'description' => 'True only on the second call, once the names you got are what the customer asked for.']],
                ['query']
            ),
            $this->tool(
                'products_on_offer',
                'Products on a sale or promotion running now (Black Friday, a monthly offer...), in stock; the discount shows on each product card. Use it whenever the customer asks what is on sale, on offer or in a promotion, or for the products of a sale they name, which are all of them; with kind when they want one kind of product on sale. Returns products with id, name, family and why.',
                ['kind' => ['type' => 'string', 'description' => 'Only when the customer wants one kind of product on sale ("candles"), in their words; never the name of the sale.'], 'limit' => $limit]
            ),
            $this->tool(
                'shop_promotions',
                'The shop\'s free gift with orders and its sales: which run now and which ended recently. Use it when the customer asks whether a promotion or free gift is still on, or why a gift, a gift choice or a sale they saw before has gone. The system adds a line for each under your reply, with the day it ended or runs until; you get no dates. Returns no products.',
                []
            ),
            $this->tool(
                'better_price_options',
                'What can lower the price for this customer. Use it whenever the customer asks for a better price, a discount code, a deal or a special price, or says something is too expensive; not when they only want to see what is on sale, which is products_on_offer. Sentences about their Gold Reward membership, any member-price offer running now, and the order size from which our team calls to discuss better terms are added under your reply by the system; you get no figures or dates. Returns no products.',
                []
            ),
            $this->tool(
                'big_order_lead',
                'Pass on to our team a big order the customer plans. Use it whenever the customer says how much they plan to order (or would order for a better price), and again when they answer whether they want a call, with their phone or a good time. The system decides whether the amount is big enough for a call. Returns no products.',
                [
                    'planned_amount'          => ['type' => 'number', 'description' => 'The order value the customer said they plan, as a plain number ("about 3k" is 3000).'],
                    'currency'                => ['type' => 'string', 'description' => 'ISO code of the currency the customer meant (EUR, GBP, PLN...), when they said one; otherwise leave it out.'],
                    'customer_agreed_to_call' => ['type' => 'boolean', 'description' => 'True only when the customer has said yes to a call from our team in this conversation.'],
                    'phone'                   => ['type' => 'string', 'description' => 'A phone number the customer gave in this conversation, exactly as written; leave it out to use the one on their account.'],
                    'best_time'               => ['type' => 'string', 'description' => 'When the customer said suits them for a call, in their words.'],
                    'details'                 => ['type' => 'string', 'description' => 'In one sentence, what they plan to order and what they asked for.'],
                ],
                ['planned_amount', 'customer_agreed_to_call']
            ),
            $this->tool(
                'restock_information',
                'When an out of stock product is expected back, and whether a product is discontinued. Use it whenever the customer asks when a product will be back in stock, restocked or delivered again, whether it is still available or discontinued, or when new stock or new designs of a product arrive. A sentence with the expected period, from our orders, is added under your reply by the system when we have a reliable date; you get no dates. Returns no products.',
                [
                    'query' => ['type' => 'string', 'description' => 'The product the customer asked about, by name or code, in their words.'],
                ],
                ['query']
            ),
            $this->tool(
                'product_details',
                'The code, barcode, price, RRP, stock, pack size (how many units come in the pack they order) and size (length, width, height) of products, as lines the system writes under your reply. Use it whenever the customer asks for codes, barcodes, prices, RRP, how many come in a pack, how many are in stock or how big, tall, wide or deep a product is, or wants products as a list or table. Pass the ids of products shown in this conversation or returned by a tool in this turn. You get no figures. Returns no products.',
                [
                    'product_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_DETAILS, 'description' => 'Ids of the products to list.'],
                ],
                ['product_ids']
            ),
            $this->tool(
                'notify_when_back_in_stock',
                'Email the customer the moment an out of stock product is back in stock, through the shop\'s back in stock email. Offer it whenever a product they want is out of stock and call it only after they say yes. Returns whether the reminder was set. Returns no products.',
                [
                    'query'           => ['type' => 'string', 'description' => 'The out of stock product, by name or code, as restock_information or search_products named it.'],
                    'customer_agreed' => ['type' => 'boolean', 'description' => 'True only when the customer said yes to an email when it is back.'],
                ],
                ['query', 'customer_agreed']
            ),
            $this->tool(
                'ask_purchasing_team',
                'Pass a stock question we cannot answer to our purchasing team, who reply to the customer by email. Use it only after restock_information gave no reliable date and the customer said yes to an answer from the purchasing team. Returns no products.',
                [
                    'query'                    => ['type' => 'string', 'description' => 'The product the question is about, by name or code; leave it empty when the question is not about one product.'],
                    'question'                 => ['type' => 'string', 'description' => 'The customer\'s question in one sentence, in English.'],
                    'customer_agreed'          => ['type' => 'boolean', 'description' => 'True only when the customer said yes to an answer from the purchasing team.'],
                ],
                ['question', 'customer_agreed']
            ),
            $this->tool(
                'report_to_engineers',
                'Send a real problem straight to our engineers as a ticket, skipping customer services: something broken on our side that only our engineers can fix (a bug on our website or in their account, an integration with their store or marketplace that misbehaves on our side, products or stock not syncing, orders not arriving, records of ours that look wrong), after the customer tried the fix shop_information gives. The system checks it independently and only raises the ticket when it is sure; otherwise it tells you to offer a person. Not for how-to questions, product questions, user mistakes, settings the customer can change, problems on their own store or platform, the customer\'s own order status or delivery, or complaints about a product. Call it once per problem. The system writes the ticket reference under your reply. Returns no products.',
                [
                    'tried_fix'   => ['type' => 'boolean', 'description' => 'True only when the customer said they already followed the fix our texts give for this problem, or our texts have none and they followed your steps.'],
                    'why_only_us' => ['type' => 'string', 'maxLength' => 500, 'description' => 'In English, the evidence that only our engineers can fix it (e.g. "orders stopped for a store that shows connected and was reconnected"). Empty when you are not sure; never guess.'],
                    'summary' => ['type' => 'string', 'maxLength' => 200, 'description' => 'One English sentence naming the problem for an engineer, e.g. "Shopify orders stopped arriving since Monday".'],
                    'details' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'In English: what the customer reported, which platform, store and products, since when, what they already tried and what you checked.'],
                    'kind'    => ['type' => 'string', 'enum' => self::ENGINEER_TICKET_KINDS, 'description' => 'bug: something on our side does not work; support: their integration or account needs an engineer to look at it; data_integrity: our records look wrong and need checking.'],
                ],
                ['tried_fix', 'why_only_us', 'summary', 'details', 'kind']
            ),
            $this->tool(
                'shop_information',
                'What our own pages, shop settings and customer service notes say about buying from this shop: payment, delivery and its cost rules, returns, ordering, minimum order, the customer\'s account, our terms. Use it for every general question about the shop that is not a request for products; one question per call: for a message with several questions, or a question with two parts joined by "and" (who is the EU responsible person and are the labels compliant), call it once for each, because one search for both finds the texts of only one. VAT and tax questions go to vat, never here. Returns up to 6 texts, each with an id. Answer only from these texts and list the ids you used in sources. Returns no products.',
                [
                    'question'            => ['type' => 'string', 'description' => 'One question of the customer, in their words.'],
                    'question_in_english' => ['type' => 'string', 'description' => 'The same one question in one sentence in English, when the customer did not write in English.'],
                ],
                ['question']
            ),
            $this->tool(
                'recent_emails_to_customer',
                'The newsletters and marketing emails we sent this customer in the last month, newest first, each with an id, the date sent and its text. Use it when the customer mentions an email, newsletter, offer, code or news we sent them. Answer only from these emails and list the ids you used in sources. Returns no products.',
                []
            ),
            $this->tool(
                'clear_conversation',
                'Clear this conversation when the customer asks to delete, clear or forget it. The page then tells them it was cleared. Returns no products.',
                []
            ),
            $this->tool(
                self::PRESENT_PRODUCTS,
                'Give your final answer. Call it once, as your last step, every time: also when you show no products, ask a question or decline (leave must_haves and add_ons empty), so the customer always gets follow_ups to tap. Use only ids returned by the other tools.',
                [
                    'reply'        => ['type' => 'string', 'description' => 'Two or three short sentences for the customer, with no ids, prices, discounts or stock, and no numbers other than figures stated in the texts you cite in sources.'],
                    'language'     => ['type' => 'string', 'description' => 'The two-letter ISO 639-1 code of the language your reply is written in (en, fr, ro, lv...): the customer\'s own language when they write in another one than the shop\'s. The system writes its own sentences to the customer in it.'],
                    'answer_kind'  => ['type' => 'string', 'enum' => ShoppingAssistantAnswerKindEnum::declarable(), 'description' => 'products when you show or talk about products or ranges; shop_answer when you answer a general question from texts shop_information returned or a question about an email from recent_emails_to_customer (sources is then required); question when you only ask the customer something; offer_person when you cannot answer and a person should (offer_reason is then required); off_topic when you decline something that has nothing to do with this shop; coaching when, on a dropshipping shop, you explain a general dropshipping or online selling idea from your own knowledge.'],
                    'sources'      => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Ids, exactly as given, of the shop_information texts or recent_emails_to_customer emails your answer rests on. Required with answer_kind shop_answer.'],
                    'offer_reason' => ['type' => 'string', 'enum' => array_column(ShoppingAssistantHandOverReasonEnum::cases(), 'value'), 'description' => 'not_sure: you could not answer from the texts or have none; order_question: the customer asks about their own order, invoice, payment, refund or delivery; asked_for_person: the customer asks for a person.'],
                    'must_haves' => $productIds('Ids of products that fit the request or sell well for similar shops, usually up to '.self::USUAL_PER_GROUP.', at most '.self::MAX_PER_GROUP.' when the customer asks for more.'),
                    'add_ons'    => $productIds('Ids of complementary or previously ordered products, usually up to '.self::USUAL_PER_GROUP.', at most '.self::MAX_PER_GROUP.' when the customer asks for more.'),
                    'follow_ups' => [
                        'type'        => 'array',
                        'items'       => ['type' => 'string'],
                        'maxItems'    => self::MAX_FOLLOW_UPS,
                        'description' => 'Two or three short questions the customer could ask next, about products you can find for them. Always give them, also when you decline or show nothing.',
                    ],
                ],
                ['reply', 'answer_kind', 'language']
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<int, int>  $foundProductIds  ids the tools returned earlier in this turn
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    public function execute(ShoppingAssistantConversation $conversation, string $name, array $arguments, array $foundProductIds = []): array
    {
        $customer = $conversation->customer;

        if (!$customer) {
            return $this->error('This conversation has no customer.');
        }

        $fulfilmentCustomer = self::isFulfilment($customer) ? $customer->fulfilmentCustomer : null;
        if ($fulfilmentCustomer ? !in_array($name, self::ON_FULFILMENT, true) : in_array($name, GetShoppingAssistantFulfilmentTools::TOOLS, true)) {
            return $this->error($fulfilmentCustomer ? "$name is not available on a fulfilment shop." : "$name is only available on a fulfilment shop.");
        }

        if (in_array($name, self::NOT_FOR_DROPSHIPPING, true) && self::isDropshipping($customer)) {
            return $this->error("$name is not available on a dropshipping shop.");
        }

        if (in_array($name, self::ONLY_FOR_DROPSHIPPING, true) && !self::isDropshipping($customer)) {
            return $this->error("$name is only available on a dropshipping shop.");
        }

        if ($conversation->entry_point === ShoppingAssistantEntryPointEnum::WHATSAPP && !in_array($name, self::ON_WHATSAPP, true)) {
            return $this->error("$name is not available on WhatsApp.");
        }

        try {
            if ($fulfilmentCustomer && in_array($name, GetShoppingAssistantFulfilmentTools::TOOLS, true)) {
                return GetShoppingAssistantFulfilmentTools::make()->execute($name, $fulfilmentCustomer, $arguments, $conversation->language_code);
            }

            return match ($name) {
                'search_products'                => $this->searchProducts($customer, $arguments, $conversation->language_code),
                'best_sellers_for_similar_shops' => $this->bestSellers($customer, $arguments, $conversation->language_code),
                'best_sellers_last_christmas'    => $this->christmasBestSellers($customer, $arguments, $conversation->language_code),
                'missing_from_range'             => $this->missingFromRange($customer, $arguments, $conversation->language_code),
                'products_they_stopped_ordering' => $this->stoppedOrdering($customer, $arguments, $conversation->language_code),
                'save_shop_type'                 => $this->saveShopType($conversation, $customer, $arguments),
                'remember_about_shop'            => $this->rememberAboutShop($conversation, $customer, $arguments),
                'add_to_basket'                  => $this->addToBasket($conversation, $customer, $arguments, $foundProductIds),
                'clear_conversation'             => $this->clearConversation($conversation),
                'better_price_options'           => $this->betterPriceOptions($customer, $conversation->language_code),
                'products_on_offer'              => $this->productsOnOffer($customer, $arguments, $conversation->language_code),
                'shop_promotions'                => $this->shopPromotions($customer, $conversation->language_code),
                'big_order_lead'                 => $this->bigOrderLead($conversation, $arguments),
                'restock_information'            => $this->restockInformation($customer, $arguments, $conversation->language_code),
                'ask_purchasing_team'            => $this->askPurchasingTeam($conversation, $customer, $arguments),
                'notify_when_back_in_stock'      => $this->notifyWhenBackInStock($customer, $arguments),
                'product_details'                => $this->productDetails($conversation, $customer, $arguments, $foundProductIds),
                'dispatch_times'                 => $this->dispatchTimes($customer, $conversation->language_code),
                'account_details'                => $this->accountDetails($customer, $conversation->language_code),
                'products_not_in_store'          => $this->productsNotInStore($customer, $conversation->language_code),
                'ebay_listing_problems'          => GetEbayListingProblems::make()->handle($customer, $conversation->language_code, $conversation),
                'coming_soon'                    => GetComingSoon::make()->handle($customer, $conversation->language_code, $this->sendsBackInStockEmails($customer)),
                'order_status'                   => $this->orderStatus($customer, $arguments, $conversation->language_code, $conversation),
                'report_order_problem'           => GetCustomerClaimForm::enabledFor($customer->shop) ? $this->reportOrderProblem($customer, $arguments) : $this->error('report_order_problem is not available on this shop.'),
                'claim_status'                   => GetCustomerClaimForm::enabledFor($customer->shop) ? $this->claimStatus($customer, $arguments, $conversation->language_code) : $this->error('claim_status is not available on this shop.'),
                'family_information'             => $this->familyInformation($customer, $arguments),
                'product_documents'              => $this->productDocuments($customer, $arguments, $conversation->language_code),
                'report_to_engineers'            => $this->reportToEngineers($conversation, $arguments),
                'shipping_cost'                  => $this->shippingCost($customer, $conversation->language_code),
                'vat'                            => $this->vat($customer, $arguments, $conversation->language_code),
                'on_order_not_listed'            => $this->onOrderNotListed($customer, $arguments, $conversation->language_code),
                'sister_shop_products'           => $this->sisterShopProducts($conversation, $arguments),
                'shop_information'               => $this->shopInformation($customer, $arguments),
                'recent_emails_to_customer'      => $this->recentEmailsToCustomer($customer),
                default                          => $this->error("Unknown tool $name."),
            };
        } catch (Throwable $exception) {
            Log::warning('Shopping assistant tool '.$name.' failed: '.$exception->getMessage());

            return $this->error('The tool failed, try another one.');
        }
    }

    public function reasonText(string $reasonCode, Customer $customer, ?string $locale = null): ?string
    {
        $country = fn (): ?string => DB::table('countries')->where('code', data_get($customer->location, 0))->value('name');

        return match ($reasonCode) {
            'similar_shops_area'    => __('Popular with shops like yours in your area', [], $locale),
            'similar_shops_country' => ($name = $country()) ? __('Popular with shops like yours in :country', ['country' => $name], $locale) : __('Popular with shops like yours', [], $locale),
            'similar_shops_group'   => __('Popular with shops like yours in your region', [], $locale),
            'similar_shops'         => __('Popular with shops like yours', [], $locale),
            'shops_area'            => __('Popular with shops in your area', [], $locale),
            'shops_country'         => ($name = $country()) ? __('Popular with shops in :country', ['country' => $name], $locale) : __('A best seller', [], $locale),
            'shops_group'           => __('Popular with shops in your region', [], $locale),
            'best_seller'           => __('A best seller', [], $locale),
            'used_to_order'         => __('You used to order this', [], $locale),
            'sold_last_christmas'   => __('Sold well last Christmas', [], $locale),
            'matches_request'       => __('Matches what you asked for', [], $locale),
            'new_arrival'           => __('New in our range', [], $locale),
            default                 => null,
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function searchProducts(Customer $customer, array $arguments, string $locale): array
    {
        $query = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        $sort  = in_array($arguments['sort'] ?? null, self::PRICE_SORTS, true) ? $arguments['sort'] : null;
        $madeIn = is_string($arguments['made_in'] ?? null) ? Str::upper(trim($arguments['made_in'])) : '';
        $madeIn = $madeIn === 'UK' ? 'GB' : $madeIn;
        $minPrice = is_numeric($arguments['min_price'] ?? null) && $arguments['min_price'] > 0 ? (float) $arguments['min_price'] : null;
        $maxPrice = is_numeric($arguments['max_price'] ?? null) && $arguments['max_price'] > 0 ? (float) $arguments['max_price'] : null;
        $priced   = $minPrice !== null || $maxPrice !== null;
        $inRange  = fn (Product $product) => ($minPrice === null || (float) $product->price >= $minPrice) && ($maxPrice === null || (float) $product->price <= $maxPrice);

        if ($query === '' && !$sort && $madeIn === '' && !$priced) {
            return $this->error('query must be a non-empty string.');
        }

        if ($query !== '' && ($ownOrder = self::ownOrderNamedIn($customer, $query))) {
            return ['content' => ['products' => [], 'own_order' => $ownOrder->reference, 'note' => 'That number is the customer\'s own '.($ownOrder->state === OrderStateEnum::CREATING ? 'basket' : 'order').', not a product: call order_status with it as reference and answer from that.'], 'products' => [], 'error' => null];
        }

        if ($madeIn !== '') {
            return $this->productsMadeIn($customer, $query, $madeIn, $this->limit($arguments), $locale);
        }

        $limit        = $this->limit($arguments);
        $inStock      = fn (Product $product) => $product->available_quantity > 0;
        $byCode       = $query === '' ? collect() : $this->productsByCode($customer, $query);
        $discontinued = $byCode->isEmpty() && $query !== '' ? $this->discontinuedByCode($customer, $query) : collect();
        $byFamily  = $query === '' ? ['products' => collect(), 'exact' => false, 'families' => []] : $this->productsByFamilyCode($customer, $query, $limit);
        $codeIds   = $byCode->pluck('id')->flip();
        $familyIds = $byFamily['exact'] ? $byFamily['products']->pluck('id')->flip() : collect();

        if ($sort || $priced) {
            $sort ??= 'cheapest';
            $matches = $query === ''
                ? $this->recommendableProducts($customer->shop, $customer, lastStock: true)->select('products.*')
                    ->when($minPrice !== null, fn ($products) => $products->where('products.price', '>=', $minPrice))
                    ->when($maxPrice !== null, fn ($products) => $products->where('products.price', '<=', $maxPrice))
                    ->orderBy('products.price', $sort === 'cheapest' ? 'asc' : 'desc')->orderBy('products.id')->limit($limit)->get()->toBase()
                : $this->closeMatches(SearchCatalogueByMeaning::run($customer->shop, $query, $customer, self::PRICE_SORT_POOL))
                    ->concat($byFamily['products'])->unique('id')->filter($inRange)
                    ->sortBy(fn (Product $product) => (float) $product->price, SORT_REGULAR, $sort !== 'cheapest')->values()->take($limit);

            $result = $this->productsResult($customer, $matches, fn () => 'matches_request', $locale);

            $result['content']['note'] = ($priced ? ($matches->isEmpty() ? 'Nothing matches in that price range. Say so and offer to widen it; ' : 'Only products in the price range the customer gave, ') : '').'Ordered by price, '.($sort === 'cheapest' ? 'lowest' : 'highest').' first. Say so, and never state a price other than the ones the customer gave: the cards show them.';

            return $result;
        }

        $nearest = SearchCatalogueByMeaning::run($customer->shop, $discontinued->isNotEmpty() ? $discontinued->first()->name : $query, $customer, $limit + self::MAX_OUT_OF_STOCK, false);
        if ($arguments['close_only'] ?? false) {
            $nearest = $this->closeMatches($nearest);
        }

        $outOfStock = (new EloquentCollection($byCode->concat($nearest->take(self::MAX_OUT_OF_STOCK))->reject($inStock)->unique('id')->take(self::MAX_OUT_OF_STOCK)->all()))->loadMissing('family');

        $result = $this->productsResult($customer, $byCode->concat($byFamily['products'])->concat($nearest)->filter($inStock)->unique('id')->take($limit), fn () => 'matches_request', $locale);

        $result['content']['products'] = array_map(fn (array $item) => match (true) {
            isset($codeIds[$item['id']])   => $item + ['exact_code_match' => true],
            isset($familyIds[$item['id']]) => $item + ['family_code_match' => true],
            default                        => $item,
        }, $result['content']['products']);
        $orderedBefore = self::isDropshipping($customer) ? collect() : $this->lastOrdered($customer, array_column($result['content']['products'], 'id'));
        if ($orderedBefore->isNotEmpty()) {
            $result['content']['products'] = array_map(fn (array $item) => isset($orderedBefore[$item['id']]) ? $item + ['ordered_before' => $orderedBefore[$item['id']]['month']] : $item, $result['content']['products']);
            $result['products']            = array_map(fn (array $found) => isset($orderedBefore[$found['id']]) ? ['id' => $found['id'], 'reason_code' => 'used_to_order', 'reason' => $this->reasonText('used_to_order', $customer, $locale)] : $found, $result['products']);
            $result['content']['ordered_before_note'] = 'Products with ordered_before are ones this customer has bought (year and month of the last order). When they want to reorder, add them with add_to_basket and same_quantities true: each goes in at the quantity of their last order.';
        }
        if ($byFamily['families']) {
            $result['content']['matched_families'] = $byFamily['families'];
        }
        if ($outOfStock->isNotEmpty()) {
            $result['content']['out_of_stock'] = $outOfStock->map(fn (Product $product) => array_filter(['name' => $product->name, 'family' => $product->family?->name, 'exact_code_match' => isset($codeIds[$product->id])]))->values()->all();
        }
        if ($discontinued->isNotEmpty()) {
            $result['content']['discontinued'] = $discontinued->map(fn (Product $product) => array_filter(['name' => $product->name, 'family' => $product->family?->name]))->values()->all();
            $result['content']['note']         = 'The code the customer typed is a product we no longer sell, listed under discontinued. Say by its name that it has been discontinued, never guess what else the code could be, and present the products returned, which are the closest to it.';
        }
        if ($query !== '' && $byCode->isEmpty() && $discontinued->isEmpty()) {
            $onOrder = $this->onOrderMatches($customer, $query, $nearest);
            if ($onOrder) {
                $result['content']['on_order_not_listed'] = $onOrder;
                $result['content']['on_order_note']       = self::ON_ORDER_NOTE;
            }
        }
        $named = $outOfStock->concat($discontinued);
        if ($named->isNotEmpty()) {
            $result['names'] = $named->flatMap(fn (Product $product) => [$product->name, $product->family?->name])->filter()->values()->all();
        }

        return $result;
    }

    /**
     * The products made in one country, by the country of origin on the product record
     * (products.country_of_origin, ISO3 codes, several for a bundle: the one product_documents
     * shows), optionally only of one kind. Where a product is made is not where it is sent from.
     *
     * ponytail: the first `limit` by family; rank by sales when a country has more than one answer shows.
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function productsMadeIn(Customer $customer, string $query, string $countryCode, int $limit, string $locale): array
    {
        $country = Country::where('code', $countryCode)->first(['id', 'iso3', 'name']);
        if (!$country) {
            return $this->error('made_in must be a two-letter ISO country code, such as GB.');
        }

        $madeThere = $this->recommendableProducts($customer->shop, $customer, lastStock: true)
            ->whereRaw("(',' || replace(products.country_of_origin, ' ', '') || ',') like ?", ['%,'.$country->iso3.',%'])
            ->select('products.*');

        if ($query !== '') {
            $ofKind = $this->productIdsOfKind($customer, $query);
            if ($ofKind === null) {
                return $this->error('The search is not available right now, try again.');
            }
            $madeThere->whereIn('products.id', $ofKind);
        }

        $products = $madeThere->reorder()->orderBy('products.family_id')->orderBy('products.id')->limit($limit + 1)->get();
        $result   = $this->productsResult($customer, $products->take($limit), fn () => 'matches_request', $locale);

        $result['content']['made_in'] = $country->name;
        $result['content']['note']    = match (true) {
            $products->isEmpty()        => 'None of the products we can show'.($query !== '' ? ' of that kind' : '').' is made in '.$country->name.'. Say so plainly; never say we do not sell that kind of product.',
            $products->count() > $limit => 'These are made in '.$country->name.' (the country of origin on our product records), a selection of more: say so.',
            default                     => 'These are all the products we can show'.($query !== '' ? ' of that kind' : '').' made in '.$country->name.' (the country of origin on our product records).',
        }.' Made in is where a product was made, not where it is sent from: for where orders are dispatched from, use shop_information.';

        return $result;
    }

    /**
     * A product of this shop whose code the customer typed and that has been discontinued, when no
     * other product of the shop still uses that code. One made for another customer is never named.
     *
     * @return EloquentCollection<int, Product>
     */
    private function discontinuedByCode(Customer $customer, string $query): EloquentCollection
    {
        $candidates = $this->codeCandidates($query)->filter(fn (string $candidate) => preg_match('/\d/', $candidate) && preg_match('/[a-z]/', $candidate))->values();

        if ($candidates->isEmpty()) {
            return new EloquentCollection();
        }

        return Product::query()
            ->where('products.shop_id', $customer->shop_id)
            ->where('products.state', ProductStateEnum::DISCONTINUED->value)
            ->where('products.is_minion_variant', false)
            ->whereIn(DB::raw("lower(regexp_replace(products.code, '[^A-Za-z0-9]', '', 'g'))"), $candidates->all())
            ->whereNotExists(fn ($query) => $query->from('products as live')
                ->where('live.shop_id', $customer->shop_id)
                ->where('live.state', '!=', ProductStateEnum::DISCONTINUED->value)
                ->whereNull('live.deleted_at')
                ->whereRaw("lower(regexp_replace(live.code, '[^A-Za-z0-9]', '', 'g')) = lower(regexp_replace(products.code, '[^A-Za-z0-9]', '', 'g'))"))
            ->visibleToCustomer($customer->id)
            ->with('family')
            ->limit(self::MAX_OUT_OF_STOCK)
            ->get();
    }

    /**
     * Ids of the products of a kind ("soap"), for the best-seller tools: those within KIND_MARGIN of the
     * closest match. On the UK catalogue (12 Nov 2026) that kept 181 for soap, 130 for candles, 8 for
     * tarot cards, none reaching the pool; the wider price-sort margin let in room sprays for soap.
     * Null when the search gave nothing at all (the embedding call failed), so the tool reports an
     * error instead of telling the customer that none of that kind sells.
     *
     * @return ?array<int, int>
     */
    private function productIdsOfKind(Customer $customer, string $kind): ?array
    {
        $nearest = SearchCatalogueByMeaning::run($customer->shop, $kind, $customer, self::KIND_POOL);
        if ($nearest->isEmpty()) {
            return null;
        }
        $best = (float) $nearest->min('distance');

        return $nearest->filter(fn (Product $product) => (float) $product->distance <= $best + self::KIND_MARGIN)->pluck('id')->all();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function kindOf(array $arguments): string
    {
        return is_string($arguments['kind'] ?? null) ? trim($arguments['kind']) : '';
    }

    /**
     * @param  array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}  $result
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function withKindNote(array $result, string $kind): array
    {
        if ($kind === '') {
            return $result;
        }

        $result['content']['note'] = $result['products']
            ? 'Only the best sellers matching "'.$kind.'", best first. This is the top of the ranking, not every product of that kind: never say you checked a full list.'
            : 'None of the products matching "'.$kind.'" is among the best sellers. Say so plainly, and offer to show the matching products, which you find with search_products.';

        return $result;
    }

    /**
     * For a price ordering only the matches close to the best one are kept, so a narrow request
     * ("cheapest salt lamps") is not topped up with unrelated cheap products.
     *
     * ponytail: a fixed cosine margin over the best match; tune it, or rank by a relevance score,
     * when the price-ordered answers show unrelated products.
     *
     * @param  Collection<int, Product>  $nearest
     *
     * @return Collection<int, Product>
     */
    private function closeMatches(Collection $nearest): Collection
    {
        $best = (float) $nearest->min('distance');

        return $nearest->filter(fn (Product $product) => (float) $product->distance <= $best + self::PRICE_SORT_MARGIN)->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function codeCandidates(string $query): Collection
    {
        $words      = preg_split('/\s+/', mb_strtolower(trim($query)));
        $candidates = [implode('', $words)];
        foreach ($words as $index => $word) {
            $candidates[] = $word;
            $candidates[] = $word.($words[$index + 1] ?? '');
        }

        return collect($candidates)
            ->map(fn (string $candidate) => preg_replace('/[^a-z0-9]/', '', $candidate))
            ->filter(fn (string $candidate) => strlen($candidate) >= 3)
            ->unique()
            ->values();
    }

    /**
     * Customers type product codes loosely ("tiba 04" for TibA-04, "iconic -29" for Iconic-29), and
     * the meaning search knows nothing of codes: codes are compared with everything but letters and
     * digits removed, against the whole query, each word and each pair of neighbouring words.
     *
     * ponytail: no index on the normalised code, one scan of the shop's products per search; add an
     * expression index if searches slow down.
     *
     * @return Collection<int, Product>
     */
    private function productsByCode(Customer $customer, string $query): Collection
    {
        $candidates = $this->codeCandidates($query)->filter(fn (string $candidate) => preg_match('/\d/', $candidate) && preg_match('/[a-z]/', $candidate))->values();

        if ($candidates->isEmpty()) {
            return collect();
        }

        return $this->recommendableProducts($customer->shop, $customer, false, true)
            ->select('products.*')
            ->whereIn(DB::raw("lower(regexp_replace(products.code, '[^A-Za-z0-9]', '', 'g'))"), $candidates->all())
            ->limit(self::MAX_OUT_OF_STOCK)
            ->get()
            ->toBase();
    }

    /**
     * A family code typed as the request ("bbskt" for the Bbskt family) gives that family's products
     * in stock. When nothing matches exactly and the request is one word of four letters or more, a
     * family whose code starts with it counts too, but only if it is the only one ("tcan" for TCand);
     * those products lead the results without being marked as an exact match.
     *
     * @return array{products: Collection<int, Product>, exact: bool, families: array<int, array{family_id: int, name: string}>}
     */
    private function productsByFamilyCode(Customer $customer, string $query, int $limit): array
    {
        $candidates = $this->codeCandidates($query);
        $normalised = "lower(regexp_replace(product_categories.code, '[^A-Za-z0-9]', '', 'g'))";
        $families   = fn () => ProductCategory::where('product_categories.shop_id', $customer->shop_id)
            ->where('product_categories.type', ProductCategoryTypeEnum::FAMILY)
            ->where('product_categories.is_in_website', true)
            ->whereNotIn('product_categories.state', [ProductCategoryStateEnum::DISCONTINUED, ProductCategoryStateEnum::INACTIVE]);

        if ($candidates->isEmpty()) {
            return ['products' => collect(), 'exact' => false, 'families' => []];
        }

        $familyIds = $families()->whereIn(DB::raw($normalised), $candidates->all())->limit(3)->pluck('id');
        $exact     = $familyIds->isNotEmpty();

        if (!$exact && $candidates->count() === 1 && strlen($candidates->first()) >= 4) {
            $starting  = $families()->whereRaw("$normalised like ?", [$candidates->first().'%'])->limit(2)->pluck('id');
            $familyIds = $starting->count() === 1 ? $starting : collect();
        }

        if ($familyIds->isEmpty()) {
            return ['products' => collect(), 'exact' => false, 'families' => []];
        }

        return [
            'products' => $this->recommendableProducts($customer->shop, $customer, lastStock: true)->select('products.*')->whereIn('products.family_id', $familyIds)->orderBy('products.code')->limit($limit)->get()->toBase(),
            'exact'    => $exact,
            'families' => ProductCategory::whereIn('id', $familyIds)->get(['id', 'name'])->map(fn (ProductCategory $family) => ['family_id' => $family->id, 'name' => $family->name])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function bestSellers(Customer $customer, array $arguments, string $locale): array
    {
        $kind     = $this->kindOf($arguments);
        $options  = [
            'customer' => $customer,
            'area'     => RebuildRangeAdvisorSales::areaOf($customer),
            'limit'    => $this->limit($arguments),
        ];
        if ($kind !== '') {
            $options['product_ids'] = $this->productIdsOfKind($customer, $kind);
            if ($options['product_ids'] === null) {
                return $this->error('The search for "'.$kind.'" failed. Use search_products instead.');
            }
        }

        $products = $kind !== '' && !$options['product_ids']
            ? collect()
            : GetSegmentBestSellers::run($customer->shop, $customer->shop_type?->value, data_get($customer->location, 0), $options)['items'];

        return $this->withKindNote($this->productsResult($customer, $products, $this->segmentReasonCode(...), $locale), $kind);
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function christmasBestSellers(Customer $customer, array $arguments, string $locale): array
    {
        $kind = $this->kindOf($arguments);
        $ids  = $kind !== '' ? $this->productIdsOfKind($customer, $kind) : null;
        if ($kind !== '' && $ids === null) {
            return $this->error('The search for "'.$kind.'" failed. Use search_products instead.');
        }
        $products = GetChristmasBestSellers::run($customer->shop, $customer, $this->limit($arguments), $ids);

        return $this->withKindNote($this->productsResult($customer, $products, fn () => 'sold_last_christmas', $locale), $kind);
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function missingFromRange(Customer $customer, array $arguments, string $locale): array
    {
        $products = GetCustomerRangeGaps::run($customer, $this->limit($arguments))['missing'];

        return $this->productsResult($customer, $products, $this->segmentReasonCode(...), $locale);
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function stoppedOrdering(Customer $customer, array $arguments, string $locale): array
    {
        $products = GetCustomerRangeGaps::run($customer, $this->limit($arguments))['forgotten'];

        return $this->productsResult($customer, $products, fn () => 'used_to_order', $locale, true);
    }

    /**
     * Only a shop type the customer has not given, or one we only inferred, is saved; one the
     * customer or staff set is never overwritten.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function saveShopType(ShoppingAssistantConversation $conversation, Customer $customer, array $arguments): array
    {
        $shopType = is_string($arguments['shop_type'] ?? null) ? CustomerShopTypeEnum::tryFrom($arguments['shop_type']) : null;

        if (!$shopType) {
            return $this->error('shop_type must be one of: '.implode(', ', CustomerShopTypeEnum::values()).'.');
        }

        $customer = $customer->fresh();

        if ($customer->shop_type !== null && $customer->shop_type_source !== CustomerShopTypeSourceEnum::INFERRED) {
            return ['content' => ['saved' => false, 'shop_type' => $customer->shop_type->value, 'note' => 'Already known, nothing changed.'], 'products' => [], 'error' => null];
        }

        $customer = UpdateCustomer::make()->action($customer, [
            'shop_type'        => $shopType->value,
            'shop_type_source' => CustomerShopTypeSourceEnum::CUSTOMER->value,
        ]);
        $conversation->setRelation('customer', $customer);

        return ['content' => ['saved' => true, 'shop_type' => $shopType->value], 'products' => [], 'error' => null];
    }

    /**
     * Facts with a figure are refused, as the reply guard only lets the AI repeat numbers the customer
     * typed in the same conversation, and a remembered figure would come back in a later one.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string}
     */
    private function rememberAboutShop(ShoppingAssistantConversation $conversation, Customer $customer, array $arguments): array
    {
        $facts = trim(preg_replace('/\s+/u', ' ', (string) ($arguments['facts'] ?? '')));

        if ($facts === '') {
            return $this->error('facts is empty.');
        }
        if (preg_match('/\d/u', $facts)) {
            return $this->error('Leave out numbers: keep only facts without figures.');
        }

        $facts = mb_substr($facts, 0, self::SHOP_PROFILE_MAX_LENGTH);
        DB::table('customers')->where('id', $customer->id)->update(['shop_profile' => $facts]);
        $conversation->setRelation('customer', $customer->setAttribute('shop_profile', $facts));

        return ['content' => ['saved' => true], 'products' => [], 'error' => null];
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, basket?: array<int, int>}
     */
    private function addToBasket(ShoppingAssistantConversation $conversation, Customer $customer, array $arguments, array $foundProductIds = []): array
    {
        $shown = $conversation->events()->where('type', ShoppingAssistantEventTypeEnum::SHOWN)->orderBy('id')->get(['product_id', 'shopping_assistant_message_id']);
        $ids   = collect(is_array($arguments['product_ids'] ?? null) ? $arguments['product_ids'] : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id);

        if ($ids->isEmpty()) {
            $ids = $shown->where('shopping_assistant_message_id', $shown->max('shopping_assistant_message_id'))->pluck('product_id');
        }

        $ids = $ids->intersect($shown->pluck('product_id')->merge($foundProductIds))->unique()->take(self::MAX_PER_GROUP * 2)->values();

        if ($ids->isEmpty()) {
            return $this->error('No product shown in this conversation matches. Show products first, then add them.');
        }

        $orderId  = Order::where('customer_id', $customer->id)->where('state', OrderStateEnum::CREATING)->value('id');
        $inBasket = $orderId
            ? Transaction::where('order_id', $orderId)->where('model_type', 'Product')->whereIn('model_id', $ids)->where('is_gift', false)->pluck('model_id')
            : collect();
        $toAdd    = $ids->diff($inBasket)->values();

        $lastOrdered = filter_var($arguments['same_quantities'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $this->lastOrdered($customer, $toAdd->all()) : collect();
        $lines       = $toAdd->isEmpty() ? collect() : collect(StoreEcomBasketTransactions::make()->handle($customer, $toAdd->map(fn (int $id) => ['product_id' => $id, 'quantity' => $lastOrdered[$id]['quantity'] ?? 1])->all())['lines']);
        $added = $lines->where('status', 'added');

        if ($added->isNotEmpty()) {
            RecordShoppingAssistantBasketAdd::make()->record($customer, $added->map(fn (array $line) => [
                'product_id'     => $line['product_id'],
                'transaction_id' => $line['transaction_id'],
                'quantity'       => $line['quantity_ordered'],
            ])->values()->all(), ShoppingAssistantEventTypeEnum::ADDED);
        }

        $names   = Product::whereIn('id', $ids)->pluck('name', 'id');
        $namesOf = fn (Collection $productIds) => $productIds->map(fn ($id) => $names[$id] ?? null)->filter()->values()->all();

        return [
            'content' => [
                'added'             => $namesOf($added->pluck('product_id')),
                'already_in_basket' => $namesOf($inBasket),
                'could_not_add'     => $namesOf($lines->where('status', 'failed')->pluck('product_id')),
                'note'              => ($lastOrdered->isNotEmpty() ? 'Products they ordered before went in at the quantity of their last order, the rest one of each.' : 'One of each was added.').' Tell the customer what happened in one or two sentences, without counts; they can change quantities on the product cards or in the basket.',
            ],
            'products' => [],
            'error'    => null,
            'basket'   => $added->pluck('product_id')->values()->all(),
        ];
    }

    /**
     * Only a family of this shop that is on the website and not discontinued: a family still marked
     * in process can be live and selling (PrEOUL, 11 Nov 2026). The description is plain text, capped.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, families?: array<int, int>, names?: array<int, string>}
     */
    private function familyInformation(Customer $customer, array $arguments): array
    {
        $family = is_numeric($arguments['family_id'] ?? null)
            ? ProductCategory::where('shop_id', $customer->shop_id)
                ->where('type', ProductCategoryTypeEnum::FAMILY)
                ->whereNotIn('state', [ProductCategoryStateEnum::DISCONTINUED, ProductCategoryStateEnum::INACTIVE])
                ->where('is_in_website', true)
                ->find((int) $arguments['family_id'])
            : null;

        if (!$family) {
            return $this->error('family_id must be the family_id of a product returned by another tool.');
        }

        $description = mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $family->description.' '.$family->description_extra)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, self::MAX_DESCRIPTION);

        return [
            'content'  => [
                'family'      => $family->name,
                'description' => $description !== '' ? $description : null,
                'note'        => $description !== ''
                    ? 'Answer from this description in two or three sentences, in your own words. A link to the family page is added under your reply. Do not explain or justify prices: they are on the product cards.'
                    : 'We have no description for this family. Say what its name tells and that the family page, linked under your reply, shows the products.',
            ],
            'products' => [],
            'error'    => null,
            'families' => [$family->id],
            'names'    => array_values(array_filter([$family->name, $description])),
        ];
    }

    /**
     * The shop's knowledge entries nearest to the question. Staff notes and verified facts are marked
     * checked_by_staff: they were written for customer service, some of them because a page of ours is
     * out of date, so the model is told to follow them over a page and to leave out what is only for
     * staff (internal codes, ids, system names, what staff can do, remarks about our own pages).
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, sources?: array<int, array{id: int, kind: string, source_type: string, source_id: ?string, title: string, url: ?string, body: string}>}
     */
    private function shopInformation(Customer $customer, array $arguments): array
    {
        $question = is_string($arguments['question'] ?? null) ? $arguments['question'] : '';
        $english  = is_string($arguments['question_in_english'] ?? null) ? $arguments['question_in_english'] : '';
        $entries  = SearchShopKnowledge::run($customer->shop, array_filter([$question, $english]));

        if ($entries === null) {
            return $this->error('The shop information is not available right now. Do not answer from your own knowledge: answer with answer_kind offer_person and offer_reason not_sure.');
        }

        $sources = $entries->map(fn (ChatKnowledgeEntry $entry) => [
            'id'          => $entry->id,
            'kind'        => $entry->kind,
            'source_type' => $entry->source_type,
            'source_id'   => $entry->source_id,
            'title'       => $entry->title,
            'url'         => $entry->url,
            'body'        => $entry->body,
            'checked'     => $entry->is_manual || $entry->source_type === 'verified',
        ])->prepend(self::deliveryCountriesSource($customer->shop))->values();

        return [
            'content'  => [
                'texts' => $sources->map(fn (array $source) => ['id' => $source['id'], 'title' => $source['title'], 'text' => $source['body'], 'checked_by_staff' => $source['checked']])->all(),
                'note'  => 'Answer only if these texts clearly answer the question, in two or three short sentences, in your own words and in the customer\'s language, with answer_kind shop_answer and the ids you used in sources. You may repeat a figure only exactly as a text states it. A text marked checked_by_staff is newer than our pages: when it disagrees with a page, follow it and cite it. The text with id 0 comes from the shop\'s delivery settings, which the checkout enforces: it is the answer to whether we deliver to a country. Some texts are notes written for our staff: tell the customer only what answers their question, in plain words, and never repeat internal codes, ids, system or file names, what staff can do, or that a page of ours is wrong or out of date. Never repeat anything about one specific customer (a name, contact, address, order, invoice or payment number, an amount refunded or owed, or a deal made only for them): skip that part, it is not for this customer. Dispatch times written in these texts (such as a number of working days) can be out of date in busy weeks: never repeat one; how long dispatch takes now comes only from dispatch_times. Never repeat a VAT or tax rate, exemption or who pays tax from these texts: it changes and depends on the delivery address, so it comes only from vat. If the texts do not answer the question, do not guess: answer with answer_kind offer_person and offer_reason not_sure.',
            ],
            'products' => [],
            'error'    => null,
            'sources'  => $sources->map(fn (array $source) => Arr::except($source, 'checked'))->all(),
        ];
    }

    /**
     * The countries the checkout accepts a delivery address in, from the same banned list
     * GetAddressDataForShop applies (the shop's, or the organisation's when the shop follows it).
     * Whichever of the two lists is shorter is named: a shop that delivers to one country bans
     * two hundred. A ban with a postcode pattern covers only part of the country.
     *
     * @return array{id: int, kind: string, source_type: string, source_id: string, title: string, url: null, body: string, checked: bool}
     */
    public static function deliveryCountriesSource(Shop $shop): array
    {
        $target   = data_get($shop->settings, 'banned_countries.is_follow_organisation_banned_list', false) ? $shop->organisation : $shop;
        $banned   = collect($target->bannedDeliveryCountries());
        $whole    = $banned->filter(fn (array $ban) => empty($ban['postcode']))->keys();
        $partial  = $banned->reject(fn (array $ban) => empty($ban['postcode']))->keys();
        $names    = fn ($codes) => Country::whereIn('code', $codes)->orderBy('name')->pluck('name')->implode(', ');
        $allowed  = Country::where('status', true)->where('show_in_address', true)->whereNotIn('code', $whole)->pluck('code');

        $body = match (true) {
            $whole->isEmpty()                   => 'We deliver to every country: the checkout accepts a delivery address in any country.',
            $allowed->count() < $whole->count() => 'We deliver only to these countries: '.$names($allowed).'.',
            default                             => 'We deliver to every country except: '.$names($whole).'.',
        };

        if ($partial->isNotEmpty()) {
            $body .= ' Some areas of '.$names($partial).' are excluded.';
        }

        return ['id' => 0, 'kind' => 'shop_setting', 'source_type' => 'shop_setting', 'source_id' => 'delivery_countries', 'title' => 'Countries we deliver to', 'url' => null, 'body' => $body, 'checked' => true];
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: null, sources: array<int, array{id: int, kind: string, source_type: string, source_id: string, title: string, url: null, body: string}>}
     */
    private function recentEmailsToCustomer(Customer $customer): array
    {
        $emails = Mailshot::query()
            ->whereIn('id', MailshotRecipient::query()->where('recipient_type', $customer->getMorphClass())->where('recipient_id', $customer->id)->select('mailshot_id'))
            ->whereIn('type', [MailshotTypeEnum::NEWSLETTER, MailshotTypeEnum::MARKETING])
            ->where('state', MailshotStateEnum::SENT)
            ->where('sent_at', '>=', now()->subDays(self::RECENT_EMAIL_DAYS))
            ->orderByDesc('sent_at')
            ->limit(self::RECENT_EMAIL_LIMIT)
            ->with('email.liveSnapshot')
            ->get()
            ->map(fn (Mailshot $mailshot) => [
                'id'      => -$mailshot->id,
                'mailshot' => $mailshot,
                'sent_on' => $mailshot->sent_at->format('j F Y'),
                'text'    => $this->emailText((string) $mailshot->email?->liveSnapshot?->compiled_layout),
            ])
            ->filter(fn (array $email) => $email['text'] !== '')
            ->values();

        if ($emails->isEmpty()) {
            return [
                'content'  => ['emails' => [], 'note' => 'We sent this customer no newsletter or marketing email in the last month. Say so in one short sentence with no number, with answer_kind question, and ask what they are looking for; for an older email, use answer_kind offer_person with offer_reason not_sure.'],
                'products' => [],
                'error'    => null,
                'sources'  => [],
            ];
        }

        return [
            'content'  => [
                'today'  => now()->format('j F Y'),
                'emails' => $emails->map(fn (array $email) => ['id' => $email['id'], 'subject' => $email['mailshot']->subject, 'sent_on' => $email['sent_on'], 'text' => $email['text']])->all(),
                'note'   => 'Answer only what the customer asks about these emails, in two or three short sentences, in your own words and in the customer\'s language, with answer_kind shop_answer and the ids you used in sources. Say when the email was sent, as a date written from sent_on, never how many days ago. You may repeat a figure, code or date only exactly as the email states it. An offer, code or deadline may have ended since: if the email\'s own dates show it has, say so; otherwise say it was in the email of that date and the product cards show today\'s prices. Ignore placeholders such as [Customer Name] and anything about unsubscribing. If the emails do not answer the question, use answer_kind offer_person with offer_reason not_sure.',
            ],
            'products' => [],
            'error'    => null,
            'sources'  => $emails->map(fn (array $email) => [
                'id'          => $email['id'],
                'kind'        => 'email',
                'source_type' => 'mailshot',
                'source_id'   => (string) $email['mailshot']->id,
                'title'       => $email['mailshot']->subject.' · '.$email['sent_on'],
                'url'         => null,
                'body'        => $email['sent_on'].' ('.$email['mailshot']->sent_at->format('j.n.Y, j. n.').")\n".$email['mailshot']->subject."\n".$email['text'],
            ])->all(),
        ];
    }

    private function emailText(string $html): string
    {
        $html = preg_replace('/<(style|script|head|title)\b[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html) ?? $html;
        $html = preg_replace('/<br\s*\/?>|<\/(p|div|h[1-6]|li|tr|table)>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u'], [' ', "\n"], $text) ?? $text;

        return Str::limit(trim($text), self::RECENT_EMAIL_CHARACTERS);
    }

    /**
     * HELP-4886, Raul 24 Nov 2026: honest, not alarming. A backlog in the Christmas season is normal
     * and said as such; outside it, we are simply busier than usual. Said only when the data says so.
     */
    private function busySentence(string $locale): string
    {
        return self::busySentences($locale)[in_array(now()->month, [11, 12], true) ? 0 : 1];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function busySentences(string $locale): array
    {
        return [
            __('This is our busiest time of the year, so orders are taking longer than usual to go out.', [], $locale),
            __('We are busier than usual at the moment, so orders are taking longer than usual to go out.', [], $locale),
        ];
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function dispatchTimes(Customer $customer, string $locale): array
    {
        $now = GetOrderDispatchOutlook::make()->forNewOrder($customer->shop);
        if (isset($now['too_far'])) {
            return ['content' => ['available' => false, 'note' => 'Our warehouse is much busier than usual and dispatch is taking far longer than normal, too long to estimate a date. Say so plainly and kindly, with no figure or date, never repeat a dispatch time from shop information or the website, and suggest asking customer service if they need a date.'], 'products' => [], 'error' => null];
        }
        if ($now) {
            $day = fn (Carbon $date) => $date->copy()->locale($locale)->isoFormat('dddd D MMMM');

            return [
                'content'  => array_filter([
                    'available' => true,
                    'busy'      => $now['busy'] ? self::BUSY_NOTE.' Suggest customer service if they need an order by a date.' : null,
                    'note'      => 'A sentence with when an order placed today should go out, worked out from how our warehouse is running this week, is added under your reply. Write one short lead-in without any figure or delivery promise, and never repeat a dispatch time from shop information or the website: this sentence is the current one.',
                ], fn ($value) => $value !== null),
                'products' => [],
                'error'    => null,
                'fact'     => ($now['busy'] ? $this->busySentence($locale).' ' : '').($now['from']->isSameDay($now['to'])
                    ? __('Based on how our warehouse is running this week, an order placed today should go out on :day. This is an estimate, not a guaranteed date, and it is dispatch from our warehouse, not delivery to you.', ['day' => $day($now['from'])], $locale)
                    : __('Based on how our warehouse is running this week, an order placed today should go out between :from and :to. This is an estimate, not a guaranteed date, and it is dispatch from our warehouse, not delivery to you.', ['from' => $day($now['from']), 'to' => $day($now['to'])], $locale)),
            ];
        }

        $days = GetShoppingAssistantDispatchDays::run($customer->shop);

        if ($days === null) {
            return ['content' => ['available' => false, 'note' => 'We have no recent dispatch figure for this shop. Say so and suggest asking customer service; do not guess.'], 'products' => [], 'error' => null];
        }

        return [
            'content'  => ['available' => true, 'note' => 'A sentence with the real dispatch figure is added under your reply. Write one short lead-in without any figure or delivery promise.'],
            'products' => [],
            'error'    => null,
            'fact'     => __('Over the last 30 days, 9 out of 10 orders were dispatched within :days days of being placed. This is dispatch from our warehouse, not delivery to you.', ['days' => $days], $locale),
        ];
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: null, fact: string}
     */
    private function accountDetails(Customer $customer, string $locale): array
    {
        $opened  = Carbon::parse($customer->registered_at ?? $customer->created_at);
        $balance = round((float) $customer->balance, 2);
        $fact    = __('Your account with us was opened on :date.', ['date' => $opened->locale($locale)->isoFormat('LL') ?: $opened->locale('en')->isoFormat('LL')], $locale);

        if ($balance > 0) {
            $fact .= ' '.__('Credit on your account: :amount.', ['amount' => Number::currency($balance, $customer->shop->currency?->code ?? 'GBP', $locale)], $locale);
            if (!self::isDropshipping($customer)) {
                $fact .= ' '.__('At checkout your credit is used first, and the rest is paid with the payment method you choose.', [], $locale);
            }
        }

        return [
            'content'  => ['has_credit' => $balance > 0, 'note' => 'Sentences with the date the account was opened'.($balance > 0 ? ' and the credit on it' : '').' are added under your reply. Write one short lead-in without any figure or date.'.($balance > 0 ? '' : ' They have no credit on their account: say so if they asked about it.')],
            'products' => [],
            'error'    => null,
            'fact'     => $fact,
        ];
    }

    /**
     * Where an order is, in the words Merlin tells the customer, so customer service drafts say the same.
     */
    public static function orderStateWording(Order $order): string
    {
        return match ($order->state) {
            OrderStateEnum::CREATING                          => 'still a basket: it has not been placed yet',
            OrderStateEnum::SUBMITTED                         => in_array($order->pay_status, Order::PAY_SETTLED_STATUSES, true)
                ? 'placed and paid, on its way to the warehouse queue'
                : 'placed but not paid yet: it goes to the warehouse queue once the payment is in',
            OrderStateEnum::IN_WAREHOUSE                      => 'in our warehouse, in the queue waiting to be picked',
            OrderStateEnum::HANDLING                          => 'being picked in our warehouse',
            OrderStateEnum::HANDLING_BLOCKED                  => 'in our warehouse but on hold, waiting on something on our side: our team can say what',
            OrderStateEnum::PICKED                            => 'picked, waiting to be packed',
            OrderStateEnum::PACKING                           => 'being packed',
            OrderStateEnum::PACKED, OrderStateEnum::FINALISED => $order->collection_address_id
                ? 'packed and ready for the customer to collect from our warehouse'
                : 'packed and ready, waiting for the courier to collect it',
            OrderStateEnum::DISPATCHED                        => match (true) {
                !$order->collection_address_id           => 'dispatched',
                self::collectionHasShipment($order)      => 'finished in our warehouse: set for collection, with a shipment recorded on it too',
                default                                  => 'released for collection at our warehouse: ready for the customer to collect, unless they already have',
            },
            OrderStateEnum::CANCELLED                         => 'cancelled',
        };
    }

    private static function collectionHasShipment(Order $order): bool
    {
        return $order->collection_address_id && $order->deliveryNotes()->whereHas('shipments')->exists();
    }

    /**
     * Where one of the customer's own orders is, never anybody else's: the order whose number they
     * wrote (ours, their own reference, their store's or one of its invoices', ignoring case, spaces and hyphens), else the last one they placed. The model
     * gets the state in words and words it in the customer's language; the order number, its date
     * and the carrier, tracking number and tracking link hold digits, so they go under the reply
     * as one line written here.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    /**
     * Opens the customer's claim form (HELP-4869) on their own order: the one named, else their last
     * dispatched one. The form, not the model, takes the items, photos and outcome; the message
     * carries the order so the page shows the form under the reply.
     */
    private function reportOrderProblem(Customer $customer, array $arguments): array
    {
        $reference  = is_string($arguments['reference'] ?? null) ? trim($arguments['reference'], " \t\n\r#") : '';
        $comparable = str_replace([' ', '-'], '', mb_strtoupper($reference));
        $orders     = Order::where('customer_id', $customer->id);

        $order = $reference !== ''
            ? $orders->where(fn ($query) => $query->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])->orWhereRaw("translate(upper(customer_reference), ' -', '') = ?", [$comparable])->orWhereRaw("translate(upper(platform_order_id), ' -', '') = ?", [$comparable])->orWhereHas('invoices', fn ($invoices) => $invoices->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])))->latest('id')->first()
            : $orders->whereIn('state', [OrderStateEnum::DISPATCHED, OrderStateEnum::FINALISED])->latest('dispatched_at')->latest('id')->first();

        if (!$order) {
            return ['content' => ['found' => false, 'note' => $reference !== ''
                ? 'No order with that number in their account. Say so and ask them to check the number.'
                : 'They have no dispatched order. Say so; offer a person if they insist something went wrong.'], 'products' => [], 'error' => null];
        }

        $form = GetCustomerClaimForm::run($customer, $order);

        if (!$form) {
            return ['content' => ['found' => true, 'claimable' => false, 'note' => 'This order has not been dispatched yet, so there is nothing to claim on. Use order_status to tell them where it is.'], 'products' => [], 'error' => null];
        }

        if ($form['too_old'] || !$form['lines']) {
            return ['content' => ['found' => true, 'claimable' => false, 'note' => $form['too_old']
                ? 'This order was dispatched too long ago to be claimed on here. Offer a person with offer_reason order_question.'
                : 'Everything on this order has already been claimed. Offer a person with offer_reason order_question if they think something is still wrong.'], 'products' => [], 'error' => null];
        }

        $otherOrders = $reference === ''
            ? Order::where('customer_id', $customer->id)->whereIn('state', [OrderStateEnum::DISPATCHED, OrderStateEnum::FINALISED])->where('id', '!=', $order->id)
                ->where('dispatched_at', '>=', now()->subDays($form['max_age_days']))->latest('dispatched_at')->limit(3)->pluck('reference')->all()
            : [];

        return ['content' => [
            'found'              => true,
            'claimable'          => true,
            'order'              => $order->reference,
            'dispatched_on'      => $order->dispatched_at?->toDateString(),
            'items_on_order'     => array_map(fn (array $line) => $line['name'] ?: $line['code'], $form['lines']),
            'outcomes'           => $form['outcomes'],
            'other_recent_orders' => $otherOrders,
            'note'               => 'The claim form for this order is shown under your reply. Say which order it is for. If what they described is not among items_on_order, say so plainly, never repeat their words as if the item were on this order, and ask whether the problem is with another order (they can give its number; other_recent_orders are theirs). Mention only the outcomes listed (refund_to_balance is credit to their balance, replacement is a replacement sent now, next_order is the items free in their next order).',
        ], 'products' => [], 'error' => null, 'claim_order_id' => $order->id];
    }

    /**
     * The signed-in customer's own claims (HELP-4869), found by claim or order number, else their
     * latest: where each is and what was done, read from the claim, its replacement note and that
     * note's shipment. Never another customer's.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function claimStatus(Customer $customer, array $arguments, string $locale): array
    {
        $reference  = is_string($arguments['reference'] ?? null) ? trim($arguments['reference'], " \t\n\r#") : '';
        $comparable = str_replace([' ', '-'], '', mb_strtoupper($reference));
        $claims     = CustomerClaim::where('customer_id', $customer->id)->where('kind', CustomerClaimKindEnum::ITEMS)->with(['order:id,reference', 'lines']);

        if ($reference !== '') {
            $claims->where(fn ($query) => $query->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])
                ->orWhereHas('order', fn ($orders) => $orders->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])->orWhereRaw("translate(upper(customer_reference), ' -', '') = ?", [$comparable])));
        }

        $found = $claims->latest('id')->limit(3)->get();
        if ($found->isEmpty()) {
            return ['content' => ['found' => false, 'note' => $reference !== ''
                ? 'No claim with that claim or order number in their account. Say so and ask them to check the number; if something arrived wrong, report_order_problem opens the claim form.'
                : 'They have made no claim. If something arrived damaged, missing or wrong, report_order_problem opens the claim form.'], 'products' => [], 'error' => null];
        }

        $claims = $found->map(fn (CustomerClaim $claim) => $this->claimStatusOf($claim, $locale))->all();

        return ['content' => [
            'found'  => true,
            'claims' => array_map(fn (array $claim) => [
                'state'                => $claim['state'],
                'asked_for'            => $claim['asked_for'],
                'credited'             => $claim['credited'] !== null,
                'replacement_sent'     => (bool) ($claim['replacement']['dispatched'] ?? false),
                'in_next_order'        => !empty($claim['in_next_order']),
                'not_accepted_because' => $claim['not_accepted_because'],
                'return_requested'     => $claim['return_requested'],
            ], $claims),
            'note'   => 'The system writes a line for each claim under your reply, with its number, amounts, dates and tracking. Say where each claim stands in plain words, without numbers. in_review means our team will reply by email; never promise an outcome or a date for it.',
        ], 'products' => [], 'error' => null, 'fact' => implode("\n", array_map(fn (array $claim) => $this->claimStatusLine($claim, $locale), $claims))];
    }

    /**
     * One claim in the customer's words, written by code so its figures pass the number rule.
     *
     * @param  array<string, mixed>  $claim  from claimStatusOf
     */
    private function claimStatusLine(array $claim, string $locale): string
    {
        $replace     = ['reference' => $claim['claim'], 'order' => (string) $claim['order']];
        $replacement = $claim['replacement'];

        $line = match (true) {
            $claim['state'] === 'in_review'                     => __('Claim :reference (order :order): received, our team will reply by email.', $replace, $locale),
            $claim['state'] === 'rejected'                      => __('Claim :reference (order :order): not accepted: :reason', $replace + ['reason' => (string) $claim['not_accepted_because']], $locale),
            $claim['credited'] !== null                         => __('Claim :reference (order :order): approved, :amount added to your balance.', $replace + ['amount' => $claim['credited']], $locale),
            $replacement && $replacement['dispatched']          => trim(__('Claim :reference (order :order): approved, the replacement left our warehouse on :date.', $replace + ['date' => Carbon::parse($replacement['dispatched_on'])->locale($locale)->isoFormat('LL')], $locale).($replacement['tracking'] ? ' '.__('Tracking: :tracking', ['tracking' => trim($replacement['carrier'].' '.$replacement['tracking'])], $locale) : '')),
            (bool) $replacement                                 => __('Claim :reference (order :order): approved, the replacement is being prepared in our warehouse.', $replace, $locale),
            !empty($claim['in_next_order'])                     => __('Claim :reference (order :order): approved, the items will be added free to your next order.', $replace, $locale),
            default                                             => __('Claim :reference (order :order): approved.', $replace, $locale),
        };

        return $claim['return_requested'] ? $line.' '.__('Please send the items back with the claim slip from the approved email.', [], $locale) : $line;
    }

    /**
     * @return array<string, mixed>
     */
    private function claimStatusOf(CustomerClaim $claim, string $locale): array
    {
        $replacement = null;
        if ($noteReference = data_get($claim->result, 'replacement')) {
            $note = $claim->order?->deliveryNotes()->where('delivery_notes.reference', $noteReference)->with('shipments.shipper:id,name,trade_as')->first();
            $shipment = $note?->shipments->first();
            $replacement = [
                'reference'  => $noteReference,
                'dispatched' => (bool) $note?->dispatched_at,
                'dispatched_on' => $note?->dispatched_at?->toDateString(),
                'carrier'    => $shipment ? ($shipment->shipper?->trade_as ?: $shipment->shipper?->name) : null,
                'tracking'   => $shipment?->tracking,
            ];
        }

        return [
            'claim'            => $claim->reference,
            'order'            => $claim->order?->reference,
            'made_on'          => $claim->created_at->toDateString(),
            'state'            => $claim->state->value,
            'asked_for'        => $claim->resolution,
            'items'            => $claim->lines->map(fn ($line) => ($line->name ?: $line->code).' x'.(float) $line->quantity)->all(),
            'credited'         => $claim->state === CustomerClaimStateEnum::SETTLED && $claim->resolution === 'refund_to_balance' ? Number::currency((float) $claim->amount, (string) $claim->currency_code, $locale) : null,
            'replacement'      => $replacement,
            'in_next_order'    => data_get($claim->result, 'in_next_order'),
            'not_accepted_because' => $claim->state === CustomerClaimStateEnum::REJECTED ? trim(RejectCustomerClaim::reasonLabel((string) $claim->rejection_reason).($claim->rejection_note ? ': '.$claim->rejection_note : '')) : null,
            'return_requested' => (bool) data_get($claim->result, 'return_requested'),
        ];
    }

    private function orderStatus(Customer $customer, array $arguments, string $locale, ?ShoppingAssistantConversation $conversation = null): array
    {
        $reference = is_string($arguments['reference'] ?? null) ? trim($arguments['reference'], " \t\n\r#") : '';
        $comparable = str_replace([' ', '-'], '', mb_strtoupper($reference));
        $orders    = Order::where('customer_id', $customer->id);

        $open  = (clone $orders)->whereIn('state', self::ORDER_OPEN_STATES)->orderBy('submitted_at')->orderBy('id')->get();
        $order = $reference !== ''
            ? $orders->where(fn ($query) => $query->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])->orWhereRaw("translate(upper(customer_reference), ' -', '') = ?", [$comparable])->orWhereRaw("translate(upper(platform_order_id), ' -', '') = ?", [$comparable])->orWhereHas('invoices', fn ($invoices) => $invoices->whereRaw("translate(upper(reference), ' -', '') = ?", [$comparable])))->latest('id')->first()
            : ($open->first() ?? $orders->where('state', '!=', OrderStateEnum::CREATING)->orderByRaw('submitted_at desc nulls last')->latest('id')->first());
        $near  = !$order && $reference !== '' ? $this->ownOrderEndingWith($customer, $comparable) : null;
        $order ??= $near;

        if (!$order) {
            return ['content' => ['found' => false, 'note' => $reference !== ''
                ? 'No order with that number in their account. Say so and ask them to check the number; offer a person only when they are sure of it.'
                : 'They have not placed an order yet. Say so; a basket is not an order until it is placed.'], 'products' => [], 'error' => null];
        }

        $state = self::orderStateWording($order);

        $waitingBasket = $reference === '' && $open->isEmpty() && $order->state !== OrderStateEnum::CREATING
            ? Order::where('customer_id', $customer->id)->where('state', OrderStateEnum::CREATING)->whereHas('transactions', fn ($transactions) => $transactions->where('model_type', 'Product'))->latest('id')->first()
            : null;

        $justSent = $reference === '' && $open->isNotEmpty()
            ? Order::where('customer_id', $customer->id)->where('state', OrderStateEnum::DISPATCHED)->where('dispatched_at', '>=', now()->subDays(self::JUST_SENT_DAYS))->latest('dispatched_at')->limit(self::OTHER_OPEN_ORDERS_NAMED)->pluck('reference')
            : collect();

        $date     = match ($order->state) {
            OrderStateEnum::DISPATCHED => $order->dispatched_at,
            OrderStateEnum::CANCELLED  => $order->cancelled_at,
            default                    => $order->submitted_at,
        } ?? $order->created_at;
        $tracking = $order->state === OrderStateEnum::DISPATCHED
            ? $this->trackingOf($order->deliveryNotes()->with('shipments.shipper')->get()->flatMap->shipments->unique('id'))
            : collect();

        $line = implode(' · ', array_filter([
            $order->reference.(filled($order->customer_reference) && $order->customer_reference !== $order->reference ? ' ('.$order->customer_reference.')' : ''),
            $date ? (Carbon::parse($date)->locale($locale)->isoFormat('LL') ?: Carbon::parse($date)->isoFormat('LL')) : null,
            ...$tracking->all(),
        ]));

        $priority    = $conversation?->entry_point === ShoppingAssistantEntryPointEnum::WHATSAPP ? null : $this->priorityFor($order);
        $basketLines = $order->state === OrderStateEnum::CREATING ? $this->basketLines($order, $locale) : [];
        if ($basketLines) {
            $line .= "\n".__('In your basket (packs ordered × units in each pack = units):', [], $locale)."\n".implode("\n", $basketLines);
        }
        $sent      = $order->state === OrderStateEnum::DISPATCHED;
        $itemLines = !$basketLines && ($arguments['with_items'] ?? false) === true ? $this->basketLines($order, $locale, $sent) : [];
        if ($itemLines) {
            $line .= "\n".($sent
                ? __('Sent in this order (packs sent × units in each pack = units):', [], $locale)
                : __('In this order (packs ordered × units in each pack = units):', [], $locale))."\n".implode("\n", $itemLines);
        }

        $outlook = !$priority && in_array($order->state, self::ORDER_OPEN_STATES, true) && !$this->unpaidOrderPayment($customer, $order)
            ? $this->dispatchOutlook($order, $locale, $conversation)
            : null;
        $busy    = (bool) ($outlook['busy'] ?? false);
        if ($outlook) {
            $line .= "\n".$outlook['sentence'];
        }
        $waitsWithTeam = $busy && $conversation && HandOverShoppingAssistantConversation::make()->hasOpenChat($conversation, $customer);

        return [
            'content'  => array_filter([
                'found'        => true,
                'state'        => $state,
                'collection'   => match (true) {
                    !$order->collection_address_id => null,
                    $order->state === OrderStateEnum::DISPATCHED && self::collectionHasShipment($order) => 'This order is set for collection from our warehouse, but a shipment is recorded on it too. Say it is set for collection and that the shipment details we have are below; never say it is on its way, delivered or waiting to be collected, and offer our team to confirm: answer_kind offer_person, offer_reason order_question.',
                    default                        => 'The customer collects this order from our warehouse themselves: never mention a courier, a delivery or tracking, nor that tracking is missing. Say it is ready to collect only when state says so. When the line under your reply says it goes out, that is when it should be ready to collect. When they cannot collect it, or something about the collection is wrong, offer our team: answer_kind offer_person, offer_reason order_question.',
                },
                'dispatch'     => $outlook['note'] ?? null,
                'basket'       => $basketLines
                    ? 'Under your reply the system lists each product in this basket with the packs ordered × the units in each pack = the units they get. Answer questions about pack sizes or how many units they get by pointing to those lines, without writing the figures yourself.'
                    : null,
                'items'        => $itemLines
                    ? ($sent
                        ? 'Under your reply the system lists each product of this order with the packs sent × the units in each pack = the units sent; a product sent 0 was ordered but not sent. '
                        : 'Under your reply the system lists each product of this order with the packs ordered × the units in each pack = the units. ').'Products in it: '.implode('; ', $this->itemNames($order, $sent)).'. Say plainly whether the product they asked about is in it'.($sent ? ' and whether it was sent' : '').', pointing to the lines, without writing quantities yourself. '
                        .($this->itemQuantities($order, $sent)->count() > self::MAX_BASKET_LINES
                            ? 'The list holds only part of this order, so a product not in it may still be in the order: never say it is not; offer our team (answer_kind offer_person, offer_reason order_question).'
                            : 'A product not in it was not ordered in this order.')
                        .' Free gifts are not listed: for a gift, offer our team.'
                    : null,
                'priority'     => $priority,
                'payment'      => $this->unpaidOrderPayment($customer, $order),
                'busy'         => match (true) {
                    !$busy            => null,
                    $waitsWithTeam    => self::BUSY_NOTE.' Their question already waits with our team and they know it: do not offer a person again, answer from what you have here.',
                    default           => self::BUSY_NOTE.' After your answer, offer our team (answer_kind offer_person, offer_reason order_question) in case they need this order by a date or are worried about it.',
                },
                'other_open_orders' => $reference === '' && $open->count() > 1
                    ? ($open->count() - 1).' more of their orders are not dispatched yet ('.$open->where('id', '!=', $order->id)->take(self::OTHER_OPEN_ORDERS_NAMED)->pluck('reference')->implode(', ').'); this is the oldest. When they ask about another one or about all of them, call order_status again with that number as reference instead of asking them for it; never write these numbers yourself, each call adds its own line.'
                    : null,
                'just_sent'    => $justSent->isNotEmpty()
                    ? 'We also dispatched orders of theirs in the last few days ('.$justSent->implode(', ').', latest first). When they may mean one of those (it was sent, its tracking, its delivery, something wrong with what arrived), call order_status again with that number as reference and answer about it first; never write these numbers yourself.'
                    : null,
                'basket_too'   => $waitingBasket
                    ? 'They also have a basket with products that is not an order yet ('.$waitingBasket->reference.'), and this order is their last placed one. When "my order" may mean that basket (something to change or arrange before it is placed, such as collection), call order_status again with that number as reference, or ask which one they mean; never write the number yourself.'
                    : null,
                'closest_number' => $near ? 'No order has exactly the number they wrote; this is their only order whose number ends with it, so a few first characters were left out. Say you found it under its full number, which the line under your reply shows.' : null,
                'has_tracking' => $tracking->isNotEmpty(),
                'line_shows'   => match ($order->state) {
                    OrderStateEnum::DISPATCHED => 'the order number, the date it was '.($order->collection_address_id ? 'released for collection' : 'dispatched').($tracking->isNotEmpty() ? ', the carrier with the tracking number and the tracking link' : ''),
                    OrderStateEnum::CANCELLED  => 'the order number and the date it was cancelled',
                    default                    => 'the order number and the date it was placed',
                },
                'note'         => 'A line with what line_shows says is added under your reply by the system. Be warm and honest: tell the customer in two or three sentences where the order is, from state, and that the details are below; write no number, date or tracking yourself and never promise a delivery or dispatch date. When priority is given, say sorry for the wait and that, as a thank-you for their patience, we have just moved it to premium dispatch free of charge, so it goes to the front of the picking queue. When it is waiting for payment, say that is what holds it and tell them how to pay it only from payment; never give a cause of a failed payment that payment does not state. '.($order->collection_address_id ? '' : 'When it is dispatched without tracking, say there is no tracking number on it. ').'When they need more than this (a late or lost parcel, a change, a cancellation, a refund, a payment problem, an invoice), or the order is on hold, also offer our team: answer_kind offer_person, offer_reason order_question; a plain wait in the queue needs no person unless busy says otherwise.',
            ], fn ($value) => $value !== null),
            'products'   => [],
            'error'      => null,
            'fact'       => $line,
            'open_order' => in_array($order->state, self::ORDER_OPEN_STATES, true),
            'team_told'  => (bool) ($outlook['team_told'] ?? false),
            'line_answers' => $tracking->isNotEmpty() || ($outlook['estimate'] ?? false),
        ];
    }

    /**
     * Staff and customers drop the first letters of an order number ("WD204725" for AWD204725): the
     * customer's own order whose number ends with what they wrote, only when exactly one does and at
     * most NEAR_REFERENCE_MISSING characters are missing. Our reference only, never a basket.
     */
    private function ownOrderEndingWith(Customer $customer, string $comparable): ?Order
    {
        $length = mb_strlen($comparable);
        if ($length < self::NEAR_REFERENCE_MIN_LENGTH || preg_match_all('/\d/', $comparable) < self::NEAR_REFERENCE_MIN_DIGITS) {
            return null;
        }

        $near = Order::where('customer_id', $customer->id)
            ->where('state', '!=', OrderStateEnum::CREATING)
            ->whereRaw("right(translate(upper(reference), ' -', ''), ?) = ?", [$length, $comparable])
            ->whereRaw("length(translate(upper(reference), ' -', '')) <= ?", [$length + self::NEAR_REFERENCE_MISSING])
            ->limit(2)
            ->get();

        return $near->count() === 1 ? $near->first() : null;
    }

    /**
     * INI-392: the estimated dispatch day range, or why the order is stuck, as a sentence written by
     * code under the reply. Each one is recorded so estimates can be checked against the real
     * dispatch date; a stuck order also gets one customer services task, whatever the customer
     * does next. The queue size and the pace never leave GetOrderDispatchOutlook.
     *
     * @return array{sentence: string, busy: bool, team_told: bool, estimate: bool, note: string}|null
     */
    private function dispatchOutlook(Order $order, string $locale, ?ShoppingAssistantConversation $conversation): ?array
    {
        $outlook = GetOrderDispatchOutlook::run($order);
        if (!$outlook) {
            return null;
        }

        $day      = fn (Carbon $date) => $date->copy()->locale($locale)->isoFormat('dddd D MMMM');
        $busy     = $outlook['kind'] === 'estimate' && $outlook['busy'];
        $sentence = ($busy ? $this->busySentence($locale).' ' : '').match ($outlook['kind']) {
            'estimate' => $outlook['from']->isSameDay($outlook['to'])
                ? __('Based on how our warehouse is running this week, we estimate your order will go out on :day. This is an estimate, not a guaranteed date.', ['day' => $day($outlook['from'])], $locale)
                : __('Based on how our warehouse is running this week, we estimate your order will go out between :from and :to. This is an estimate, not a guaranteed date.', ['from' => $day($outlook['from']), 'to' => $day($outlook['to'])], $locale),
            'waiting_decision' => __('These items of your order could not be picked: :items. Our team needs to know whether to send the order without them or with a replacement.', ['items' => implode(', ', $outlook['items'])], $locale),
            'warehouse_hold'   => __('Your order is on hold in our warehouse while we sort something out. Our team has been told and will look into it.', [], $locale),
            default            => __('Your order has been waiting longer than it should. Our team has been told and will look into it.', [], $locale),
        };

        $stuck  = $outlook['kind'] !== 'estimate';
        $taskId = $stuck ? $this->stuckOrderTask($order, $outlook, $conversation)?->id : null;

        DB::table('shopping_assistant_dispatch_outlooks')->insert([
            'organisation_id'                     => $order->organisation_id,
            'order_id'                            => $order->id,
            'delivery_note_id'                    => $outlook['delivery_note_id'],
            'shopping_assistant_conversation_id'  => $conversation?->id,
            'kind'                                => $outlook['kind'],
            'estimated_from'                      => isset($outlook['from']) ? $outlook['from']->toDateString() : null,
            'estimated_to'                        => isset($outlook['to']) ? $outlook['to']->toDateString() : null,
            'staff_task_id'                       => $taskId,
            'created_at'                          => now(),
        ]);

        return [
            'sentence'  => $sentence,
            'busy'      => $busy,
            'team_told' => $stuck && $outlook['kind'] !== 'waiting_decision',
            'estimate'  => !$stuck,
            'note'      => $stuck
                ? 'The order is stuck and the line under your reply says why, written by the system. Say it plainly and kindly in one or two sentences without repeating item names, and that our team has been told; then offer our team: answer_kind offer_person, offer_reason order_question. Never give a dispatch date.'
                : 'The line under your reply gives an estimated dispatch day range, worked out from how our warehouse is running this week. Mention that an estimate is below, never write a date or a number of days yourself, and never call it a promise or a guarantee.',
        ];
    }

    /**
     * One open customer services task per stuck order: Merlin found it held, waiting on a decision or
     * far past this week's pace while the customer was asking about it.
     *
     * @param  array<string, mixed>  $outlook
     */
    private function stuckOrderTask(Order $order, array $outlook, ?ShoppingAssistantConversation $conversation): ?StaffTask
    {
        if (config('services.shopping_assistant.side_effects') === false) {
            return null;
        }

        $open = StaffTask::open()->where('data->kind', self::STUCK_ORDER_TASK_KIND)->where('data->order_id', $order->id)->latest('id')->first();
        if ($open) {
            return $open;
        }

        if (!in_array(self::STUCK_ORDER_DEPARTMENT, array_column(StaffTask::departments($order->group_id), 'value'), true)) {
            Log::warning('Stuck order task not raised: no '.self::STUCK_ORDER_DEPARTMENT.' department in group '.$order->group_id);

            return null;
        }

        $why = match ($outlook['kind']) {
            'waiting_decision' => 'Items a picker could not find are waiting for customer services: '.implode(', ', $outlook['items'] ?? []).'. The customer is told our team needs to decide with them whether to send it without them or with a replacement.',
            'warehouse_hold'   => 'The delivery note is on hold in the warehouse.',
            default            => 'It has been waiting in the warehouse far longer than this week\'s pace.',
        };

        return StoreStaffTask::run(GetAikuAssistant::run($order->group_id), [
            'subject'     => mb_substr('Stuck order '.$order->reference.' the customer asked Merlin about', 0, 255),
            'description' => implode("\n\n", array_filter([
                'Merlin, the AI shopping assistant, was asked about this order and found it stuck, and told the customer our team has been told.',
                $why,
                'Customer: '.$order->customer?->name.' ('.$order->customer?->reference.')',
                $conversation ? 'Conversation: '.route('grp.org.shops.show.ai_salesman.conversations.show', [$order->organisation->slug, $order->shop->slug, $conversation->ulid]) : null,
            ])),
            'department'  => self::STUCK_ORDER_DEPARTMENT,
            'priority'    => ChatPriorityEnum::HIGH->value,
            'model_type'  => 'Order',
            'model_id'    => $order->id,
            'data'        => [
                'kind'            => self::STUCK_ORDER_TASK_KIND,
                'organisation_id' => $order->organisation_id,
                'shop_id'         => $order->shop_id,
                'customer_id'     => $order->customer_id,
                'order_id'        => $order->id,
                'outlook'         => $outlook['kind'],
                'conversation_id' => $conversation?->id,
            ],
        ]);
    }

    /**
     * One line per product in a basket, its lines added together: code, name, packs × units in a
     * pack = units, so "if I order 20, do I get 60?" is answered by code, not by the model.
     *
     * @return array<int, string>
     */
    private function basketLines(Order $order, string $locale, bool $sent = false): array
    {
        $quantities = $this->itemQuantities($order, $sent);

        if ($quantities->isEmpty()) {
            return [];
        }

        $number = fn (float $value) => Number::format($value, maxPrecision: 3, locale: $locale) ?: (string) $value;

        return Product::whereIn('id', $quantities->keys())
            ->orderBy('code')
            ->limit(self::MAX_BASKET_LINES)
            ->get(['id', 'code', 'name', 'units'])
            ->map(function (Product $product) use ($quantities, $number) {
                $packs = (float) $quantities[$product->id];
                $units = (float) $product->units ?: 1.0;

                return implode(' · ', [$product->code, $product->name, $number($packs).' × '.$number($units).' = '.$number($packs * $units)]);
            })
            ->all();
    }

    /**
     * Packs of each product of the order: ordered, or sent once it is dispatched (INI-691: Merlin
     * could not say whether a product was in an order or was sent).
     *
     * @return Collection<int, string>
     */
    private function itemQuantities(Order $order, bool $sent): Collection
    {
        return Transaction::where('order_id', $order->id)
            ->where('model_type', 'Product')
            ->where('is_gift', false)
            ->groupBy('model_id')
            ->selectRaw('model_id, sum('.($sent ? 'coalesce(quantity_dispatched, 0)' : 'quantity_ordered').') as quantity')
            ->pluck('quantity', 'model_id');
    }

    /**
     * @return array<int, string>
     */
    private function itemNames(Order $order, bool $sent): array
    {
        $quantities = $this->itemQuantities($order, $sent);

        return Product::whereIn('id', $quantities->keys())
            ->orderBy('code')
            ->limit(self::MAX_BASKET_LINES)
            ->get(['id', 'code', 'name'])
            ->map(fn (Product $product) => $product->name.($sent && (float) $quantities[$product->id] <= 0 ? ' (not sent)' : ''))
            ->all();
    }

    /**
     * PRE-118: a saved card is charged only when the order is placed, with no retry, so the
     * assistant must not blame a card nobody charged nor send the customer to update one.
     */
    private function unpaidOrderPayment(Customer $customer, Order $order): ?string
    {
        if ($order->state !== OrderStateEnum::SUBMITTED || in_array($order->pay_status, Order::PAY_SETTLED_STATUSES, true)) {
            return null;
        }

        if (data_get($order->data, 'banned_delivery')) {
            return 'It was never charged because we do not deliver to its address, so no payment, top-up or card sends it out: offer a person.';
        }

        if ($order->is_shipping_by_external) {
            return 'It is shipped by their sales channel, not by us, so we never charge it and it is not sent from our warehouse: offer a person.';
        }

        $refused = $order->payments()->whereIn('payments.state', [PaymentStateEnum::ERROR, PaymentStateEnum::DECLINED])->exists();
        $cause   = $refused
            ? 'A payment on this order was refused.'
            : 'No refused payment is recorded on this order: do not guess why it is unpaid, and never say a card payment failed.';
        $howToPay = self::isDropshipping($customer)
            ? 'To pay it they top up their balance until it covers the order and then press Pay with balance on the order, or our team can send a payment link.'
            : 'Our team can send a payment link: offer a person.';

        return $cause.' A saved card is charged only at the moment an order is placed and never again, so saving, adding or updating a card now does not pay this order: never suggest it. '.$howToPay;
    }

    /**
     * A customer asking about an order still waiting to be picked a day after it was placed gets
     * premium dispatch free, which puts it at the front of the picking queue: earns their heart.
     *
     * At most PRIORITY_PER_DAY orders a day in each organisation, and one a calendar month per customer, only on B2B shops, only for big spenders (AskShoppingAssistant::isBigSpender) and never while the warehouse is over capacity for wholesale (IsWarehouseOverCapacity).
     *
     * ponytail: counted in the cache, so a cache flush resets the counts; count audits if that ever matters.
     */
    private function priorityFor(Order $order): ?string
    {
        if ($order->is_premium_dispatch) {
            return in_array($order->state, self::ORDER_OPEN_STATES, true) ? 'It already has premium dispatch, so it is at the front of the picking queue.' : null;
        }

        $waiting = $order->state === OrderStateEnum::IN_WAREHOUSE
            || ($order->state === OrderStateEnum::SUBMITTED && in_array($order->pay_status, Order::PAY_SETTLED_STATUSES, true));

        if (!$waiting || !$order->submitted_at || $order->submitted_at->gt(now()->subHours(self::PRIORITY_AFTER_HOURS)) || $order->shop->type !== ShopTypeEnum::B2B || !AskShoppingAssistant::isBigSpender($order->customer)) {
            return null;
        }

        $givenToCustomer = 'shopping_assistant:priority_given_customer:'.$order->customer_id.':'.now()->format('Y-m');
        $given           = 'shopping_assistant:priority_given:'.$order->organisation_id.':'.now()->toDateString();
        $warehouse       = $order->organisation->warehouses()->first();
        if (Cache::has($givenToCustomer) || (int) Cache::get($given, 0) >= self::PRIORITY_PER_DAY || !$warehouse || IsWarehouseOverCapacity::run($warehouse, GetWarehouseCapacity::WHOLESALE)) {
            return null;
        }

        UpdateOrderPremiumDispatch::make()->action($order, ['is_premium_dispatch' => true], charged: false);
        Cache::put($givenToCustomer, true, now()->endOfMonth());
        Cache::add($given, 0, now()->endOfDay());
        Cache::increment($given);

        return 'Given now: premium dispatch, free of charge, as an apology for the wait.';
    }

    /**
     * One text per parcel: the carrier, the tracking number and its tracking link, else the carrier's tracking page (as the dispatch email does).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Dispatching\Shipment>  $shipments
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function trackingOf(\Illuminate\Support\Collection $shipments): \Illuminate\Support\Collection
    {
        return $shipments->flatMap(function ($shipment) {
            $carrier = trim((string) ($shipment->shipper?->trade_as ?: $shipment->shipper?->name));
            $numbers = array_filter((array) $shipment->trackings) ?: array_filter([$shipment->tracking]);

            return collect($numbers)->map(fn ($number, $key) => trim($carrier.' '.$number.' '.(Arr::get((array) $shipment->tracking_urls, $key) ?: $shipment->shipper?->tracking_url)))->values();
        })->filter()->unique()->values();
    }

    /**
     * What "some products are not in the store yet" means, by name: the active products of each
     * open store channel (never the manual one, which has no store) that were not sent to the
     * store or matched with a listing there, newest first, at most MAX_NOT_IN_STORE a channel with
     * how many more. Product codes hold digits, so the list goes under the reply as written here.
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function productsNotInStore(Customer $customer, string $locale): array
    {
        $channels = DB::table('customer_sales_channels')
            ->join('platforms', 'platforms.id', '=', 'customer_sales_channels.platform_id')
            ->where('customer_sales_channels.customer_id', $customer->id)
            ->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN->value)
            ->where('platforms.type', '!=', PlatformTypeEnum::MANUAL->value)
            ->orderByDesc('customer_sales_channels.number_orders')
            ->limit(6)
            ->get(['customer_sales_channels.id', 'customer_sales_channels.name', 'platforms.name as platform']);

        $facts = [];
        foreach ($channels as $channel) {
            $missing = fn () => DB::table('portfolios')
                ->where('customer_sales_channel_id', $channel->id)
                ->where('item_type', 'Product')
                ->where('status', true)
                ->where('platform_status', false);
            $count = $missing()->count();
            if ($count === 0) {
                continue;
            }

            $names = $missing()->orderByDesc('id')->limit(self::MAX_NOT_IN_STORE)->get(['item_name', 'item_code'])
                ->map(fn ($item) => trim($item->item_name.' ('.$item->item_code.')'))
                ->implode(', ');
            $store = filled($channel->name) ? $channel->platform.' "'.$channel->name.'"' : $channel->platform;

            $facts[] = __(':store, in My Products but not in your store yet: :products.', ['store' => $store, 'products' => $names], $locale)
                .($count > self::MAX_NOT_IN_STORE ? ' '.__('And :count more.', ['count' => Number::format($count - self::MAX_NOT_IN_STORE, locale: $locale)], $locale) : '');
        }

        if (!$facts) {
            return ['content' => ['found' => false, 'note' => 'Every product in their sales channels is in their store. Say so; when an order still did not arrive, look for the fix with shop_information.'], 'products' => [], 'error' => null];
        }

        return [
            'content'  => ['found' => true, 'note' => 'The products are listed under your reply by the system. In one or two sentences, with no names or counts: these were added to the sales channel but are not in the store yet, so their stock is not updated and orders for them cannot reach us; under My Products of that channel they can send them to the store or match them with listings they already have (shop_information has the guide for their platform).'],
            'products' => [],
            'error'    => null,
            'fact'     => implode("\n", $facts),
        ];
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function shippingCost(Customer $customer, string $locale): array
    {
        $order = Order::where('customer_id', $customer->id)->where('state', OrderStateEnum::CREATING)->latest('id')->first();
        $lines = $order ? Transaction::where('order_id', $order->id)->where('model_type', 'Product')->where('is_gift', false)->exists() : false;

        if (!$lines) {
            return ['content' => ['available' => false, 'note' => 'The basket is empty. Say that shipping is worked out in the basket once it has products, and offer to help choose some.'], 'products' => [], 'error' => null];
        }

        $fact = match (true) {
            (bool) $order->is_shipping_tbc                                       => __('Shipping for your current basket is still to be confirmed: the price is decided later, it is not free.', [], $locale),
            $order->shipping_engine?->value === 'auto' && (float) $order->shipping_amount > 0 => __('Shipping for your current basket is :amount before tax. It changes as you add or remove products.', ['amount' => Number::currency((float) $order->shipping_amount, $order->currency->code)], $locale),
            $order->shipping_engine?->value === 'auto'                           => __('Shipping for your current basket is free. It can change as you add or remove products.', [], $locale),
            default                                                              => null,
        };

        if ($fact === null) {
            return ['content' => ['available' => false, 'note' => 'Shipping for this basket is not worked out automatically. Say it is shown in the basket and at checkout; do not guess.'], 'products' => [], 'error' => null];
        }

        return [
            'content'  => ['available' => true, 'note' => 'A sentence with the real shipping cost of the current basket is added under your reply. Write one short lead-in without any amount.'],
            'products' => [],
            'error'    => null,
            'fact'     => $fact,
        ];
    }

    /**
     * PRE-139: the tax we charge, worked out by GetTaxCategory like the order and the invoice, never
     * read from shop texts, which go stale when a rate changes and missed that Canarias pays no IVA.
     * An explicit destination is asked about as is; otherwise the current basket's own tax category,
     * else the customer's delivery address. Spain and Portugal need the postcode for their special areas.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function vat(Customer $customer, array $arguments, string $locale): array
    {
        $countryCode = strtoupper(trim(is_string($arguments['country_code'] ?? null) ? $arguments['country_code'] : ''));
        $postcode    = trim(is_string($arguments['postcode'] ?? null) ? $arguments['postcode'] : '');
        $billing     = $customer->address;
        $basket      = $countryCode === '' ? Order::where('customer_id', $customer->id)->where('state', OrderStateEnum::CREATING)->latest('id')->first() : null;

        if ($basket?->taxCategory && $basket->taxableDeliveryAddress()) {
            return $this->vatFact($basket->taxCategory, $basket->taxableDeliveryAddress(), $locale);
        }

        if ($countryCode !== '') {
            $country = Country::where('code', $countryCode)->first();
            if (!$country) {
                return $this->error('country_code must be a two-letter ISO country code.');
            }
            if (in_array($countryCode, ['ES', 'PT'], true) && $postcode === '') {
                return ['content' => ['available' => false, 'note' => 'The tax depends on the area of this country. Ask the customer for the delivery postcode (or the island or region), then call vat again with it. Do not say whether tax is charged.'], 'products' => [], 'error' => null];
            }
            $delivery = new Address(['country_id' => $country->id, 'country_code' => $country->code, 'postal_code' => $postcode]);
        } else {
            $delivery = $customer->deliveryAddress ?? $billing;
        }

        if (!$billing || !$delivery?->country_id) {
            return ['content' => ['available' => false, 'note' => 'We do not know where the order goes. Ask the customer for the delivery country (and the postcode for Spain or Portugal), then call vat again. Do not say whether tax is charged.'], 'products' => [], 'error' => null];
        }

        $category = GetTaxCategory::run(
            country: $customer->organisation->country,
            taxNumber: $customer->taxNumber,
            billingAddress: $billing,
            deliveryAddress: $delivery,
            isRe: (bool) $customer->is_re,
        );

        return $this->vatFact($category, $delivery, $locale);
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: null, fact: string}
     */
    private function vatFact(TaxCategory $category, Address $delivery, string $locale): array
    {
        $place = (Locale::getDisplayRegion('-'.$delivery->country_code, $locale) ?: $delivery->country_code).($delivery->postal_code && in_array($delivery->country_code, ['ES', 'PT'], true) ? ' ('.$delivery->postal_code.')' : '');

        $fact = match (true) {
            $category->type === TaxCategoryTypeEnum::EU_VTC  => __('Orders delivered to :place are invoiced without VAT, because your VAT number is valid (reverse charge).', ['place' => $place], $locale),
            $category->type === TaxCategoryTypeEnum::OUTSIDE => __('Orders delivered to :place are invoiced without VAT, on the products and on the shipping. Any import taxes or duties there are not charged by us.', ['place' => $place], $locale),
            default                                          => __('Orders delivered to :place are invoiced with :tax, on the products and on the shipping.', ['place' => $place, 'tax' => $category->name], $locale),
        };

        return [
            'content'  => ['available' => true, 'note' => 'A sentence with the tax we charge on that delivery is added under your reply. Write one short lead-in without any rate, figure or exemption.'],
            'products' => [],
            'error'    => null,
            'fact'     => $fact,
        ];
    }

    /**
     * The live website of the shop customers are sent to for what this one does not sell, set per
     * website in settings.shopping_assistant.sister_website_id (Raul, 18 Nov 2026: aw-aromatics.com
     * to ancientwisdom.biz, both in the UK).
     */
    public static function sisterWebsite(?Website $website): ?Website
    {
        $sisterId = data_get($website?->settings, 'shopping_assistant.sister_website_id');

        return $sisterId ? Website::where('id', $sisterId)->where('state', WebsiteStateEnum::LIVE)->first() : null;
    }

    /**
     * Search keeps working when the on-order check fails (cache, SQL or embedding error).
     *
     * @return array<int, string>
     */
    private function onOrderMatches(Customer $customer, string $query, Collection $nearest): array
    {
        try {
            return GetOnOrderNotListed::make()->handle($customer->shop, $query, $nearest->pluck('name')->filter()->values()->all());
        } catch (Throwable $exception) {
            Log::warning('Shopping assistant on-order check failed: '.$exception->getMessage());

            return [];
        }
    }

    /**
     * HELP-4843: stock on order with no product yet (GetOnOrderNotListed). The match is checked again
     * here, so the sentence is only added when the data holds it, and it names nothing: no names,
     * dates, prices or quantities, and no back-in-stock email, which needs a product.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function onOrderNotListed(Customer $customer, array $arguments, string $locale): array
    {
        $query = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        if ($query === '') {
            return $this->error('query must be a non-empty string.');
        }

        if (!$this->onOrderMatches($customer, $query, SearchCatalogueByMeaning::run($customer->shop, $query, $customer, self::DEFAULT_LIMIT + self::MAX_OUT_OF_STOCK, false))) {
            return ['content' => ['found' => false, 'note' => 'Nothing on order matches that. Do not say we have it on order, and do not say it is not on order or not planned either: you cannot see everything our buyers order. Say you cannot tell whether we will sell it.'], 'products' => [], 'error' => null];
        }

        return [
            'content'  => ['found' => true, 'note' => 'The sentence that it is on order with our supplier and not on the website yet is added under your reply. Say it in your own words in one short sentence, naming the kind of item the customer asked for, never a stock name, date, price or quantity, and do not offer an email when it arrives.'],
            'products' => [],
            'error'    => null,
            'fact'     => __('We have this on order with our supplier. It is not on our website yet.', [], $locale),
        ];
    }

    /**
     * ponytail: the model judges from the names whether the sister shop has what was asked, and the
     * link is added on its word (matching); add a distance bar if links to unrelated searches show up.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string, names?: array<int, string>}
     */
    private function sisterShopProducts(ShoppingAssistantConversation $conversation, array $arguments): array
    {
        $query  = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        $sister = self::sisterWebsite($conversation->website);

        if (!$sister || $query === '') {
            return $this->error($sister ? 'query must be a non-empty string.' : 'This shop has no sister shop.');
        }

        $names = SearchCatalogueByMeaning::run($sister->shop, $query, null, self::DEFAULT_LIMIT)->pluck('name')->filter()->values()->all();

        if (!$names) {
            return ['content' => ['found' => false, 'note' => 'Our sister shop has nothing like it either. Say we do not have it.'], 'products' => [], 'error' => null];
        }

        if (!($arguments['matching'] ?? false)) {
            return [
                'content'  => ['found' => true, 'sister_shop' => $sister->domain, 'names' => $names, 'note' => 'Products of our sister shop, not of this one. When some are what the customer asked for, call sister_shop_products again with the same query and matching true, and say in one short sentence that our sister shop sells them, without naming or counting them: a link is added under your reply. When none is, say we do not have it and do not mention the sister shop.'],
                'products' => [],
                'error'    => null,
                'names'    => $names,
            ];
        }

        return [
            'content'  => ['found' => true, 'note' => 'A sentence with a link to them in our sister shop is added under your reply.'],
            'products' => [],
            'error'    => null,
            'fact'     => __('Our sister shop :website sells these: :link', ['website' => $sister->domain, 'link' => $sister->getUrl().'/search?q='.rawurlencode($query)], $conversation->language_code),
        ];
    }

    /**
     * The Gold Reward rule is the storefront's (HasGrData::getGrData): a member was invoiced within
     * the shop's interval, or has an extension; membership lasts until the later of the two. Member
     * prices are per-range volume offers and not every range has one (about 90% in most shops on
     * 12 Nov 2026, none in Aroma), so the sentences say "wherever a range has them", and a shop with
     * none says nothing about Gold Reward.
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact: string}
     */
    private function betterPriceOptions(Customer $customer, string $locale): array
    {
        $shop      = $customer->shop;
        $offers    = $shop->offers_data ?? [];
        $facts     = [];
        $date      = fn ($moment) => Carbon::parse($moment)->locale($locale)->isoFormat('LL') ?: Carbon::parse($moment)->locale('en')->isoFormat('LL');
        $hasGr     = Arr::get($offers, 'gr.active') && $this->shopHasMemberPrices($customer);
        $isMember  = false;

        if ($hasGr) {
            $interval    = (int) Arr::get($offers, 'gr.interval', 30);
            $label       = (string) (Arr::get($offers, 'gr.label') ?: __('Gold Reward', [], $locale));
            $memberUntil = collect([
                $customer->last_invoiced_at && $customer->last_invoiced_at->copy()->addDays($interval)->isFuture() ? $customer->last_invoiced_at->copy()->addDays($interval) : null,
                $customer->hasActiveGrExtension() ? $customer->gr_extended_until : null,
            ])->filter()->max();

            $isMember = $memberUntil !== null;
            $facts[]  = $isMember
                ? __('You are a :label member until :date, so you get member prices wherever a range has them. An order invoiced before then keeps your membership going.', ['label' => $label, 'date' => $date($memberUntil)], $locale)
                : __('Once an order of yours is invoiced you become a :label member for :days days, with member prices wherever a range has them. Until then, a range is at member price when you order enough of it at once.', ['label' => $label, 'days' => $interval], $locale);

            if (Arr::get($offers, 'gr.amnesty') && Arr::get($offers, 'gr.amnesty_until') && Carbon::parse(Arr::get($offers, 'gr.amnesty_until'))->isFuture()) {
                $facts[] = __('Until :date everyone gets member prices.', ['date' => $date(Arr::get($offers, 'gr.amnesty_until'))], $locale);
            }
        }

        $offersCalls = StoreShoppingAssistantSalesLead::offersCalls($customer->organisation, GetAikuAssistant::run($customer->group_id));
        if ($offersCalls) {
            $threshold = StoreShoppingAssistantSalesLead::make()->threshold($customer->organisation, $shop->currency);
            $facts[]   = __('For an order of :amount or more, a member of our team can call you to talk about it and see whether better terms are possible.', ['amount' => Number::currency($threshold, $shop->currency->code, $locale, 0)], $locale);
        }

        return [
            'content'  => [
                'gold_reward'  => $hasGr ? ($isMember ? 'member' : 'not_member') : 'not_offered',
                'keeping_membership' => $hasGr ? 'There is no minimum amount to spend: membership lasts a set number of days after each invoiced order, whatever its amount, so the next invoiced order keeps it going. Answer a question about keeping it yourself, without figures (the sentences below give the date and days), and never pass it to our team.' : null,
                'calls_offered' => $offersCalls,
                'note'         => $offersCalls
                    ? 'Sentences with the details are added under your reply: never repeat their figures or dates. In one or two sentences: say you cannot change prices yourself, offer lower-priced options of what they asked for (search_products with sort cheapest), and, unless they already said, ask in plain words roughly what budget they have in mind for the order (if they gave a number of pieces, never ask them to work out what it comes to). Never promise a discount.'
                    : 'Sentences with the details are added under your reply: never repeat their figures or dates. In one or two sentences: say you cannot change prices yourself and offer lower-priced options of what they asked for (search_products with sort cheapest). Calls from our team are not offered in this shop: do not offer one or ask how much they plan to order. Never promise a discount.',
            ],
            'products' => [],
            'error'    => null,
            'fact'     => implode(' ', $facts),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string}
     */
    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function reportToEngineers(ShoppingAssistantConversation $conversation, array $arguments): array
    {
        $summary = is_string($arguments['summary'] ?? null) ? trim($arguments['summary']) : '';
        $details = is_string($arguments['details'] ?? null) ? trim($arguments['details']) : '';
        $kind    = in_array($arguments['kind'] ?? null, self::ENGINEER_TICKET_KINDS, true) ? TicketKindEnum::from($arguments['kind']) : null;

        if ($summary === '' || $details === '' || !$kind) {
            return $this->error('summary, details and kind (one of '.implode(', ', self::ENGINEER_TICKET_KINDS).') are required.');
        }

        $whyOnlyUs = is_string($arguments['why_only_us'] ?? null) ? mb_substr(trim($arguments['why_only_us']), 0, 500) : '';
        $result    = StoreShoppingAssistantEngineerTicket::run($conversation, $summary, mb_substr($details, 0, 2000), $kind, $whyOnlyUs, ($arguments['tried_fix'] ?? false) === true);

        if ($result['status'] === 'to_products') {
            return [
                'content'  => ['reported' => true, 'to_product_team' => true, 'note' => 'This is missing product information, so it went to our product team to fill in. Say in one or two sentences that our product team will add it, without promising a time, and offer to help with anything else meanwhile. Never mention tickets, tasks or engineers.'],
                'products' => [],
                'error'    => null,
            ];
        }

        if (!$result['ticket']) {
            return [
                'content'  => ['reported' => false, 'note' => 'Not raised: it is not certain this is a problem only our engineers can fix. If the customer has not tried the fix from shop_information, give it; otherwise answer with answer_kind offer_person and offer_reason not_sure so a person in customer services helps them. Never mention tickets or engineers.'],
                'products' => [],
                'error'    => null,
            ];
        }

        $fact = StoreShoppingAssistantEngineerTicket::customerSentence($conversation, $result['ticket'], $result['status'] === 'already_reported');

        return [
            'content' => ['reported' => true, 'already_open' => $result['status'] === 'already_reported', 'note' => 'The ticket reference is added under your reply. Say in one or two sentences that our engineers will look into it, without promising a time or a fix, and offer to help with anything else meanwhile.'],
            'products' => [],
            'error'    => null,
            'fact'     => $fact,
        ];
    }

    /**
     * The documents and compliance details the website shows on a product page, for the product whose
     * code the customer typed, else the closest by meaning (in stock or not): only public scopes, the
     * same rule as the product page (HasWebBlockProductAttachments), and ingredients and CPNP only for
     * a product of one trade unit. Links and the CPNP number and ingredients, which hold digits, go
     * under the reply as written here; the model gets only which documents exist.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string, documents?: array<int, array{label: string, media: string}>, names?: array<int, string>}
     */
    private function productDocuments(Customer $customer, array $arguments, string $locale): array
    {
        $query = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        if ($query === '') {
            return $this->error('query must be the product the customer asked about.');
        }

        $byCode  = $this->productsByCode($customer, $query);
        $matches = $byCode->isNotEmpty() ? $byCode : SearchCatalogueByMeaning::run($customer->shop, $query, $customer, 3, false);
        /** @var ?Product $product */
        $product = $matches->first();

        if (!$product) {
            return ['content' => ['product' => null, 'note' => 'No product matches. Ask which product they mean.'], 'products' => [], 'error' => null];
        }

        $documents = DB::table('model_has_attachments')
            ->join('media', 'media.id', '=', 'model_has_attachments.media_id')
            ->where('model_has_attachments.model_type', 'Product')
            ->where('model_has_attachments.model_id', $product->id)
            ->whereIn('model_has_attachments.scope', TradeAttachmentScopeEnum::publicScopes())
            ->orderBy('model_has_attachments.scope')
            ->get(['model_has_attachments.scope', 'media.ulid'])
            ->map(fn ($document) => ['label' => __(TradeAttachmentScopeEnum::labels()[$document->scope] ?? $document->scope, [], $locale).' · '.$product->name, 'media' => $document->ulid, 'kind' => TradeAttachmentScopeEnum::labels()[$document->scope] ?? $document->scope])
            ->values();

        $singleTradeUnit = $product->is_single_trade_unit || $product->tradeUnits()->count() <= 1;
        $details         = array_filter([
            $singleTradeUnit && filled($product->cpnp_number) ? __('CPNP Number', [], $locale).': '.$product->cpnp_number : null,
            $singleTradeUnit && filled($product->marketing_ingredients) ? __('Ingredients', [], $locale).': '.trim(strip_tags((string) $product->marketing_ingredients)) : null,
        ]);
        $showDetails = $details && ($arguments['with_details'] ?? true) !== false;
        $countries = array_values(array_filter(array_map(fn (string $code) => NaturalLanguage::make()->country(trim($code))['name'] ?? null, explode(',', (string) $product->country_of_origin))));

        $result = [
            'content'   => [
                'product'              => $product->name,
                'exact_code_match'     => $byCode->isNotEmpty(),
                'documents'            => $documents->pluck('kind')->unique()->values()->all(),
                'has_cpnp_number'      => $singleTradeUnit && filled($product->cpnp_number),
                'has_ingredients'      => $singleTradeUnit && filled($product->marketing_ingredients),
                'countries_of_origin'  => $countries,
                'other_close_products' => $matches->slice(1)->pluck('name')->values()->all(),
                'note'                 => $documents->isEmpty() && !$details
                    ? 'We have no public documents for this product online. Say so by its name, and offer a person (answer_kind offer_person, offer_reason not_sure) if they need a document.'
                    : 'Say by the product name which of these we have: the download links '.($showDetails ? 'and the CPNP number and ingredients ' : '').'are added under your reply, so never write a link or a number.'.($details && !$showDetails ? ' The CPNP number and ingredients are not added this time: never say they are below.' : '').' Each product page lists its documents too. If the product may not be the one they meant, name other_close_products and ask.'.($singleTradeUnit && filled($product->marketing_ingredients)
                        ? ' You never see the ingredients list, which is usually written in INCI (Latin and chemical) names, so never say it shows, answers or confirms anything about a particular ingredient (which essential oils or fragrance it has, allergens, whether it contains or is free of something). An allergen declaration or IFRA certificate in documents does cover allergens: name it. If they asked about a particular ingredient, use answer_kind offer_person with offer_reason not_sure'.($showDetails ? '; the ingredients list stays under the offer.' : '.')
                        : ''),
            ],
            'products'  => [],
            'error'     => null,
            'documents' => $documents->map(fn (array $document) => ['label' => $document['label'], 'media' => $document['media']])->all(),
            'names'     => [$product->name],
        ];
        if ($showDetails) {
            $result['fact'] = $product->name.' – '.implode('. ', $details);
        }

        return $result;
    }

    /**
     * Products whose best discount on the card (products.offers_data best_percentage_off, what the
     * storefront shows) is a sale running now: a category-offers campaign, never the volume / Gold
     * Reward member prices. Optionally only one kind of product, matched by meaning. Sale names are
     * internal labels with percentages ("50BF26", "Black Friday - 50% RABATT"), so the model gets none.
     *
     * ponytail: the first `limit` by family; rank by sales when shops run more sales than fit one answer.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function productsOnOffer(Customer $customer, array $arguments, string $locale): array
    {
        $kind   = $this->kindOf($arguments);
        $onSale = $this->recommendableProducts($customer->shop, $customer, lastStock: true)
            ->join('offers', 'offers.id', '=', DB::raw("(products.offers_data::jsonb->'best_percentage_off'->>'offer_id')::bigint"))
            ->join('offer_campaigns', 'offer_campaigns.id', '=', 'offers.offer_campaign_id')
            ->where('offer_campaigns.type', 'category-offers')
            ->where('offers.state', 'active')
            ->where('offers.status', true)
            ->where(fn ($query) => $query->whereNull('offers.end_at')->orWhere('offers.end_at', '>', now()))
            ->whereRaw("(products.offers_data::jsonb->'best_percentage_off'->>'percentage_off')::numeric > 0")
            ->select('products.*');

        if ($kind !== '') {
            $ofKind = $this->productIdsOfKind($customer, $kind);
            if ($ofKind === null) {
                return $this->error('The search is not available right now, try again.');
            }
            $onSale->whereIn('products.id', $ofKind);
        }

        $limit    = $this->limit($arguments);
        $products = $onSale->orderBy('products.family_id')->orderBy('products.id')->limit($limit + 1)->get();
        $result   = $this->productsResult($customer, $products->take($limit), fn () => 'matches_request', $locale);

        $result['content']['note'] = match (true) {
            $products->isEmpty()          => 'Nothing'.($kind !== '' ? ' of that kind' : '').' is on sale right now. Say so plainly and offer to show the products they asked for with search_products.',
            $products->count() > $limit   => 'These are on sale now, a selection of more: say so. Call it "our sale" or "on offer now", never a percentage; the discount shows on each product card.',
            default                       => 'These are all the products on sale now. Call it "our sale" or "on offer now", never a percentage; the discount shows on each product card.',
        };

        return $result;
    }

    /**
     * The out of stock products the customer most likely means: the one whose code they typed, else
     * the closest matches by meaning that cannot be ordered now.
     *
     * @return Collection<int, Product>
     */
    private function outOfStockMatches(Customer $customer, string $query): Collection
    {
        if ($query === '') {
            return collect();
        }

        $named   = $this->namedProducts($customer, $query);
        $matches = $named->isNotEmpty()
            ? $named->filter(fn (Product $product) => $product->state === ProductStateEnum::ACTIVE && ($product->is_for_sale || $product->exclusiveCustomers()->where('customer_id', $customer->id)->exists()))
            : $this->sameNameOnly($this->productsByCode($customer, $query)->concat(SearchCatalogueByMeaning::run($customer->shop, $query, $customer, 6, false)), $query);

        return $matches
            ->filter(fn (Product $product) => $product->available_quantity <= 0 && !$this->isDiscontinued($product))
            ->unique('id')
            ->take(self::MAX_OUT_OF_STOCK)
            ->values();
    }

    /**
     * INI-691: a search by meaning also brings similar products, and each out of stock one printed its
     * own expected period under the reply, so "Goloka Nagchampa Incense Sticks 16g" got the restock
     * date of the 15g Golden Buddha incense. When a match carries the very name asked for, only the
     * products of that name are kept.
     *
     * @param  Collection<int, Product>  $matches
     *
     * @return Collection<int, Product>
     */
    private function sameNameOnly(Collection $matches, string $query): Collection
    {
        $comparable = fn (string $text) => preg_replace('/\s+/u', ' ', mb_strtolower(trim($text)));
        $asked      = $comparable($query);
        $sameName   = $matches->filter(fn (Product $product) => mb_strlen((string) $product->name) >= self::SAME_NAME_MIN_LENGTH && str_contains($asked, $comparable($product->name)));

        return $sameName->isNotEmpty() ? $sameName : $matches;
    }

    /**
     * Products of the shop whose code the customer typed, sold or not: a discontinued code is not for
     * sale, so the lookup by code missed it and a search by meaning put unrelated out of stock products
     * in its place, which became restock questions to purchasing (HELP-5109).
     *
     * @return Collection<int, Product>
     */
    private function namedProducts(Customer $customer, string $query): Collection
    {
        $candidates = $this->codeCandidates($query)->filter(fn (string $candidate) => preg_match('/\d/', $candidate) && preg_match('/[a-z]/', $candidate))->values();

        if ($candidates->isEmpty()) {
            return collect();
        }

        return Product::where('shop_id', $customer->shop_id)
            ->visibleToCustomer($customer->id)
            ->whereIn('state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING, ProductStateEnum::DISCONTINUED])
            ->whereIn(DB::raw("lower(regexp_replace(code, '[^A-Za-z0-9]', '', 'g'))"), $candidates->all())
            ->limit(self::MAX_OUT_OF_STOCK)
            ->get()
            ->toBase();
    }

    private function isDiscontinued(Product $product): bool
    {
        return in_array($product->state, [ProductStateEnum::DISCONTINUING, ProductStateEnum::DISCONTINUED], true);
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string, names?: array<int, string>}
     */
    private function restockInformation(Customer $customer, array $arguments, string $locale): array
    {
        $query    = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        $products = (new EloquentCollection($this->outOfStockMatches($customer, $query)->all()))->loadMissing('family');
        $followUp = StoreShoppingAssistantRestockQuestion::isOn($customer->organisation) && StoreShoppingAssistantRestockQuestion::recipientsOf($customer->organisation)->isNotEmpty();
        $ended    = $this->namedProducts($customer, $query)->filter(fn (Product $product) => $this->isDiscontinued($product))
            ->map(fn (Product $product) => ['name' => $product->name, 'code' => $product->code, 'last_stock_left' => $product->is_for_sale && $product->available_quantity > 0])
            ->values()->all();
        $date     = fn ($moment) => $moment->locale($locale)->isoFormat('LL') ?: $moment->locale('en')->isoFormat('LL');
        $facts    = [];
        $items    = [];

        foreach ($products as $product) {
            $estimate = GetProductRestockEstimate::run($product);
            if ($estimate['status'] === 'expected') {
                $expected = $estimate['date'];
                [$from, $to] = $expected->day <= 15 ? [$expected->startOfMonth(), $expected->setDay(15)] : [$expected->setDay(16), $expected->endOfMonth()];
                $facts[] = __('The :product is on order and expected between :from and :to.', ['product' => $product->name, 'from' => $date($from), 'to' => $date($to)], $locale);
            }
            $items[] = ['name' => $product->name, 'family' => $product->family?->name, 'status' => $estimate['status'] === 'expected' ? 'expected' : 'no_reliable_date'];
        }

        $result = [
            'content'  => [
                'out_of_stock_products'    => $items,
                'discontinued_products'    => $ended,
                'purchasing_follow_up'     => $followUp,
                'can_email_when_back'      => $items !== [] && $this->sendsBackInStockEmails($customer),
                'note'                     => ($ended === [] ? '' : 'Products in discontinued_products are discontinued and will not be restocked: say so plainly (one with last_stock_left still has a little stock left, which will not be replaced once it sells out), suggest similar products in stock, and never offer our purchasing team or a back in stock email for them. ').match (true) {
                    $items === [] && $ended !== []                                  => 'No other product needs a restock answer.',
                    $items === []                                                   => 'No out of stock product matches. If they named a product, it may be in stock: check with search_products.',
                    $followUp                                                       => 'Sentences with the expected periods are added under your reply: never repeat their dates. For a product with no_reliable_date, say we do not have a reliable date and ask whether they would like our purchasing team to get back to them by email; call ask_purchasing_team only after they say yes. Never guess a date.',
                    default                                                         => 'Sentences with the expected periods are added under your reply: never repeat their dates. For a product with no_reliable_date, say we do not have a reliable date and suggest similar products in stock. Never guess a date.',
                },
            ],
            'products' => [],
            'error'    => null,
            'names'    => $products->flatMap(fn (Product $product) => [$product->name, $product->family?->name])->filter()->values()->all(),
        ];
        if ($facts) {
            $result['fact'] = implode(' ', $facts);
        }

        return $result;
    }

    /**
     * Codes, barcodes, prices, RRP and stock written by code under the reply, one line a product, so a
     * customer who wants a list ("5 best sellers with codes, stock, price and RRP") gets one without
     * the model writing a figure: it was refusing ("I can't give codes, stock levels, prices").
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<int, int>  $foundProductIds
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function productDetails(ShoppingAssistantConversation $conversation, Customer $customer, array $arguments, array $foundProductIds): array
    {
        $ids   = collect(is_array($arguments['product_ids'] ?? null) ? $arguments['product_ids'] : [])->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id);
        $shown = $conversation->events()->where('type', ShoppingAssistantEventTypeEnum::SHOWN)->pluck('product_id');
        $ids   = $ids->intersect($shown->merge($foundProductIds))->unique()->take(self::MAX_DETAILS)->values();

        if ($ids->isEmpty()) {
            return $this->error('No product shown in this conversation matches. Show products first, then list them.');
        }

        $locale   = $conversation->language_code;
        $currency = $customer->shop->currency->code;
        $money    = fn ($amount) => Number::currency((float) $amount, $currency, $locale);
        $products = Product::where('shop_id', $customer->shop_id)->visibleToCustomer($customer->id)->whereIn('id', $ids)->get()->sortBy(fn (Product $product) => $ids->search($product->id))->values();

        $sizes = $products->mapWithKeys(fn (Product $product) => [$product->id => $this->sizeOf($product, $locale)]);
        $lines = $products->map(fn (Product $product) => implode(' · ', array_filter([
            $product->code,
            $this->nameWithPack($product),
            $money($product->price),
            (float) $product->rrp > 0 ? __('RRP :amount', ['amount' => $money($product->rrp)], $locale) : null,
            filled($product->barcode) ? __('Barcode :barcode', ['barcode' => $product->barcode], $locale) : null,
            $product->available_quantity > 0 ? __(':quantity in stock', ['quantity' => (int) $product->available_quantity], $locale) : __('Out of stock', [], $locale),
            $sizes[$product->id],
        ])));

        return [
            'content' => ['listed' => $products->pluck('name')->all(), 'no_size_on_record' => $products->filter(fn (Product $product) => !$sizes[$product->id])->pluck('name')->values()->all(), 'no_barcode_on_record' => $products->filter(fn (Product $product) => blank($product->barcode))->pluck('name')->values()->all(), 'note' => 'A line for each product (code, how many units a pack holds written before the name as "12 ×", name, price of the pack before tax, RRP, barcode where we have it, stock and, where we have it, its size) is added under your reply. A weight or volume after the name (25 kg) is what the pack holds. A name with neither is sold as one unit. Introduce it in one sentence and write no figure yourself. For a product in no_barcode_on_record never say its barcode is shown: when they asked for it, say we do not have its barcode on record. When they asked for the size of a product in no_size_on_record, say we do not have its size on record.'],
            'products' => [],
            'error'    => null,
            'fact'     => $lines->implode("\n"),
        ];
    }

    /**
     * "12 × name" for a pack of pieces. Units sold by weight or volume count kilos or litres, not
     * pieces, so they follow the name ("Demerara Sugar · 25 kg"). A name that already starts with its
     * own count ("3x Bath Salts") is left as it is.
     */
    private function nameWithPack(Product $product): string
    {
        $units = (float) $product->units;
        $unit  = trim((string) $product->unit);

        if ($units <= 1 || preg_match('/^\s*'.preg_quote((string) $units, '/').'\s?[x×]/iu', (string) $product->name)) {
            return (string) $product->name;
        }

        if (preg_match('/^(kgs?|g|l|lt|litres?|liters?|ml|m|cm)\.?$/i', $unit)) {
            return $product->name.' · '.$units.' '.$unit;
        }

        return floor($units) === $units ? $units.' × '.$product->name : (string) $product->name;
    }

    /**
     * The size the product page shows (GetProductDetail), labelled so "how deep" can be read from it.
     * marketing_dimensions is stored in metres and units is only the unit it is shown in
     * (DimensionsFormatter). A product of several trade units has no size of its own, and a record
     * with no unit or a side that is not a positive number is not shown: 111 cylinders on prod (Nov
     * 2026) have no unit and a height of 63.
     */
    private function sizeOf(Product $product, string $locale): ?string
    {
        $dimensions = $product->marketing_dimensions;
        $sides      = self::SIZE_SIDES[$dimensions['type'] ?? ''] ?? null;

        if (!$sides || !in_array($dimensions['units'] ?? null, ['mm', 'cm', 'm', 'inch'], true)
            || collect($sides)->contains(fn (string $side) => !is_numeric($dimensions[$side] ?? null) || $dimensions[$side] <= 0)
            || !($product->is_single_trade_unit || $product->tradeUnits()->count() <= 1)
            || self::isDenserThanAnything($product, $dimensions)) {
            return null;
        }

        $size = DimensionsFormatter::make()->dimensions(json_encode($dimensions));

        return $dimensions['type'] === 'rectangular'
            ? __('Size (length × width × height): :size', ['size' => $size], $locale)
            : __('Size: :size', ['size' => $size], $locale);
    }

    /**
     * INI-694: a size typed in the wrong unit ("6.5 x 6.5 x 7 mm" for a 50 g tea tin of 6.5 cm) is
     * not shown. The box around the product holds it, so its weight over the box's volume is the
     * least it can weigh per cm³; above MAX_DENSITY (gold is 19.3 g/cm³) the size cannot be right.
     * About 62 of 16,000 sized trade units on prod, Dec 2026.
     *
     * @param  array<string, mixed>  $dimensions
     */
    public static function isDenserThanAnything(Product $product, array $dimensions): bool
    {
        $grams = (float) $product->marketing_weight;
        $box   = match ($dimensions['type'] ?? '') {
            'rectangular'          => (float) $dimensions['l'] * (float) $dimensions['w'] * (float) $dimensions['h'],
            'cylinder', 'cilinder' => (float) $dimensions['w'] * (float) $dimensions['w'] * (float) $dimensions['h'],
            'sphere'               => (float) $dimensions['h'] ** 3,
            default                => 0.0,
        };

        return $grams > 0 && $box > 0 && $grams / ($box * 1_000_000) > self::MAX_DENSITY;
    }

    /**
     * The shop's free gift and sales, running now or ended in the last RECENT_PROMOTION_DAYS, so
     * "where did the free gift go" is answered with the day it ended (HELP review 22 Nov 2026,
     * conversation 1432). Only offers for every customer: offers with a customer_id, an
     * offer_has_customers row or a voucher code, discretionary offers and customer offers are never
     * read (hard rule: no other customer's data), and a gift counts only when it is for every order
     * (trigger_type Shop), not one range. The model gets the kind and whether it runs; the lines with the dates are written here, in the shop's
     * timezone. Offer names are internal labels with codes and percentages and are never shown.
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, fact?: string}
     */
    private function shopPromotions(Customer $customer, string $locale): array
    {
        $now     = now();
        $running = fn ($query) => $query->where('offers.state', OfferStateEnum::ACTIVE->value)->where('offers.status', true)
            ->where(fn ($query) => $query->whereNull('offers.start_at')->orWhere('offers.start_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('offers.end_at')->orWhere('offers.end_at', '>', $now));

        $offers = Offer::query()
            ->join('offer_campaigns', 'offer_campaigns.id', '=', 'offers.offer_campaign_id')
            ->where('offers.shop_id', $customer->shop_id)
            ->whereNull('offers.customer_id')
            ->where('offers.is_discretionary', false)
            ->whereNotExists(fn ($query) => $query->from('offer_has_customers')->whereColumn('offer_has_customers.offer_id', 'offers.id'))
            ->where(fn ($query) => $query->whereNull('offers.voucher')->orWhere('offers.voucher', ''))
            ->where(fn ($query) => $query->where('offer_campaigns.type', '!=', 'gift')->orWhere('offers.trigger_type', 'Shop'))
            ->whereIn('offer_campaigns.type', array_keys(self::PROMOTION_KINDS))
            ->where(fn ($query) => $query->where(fn ($query) => $running($query))
                ->orWhere(fn ($query) => $query->whereIn('offers.state', [OfferStateEnum::ACTIVE->value, OfferStateEnum::FINISHED->value])
                    ->whereBetween('offers.end_at', [$now->copy()->subDays(self::RECENT_PROMOTION_DAYS), $now])))
            ->get(['offer_campaigns.type as kind', 'offers.state', 'offers.status', 'offers.start_at', 'offers.end_at']);

        $timezone   = $customer->shop->timezoneName();
        $day        = fn (Carbon $at) => $at->copy()->timezone($timezone)->subHours(self::PROMOTION_END_MARGIN_HOURS)->locale($locale)->isoFormat('LL');
        $promotions = [];
        $lines      = [];

        foreach (self::PROMOTION_KINDS as $kind => $label) {
            $ofKind = $offers->where('kind', $kind);
            if ($ofKind->isEmpty()) {
                continue;
            }
            $name = __($label, [], $locale);
            $live = $ofKind->filter(fn (Offer $offer) => $offer->state === OfferStateEnum::ACTIVE && $offer->status && (!$offer->end_at || $offer->end_at->gt($now)) && (!$offer->start_at || $offer->start_at->lte($now)));

            if ($live->isNotEmpty()) {
                $endDays = $live->map(fn (Offer $offer) => $offer->end_at ? $day($offer->end_at) : null)->unique();
                $lines[] = $endDays->count() === 1 && $endDays->first()
                    ? __(':promotion: running until :date', ['promotion' => $name, 'date' => $endDays->first()], $locale)
                    : __(':promotion: running now', ['promotion' => $name], $locale);
                $promotions[] = ['kind' => self::PROMOTION_KIND_NAMES[$kind], 'state' => 'running'];
            } else {
                $lines[]      = __(':promotion: ended on :date', ['promotion' => $name, 'date' => $day($ofKind->max('end_at'))], $locale);
                $promotions[] = ['kind' => self::PROMOTION_KIND_NAMES[$kind], 'state' => 'ended_recently'];
            }
        }

        $note = 'Never say whether or when a promotion will come back, never promise a gift or a discount, and write no date yourself. For its conditions (a minimum order, which gifts) use shop_information; for the products on sale now, products_on_offer.';
        if (!$promotions) {
            return ['content' => ['promotions' => [], 'note' => 'No free gift and no sale is running in this shop now, and none ended recently. Say you can see no such promotion, then offer a person if they need more. '.$note], 'products' => [], 'error' => null];
        }

        return [
            'content'  => ['promotions' => $promotions, 'note' => 'A line for each, running now or the day it ended, is added under your reply by the system. Answer in one short sentence that points to it. The sale line is about the shop\'s sales in general, not the one sale the customer named: never say a sale they named is still on because of it. '.$note],
            'products' => [],
            'error'    => null,
            'fact'     => implode("\n", $lines),
        ];
    }

    /**
     * The shop's own back in stock reminder, the one the bell on a product card sets: the customer is
     * emailed by the shop's out of stock notification run when the product is back.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string}
     */
    private function notifyWhenBackInStock(Customer $customer, array $arguments): array
    {
        if (!filter_var($arguments['customer_agreed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->error('Ask the customer first whether they want an email when it is back; call this only after they say yes.');
        }

        if (!$this->sendsBackInStockEmails($customer)) {
            return $this->error('This shop sends no back in stock emails: do not offer one.');
        }

        $query   = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        $product = $this->outOfStockMatches($customer, $query)->first(fn (Product $product) => $product->state !== ProductStateEnum::DISCONTINUED);
        if (!$product) {
            return $this->error('No out of stock product matches that; it may be in stock or discontinued. Check with search_products.');
        }

        StoreBackInStockReminder::make()->action($customer, $product, []);

        return ['content' => ['reminder_set' => true, 'product' => $product->name, 'note' => 'Say in one sentence that we will email them as soon as it is back in stock, without promising when.'], 'products' => [], 'error' => null];
    }

    /**
     * The year and month and the quantity of the last placed order line of each of these products for
     * this customer: what "reorder my usual" puts back in the basket.
     *
     * @param  array<int, int>  $productIds
     *
     * @return Collection<int, array{month: string, quantity: int}>
     */
    private function lastOrdered(Customer $customer, array $productIds): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        return DB::table('transactions')
            ->join('orders', 'orders.id', '=', 'transactions.order_id')
            ->where('orders.customer_id', $customer->id)
            ->whereNotIn('orders.state', [OrderStateEnum::CREATING->value, OrderStateEnum::CANCELLED->value])
            ->whereNotNull('orders.submitted_at')
            ->where('transactions.model_type', 'Product')
            ->whereIn('transactions.model_id', $productIds)
            ->where('transactions.is_gift', false)
            ->where('transactions.quantity_ordered', '>', 0)
            ->orderByDesc('orders.submitted_at')
            ->orderByDesc('transactions.id')
            ->get(['transactions.model_id', 'transactions.quantity_ordered', 'orders.submitted_at'])
            ->unique('model_id')
            ->mapWithKeys(fn (object $line) => [(int) $line->model_id => ['month' => Carbon::parse($line->submitted_at)->format('Y-m'), 'quantity' => max(1, (int) round((float) $line->quantity_ordered))]]);
    }

    private function sendsBackInStockEmails(Customer $customer): bool
    {
        return Outbox::where('shop_id', $customer->shop_id)
            ->where('code', OutboxCodeEnum::OOS_NOTIFICATION)
            ->where('state', OutboxStateEnum::ACTIVE)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string}
     */
    private function askPurchasingTeam(ShoppingAssistantConversation $conversation, Customer $customer, array $arguments): array
    {
        if (!filter_var($arguments['customer_agreed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->error('Ask the customer first whether they want an answer from our purchasing team; call this only after they say yes.');
        }

        $question = is_string($arguments['question'] ?? null) ? trim($arguments['question']) : '';
        if ($question === '') {
            return $this->error('question must be the customer\'s question in one sentence.');
        }

        $query   = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
        $product = $this->outOfStockMatches($customer, $query)->first();
        $named = $this->namedProducts($customer, $query);
        if (!$product && $named->isNotEmpty() && $named->every(fn (Product $match) => $this->isDiscontinued($match))) {
            return $this->error('That product is discontinued and will not be restocked, so there is nothing to ask our purchasing team: say so and suggest similar products in stock.');
        }

        $result  = StoreShoppingAssistantRestockQuestion::run($conversation, $product, $question);

        return ['content' => ['passed_on' => $result['status'] !== 'off', 'note' => $result['status'] === 'off'
            ? 'Our purchasing team does not take these questions in this shop: say we have no reliable date and suggest similar products in stock.'
            : 'Passed on. Say in one sentence that our purchasing team will reply by email, without promising when or what they will say.'], 'products' => [], 'error' => null];
    }

    private function shopHasMemberPrices(Customer $customer): bool
    {
        return DB::table('offers')
            ->join('offer_campaigns', 'offer_campaigns.id', '=', 'offers.offer_campaign_id')
            ->where('offers.shop_id', $customer->shop_id)
            ->where('offer_campaigns.type', 'volume-discount')
            ->where('offers.status', true)
            ->where('offers.state', 'active')
            ->where('offers.trigger_type', 'ProductCategory')
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $arguments
     *
     * @return array{content: array<string, mixed>, products: array{}, error: ?string}
     */
    private function bigOrderLead(ShoppingAssistantConversation $conversation, array $arguments): array
    {
        if (!is_numeric($arguments['planned_amount'] ?? null) || (float) $arguments['planned_amount'] <= 0) {
            return $this->error('planned_amount must be a positive number.');
        }

        $agreed = filter_var($arguments['customer_agreed_to_call'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $text   = fn (string $key) => is_string($arguments[$key] ?? null) ? $arguments[$key] : null;
        $result = StoreShoppingAssistantSalesLead::run($conversation, (float) $arguments['planned_amount'], $text('currency'), $agreed, $text('phone'), $text('best_time'), $text('details'));

        $note = match (true) {
            $result['status'] === 'not_offered'     => 'Calls from our team are not offered in this shop: do not offer one or say the order was passed on. Offer lower-priced options and what better_price_options says.',
            $result['status'] === 'below_threshold' => 'Below the order size for a call: do not offer one. Offer lower-priced options and what better_price_options says.',
            !$agreed                                => 'Passed on to our team. Ask in one short sentence whether they would like a call from our team to talk about better terms, on the phone number in their account or another one, and when suits them. Call big_order_lead again with their answer.',
            default                                 => 'Passed on to our team. Say in one sentence that a member of our team will call them, without naming anyone, giving a time we did not agree, or promising a discount.',
        };

        return ['content' => ['qualifies' => in_array($result['status'], ['created', 'updated'], true), 'note' => $note], 'products' => [], 'error' => null];
    }

    /**
     * @return array{content: array<string, mixed>, products: array{}, error: ?string, cleared: bool}
     */
    private function clearConversation(ShoppingAssistantConversation $conversation): array
    {
        $conversation->update(['status' => ShoppingAssistantConversationStatusEnum::CLEARED]);

        return ['content' => ['cleared' => true], 'products' => [], 'error' => null, 'cleared' => true];
    }

    /**
     * @param  callable(Product): string  $reasonCodeOf
     *
     * @return array{content: array<string, mixed>, products: array<int, array{id: int, reason_code: string, reason: ?string}>, error: ?string}
     */
    private function productsResult(Customer $customer, Collection $products, callable $reasonCodeOf, string $locale, bool $withLastOrdered = false): array
    {
        $products = (new EloquentCollection($products->all()))->loadMissing('family');
        $seen    = [];
        $content = [];
        $found   = [];
        $listed  = self::isDropshipping($customer) && $products->isNotEmpty() ? array_flip(GetCustomerRangeGaps::listedProductIds($customer)) : [];

        foreach ($products as $product) {
            if (isset($seen[$product->id])) {
                continue;
            }
            $seen[$product->id] = true;
            $reasonCode         = $reasonCodeOf($product);

            $item = [
                'id'     => $product->id,
                'name'   => $product->name,
                'family'    => $product->family?->name,
                'family_id' => $product->family_id,
                'why'       => $this->reasonText($reasonCode, $customer, 'en'),
            ];
            if ($withLastOrdered) {
                $item['last_ordered'] = $product->customer_last_ordered_at?->format('Y-m');
            }
            if (isset($listed[$product->id])) {
                $item['already_listed'] = true;
            }

            if ($product->state === ProductStateEnum::DISCONTINUING) {
                $item['last_stock'] = true;
            }

            $content[] = $item;
            $found[]   = ['id' => $product->id, 'reason_code' => $reasonCode, 'reason' => $this->reasonText($reasonCode, $customer, $locale)];
        }

        $result = ['content' => ['products' => $content], 'products' => $found, 'error' => null];
        if ($listed && collect($content)->contains('already_listed', true)) {
            $result['content']['already_listed_note'] = 'Products marked already_listed are already in the customer\'s stores: never present them as new or as something to add; leave them out unless the customer asked for that product.';
        }

        if (collect($content)->contains('last_stock', true)) {
            $result['content']['last_stock_note'] = 'Products marked last_stock are still on sale but are being discontinued: once this stock sells out they will not be restocked. Say so when the customer asked for that product, or wants to list it in their store or order it again.';
        }

        return $result;
    }

    public function segmentReasonCode(Product $product): string
    {
        return self::SEGMENT_REASON_CODES[$product->segment_level] ?? 'best_seller';
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function limit(array $arguments): int
    {
        $limit = $arguments['limit'] ?? null;

        return is_numeric($limit) ? max(1, min(self::MAX_LIMIT, (int) $limit)) : self::DEFAULT_LIMIT;
    }

    /**
     * @return array{content: array{error: string}, products: array{}, error: string}
     */
    private function error(string $message): array
    {
        return ['content' => ['error' => $message], 'products' => [], 'error' => $message];
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  array<int, string>  $required
     *
     * @return array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}
     */
    private function tool(string $name, string $description, array $properties, array $required = []): array
    {
        $parameters = ['type' => 'object', 'properties' => $properties ?: new \stdClass()];
        if ($required) {
            $parameters['required'] = $required;
        }

        return ['type' => 'function', 'function' => ['name' => $name, 'description' => $description, 'parameters' => $parameters]];
    }

    /**
     * One of the customer's own orders or baskets whose number appears in the text (ours, their
     * own reference, their store's or one of its invoices', ignoring case, spaces and hyphens), so
     * a number like "AWD202765" or "#RO008374" is never searched as a product.
     */
    public static function ownOrderNamedIn(Customer $customer, string $text): ?Order
    {
        $tokens = collect(preg_split('/[\s,;#]+/u', mb_strtoupper($text), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn (string $token) => str_replace('-', '', trim($token, '.:()!?"\'')))
            ->filter(fn (string $token) => mb_strlen($token) >= 5 && preg_match('/\d/', $token))
            ->unique()
            ->values()
            ->all();

        if (!$tokens) {
            return null;
        }

        return Order::where('customer_id', $customer->id)
            ->where(fn ($query) => $query->whereIn(DB::raw("translate(upper(reference), ' -', '')"), $tokens)
                ->orWhereIn(DB::raw("translate(upper(customer_reference), ' -', '')"), $tokens)
                ->orWhereIn(DB::raw("translate(upper(platform_order_id), ' -', '')"), $tokens)
                ->orWhereHas('invoices', fn ($invoices) => $invoices->whereIn(DB::raw("translate(upper(reference), ' -', '')"), $tokens)))
            ->latest('id')
            ->first();
    }

    public static function isDropshipping(Customer $customer): bool
    {
        return $customer->shop->type === ShopTypeEnum::DROPSHIPPING;
    }

    public static function isFulfilment(Customer $customer): bool
    {
        return $customer->shop->type === ShopTypeEnum::FULFILMENT;
    }
}
