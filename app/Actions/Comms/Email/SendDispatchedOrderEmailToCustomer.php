<?php

/*
 * author Arya Permana - Kirin
 * created on 08-07-2025-18h-02m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Comms\Email;

use Illuminate\Support\Arr;
use App\Helpers\EmailTexts;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimForm;
use App\Actions\Comms\Traits\WithOrderingCustomerNotification;
use App\Actions\Comms\Traits\WithSendBulkEmails;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Http\Resources\Dispatching\RetinaShipmentsResource;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Email;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use App\Enums\Ordering\Order\OrderStateEnum;

class SendDispatchedOrderEmailToCustomer extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithSendBulkEmails;
    use WithOrderingCustomerNotification;


    private Email $email;

    public function handle(Order $order, ?DeliveryNote $deliveryNote = null): ?DispatchedEmail
    {
        if ($order->shop->type === ShopTypeEnum::EXTERNAL) {
            return null;
        }

        $previousLocale = app()->getLocale();
        app()->setLocale($order->shop->language->code);

        list($emailHtmlBody, $dispatchedEmail) = $this->getEmailBody($order->customer, OutboxCodeEnum::DELIVERY_CONFIRMATION);
        if (!$emailHtmlBody) {
            app()->setLocale($previousLocale);

            return null;
        }
        $outbox = $dispatchedEmail->outbox;

        $order->dispatchedEmails()->attach($dispatchedEmail, ['outbox_id' => $outbox->id]);

        $orderUrl   = $this->getOrderLink($order);
        $invoiceUrl = $this->getInvoiceLink($order->invoices()->first() ?? null);

        $deliveryNote ??= $order->currentDeliveryNote();
        $deliveryNote?->dispatchedEmails()->attach($dispatchedEmail, ['outbox_id' => $outbox->id]);
        $shipments    = $deliveryNote?->shipments ? RetinaShipmentsResource::collection($deliveryNote->shipments()->with('shipper')->get())->resolve() : null;

        // Create an email-client compatible HTML block with order information
        $orderHtmlBlock = '
        <table width="100%" cellpadding="0" cellspacing="0" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; border-radius: 3px; background-color: #fff; margin: 0 0 20px; border: 1px solid #e9e9e9;" bgcolor="#fff">
            <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                <td class="content-wrap" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; margin: 0; padding: 20px;" valign="top">
                    <table width="100%" cellpadding="0" cellspacing="0" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                        <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                            <td class="content-block" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; margin: 0; padding: 0 0 20px;" valign="top">
                                <h2 style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 18px; color: #000; line-height: 1.2em; font-weight: 400; margin: 0 0 15px;">
                                    <!--[if mso]><span style="font-family: Arial, sans-serif" class="fallback-text">Order Details</span><![endif]-->
                                    <!--[if !mso]><!--><span class="fallback-text">' . __('Order Details') . '</span><!--<![endif]-->
                                </h2>
                            </td>
                        </tr>
                        <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                            <td class="content-block" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; margin: 0; padding: 0 0 20px;" valign="top">
                                <table width="100%" cellpadding="0" cellspacing="0" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0; border-collapse: collapse;">
                                    <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('Order Number') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            <a href="' . $orderUrl . '" target="_blank" style="color: #3498DB; text-decoration: underline;"><span class="fallback-text">' . $order->reference . '</span></a>
                                        </td>
                                    </tr>' .
            ($order->customer_client_id ? '
                                    <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">Client:</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            <span class="fallback-text">' . $order->customerClient->name . '</span>
                                        </td>
                                    </tr>' : '') . '
                                    <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('Shipping to') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            <span class="fallback-text">' . ($order->deliveryAddress ? $order->deliveryAddress->getHtml() : 'N/A') . '</span>
                                        </td>
                                    </tr>
                                    <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('Dispatched Date') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            <span class="fallback-text">' . ($order->dispatched_at ? $order->dispatched_at->format('F j, Y h:i A P') : 'N/A') . '</span>
                                        </td>
                                    </tr>
                                    <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('Total Amount') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            <span class="fallback-text">' . $order->currency->code . ' ' . number_format($order->total_amount, 2) . '</span>
                                        </td>
                                    </tr>';

        if ($pdfInvoices = $this->generateInvoicePdfHtml($order)) {
            $orderHtmlBlock .= '  <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('PDF invoice') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                          ' . $pdfInvoices . '
                                        </td>
                                    </tr>';
        }

        $orderHtmlBlock .= ' <tr style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; margin: 0;">
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top">
                                            <strong><span class="fallback-text">' . __('Tracking Information') . ':</span></strong>
                                        </td>
                                        <td style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; box-sizing: border-box; font-size: 14px; vertical-align: top; text-align: right; border-top: 1px solid #eee; margin: 0; padding: 8px 0;" valign="top" align="right">
                                            ' . ($shipments ? $this->generateTrackingHtml($shipments) : '<span class="fallback-text">'.__('No tracking information available').'</span>') . '
                                        </td>
                                    </tr>'.$this->separateParcelRow($order).$this->reportProblemRow($order, $orderUrl).'
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>';

        $result = $this->sendEmailWithMergeTags(
            $dispatchedEmail,
            $outbox->emailOngoingRun->sender(),
            EmailTexts::inCurrentLocale($outbox->shop, $outbox->emailOngoingRun?->email?->subject),
            $emailHtmlBody,
            '',
            additionalData: [
                'order'           => $orderHtmlBlock,
                'customer_name'   => $order->customer->name,
                'order_reference' => $order->reference,
                'date'            => $order->created_at->format('F jS, Y'),
                'order_link'      => $orderUrl,
                'invoice_link'    => $invoiceUrl,
                'order_number'    => $order->reference,
            ],
            senderName: $outbox->emailOngoingRun->senderName()
        );

        app()->setLocale($previousLocale);

        return $result;
    }


    /**
     * HELP-5173. Lines of this order shipped from the sister company's warehouse travel in their own parcel, on the
     * linked order; the customer is told here instead of being told they were refunded.
     */
    public function separateParcelRow(Order $order): string
    {
        $parts = Order::whereIn('id', (array) Arr::get($order->data ?? [], 'split_order_ids', []))->where('state', '!=', OrderStateEnum::CANCELLED)->orderBy('id')->get();
        if ($parts->isEmpty()) {
            return '';
        }

        $links = $parts->map(fn (Order $part) => ($url = $part->shop->website ? $this->getOrderLink($part) : '')
            ? '<a href="'.e($url).'" target="_blank" style="color: #3498DB; text-decoration: underline;">'.e($part->reference).'</a>'
            : e($part->reference))->implode(', ');

        return '
                                    <tr>
                                        <td colspan="2" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; font-size: 14px; border-top: 1px solid #eee; padding: 12px 0 0;">
                                            '.__('Some items of this order are coming in a separate parcel, on order :reference.', ['reference' => $links]).'
                                        </td>
                                    </tr>';
    }

    /**
     * Where the shop takes claims from customers, a link opening the claim form on the order in
     * their account (HELP-4869).
     */
    public function reportProblemRow(Order $order, string $orderUrl): string
    {
        if (!$orderUrl || !GetCustomerClaimForm::accountButton($order)) {
            return '';
        }

        return '
                                    <tr>
                                        <td colspan="2" style="font-family: \'Helvetica Neue\',Helvetica,Arial,sans-serif; font-size: 14px; border-top: 1px solid #eee; padding: 12px 0 0;">
                                            '.__('Something broken, missing or wrong?').' <a href="'.e($orderUrl.'?claim=1').'" target="_blank" style="color: #3498DB; text-decoration: underline;">'.__('Report a problem').'</a>
                                        </td>
                                    </tr>';
    }

    public string $commandSignature = 'test:send-dispatched-email';


    public function asCommand(): void
    {
        $order = Order::where('slug', 'awd151487')->first();

        $this->handle($order);
    }

    /**
     * Generate HTML for tracking information
     *
     * @param  array  $shipments  Array of shipment data
     *
     * @return string HTML for tracking information
     */
    private function generateTrackingHtml(array $shipments): string
    {
        $html = '';

        foreach ($shipments as $shipment) {
            $shipperName = $shipment['name'] ?? 'Unknown';

            if (!empty($shipment['formatted_tracking_urls'])) {
                foreach ($shipment['formatted_tracking_urls'] as $trackingData) {
                    $trackingNumber = $trackingData['tracking'] ?? '';
                    $trackingUrl    = $trackingData['url'] ?? '';

                    if ($trackingNumber) {
                        if ($trackingUrl && $trackingUrl !== __('tracking')) {
                            $html .= '<div style="margin-bottom: 4px;"><span class="fallback-text">' . $shipperName . ': </span>';
                            $html .= '<a href="' . $trackingUrl . '" target="_blank" style="color: #3498DB; text-decoration: underline;"><span class="fallback-text">' . $trackingNumber . '</span></a></div>';
                        } else {
                            $html .= '<div style="margin-bottom: 4px;"><span class="fallback-text">' . $shipperName . ': ' . $trackingNumber . '</span></div>';
                        }
                    }
                }
            } elseif (!empty($shipment['tracking'])) {
                $shipperUrl = $shipment['shipper_url'] ?? null;
                if ($shipperUrl) {
                    $html .= '<div style="margin-bottom: 4px;"><span class="fallback-text">' . $shipperName . ': </span>';
                    $html .= '<a href="' . $shipperUrl . '" target="_blank" style="color: #3498DB; text-decoration: underline;"><span class="fallback-text">' . $shipment['tracking'] . '</span></a></div>';
                } else {
                    $html .= '<div style="margin-bottom: 4px;"><span class="fallback-text">' . $shipperName . ': ' . $shipment['tracking'] . '</span></div>';
                }
            }
        }


        return $html ?: '<span class="fallback-text">No tracking information available</span>';
    }


    private function generateInvoicePdfHtml(Order $order): ?string
    {

        $invoices     = $order->invoices ?? [];

        $pdfLinks = [];

        foreach ($invoices as $invoice) {
            $url = $this->getPdfInvoiceLink($invoice);
            if ($url != '') {
                $pdfLinks[] = '<a href="' . $url . '" target="_blank" style="color: #3498DB; text-decoration: underline;"><span class="fallback-text">' . $invoice->reference . '</span></a>';
            }
        }

        if (empty($pdfLinks)) {
            return null;
        }

        return implode(', ', $pdfLinks);
    }
}
