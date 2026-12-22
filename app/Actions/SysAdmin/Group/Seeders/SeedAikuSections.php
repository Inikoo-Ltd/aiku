<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 24 Dec 2024 21:41:49 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\Group\Seeders;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\AikuSection\StoreAikuSection;
use App\Actions\Traits\WithAttachMediaToModel;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Models\SysAdmin\Group;
use Illuminate\Console\Command;
use Lorisleiva\Actions\Concerns\AsAction;

class SeedAikuSections extends OrgAction
{
    use AsAction;
    use WithAttachMediaToModel;

    public function handle(Group $group): void
    {
        foreach (AikuSectionEnum::cases() as $case) {
            $code = $case->value;
            $name = $case->labels()[$case->value];
            if ($group->aikuSections()->where('code', $code)->exists()) {
                continue;
            }

            $aikuSection = StoreAikuSection::make()->action(
                $group,
                [
                    'code' => $code,
                    'name' => $name,
                ]
            );
        }
    }

    public string $commandSignature = 'group:seed_aiku_sections {group : group slug}';

    public function asCommand(Command $command): int
    {
        foreach (Group::all() as $group) {
            $command->info("Seeding aiku sections types for group: $group->name");
            $this->handle($group);
        }

        return 0;
    }
}
