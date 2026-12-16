<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 16 Mar 2024 20:36:21 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Accounting\CreditTransaction\UI\IndexCreditTransactionsAll;
use App\Actions\Accounting\Invoice\ExportInvoices;
use App\Actions\Accounting\Invoice\ExportInvoicesInInvoiceCategory;
use App\Actions\Accounting\Invoice\ISDocInvoice;
use App\Actions\Accounting\Invoice\OmegaInvoice;
use App\Actions\Accounting\Invoice\OmegaManyInvoice;
use App\Actions\Accounting\Invoice\PdfInvoice;
use App\Actions\Accounting\Invoice\UI\EditInvoice;
use App\Actions\Accounting\Invoice\UI\IndexDeletedInvoices;
use App\Actions\Accounting\Invoice\UI\IndexInvoices;
use App\Actions\Accounting\Invoice\UI\IndexInvoicesByCountry;
use App\Actions\Accounting\Invoice\UI\IndexRefunds;
use App\Actions\Accounting\Invoice\UI\ShowDeletedInvoice;
use App\Actions\Accounting\Invoice\UI\ShowInvoice;
use App\Actions\Accounting\Invoice\UI\ShowRefund;
use App\Actions\Accounting\InvoiceCategory\UI\EditInvoiceCategory;
use App\Actions\Accounting\InvoiceCategory\UI\IndexInvoiceCategories;
use App\Actions\Accounting\InvoiceCategory\UI\ShowInvoiceCategory;
use App\Actions\Accounting\OrgPaymentServiceProvider\UI\IndexOrgPaymentServiceProviders;
use App\Actions\Accounting\OrgPaymentServiceProvider\UI\ShowOrgPaymentServiceProvider;
use App\Actions\Accounting\Payment\ShowTopUpReceipt;
use App\Actions\Accounting\Payment\UI\CreatePayment;
use App\Actions\Accounting\Payment\UI\EditPayment;
use App\Actions\Accounting\Payment\UI\IndexPaymentMethods;
use App\Actions\Accounting\Payment\UI\IndexPayments;
use App\Actions\Accounting\Payment\UI\ShowPayment;
use App\Actions\Accounting\PaymentAccount\UI\CreatePaymentAccount;
use App\Actions\Accounting\PaymentAccount\UI\EditPaymentAccount;
use App\Actions\Accounting\PaymentAccount\UI\IndexCustomersInPaymentAccount;
use App\Actions\Accounting\PaymentAccount\UI\IndexPaymentAccounts;
use App\Actions\Accounting\PaymentAccount\UI\ShowPaymentAccount;
use App\Actions\Accounting\PaymentAccountShop\UI\EditPaymentAccountShop;
use App\Actions\Accounting\PaymentAccountShop\UI\IndexPaymentAccountShops;
use App\Actions\Accounting\PaymentAccountShop\UI\ShowPaymentAccountShop;
use App\Actions\Accounting\Reports\BankFees\IndexBankFees;
use App\Actions\Accounting\BankTransaction\UI\IndexBankIncoming;
use App\Actions\Accounting\BankTransaction\UI\IndexBankOutgoing;
use App\Actions\Accounting\BankTransaction\UI\ShowBankOutgoingDashboard;
use App\Actions\Accounting\BankTransaction\UI\ShowBankIncomingDashboard;
use App\Actions\Accounting\UI\IndexCustomerBalances;
use App\Actions\Accounting\UI\IndexInvoicesPerShop;
use App\Actions\Accounting\UI\ShowAccountingDashboard;
use App\Actions\Ordering\Order\UI\IndexOrdersBacklogInInvoiceCategory;
use Illuminate\Support\Facades\Route;

Route::get('/', ShowAccountingDashboard::class)->name('dashboard');

Route::get('/per-store', IndexInvoicesPerShop::class)->name('invoices-shop');

