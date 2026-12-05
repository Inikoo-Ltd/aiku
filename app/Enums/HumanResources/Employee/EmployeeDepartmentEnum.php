<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\HumanResources\Employee;

use App\Enums\EnumHelperTrait;

/**
 * The department HR sets on an employee (HELP-4934): one fixed list for the whole group, used by the leave dashboard
 * and to fill Verba V·Teams. Values are the English names shown on screens and stored as they are.
 */
enum EmployeeDepartmentEnum: string
{
    use EnumHelperTrait;

    case MANAGEMENT = 'Management';
    case ACCOUNTS = 'Accounts';
    case OFFICE = 'Office';
    case WAREHOUSE = 'Warehouse';
    case PRODUCTION = 'Production';
    case CUSTOMER_SERVICES = 'Customer services';
    case WEBMASTERS = 'Webmasters';
    case PROCUREMENT = 'Procurement';
    case PRODUCTS = 'Products';
    case COMPLIANCE = 'Compliance';
    case DROPSHIP = 'Dropship';
    case MARKETPLACES = 'Marketplaces';
    case MARKETING = 'Marketing';
    case MASTERS = 'Masters';
    case IT = 'IT';
    case PPC = 'PPC';
    case SEM = 'SEM';
    case SEO = 'SEO';
    case SOCIAL_MEDIA = 'Social media';
    case DEVELOPERS = 'Developers';

    public static function labels(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => __($case->value)])->all();
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function options(): array
    {
        return collect(self::labels())->map(fn (string $label, string $value) => ['label' => $label, 'value' => $value])->values()->all();
    }
}
