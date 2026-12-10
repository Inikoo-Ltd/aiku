<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 11 May 2024 23:16:37 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Enums\UI\CRM;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum CustomerDropshippingTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case SHOWCASE            = 'showcase';
    case TIMELINE            = 'timeline';
    case COMMUNICATIONS = 'communications';
    case INSERTS             = 'inserts';

    case HISTORY             = 'history';
    case ATTACHMENTS         = 'attachments';
    case PAYMENTS            = 'payments';
    case CREDIT_TRANSACTIONS = 'credit_transactions';
    case FAVOURITES          = 'favourites';
    case REMINDERS           = 'reminders';
    case DISPATCHED_EMAILS   = 'dispatched_emails';
    case OFFERS              = 'offers';
    case API_REQUESTS        = 'api_requests';


    public function blueprint(): array
    {
        return match ($this) {
            CustomerDropshippingTabsEnum::SHOWCASE => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt-fast',
            ],
            CustomerDropshippingTabsEnum::COMMUNICATIONS => [
                'title' => __('Communications'),
                'icon'  => 'fal fa-comments',
            ],
            CustomerDropshippingTabsEnum::INSERTS => [
                'title' => __('Inserts'),
                'icon'  => 'fal fa-file-image',
            ],
            CustomerDropshippingTabsEnum::TIMELINE => [
                'title' => __('Timeline'),
                'icon'  => 'fal fa-code-branch',
            ],

            CustomerDropshippingTabsEnum::API_REQUESTS => [
                'align' => 'right',
                'title' => __('API calls'),
                'icon'  => 'fal fa-exchange',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::HISTORY => [
                'title' => __('History'),
                'icon'  => 'fal fa-clock',
                'type'  => 'icon',
                'align' => 'right',
            ],
            CustomerDropshippingTabsEnum::ATTACHMENTS => [
                'align' => 'right',
                'title' => __('Attachments'),
                'icon'  => 'fal fa-paperclip',
                'type'  => 'icon'
            ],
            CustomerDropshippingTabsEnum::PAYMENTS => [
                'align' => 'right',
                'title' => __('Payments'),
                'icon'  => 'fal fa-coins',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::CREDIT_TRANSACTIONS => [
                'align' => 'right',
                'title' => __('Credit transactions'),
                'icon'  => 'fal fa-piggy-bank',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::FAVOURITES => [
                'title' => __('Favourites'),
                'icon'  => 'fal fa-heart',
                'align' => 'right',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::REMINDERS => [
                'title' => __('Reminders'),
                'icon'  => 'fal fa-bell',
                'align' => 'right',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::DISPATCHED_EMAILS => [
                'align' => 'right',
                'title' => __('Dispatched emails'),
                'icon'  => 'fal fa-paper-plane',
                'type'  => 'icon',
            ],
            CustomerDropshippingTabsEnum::OFFERS => [
                'align' => 'right',
                'title' => __('Offers'),
                'icon'  => 'fal fa-badge-percent',
                'type'  => 'icon',
            ],
        };
    }
}