Route::prefix('bank-incoming')->as('bank_incoming.')->group(function () {
    Route::get('/', ShowBankIncomingDashboard::class)->name('index');
    Route::get('/customers', [IndexBankIncoming::class, 'customers'])->name('customers');
    Route::get('/marketplaces', [IndexBankIncoming::class, 'marketplaces'])->name('marketplaces');
    Route::get('/payment-accounts', [IndexBankIncoming::class, 'paymentAccounts'])->name('payment_accounts');
    Route::get('/other', [IndexBankIncoming::class, 'other'])->name('other');
    Route::get('/needs-a-person', IndexBankIncoming::class)->name('needs_person');
});
Route::prefix('bank-outgoing')->as('bank_outgoing.')->group(function () {
    Route::get('/', ShowBankOutgoingDashboard::class)->name('index');
    foreach (IndexBankOutgoing::SECTIONS as $section) {
        Route::get('/'.($section === 'needs_person' ? 'needs-a-person' : str_replace('_', '-', $section)), IndexBankOutgoing::class)->name($section);
    }
});
Route::get('/cash', App\Actions\Accounting\BankBalance\UI\ShowCash::class)->name('cash.index');
Route::get('/cash-flow', App\Actions\Accounting\BankBalance\UI\ShowCashFlow::class)->name('cash_flow.index');
Route::get('/payouts', App\Actions\Accounting\BankTransaction\UI\ShowPayouts::class)->name('payouts.index');
Route::get('/payouts/checkout', App\Actions\Accounting\Payment\CheckoutCom\UI\IndexCheckoutComLedger::class)->name('payouts.checkout');
Route::get('/profit-and-loss', App\Actions\Accounting\ProfitAndLoss\UI\ShowProfitAndLoss::class)->name('profit_and_loss.index');
Route::get('/running-costs', App\Actions\Accounting\RunningCosts\UI\ShowRunningCosts::class)->name('running_costs.index');
Route::prefix('payables')->as('payables.')->group(function () {
    Route::get('/', App\Actions\Accounting\Payables\ShowPayablesDashboard::class)->name('index');
    foreach (array_keys(App\Actions\Accounting\Payables\IndexPayables::sections()) as $section) {
        Route::get('/'.str_replace('_', '-', $section), App\Actions\Accounting\Payables\IndexPayables::class)->name($section);
    }
});
Route::prefix('receivables')->as('receivables.')->group(function () {
    Route::get('/', App\Actions\Accounting\Receivables\UI\ShowReceivablesDashboard::class)->name('index');
    foreach (App\Actions\Accounting\Receivables\UI\IndexReceivables::SECTIONS as $section) {
        Route::get('/'.str_replace('_', '-', $section), App\Actions\Accounting\Receivables\UI\IndexReceivables::class)->name($section);
    }
});
Route::redirect('/bank-review', '/org/{organisation}/accounting/bank-incoming');
Route::get('/e-invoice-customers-missing-peppol-id', App\Actions\Accounting\EInvoice\UI\IndexCustomersMissingPeppolId::class)->name('customers_missing_peppol_id.index');
Route::get('/exports-without-proof', [App\Actions\Dispatching\ExportProof\UI\IndexExportsWithoutOurShipment::class, 'inOrganisation'])->name('export_proof.index');
Route::get('/company-details-requests', App\Actions\Accounting\EInvoice\UI\ShowCompanyDetailsRequests::class)->name('company_details_requests.index');
Route::prefix('e-invoices-received')->as('received_e_invoices.')->group(function () {
    Route::get('/', App\Actions\Accounting\EInvoice\UI\IndexReceivedEInvoices::class)->name('index');
    Route::get('/{receivedEInvoice:id}/xml', [App\Actions\Accounting\EInvoice\UI\DownloadReceivedEInvoiceFile::class, 'xml'])->name('xml')->withoutScopedBindings();
    Route::get('/{receivedEInvoice:id}/pdf', [App\Actions\Accounting\EInvoice\UI\DownloadReceivedEInvoiceFile::class, 'pdf'])->name('pdf')->withoutScopedBindings();
    Route::get('/{receivedEInvoice:id}/shipments', App\Actions\Dispatching\CarrierInvoice\UI\IndexCarrierInvoiceLines::class)->name('carrier_lines')->withoutScopedBindings();
});




