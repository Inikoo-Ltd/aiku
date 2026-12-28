<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 06 Dec 2023 00:49:50 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Enums\SysAdmin\Authorisation;

enum GroupPermissionsEnum: string
{
    case GROUP_REPORTS = 'group-reports';
    case GROUP_OVERVIEW = 'group-overview';
    case FINANCIALS = 'financials';
    case SYSADMIN = 'sysadmin';
    case SYSADMIN_EDIT = 'sysadmin.edit';
    case SYSADMIN_VIEW = 'sysadmin.view';
    case ACCESS_ADMINISTRATOR = 'access-administrator';


    case GROUP_WEBMASTER = 'group-webmaster';

    case VERBA_ADMIN = 'verba-admin';

    case AGENTS_ADMIN = 'agents-admin';
    case GROUP_WEBMASTER_EDIT = 'group-webmaster.edit';
    case GROUP_WEBMASTER_VIEW = 'group-webmaster.view';
    case GROUP_WEBMASTER_MEDIA_EDIT = 'group-webmaster.media-edit';
    case GROUP_WEBMASTER_PROPERTIES_EDIT = 'group-webmaster.properties-edit';

    case ORGANISATIONS = 'organisations';
    case ORGANISATIONS_VIEW = 'organisations.view';
    case ORGANISATIONS_EDIT = 'organisations.edit';

    case GOODS = 'goods';
    case GOODS_VIEW = 'goods.view';
    case GOODS_EDIT = 'goods.edit';

    case MASTERS = 'masters';
    case MASTERS_VIEW = 'masters.view';
    case MASTERS_EDIT = 'masters.edit';
    case MASTER_PRICE_EDIT = 'masters.price_edit';
    case MASTER_OFFER_EDIT = 'masters.offer_edit';

    case COMPLIANCE = 'compliance';
    case COMPLIANCE_VIEW = 'compliance.view';
    case COMPLIANCE_EDIT = 'compliance.edit';
    case COMPLIANCE_PUBLISH = 'compliance.publish';

    case SUPPLY_CHAIN = 'supply-chain';

    case HELP_DESK = 'help-desk';
    case HELP_DESK_RESOLVE = 'help-desk.resolve';
    case HELP_DESK_ASSIGN = 'help-desk.assign';
    case HELP_DESK_QA = 'help-desk.qa';
    case SUPPLY_CHAIN_EDIT = 'supply-chain.edit';
    case SUPPLY_CHAIN_VIEW = 'supply-chain.view';


    public static function getAllValues(): array
    {
        return array_column(GroupPermissionsEnum::cases(), 'value');
    }


}
