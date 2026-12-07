<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Wed, 07 Sept 2022 21:56:20 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

namespace App\Http\Resources\SysAdmin;

use App\Actions\HumanResources\Employee\UI\GetEmployeeShowcase;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use JsonSerializable;

class ProfileResource extends JsonResource
{
    public function toArray($request): array|Arrayable|JsonSerializable
    {
        /** @var User $user */
        $user = $this;

        return [
            'id'            => $user->id,
            'username'      => $user->username,
            'contact_name'  => $user->contact_name,
            'nickname'      => $user->nickname,
            'avatar'        => $user->imageSources(300, 300),
            'created_at'    => $user->created_at,
            'holiday'       => $this->holidayBalance($this->resource),
            'status'        => match ($user->status) {
                true => [
                    'tooltip' => __('active'),
                    'icon'    => 'fal fa-check',
                    'class'   => 'text-green-500'
                ],
                default => [
                    'tooltip' => __('suspended'),
                    'icon'    => 'fal fa-times',
                    'class'   => 'text-red-500'
                ]
            },
            'settings'         => [
                'language'  => $user->language_id,
                'app_theme' => Arr::get($user->settings, 'app_theme')
            ],
            'roles'         => $user->getRoleNames()->toArray(),
            'permissions'   => $user->getAllPermissions()->pluck('name')->toArray()
        ];
    }

    /**
     * @return array{annual_allowance: float, annual_used: float, annual_remaining: float, medical_used: float, unpaid_used: float, period_start: string|null, period_end: string|null}|null
     */
    private function holidayBalance(User $user): ?array
    {
        return $user->employees()->wherePivot('status', true)->orderBy('employees.organisation_id')->get()
            ->map(fn (Employee $employee) => GetEmployeeShowcase::make()->leaveBalanceData($employee))
            ->filter()
            ->first();
    }
}
