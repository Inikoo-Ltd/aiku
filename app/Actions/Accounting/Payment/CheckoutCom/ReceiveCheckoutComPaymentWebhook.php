<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 21 Oct 2025 12:39:30 Central Indonesia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Payment\CheckoutCom;

use App\Models\SysAdmin\Group;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;

class ReceiveCheckoutComPaymentWebhook
{
    use AsAction;

    public function asController(ActionRequest $request): \Illuminate\Http\JsonResponse
    {
        $grpUlid = $request->headers->get('x-aiku-group-ulid');
        $authorization = $request->headers->get('authorization');

        if (!$authorization) {
            return response()->json([
                'error' => 'Missing required header: authorization'
            ], 400);
        }


        if (!$grpUlid) {
            return response()->json([
                'error' => 'Missing required header: x-aiku-group-ulid'
            ], 400);
        }

        $group = Group::where('ulid', $grpUlid)->first();
        if (!$group) {
            return response()->json([
                'error' => 'Invalid header: x-aiku-group-ulid'
            ], 400);
        }

        $authorizedKeys = collect($this->webhookKeys($group))
            ->filter(fn (array $keys) => $keys['authorization'] && hash_equals((string)$keys['authorization'], (string)$authorization));

        if ($authorizedKeys->isEmpty()) {
            return response()->json([
                'error' => 'Unauthorized'
            ], 400);
        }

        $signature = strtolower((string)$request->headers->get('cko-signature'));

        $isSigned = $authorizedKeys->contains(
            fn (array $keys) => $keys['signature'] && hash_equals(hash_hmac('sha256', $request->getContent(), (string)$keys['signature']), $signature)
        );

        if (!$isSigned) {
            Sentry::captureMessage('Checkout.com webhook refused: its signature does not match the body ('.$request->json('type').' '.$request->json('id').')');

            return response()->json([
                'error' => 'Invalid signature'
            ], 400);
        }

        /** Only the body is signed, so nothing from the query string may reach the payload */
        $paymentGatewayLog = $group->paymentGatewayLogs()->create([
            'payload' => $request->json()->all(),
            'data' => [
                'headers' => Arr::except($request->headers->all(), ['authorization']),
            ],
            'gateway' => 'checkout-com'
        ]);

        PreProcessCheckoutComPaymentGatewayLog::run($paymentGatewayLog);

        return response()->json(['message' => 'Webhook received']);
    }

    /**
     * @return array<int, array{authorization: ?string, signature: ?string}>
     */
    private function webhookKeys(Group $group): array
    {
        $testKeys = app()->environment('local')
            ? [
                'authorization' => config('app.sandbox.checkout_com.webhook_key'),
                'signature'     => config('app.sandbox.checkout_com.webhook_signature_key'),
            ]
            : $this->groupWebhookKeys($group, 'sandbox');

        return [$testKeys, $this->groupWebhookKeys($group, 'production')];
    }

    /**
     * @return array{authorization: ?string, signature: ?string}
     */
    private function groupWebhookKeys(Group $group, string $environment): array
    {
        return [
            'authorization' => Arr::get($group->settings, "checkout_com.webhook_auth.$environment.authorization"),
            'signature'     => Arr::get($group->settings, "checkout_com.webhook_auth.$environment.signature"),
        ];
    }
}
