<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:24:47 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User\UI;

use App\Actions\HumanResources\WithEmployeeSubNavigation;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\UI\ShowSysAdminDashboard;
use App\Actions\SysAdmin\User\WithUsersSubNavigation;
use App\Actions\SysAdmin\WithSysAdminAuthorization;
use App\Http\Resources\SysAdmin\User\UsersResource;
use App\InertiaTable\InertiaTable;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexUsers extends OrgAction
{
    use WithSysAdminAuthorization;
    use WithUsersSubNavigation;
    use WithEmployeeSubNavigation;

    private string $scope;
    private Group $parent;

    protected function getElementGroups(Group $group): array
    {
        return
            [
                'status' => [
                    'label'    => __('Status'),
                    'elements' => [
                        'active'    =>
                            [
                                __('Active'),
                                $group->sysadminStats->number_users_status_active
                            ],
                        'suspended' => [
                            __('Suspended'),
                            $group->sysadminStats->number_users_status_inactive
                        ]
                    ],
                    'engine'   => function ($query, $elements) {
                        $query->where('status', array_pop($elements) === 'active');
                    }

                ],
                'second_step' => [
                    'label'    => __('Passkey or code app'),
                    'elements' => [
                        'required_missing' => [
                            __('Admins and accountants without one'),
                            User::secondStepRequired($group->id)->withoutSecondStep()->count()
                        ],
                        'advised_missing'  => [
                            __('Other office staff without one'),
                            User::secondStepAdvised($group->id)->withoutSecondStep()->count()
                        ],
                        'put_off'          => [
                            __('Chose Later'),
                            User::where('group_id', $group->id)->where('status', true)->withoutSecondStep()->where('settings->second_step_prompt->later_count', '>', 0)->count()
                        ],
                    ],
                    'engine'   => function ($query, $elements) use ($group) {
                        $query->where(function ($query) use ($elements, $group) {
                            if (in_array('required_missing', $elements)) {
                                $query->orWhereIn('users.id', User::secondStepRequired($group->id)->withoutSecondStep()->select('id'));
                            }
                            if (in_array('advised_missing', $elements)) {
                                $query->orWhereIn('users.id', User::secondStepAdvised($group->id)->withoutSecondStep()->select('id'));
                            }
                            if (in_array('put_off', $elements)) {
                                $query->orWhereIn('users.id', User::where('group_id', $group->id)->where('status', true)->withoutSecondStep()->where('settings->second_step_prompt->later_count', '>', 0)->select('id'));
                            }
                        });
                    }

                ],
            ];
    }

    public function inSuspended(ActionRequest $request): LengthAwarePaginator
    {
        $group        = group();
        $this->parent = $group;
        $this->scope  = 'suspended';
        $this->initialisationFromGroup($group, $request);

        return $this->handle($group, $this->scope);
    }

    public function inActive(ActionRequest $request): LengthAwarePaginator
    {
        $group        = group();
        $this->parent = $group;
        $this->scope  = 'active';
        $this->initialisationFromGroup($group, $request);

        return $this->handle($group, $this->scope);
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $group        = group();
        $this->parent = $group;
        $this->scope  = 'all';
        $this->initialisationFromGroup($group, $request);

        return $this->handle($group, $this->scope);
    }


    public function handle(Group $group, $scope = 'active', $prefix = null): LengthAwarePaginator
    {
        $this->group = $group;

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('users.contact_name', $value)
                    ->orWhereStartWith('users.username', $value);
            });
        });


        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }


        $queryBuilder = QueryBuilder::for(User::class);

        $queryBuilder->leftJoin('user_stats', 'user_stats.user_id', '=', 'users.id');


        if ($scope == 'active') {
            $queryBuilder->where('status', true);
        } elseif ($scope == 'suspended') {
            $queryBuilder->where('status', false);
        } elseif ($scope == 'all') {
            foreach ($this->getElementGroups($group) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        }

        return $queryBuilder
            ->defaultSort('username')
            ->select(['users.username', 'users.email', 'users.slug', 'users.contact_name', 'users.image_id', 'users.status', 'user_stats.*', DB::raw("NULLIF(users.google2fa_secret, '') IS NOT NULL AS has_2fa"), 'users.is_two_factor_required', 'users.can_use_mcp', 'users.can_use_mcp_sql', DB::raw('EXISTS(SELECT 1 FROM mcp_requests WHERE mcp_requests.user_id = users.id) AS has_mcp_queries'), DB::raw('(SELECT max(date) FROM user_requests WHERE user_requests.user_id = users.id) AS last_active')])
            ->allowedSorts(['username', 'email', 'contact_name', 'has_2fa', 'is_two_factor_required', 'can_use_mcp', 'can_use_mcp_sql', 'last_active'])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Group $group, string $scope = 'active', ?array $modelOperations = null, $prefix = null): Closure
    {
        return function (InertiaTable $table) use ($modelOperations, $prefix, $group, $scope) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            if ($scope == 'all') {
                foreach ($this->getElementGroups($group) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            }

            $table
                ->withTitle(title: __('Users'))
                ->withLabelRecord([__('user'),__('users')])
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->column(key: 'status', label: __('Status'), type: 'icon', sortable: true)
                ->column(key: 'image', label: ['data' => ['fal', 'fa-user-circle'], 'type' => 'icon', 'tooltip' => __('Avatar')], type: 'avatar')
                ->column(key: 'username', label: __('Username'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'contact_name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'last_active', label: __('Last active'), sortable: true, align: 'right')
                ->column(key: 'has_2fa', label: ['data' => ['far', 'fa-shield-alt'], 'type' => 'icon', 'tooltip' => __('Has 2FA Enabled')], type: 'icon', sortable: true)
                ->column(key: 'is_two_factor_required', label: ['data' => ['far', 'fa-user-shield'], 'type' => 'icon', 'tooltip' => __('Is Required to have 2FA')], type: 'icon', sortable: true)
                ->column(key: 'can_use_mcp', label: ['data' => ['fal', 'fa-robot'], 'type' => 'icon', 'tooltip' => __('AI assistant')], type: 'icon', sortable: true)
                ->column(key: 'can_use_mcp_sql', label: '🧠', sortable: true)
                ->defaultSort('username');
        };
    }


    public function htmlResponse(LengthAwarePaginator $users, ActionRequest $request): Response
    {
        $subNavigation = $this->getUsersNavigation($this->group, $request);
        $title         = __('Active users');
        $icon          = [
            'icon'  => ['fal', 'fa-user-circle'],
            'title' => __('Active users')
        ];
        if ($this->scope == 'suspended') {
            $title = __('Suspended users');
            $icon  = [
                'icon'  => ['fal', 'fa-user-slash'],
                'title' => __('Suspended users')
            ];
        } elseif ($this->scope == 'all') {
            $title = __('Users');
            $icon  = [
                'icon'  => ['fal', 'fa-users'],
                'title' => __('All users')
            ];
        }


        return Inertia::render(
            'SysAdmin/Users',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName()),
                'title'       => __('users'),
                'pageHead'    => [
                    'title'         => $title,
                    'icon'          => $icon,
                    'subNavigation' => $subNavigation,
                ],

                'labels' => [
                    'usernameNoSet' => __('username no set')
                ],

                'data' => UsersResource::collection($users),
            ]
        )->table(
            $this->tableStructure(
                group: $this->group,
                scope: $this->scope,
            )
        );
    }


    public function getBreadcrumbs(string $routeName): array
    {
        $headCrumb = function (array $routeParameters = []) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Users'),
                        'icon'  => 'fal fa-bars'
                    ],
                ],
            ];
        };

        return match ($routeName) {
            'grp.sysadmin.users.index' =>
            array_merge(
                ShowSysAdminDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name' => 'grp.sysadmin.users.index',
                        null
                    ]
                ),
            ),
            'grp.sysadmin.users.suspended.index' =>
            array_merge(
                ShowSysAdminDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name' => 'grp.sysadmin.users.suspended.index',
                        null
                    ]
                ),
            ),
            'grp.sysadmin.users.all.index' =>
            array_merge(
                ShowSysAdminDashboard::make()->getBreadcrumbs(),
                $headCrumb(
                    [
                        'name' => 'grp.sysadmin.users.all.index',
                        null
                    ]
                ),
            ),



            default => []
        };
    }

}
