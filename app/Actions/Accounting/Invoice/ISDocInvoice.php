<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 14-04-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Accounting\Invoice;

use Adawolfa\ISDOC\Invoice as InvoiceISDoc;
use Adawolfa\ISDOC\Manager;
use Adawolfa\ISDOC\Schema\Invoice\AccountingCustomerParty;
use Adawolfa\ISDOC\Schema\Invoice\AccountingSupplierParty;
use Adawolfa\ISDOC\Schema\Invoice\ClassifiedTaxCategory;
use Adawolfa\ISDOC\Schema\Invoice\Contact;
use App\Actions\OrgAction;
use App\Models\Accounting\Invoice;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;
use Adawolfa\ISDOC\Schema\Invoice\Country;
use Adawolfa\ISDOC\Schema\Invoice\Delivery;
use Adawolfa\ISDOC\Schema\Invoice\InvoiceLine;
use Adawolfa\ISDOC\Schema\Invoice\Item;
use Adawolfa\ISDOC\Schema\Invoice\Party;
use Adawolfa\ISDOC\Schema\Invoice\PartyIdentification;
use Adawolfa\ISDOC\Schema\Invoice\PartyName;
use Adawolfa\ISDOC\Schema\Invoice\PartyTaxScheme;
use Adawolfa\ISDOC\Schema\Invoice\PartyTaxSchemes;
use Adawolfa\ISDOC\Schema\Invoice\PostalAddress;
use Adawolfa\ISDOC\Schema\Invoice\Quantity;
use Adawolfa\ISDOC\Schema\Invoice\TaxCategory;
use Adawolfa\ISDOC\Schema\Invoice\TaxSubTotal;
use Adawolfa\ISDOC\Schema\Invoice\VATCalculationMethod;
use BcMath\Number;
use Illuminate\Support\Str;
use App\Actions\Traits\Authorisations\WithAccountingModuleAuthorisation;

class ISDocInvoice extends OrgAction
{
    use WithAccountingModuleAuthorisation;

