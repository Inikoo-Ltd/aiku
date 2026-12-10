<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 27 May 2024 14:02:40 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgSupplier;

use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Actions\OrgAction;
use App\Actions\Procurement\WithProcurementSerialReferences;
use App\Actions\Procurement\OrgAgent\Hydrators\OrgAgentHydrateOrgSuppliers;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateOrgSuppliers;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Procurement\OrgSupplier;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Spatie\Permission\Models\Permission;

class UpdateOrgSupplier extends OrgAction
{
    use WithProcurementEditAuthorisation;
    use WithActionUpdate;
    use WithProcurementSerialReferences;

    private OrgSupplier $orgSupplier;

    public function handle(OrgSupplier $orgSupplier, $modelData = []): OrgSupplier
    {
        if (array_key_exists('purchasing_contact_user_ids', $modelData)) {
            $modelData['purchasing_contact_user_ids'] = array_values(array_map('intval', $modelData['purchasing_contact_user_ids'] ?? []));
        }
        $modelData = $this->updateProcurementSerialReferences($orgSupplier, $modelData);
        $orgSupplier  = $this->update($orgSupplier, $modelData);

        if ($orgSupplier->wasChanged('status')) {
            OrganisationHydrateOrgSuppliers::dispatch($orgSupplier->organisation);
            if ($orgSupplier->org_agent_id) {
                OrgAgentHydrateOrgSuppliers::dispatch($orgSupplier->orgAgent);
            }
        }

        return $orgSupplier;
    }

    public function rules(ActionRequest $request): array
    {
        return array_merge([
            'source_id' => 'sometimes|nullable|string|max:64',
            'status' => ['sometimes', 'required', 'boolean'],
            'buyer_user_id' => ['sometimes', 'nullable', 'integer', Rule::in(self::buyerOptions($this->orgSupplier)->pluck('id')->all())],
            'purchasing_contact_user_ids' => ['sometimes', 'nullable', 'array', 'max:10'],
            'purchasing_contact_user_ids.*' => ['integer', 'distinct', Rule::in(self::buyerOptions($this->orgSupplier)->pluck('id')->merge($this->orgSupplier->purchasing_contact_user_ids ?? [])->all())],
        ], $this->procurementSerialReferenceRules());
    }

    /**
     * Who can be the organisation's buyer or purchasing contact of the supplier: an active user who edits procurement in
     * the organisation.
     *
     * @return Collection<int, User>
     */
    public static function buyerOptions(OrgSupplier $orgSupplier): Collection
    {
        setPermissionsTeamId($orgSupplier->group_id);

        $permission = Permission::where('name', "procurement.$orgSupplier->organisation_id.edit")->value('name');
        if (!$permission) {
            return collect();
        }

        return User::where('group_id', $orgSupplier->group_id)
            ->where('status', true)
            ->whereIn('id', User::permission($permission)->select('users.id'))
            ->orderBy('contact_name')
            ->get(['id', 'username', 'contact_name']);
    }

    public function asController(OrgSupplier $orgSupplier, ActionRequest $request): OrgSupplier
    {
        $this->orgSupplier = $orgSupplier;
        $this->initialisation($orgSupplier->organisation, $request);

        return $this->handle($orgSupplier, $this->validatedData);
    }

    public function action(OrgSupplier $orgSupplier, $modelData, $hydratorsDelay = 0): OrgSupplier
    {
        $this->orgSupplier = $orgSupplier;
        $this->asAction = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisation($orgSupplier->organisation, $modelData);

        return $this->handle($orgSupplier, $this->validatedData);
    }
}