Route::get('/providers', IndexOrgPaymentServiceProviders::class)->name('org_payment_service_providers.index');
Route::get('/providers/{orgPaymentServiceProvider}', ShowOrgPaymentServiceProvider::class)->name('org_payment_service_providers.show');
Route::get('/providers/{orgPaymentServiceProvider}/accounts', [IndexPaymentAccounts::class, 'inOrgPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.index');
Route::get('/providers/{orgPaymentServiceProvider}/accounts/create', CreatePaymentAccount::class)->name('org_payment_service_providers.show.payment-accounts.create');

Route::get('/providers/{orgPaymentServiceProvider}/accounts/{paymentAccount}', [ShowPaymentAccount::class, 'inPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.show');
Route::get('/providers/{orgPaymentServiceProvider}/accounts/{paymentAccount}/edit', [EditPaymentAccount::class, 'inPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.edit');
Route::get('/providers/{orgPaymentServiceProvider}/accounts/{paymentAccount}/payments', [IndexPayments::class, 'inPaymentAccountInOrgPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.show.payments.index');
Route::get('/providers/{orgPaymentServiceProvider}/accounts/{paymentAccount}/payments/{payment}', [ShowPayment::class, 'inPaymentAccountInPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.show.payments.show');
Route::get('/providers/{orgPaymentServiceProvider}/accounts/{paymentAccount}/payments/{payment}/edit', [EditPayment::class, 'inPaymentAccountInPaymentServiceProvider'])->name('org_payment_service_providers.show.payment-accounts.show.payments.edit');
Route::get('/providers/{orgPaymentServiceProvider}/payments', [IndexPayments::class, 'inOrgPaymentServiceProvider'])->name('org_payment_service_providers.show.payments.index');
Route::get('/providers/{orgPaymentServiceProvider}/payments/{payment}/edit', [EditPayment::class, 'inPaymentServiceProvider'])->name('org_payment_service_providers.show.payments.edit');
Route::get('/providers/{orgPaymentServiceProvider}/payments/{payment}', [ShowPayment::class, 'inPaymentServiceProvider'])->name('org_payment_service_providers.show.payments.show');


Route::get('/accounts/{paymentAccount}/edit', EditPaymentAccount::class)->name('payment-accounts.edit');

Route::get('/accounts/create', CreatePaymentAccount::class)->name('payment-accounts.create');
Route::get('/accounts/{paymentAccount}/payments/create', [CreatePayment::class, 'inPaymentAccount'])->name('payment-accounts.show.payments.create');
Route::get('/payments/create', CreatePayment::class)->name('payments.create');
Route::get('/accounts', IndexPaymentAccounts::class)->name('payment-accounts.index');
Route::get('/accounts/{paymentAccount}', [ShowPaymentAccount::class, 'inOrganisation'])->name('payment-accounts.show');
Route::get('/accounts/{paymentAccount}/customers', IndexCustomersInPaymentAccount::class)->name('payment-accounts.show.customers.index');
Route::get('/accounts/{paymentAccount}/shops', IndexPaymentAccountShops::class)->name('payment-accounts.show.shops.index');
Route::get('/accounts/{paymentAccount}/shops/{paymentAccountShop}', ShowPaymentAccountShop::class)->name('payment-accounts.show.shops.show');
Route::get('/accounts/{paymentAccount}/shops/{paymentAccountShop}/edit', EditPaymentAccountShop::class)->name('payment-accounts.show.shops.edit');

Route::get('/accounts/{paymentAccount}/payments', [IndexPayments::class, 'inPaymentAccount'])->name('payment-accounts.show.payments.index');
Route::get('/accounts/{paymentAccount}/payments/{payment}', [ShowPayment::class, 'inPaymentAccount'])->name('payment-accounts.show.payments.show');
Route::get('/accounts/{paymentAccount}/payments/{payment}/edit', [EditPayment::class, 'inPaymentAccount'])->name('payment-accounts.show.payments.edit');
Route::get('/payments/methods', IndexPaymentMethods::class)->name('payments.methods.index');
Route::get('/payments', [IndexPayments::class, 'inOrganisation'])->name('payments.index');
Route::get('/payments/{payment}', [ShowPayment::class, 'inOrganisation'])->name('payments.show');
Route::get('/payments/{payment}/topUpReceipt/{topUp}', [ShowTopUpReceipt::class, 'inOrganisation'])->name('payments.topUp.pdf');
Route::get('/payments/{payment}/edit', [EditPayment::class, 'inOrganisation'])->name('payments.edit');
Route::get('/invoices/{invoice}/export', PdfInvoice::class)->name('invoices.download');
Route::get('/invoices/{invoice}/is-doc', ISDocInvoice::class)->name('invoices.show.is_doc');
Route::get('/invoices/{invoice}/omega', OmegaInvoice::class)->name('invoices.show.omega');

Route::get('/invoices/export', ExportInvoices::class)->name('invoices.export');


Route::get('/invoices', IndexInvoices::class)->name('invoices.index');
Route::get('/invoices/omega', [OmegaManyInvoice::class, 'inOrganisation'])->name('invoices.index.omega');

Route::get('/invoices/{invoice}', ShowInvoice::class)->name('invoices.show');
Route::get('/invoices/{invoice}/edit', [EditInvoice::class, 'inOrganisation'])->name('invoices.edit');
Route::get('/invoices/{invoice}/refunds', [IndexRefunds::class, 'inInvoiceInOrganisation'])->name('invoices.show.refunds.index');
Route::get('/invoices/{invoice}/refunds/{refund}', [ShowRefund::class, 'inInvoiceInOrganisation'])->name('invoices.show.refunds.show');


Route::get('/refunds', IndexRefunds::class)->name('refunds.index');
Route::get('/refunds/{refund}', ShowRefund::class)->name('refunds.show');


Route::get('/invoices-unpaid', [IndexInvoices::class, 'unpaid'])->name('unpaid_invoices.index');
Route::get('/invoices-paid', [IndexInvoices::class, 'paid'])->name('paid_invoices.index');
Route::get('/invoices-by-country', IndexInvoicesByCountry::class)->name('invoices_by_country.index');
Route::get('/invoices-by-country/{country:code}', [IndexInvoices::class, 'inOrganisationCountry'])->withoutScopedBindings()->name('invoices_by_country.show.invoices.index');

Route::get('/invoices-deleted', IndexDeletedInvoices::class)->name('deleted_invoices.index');
Route::get('/invoices-deleted/{invoiceSlug}', ShowDeletedInvoice::class)->name('deleted_invoices.show');

Route::get('/invoice-categories', IndexInvoiceCategories::class)->name('invoice-categories.index');
Route::get('/invoice-categories/{invoiceCategory}', ShowInvoiceCategory::class)->name('invoice-categories.show');
Route::get('/invoice-categories/{invoiceCategory}/invoices', [IndexInvoices::class, 'inInvoiceCategory'])->name('invoice-categories.show.invoices.index');
Route::get('/invoice-categories/{invoiceCategory}/invoices/omega', [OmegaManyInvoice::class, 'inInvoiceCategory'])->name('invoice-categories.show.invoices.index.omega');
Route::get('/invoice-categories/{invoiceCategory}/invoices/export', ExportInvoicesInInvoiceCategory::class)->name('invoice-categories.show.invoices.index.export');
Route::get('/invoice-categories/{invoiceCategory}/countries', [IndexInvoicesByCountry::class, 'inInvoiceCategory'])->name('invoice-categories.show.countries.index');
Route::get('/invoice-categories/{invoiceCategory}/countries/{country:code}/invoices', [IndexInvoices::class, 'inInvoiceCategoryCountry'])->withoutScopedBindings()->name('invoice-categories.show.countries.show.invoices.index');

Route::get('/invoice-categories/{invoiceCategory}/refunds', [IndexRefunds::class, 'inInvoiceCategory'])->name('invoice-categories.show.refunds.index');
Route::get('/invoice-categories/{invoiceCategory}/backlog', IndexOrdersBacklogInInvoiceCategory::class)->name('invoice-categories.show.backlog.index');

Route::get('/invoice-categories/{invoiceCategory}/edit', EditInvoiceCategory::class)->name('invoice-categories.edit');

Route::get('/customer-balances', [IndexCustomerBalances::class, 'inOrganisation'])->name('balances.index');

Route::get('/bank-fees', IndexBankFees::class)->name('bank_fees.index');

Route::get('/credit-transactions', [IndexCreditTransactionsAll::class, 'inOrganisation'])->name('credit_transactions.index');
