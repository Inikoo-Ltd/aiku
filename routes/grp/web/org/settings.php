<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 13 Jul 2024 00:41:49 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Comms\Mailbox\ConnectAccountsPayableMailbox;
use App\Actions\Comms\Mailbox\DisconnectAccountsPayableMailbox;
use App\Actions\Dispatching\CrossDispatch\IssueCrossDispatchInvoice;
use App\Actions\Dispatching\CrossDispatch\UI\IndexCrossDispatchSettings;
use App\Actions\Dispatching\CrossDispatch\UI\IndexCrossDispatchStatement;
use App\Actions\Dispatching\CrossDispatch\RequestCrossDispatchSwitch;
use App\Actions\Dispatching\CrossDispatch\UpdateCrossDispatchSettings;
use App\Actions\Helpers\GoogleDrive\CallbackClientGoogleDrive;
use App\Actions\SysAdmin\Organisation\UI\EditOrganisationSettings;
use App\Actions\SysAdmin\Organisation\UI\IndexHistoryInOrganisationSetting;
use Illuminate\Support\Facades\Route;

Route::get('', EditOrganisationSettings::class)->name('edit');
Route::get("google-drive-callback", [CallbackClientGoogleDrive::class, 'callback'])->name('google_drive.callback');
Route::get('accounts-payable-mailbox/connect', ConnectAccountsPayableMailbox::class)->name('accounts_payable_mailbox.connect');
Route::post('accounts-payable-mailbox/disconnect', DisconnectAccountsPayableMailbox::class)->name('accounts_payable_mailbox.disconnect');
Route::get('changelogs', IndexHistoryInOrganisationSetting::class)->name('changelogs');
Route::get('dispatch-from-other-warehouses', IndexCrossDispatchSettings::class)->name('cross_dispatch.index');
Route::patch('dispatch-from-other-warehouses/{orgPartner}', UpdateCrossDispatchSettings::class)->name('cross_dispatch.update');
Route::post('dispatch-from-other-warehouses/{orgPartner}/request-switch', RequestCrossDispatchSwitch::class)->name('cross_dispatch.request_switch');
Route::get('dispatch-from-other-warehouses/{orgPartner}/statement', IndexCrossDispatchStatement::class)->name('cross_dispatch.statement');
Route::post('dispatch-from-other-warehouses/{orgPartner}/invoice', IssueCrossDispatchInvoice::class)->name('cross_dispatch.issue_invoice');
