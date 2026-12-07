<?php

namespace App\Actions\Traits;

use App\Models\Catalogue\Product;
use App\Models\Ordering\Order;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Arr;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Sentry;
use Symfony\Component\HttpFoundation\Response;

trait WithProformaInvoicePdf
{
    public function handle(Order $order, array $options): Response
    {

        $locale = $order->customer?->documentsLocale() ?? $order->shop->language->code;
        app()->setLocale($locale);

        try {
            $totalItemsNet = $order->total_amount;
            $totalShipping = $order->shipping_amount ?? 0;

            $totalNet = $totalItemsNet + $totalShipping;


            $transactionModel = $order->transactions->whereIn('model_type', ['Product', 'Service'])
                ->when($order->is_export, fn ($transactions) => $transactions->filter(fn ($transaction) => (float)$transaction->net_amount != 0));

            $isTranslated = $locale !== $order->shop->language->code;

            $transactions = $transactionModel->map(function ($transaction) use ($locale, $isTranslated) {
                $transaction->line_name = $isTranslated && $transaction->model instanceof Product
                    ? $transaction->model->nameIn($locale, $transaction->historicAsset?->name)
                    : $transaction->historicAsset?->name;

                if (!empty($transaction->data['date'])) {
                    $transaction->handling_date = Carbon::parse($transaction->data['date'])->format('d M Y');
                }

                return $transaction;
            });

            $amountToDeduct = (float) ($order->payment_amount ?? 0);

            $config = [
                'title'                  => $order->reference,
                'margin_left'            => 8,
                'margin_right'           => 8,
                'margin_top'             => 2,
                'margin_bottom'          => 2,
                'auto_page_break'        => true,
                'auto_page_break_margin' => 10,
            ];


            $filename = $order->slug.'-proforma';
            $pdf      = PDF::loadView('invoices.templates.pdf.proforma-invoice', [
                'shop'                 => $order->shop,
                'order'                => $order,
                'transactions'         => $transactions,
                'totalItemsNet'        => $totalItemsNet,
                'totalShipping'        => $totalShipping,
                'totalNet'             => $totalNet,
                'amountToDeduct'       => $amountToDeduct,
                'pro_mode'             => Arr::get($options, 'pro_mode', false),
                'country_of_origin'    => Arr::get($options, 'country_of_origin', false),
                'rrp'                  => Arr::get($options, 'rrp', false),
                'parts'                => Arr::get($options, 'parts', false),
                'commodity_codes'      => Arr::get($options, 'commodity_codes', false),
                'weight'               => Arr::get($options, 'weight', false),
                'barcode'              => Arr::get($options, 'barcode', false),
                'hide_payment_status'  => Arr::get($options, 'hide_payment_status', false),
                'cpnp'                 => Arr::get($options, 'cpnp', false),
                'group_by_tariff_code' => Arr::get($options, 'group_by_tariff_code', false),
                'price_breakdown'      => Arr::get($options, 'price_breakdown', false),

                'totalNet' => number_format($totalNet, 2, '.', ''),
            ], [], $config);


            return response($pdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="'.$filename.'.pdf"');
        } catch (Exception $e) {
            Sentry::captureException($e);

            return response()->json(['error' => 'Failed to generate PDF'], 404);
        }
    }

    public function rules(): array
    {
        return [
            'pro_mode'             => ['sometimes', 'boolean'],
            'country_of_origin'    => ['sometimes', 'boolean'],
            'rrp'                  => ['sometimes', 'boolean'],
            'parts'                => ['sometimes', 'boolean'],
            'commodity_codes'      => ['sometimes', 'boolean'],
            'weight'               => ['sometimes', 'boolean'],
            'barcode'              => ['sometimes', 'boolean'],
            'cpnp'                 => ['sometimes', 'boolean'],
            'hide_payment_status'  => ['sometimes', 'boolean'],
            'group_by_tariff_code' => ['sometimes', 'boolean'],
            'price_breakdown'      => ['sometimes', 'boolean'],
        ];
    }
}
