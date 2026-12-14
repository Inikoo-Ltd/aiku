<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\User;

use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdateTiktokUser extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;

    private TiktokUser $tiktokUser;

    public function handle(TiktokUser $tiktokUser, array $modelData): TiktokUser
    {
        if (Arr::has($modelData, 'tiktok_shop_id')) {
            data_set($modelData, 'tiktok_shop_chiper', Arr::get(self::availableShops($tiktokUser)->first(fn ($shop) => (string) $shop['id'] === (string) $modelData['tiktok_shop_id']), 'cipher'));
        }

        /** @var TiktokUser $tiktokUser */
        $tiktokUser = $this->update($tiktokUser, $modelData);

        CheckTiktokChannel::run($tiktokUser);

        return $tiktokUser;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string'],
            'access_token' => ['sometimes', 'string'],
            'access_token_expire_in' => ['sometimes'],
            'refresh_token' => ['sometimes', 'string'],
            'refresh_token_expire_in' => ['sometimes'],
            'tiktok_shop_id' => ['sometimes', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (!self::availableShops($this->tiktokUser)->contains(fn ($shop) => (string) $shop['id'] === (string) $value)) {
                    $fail(__('This TikTok shop is not authorised for this account or is already connected to another channel.'));
                }
            }],
            'tiktok_shop_chiper' => ['sometimes', 'string'],
            'data' => ['sometimes']
        ];
    }

    /**
     * The shops this row may take: the ones TikTok authorised for the seller, less those another
     * live channel of the same customer already has. The order webhook finds a channel by its shop,
     * so two live channels on one shop would split its orders.
     */
    public static function availableShops(TiktokUser $tiktokUser): Collection
    {
        $authorizedShops = Arr::get($tiktokUser->data, 'authorized_shop');

        $takenShopIds = TiktokUser::where('customer_id', $tiktokUser->customer_id)
            ->whereNot('id', $tiktokUser->id)
            ->whereNotNull('tiktok_shop_id')
            ->pluck('tiktok_shop_id')
            ->all();

        return collect(is_array($authorizedShops) ? $authorizedShops : [])
            ->filter(fn ($shop) => is_array($shop) && filled(Arr::get($shop, 'id')) && !in_array((string) $shop['id'], $takenShopIds, true))
            ->values();
    }

    public function action(TiktokUser $tiktokUser, array $modelData): TiktokUser
    {
        $this->tiktokUser = $tiktokUser;
        $this->asAction = true;
        $this->initialisationActions($tiktokUser->customer, $modelData);

        return $this->handle($tiktokUser, $this->validatedData);
    }

    public function asController(TiktokUser $tiktokUser, ActionRequest $request): TiktokUser
    {
        $this->tiktokUser = $tiktokUser;
        $this->initialisation($request);

        return $this->handle($tiktokUser, $this->validatedData);
    }
}
