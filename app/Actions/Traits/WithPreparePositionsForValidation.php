<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Oct 2024 10:50:08 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Models\HumanResources\JobPosition;
use Illuminate\Support\Arr;

trait WithPreparePositionsForValidation
{
    /**
     * Turns what the job positions grid posts, scopes keyed by job position code ({"gi-c": {"warehouses": ["uk"]}}),
     * into a list of job positions with their slug and scopes, from $from into $to.
     */
    public function prepareJobPositionsForValidation(string $from = 'permissions', string $to = 'job_positions'): void
    {
        if ($this->get($from)) {
            $newData = [];

            foreach ($this->get($from) as $jobPositionCode => $position) {
                if (in_array($jobPositionCode, ['shop-admin', 'acc-o'])) {
                    $newData[] = [
                        'code'   => $jobPositionCode,
                        'scopes' => array_map(function ($scope) {
                            return [
                                'slug' => $scope
                            ];
                        }, $position)
                    ];
                } else {
                    $newData[] = match (Arr::get(explode('-', $jobPositionCode), 0)) {
                        'wah', 'gi', 'dist', 'ful', 'web', 'mrk', 'cus', 'shk', 'ppc', 'prod' => [
                            'code'   => $jobPositionCode,
                            'scopes' => array_map(function ($scope) {
                                return [
                                    'slug' => $scope
                                ];
                            }, $position)
                        ],

                        default => [
                            'code'   => $jobPositionCode,
                            'scopes' => []
                        ]
                    };
                }
            }


            foreach ($newData as $key => $data) {
                if (in_array($data['code'], [
                    'group-admin',
                    'sys-admin',
                    'gp-sc',
                    'gp-ag',
                    'gp-g',
                ])) {
                    $jobPosition = JobPosition::where('code', $data['code'])->where('group_id', $this->group->id)->first();
                } else {
                    $jobPosition = JobPosition::where('code', $data['code'])->where('organisation_id', $this->organisation->id)->first();
                }
                if ($jobPosition) {
                    $newData[$key]['slug'] = $jobPosition->slug;
                }
            }


            $jobPositions = [
                $to => $newData
            ];

            $this->fill($jobPositions);
        }
    }

}
