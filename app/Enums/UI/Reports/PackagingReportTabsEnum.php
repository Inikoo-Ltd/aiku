<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 10 Oct 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Reports;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum PackagingReportTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case COMPLETENESS = 'completeness';
    case EXPOSURE     = 'exposure';
    case UK_RETURN    = 'uk_return';
    case EU_RETURN    = 'eu_return';
    case COMPLIANCE   = 'compliance';
    case SHIPMENT     = 'shipment';
    case INBOUND      = 'inbound';
    case SNAPSHOTS    = 'snapshots';
    case EXPORTS      = 'exports';

    public function blueprint(): array
    {
        return match ($this) {
            self::COMPLETENESS => [
                'title' => __('Completeness'),
                'icon'  => 'fal fa-tasks',
            ],
            self::EXPOSURE => [
                'title' => __('Exposure'),
                'icon'  => 'fal fa-globe-europe',
            ],
            self::UK_RETURN => [
                'title' => __('UK return'),
                'icon'  => 'fal fa-file-certificate',
            ],
            self::EU_RETURN => [
                'title' => __('Scheme return'),
                'icon'  => 'fal fa-file-certificate',
            ],
            self::COMPLIANCE => [
                'title' => __('Monthly compliance'),
                'icon'  => 'fal fa-calendar-alt',
            ],
            self::SHIPMENT => [
                'title' => __('Shipment packaging'),
                'icon'  => 'fal fa-box-open',
            ],
            self::INBOUND => [
                'title' => __('Inbound packing'),
                'icon'  => 'fal fa-box-open',
            ],
            self::SNAPSHOTS => [
                'title' => __('Audit snapshots'),
                'icon'  => 'fal fa-archive',
            ],
            self::EXPORTS => [
                'title' => __('Spreadsheet exports'),
                'icon'  => 'fal fa-file-csv',
            ],
        };
    }
}
