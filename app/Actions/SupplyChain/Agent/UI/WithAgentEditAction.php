<?php

namespace App\Actions\SupplyChain\Agent\UI;

use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;

trait WithAgentEditAction
{
    protected function agentEditAction(string $routeName, array $routeParameters): array|false
    {
        return request()->user()?->authTo(GroupPermissionsEnum::AGENTS_ADMIN->value) ? [
            'type'  => 'button',
            'style' => 'edit',
            'label' => __('Edit'),
            'route' => [
                'name'       => $routeName,
                'parameters' => array_values($routeParameters),
            ],
        ] : false;
    }
}
