<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-03 16:28
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\OrgAgent;

use App\Actions\OrgAction;
use App\Models\Procurement\OrgAgent;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * A group admin sets, from the agent's settings, the CHO penalty one client takes off the agent fee. The field is
 * named after the client (cho_penalty_percentage_{org agent id}) because every client is a field of the same form.
 */
class UpdateOrgAgentChoPenaltyPercentage extends OrgAction
{
    private OrgAgent $orgAgent;

    public static function fieldName(OrgAgent $orgAgent): string
    {
        return "cho_penalty_percentage_$orgAgent->id";
    }

    public function handle(OrgAgent $orgAgent, array $modelData): OrgAgent
    {
        $orgAgent->update(['cho_penalty_percentage' => $modelData[self::fieldName($orgAgent)] ?? null]);

        return $orgAgent;
    }

    public function rules(): array
    {
        return [
            self::fieldName($this->orgAgent) => ['present', 'nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->isGroupAdminThemselves();
    }

    public function asController(OrgAgent $orgAgent, ActionRequest $request): OrgAgent
    {
        $this->orgAgent = $orgAgent;
        $this->initialisation($orgAgent->agent->organisation, $request);

        return $this->handle($orgAgent, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
