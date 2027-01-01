<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Oct 2023 16:11:55 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\Mailshot;

use App\Actions\Traits\WithActionUpdate;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\Mailshot;
use App\Models\Comms\Outbox;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class SetMailshotAsScheduled
{
    use WithActionUpdate;

    public bool $isAction = false;

    public function handle(Mailshot $mailshot, array $modelData): Mailshot
    {
        if ($mailshot->is_second_wave || $mailshot->isAbTestVariant()) {
            throw new \Exception('Action not available for second wave or A/B test version B mailshot');
        }

        $mailshot->assertSubjectIsNotDefault();
        $mailshot->assertAbTestVariantIsSendable();

        if (!$mailshot->email?->liveSnapshot?->compiled_layout) {
            throw ValidationException::withMessages(['email' => __('Publish the email in the workshop before scheduling it.')]);
        }

        $modelData['scheduled_at'] = Carbon::parse($modelData['scheduled_at'])->utc();

        $updateData = array_merge([
            'state' => MailshotStateEnum::SCHEDULED
        ], $modelData);

        if ($mailshot->state == MailshotStateEnum::IN_PROCESS) {
            $updateData['ready_at'] = $modelData['scheduled_at'];
        }

        $mailshot->update($updateData);

        return $mailshot;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->isAction) {
            return true;
        }

        $shopId = $request->route('mailshot')->shop_id;

        return $request->user()->authTo([
            "crm.$shopId.edit",
            "marketing.$shopId.edit",
            "supervisor-marketing.$shopId",
        ]);
    }

    public function rules(): array
    {
        return [
            'scheduled_at'    => ['required', 'date', 'after:now']
        ];
    }

    public function asController(Shop $shop, Outbox $outbox, Mailshot $mailshot, ActionRequest $request): Mailshot
    {
        $request->validate();
        return $this->handle($mailshot, $request->validated());
    }

    public function action(Mailshot $mailshot, $modelData): Mailshot
    {
        $this->isAction = true;
        $this->setRawAttributes($modelData);
        $validatedData = $this->validateAttributes();

        return $this->handle($mailshot, $validatedData);
    }
}
