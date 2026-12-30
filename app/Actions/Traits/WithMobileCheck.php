<?php

namespace App\Actions\Traits;

use App\Models\Catalogue\Shop;
use App\Models\Helpers\Snapshot;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What staff publish from a workshop has to be seen on a phone width first (HELP-5396). The draft
 * checksum ties the check to one version, so any later edit asks for a new check.
 */
trait WithMobileCheck
{
    /**
     * @return array{mobile_checked_at?: \Illuminate\Support\Carbon, mobile_check_skip_reason?: string}
     */
    protected function validateMobileCheck(Request $request, Shop $shop, bool $coversLoginStates, ?string $draftChecksum = null): array
    {
        if ($request->filled('mobile_check_skip_reason')) {
            return $this->validateMobileCheckSkip($request, $shop);
        }

        if (!is_array($request->input('mobile_check'))) {
            throw ValidationException::withMessages(['mobile_check' => __('Check the mobile view before publishing.')]);
        }

        $check = Validator::make($request->only('mobile_check'), [
            'mobile_check'           => ['required', 'array'],
            'mobile_check.confirmed' => ['accepted'],
            'mobile_check.views'     => ['required', 'array'],
            'mobile_check.checksum'  => ['nullable', 'string'],
        ], [
            'mobile_check.confirmed.accepted' => __('Confirm that you have checked this on mobile.'),
        ])->validate()['mobile_check'];

        if (array_diff($this->mobileCheckViews($coversLoginStates), $check['views']) !== []) {
            throw ValidationException::withMessages(['mobile_check' => __('Check the mobile view to the end, logged out and logged in, before publishing.')]);
        }

        if ($draftChecksum !== null && Arr::get($check, 'checksum') !== $draftChecksum) {
            throw ValidationException::withMessages(['mobile_check' => __('This was changed after the mobile check. Reload the preview and check it again.')]);
        }

        return ['mobile_checked_at' => now()];
    }

    /**
     * @return array{mobile_check_skip_reason: string}
     */
    private function validateMobileCheckSkip(Request $request, Shop $shop): array
    {
        if (!$this->canSkipMobileCheck($request->user(), $shop)) {
            throw ValidationException::withMessages(['mobile_check_skip_reason' => __('Only supervisors can publish without the mobile check.')]);
        }

        return Validator::make($request->only('mobile_check_skip_reason'), [
            'mobile_check_skip_reason' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
    }

    protected function canSkipMobileCheck(User $user, Shop $shop): bool
    {
        $permissions = ["supervisor-web.$shop->id", 'group-webmaster.edit'];
        if ($shop->fulfilment) {
            $permissions[] = "supervisor-fulfilment-shop.{$shop->fulfilment->id}";
        }

        return $user->authTo($permissions);
    }

    /**
     * @return array<int, string>
     */
    protected function mobileCheckViews(bool $coversLoginStates): array
    {
        return $coversLoginStates ? ['logged_out', 'logged_in'] : ['logged_out'];
    }

    protected function draftChecksum(?Snapshot $draft): string
    {
        return hash('sha256', json_encode($draft?->layout));
    }

    /**
     * @return array{subject: string, preview_url: string, views: array<int, string>, can_skip: bool}
     */
    protected function mobileCheckProps(string $subject, string $previewUrl, User $user, Shop $shop, bool $coversLoginStates): array
    {
        return [
            'subject'     => $subject,
            'preview_url' => $previewUrl,
            'views'       => $this->mobileCheckViews($coversLoginStates),
            'can_skip'    => $this->canSkipMobileCheck($user, $shop),
        ];
    }
}
