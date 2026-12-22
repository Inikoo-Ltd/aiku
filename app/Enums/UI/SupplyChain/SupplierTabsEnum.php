<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 11 May 2024 23:17:08 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Enums\UI\SupplyChain;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum SupplierTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case SHOWCASE = 'showcase';
    case AGREED_TERMS = 'agreed_terms';
    case NOTES       = 'notes';
    case INBOX       = 'inbox';
    case DECLARATIONS = 'declarations';
    case ATTACHMENTS = 'attachments';
    case HISTORY     = 'history';

    public function blueprint(): array
    {
        return match ($this) {
            SupplierTabsEnum::SHOWCASE => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt',
            ],
            SupplierTabsEnum::AGREED_TERMS => [
                'title' => __('Agreed terms'),
                'icon'  => 'fal fa-handshake',
            ],
            SupplierTabsEnum::NOTES => [
                'title' => __('Notes'),
                'icon'  => 'fal fa-sticky-note',
            ],
            SupplierTabsEnum::INBOX => [
                'title' => __('Inbox'),
                'icon'  => 'fal fa-inbox',
            ],
            SupplierTabsEnum::DECLARATIONS => [
                'title' => __('Declarations'),
                'icon'  => 'fal fa-file-signature',
            ],
            SupplierTabsEnum::ATTACHMENTS => [
                'title' => __('Attachments'),
                'icon'  => 'fal fa-paperclip',
                'type'  => 'icon',
                'align' => 'right',
            ],
            SupplierTabsEnum::HISTORY => [
                'title' => __('Changelog'),
                'icon'  => 'fal fa-clock',
                'type'  => 'icon',
                'align' => 'right',
            ],
        };
    }
}
