<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 30 May 2024 08:37:52 Central European Summer Time, Mijas Costa, Spain
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Http\Resources\SysAdmin\User;

use App\Models\SysAdmin\User;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\JsonResource;
use JsonSerializable;

/**
 * @property int $id
 * @property string $username
 * @property string $email
 * @property bool $status
 * @property string $parent_type
 * @property string|null $contact_name
 * @property mixed $parent
 * @property \App\Models\SysAdmin\Group $group
 * @property \Illuminate\Database\Eloquent\Collection $authorisedOrganisations
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property \Spatie\Permission\Contracts\Role[] $roles
 * @property \Spatie\Permission\Contracts\Permission[] $permissions
 * @property mixed $number_current_api_tokens
 * @property mixed $number_expired_api_tokens
 * @property bool $can_use_mcp
 * @property bool $can_use_mcp_sql
 * @property bool $can_use_mcp_discontinue
 * @property bool $can_use_mcp_web
 * @property bool $can_use_mcp_redirects
 * @property bool $can_use_mcp_webpages
 * @property bool $can_use_mcp_mailshots
 * @property bool $can_use_mcp_mailshot_schedule
 * @property bool $can_use_mcp_procurement
 * @property bool $can_use_mcp_production
 * @property bool $can_use_mcp_place_orders
 * @property bool $can_use_mcp_prices
 * @property bool $can_use_mcp_offers
 * @property bool $can_use_mcp_goods
 * @property bool $can_use_mcp_locations
 * @property bool $can_use_mcp_settings
 * @property bool $can_use_mcp_costing
 * @property bool $can_use_mcp_customer_service
 * @property bool $can_use_mcp_verba_as_me
 * @property mixed $has_mcp_queries
 * @property mixed $last_active
 * @property mixed $last_login_at
 * @property mixed $number_logins
 */
class UsersResource extends JsonResource
{
    public function toArray($request): array|Arrayable|JsonSerializable
    {
        /** @var User $user */
        $user = $this;
        return [
            'id'                        => $this->id,
            'slug'                      => $this->slug,
            'username'                  => $this->username,
            'image'                     => $user->imageSources(48, 48),
            'email'                     => $this->email,
            'status'                    => match ($this->status) {
                true => [
                    'tooltip' => __('Active'),
                    'icon'    => 'fal fa-check',
                    'class'   => 'text-green-500'
                ],
                default => [
                    'tooltip' => __('Inactive'),
                    'icon'    => 'fal fa-times',
                    'class'   => 'text-red-500'
                ]
            },
            'number_current_api_tokens' => $this->number_current_api_tokens,
            'number_expired_api_tokens' => $this->number_expired_api_tokens,
            'parent_type'               => $this->parent_type,
            'contact_name'              => $this->contact_name,
            'has_2fa'                   => $this->has_2fa,
            'is_two_factor_required'    => $this->is_two_factor_required,
            'can_use_mcp'               => (bool) $this->can_use_mcp,
            'can_use_mcp_sql'           => (bool) $this->can_use_mcp_sql,
            'can_use_mcp_discontinue'   => (bool) $this->can_use_mcp_discontinue,
            'can_use_mcp_web'           => (bool) $this->can_use_mcp_web,
            'can_use_mcp_redirects'     => (bool) $this->can_use_mcp_redirects,
            'can_use_mcp_webpages'      => (bool) $this->can_use_mcp_webpages,
            'can_use_mcp_mailshots'     => (bool) $this->can_use_mcp_mailshots,
            'can_use_mcp_mailshot_schedule' => (bool) $this->can_use_mcp_mailshot_schedule,
            'can_use_mcp_procurement'   => (bool) $this->can_use_mcp_procurement,
            'can_use_mcp_production'    => (bool) $this->can_use_mcp_production,
            'can_use_mcp_place_orders'  => (bool) $this->can_use_mcp_place_orders,
            'can_use_mcp_prices'        => (bool) $this->can_use_mcp_prices,
            'can_use_mcp_offers'        => (bool) $this->can_use_mcp_offers,
            'can_use_mcp_goods'         => (bool) $this->can_use_mcp_goods,
            'can_use_mcp_locations'     => (bool) $this->can_use_mcp_locations,
            'can_use_mcp_settings'      => (bool) $this->can_use_mcp_settings,
            'can_use_mcp_costing'       => (bool) $this->can_use_mcp_costing,
            'can_use_mcp_customer_service' => (bool) $this->can_use_mcp_customer_service,
            'can_use_mcp_verba_as_me'   => (bool) $this->can_use_mcp_verba_as_me,
            'has_mcp_queries'           => (bool) $this->has_mcp_queries,
            'last_active'               => $this->last_active,
            'last_login_at'             => $this->last_login_at,
            'number_logins'             => $this->number_logins,
            'positions'                 => is_string($user->getAttribute('positions')) ? json_decode($user->getAttribute('positions'), true) : null,
        ];
    }
}