    /**
     * @throws \Adawolfa\ISDOC\WriterException
     */
    public function handle(Invoice $invoice): string
    {
        $manager     = Manager::create();
        $shop        = $invoice->shop;
        $shopAddress = $shop->address;

        $accountingSupplierParty = $this->createParty(
            id: $shop->id,
            name: $shop->name,
            address: $shopAddress,
            contactName: $shop->contact_name,
            phone: $shop->phone,
            email: $shop->email,
            taxNumber: $shop->taxNumber
        );

        $isDocInvoice = new InvoiceISDoc(
            $invoice->reference,
            (string) ($invoice->uuid ?? Str::uuid()),
            $invoice->date,
            $invoice->tax_amount > 0,
            $invoice->currency->code,
            new AccountingSupplierParty(
                $accountingSupplierParty
            )
        );


        $customer       = $invoice->customer;
        $invoiceAddress = $invoice->address;

        $customerParty = $this->createParty(
            id: $customer->id,
            name: $customer->name,
            address: $invoiceAddress,
            contactName: $customer->contact_name,
            phone: $customer->phone,
            email: $customer->email,
            taxNumber: $customer->taxNumber
        );

        $isDocInvoice->accountingCustomerParty = new AccountingCustomerParty($customerParty);


        $isDocInvoice->taxPointDate = $invoice->tax_liability_at;

        $transactions = $invoice->invoiceTransactions()->with(['taxCategory', 'historicAsset', 'transaction:id,agreed_unit_price'])->get();

        $zero               = new Number('0');
        $taxInclusiveAmount = $zero;

        foreach ($transactions as $transaction) {
            $trTaxCategory = $transaction->taxCategory;

            $taxAmount             = $transaction->net_amount * $trTaxCategory->rate;
            $unitPrice             = $transaction->transaction?->agreed_unit_price ?? $transaction->historicAsset?->price ?? $transaction->net_amount;
            $taxAmountPerUnitPrice = $unitPrice * $trTaxCategory->rate;
            $amountAfterTax        = $transaction->net_amount + $taxAmount;
            $unitPriceAfterTax     = $unitPrice + $taxAmountPerUnitPrice;

            $quantity           = new Quantity();
            $quantity->content  = $transaction->quantity;
            $quantity->unitCode = $transaction->historicAsset?->unit;

            $item              = new Item();
            $item->description = $transaction->data['name'] ?? $transaction->historicAsset?->name;

            $invoiceLine = new InvoiceLine(
                (string) $transaction->id,
                $this->number($transaction->net_amount),
                $this->number($amountAfterTax),
                $this->number($taxAmount),
                $this->number($unitPrice),
                $this->number($unitPriceAfterTax),
                new ClassifiedTaxCategory(
                    $this->number($trTaxCategory->rate * 100),
                    VATCalculationMethod::FromTheBottom,
                )
            );
            $invoiceLine->invoicedQuantity = $quantity;
            $invoiceLine->item             = $item;

            $isDocInvoice->invoiceLines->add($invoiceLine);
            $taxInclusiveAmount = $taxInclusiveAmount->add($this->number($amountAfterTax));

            $isDocInvoice->taxTotal->add(
                new TaxSubTotal(
                    $this->number($transaction->net_amount),
                    $this->number($taxAmount),
                    $this->number($amountAfterTax),
                    $zero,
                    $zero,
                    $zero,
                    $zero,
                    $zero,
                    $zero,
                    new TaxCategory($this->number($trTaxCategory->rate * 100)),
                )
            );
        }

        $deliveryAddress = $invoice->deliveryAddress;

        if ($deliveryAddress) {
            $isDocInvoice->delivery = new Delivery(
                $this->createParty(
                    id: $deliveryAddress->id,
                    name: $customer->company_name ?? $customer->contact_name,
                    address: $deliveryAddress
                )
            );
        }

        $isDocInvoice->legalMonetaryTotal->taxExclusiveAmount = $this->number($invoice->net_amount);
        $isDocInvoice->legalMonetaryTotal->taxInclusiveAmount = $taxInclusiveAmount;
        $isDocInvoice->taxTotal->taxAmount                    = $this->number($invoice->tax_amount);

        return $manager->writer->xml($isDocInvoice);
    }

    /**
     * @throws \Adawolfa\ISDOC\WriterException
     */
    public function asController(Organisation $organisation, Invoice $invoice, ActionRequest $request): Response
    {
        $this->initialisationFromShop($invoice->shop, $request);


        $xmlIsDocInvoice = $this->handle($invoice);

        $filename = $invoice->slug.'.isdoc';

        return response($xmlIsDocInvoice, 200)
            ->header('Content-Type', 'application/xml')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    private function createParty(
        int $id,
        string $name,
        mixed $address,
        ?string $contactName = null,
        ?string $phone = null,
        ?string $email = null,
        mixed $taxNumber = null
    ): Party {
        $party = new Party(
            new PartyIdentification((string)$id),
            new PartyName($name),
            new PostalAddress(
                $address->address_line_1 ?? '',
                $address->address_line_2 ?? '',
                $address->locality ?? '',
                $address->postal_code ?? '',
                new Country($address->country->code, $address->country->name)
            )
        );

        if ($taxNumber) {
            $taxSchemes = new PartyTaxSchemes();
            $taxSchemes->add(new PartyTaxScheme($taxNumber->number, $taxNumber->getType($address->country)->value));
            $party->partyTaxSchemes = $taxSchemes;
        }

        if ($contactName || $phone || $email) {
            $contact                 = new Contact();
            $contact->name           = $contactName;
            $contact->telephone      = $phone;
            $contact->electronicMail = $email;
            $party->contact          = $contact;
        }

        return $party;
    }

    private function number(mixed $value): Number
    {
        $value = (string) $value;

        if (!preg_match('~^-?(\d*\.\d+|\d+)$~', $value)) {
            throw new UnexpectedValueException("ISDOC amount is not a decimal number: '$value'");
        }

        return new Number($value);
    }

}
