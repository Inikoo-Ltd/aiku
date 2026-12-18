<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Emoji;

use App\Actions\Chat\Staff\Slack\ResolveSlackEmoji;
use App\Actions\Chat\Staff\Slack\SlackEmojiCatalogue;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Models\Chat\SlackEmoji;
use App\Models\SysAdmin\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A custom emoji made in Verba. Slack is not told (it lets apps add emoji only on Enterprise Grid), so it shows in Verba
 * only and is not offered in Slack channels; if Slack later gets the same name, Slack's image takes it over. A Verba
 * emoji removed earlier gives its name back, and old messages then show the new image.
 */
class StoreStaffCustomEmoji
{
    use AsAction;

    public const string NAME_PATTERN = '/^(?=[a-z0-9_-]*[a-z])[a-z0-9][a-z0-9_-]{0,63}$/';

    public const int MAX_KILOBYTES = 2048;

    public const array EXTENSIONS = ['image/png' => 'png', 'image/gif' => 'gif', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public static function mayAdd(User $user): bool
    {
        return (bool) $user->status && !$user->isVerbaGuest();
    }

    public function handle(User $user, string $name, UploadedFile $image): SlackEmoji
    {
        if (self::isStandard($name)) {
            throw ValidationException::withMessages(['name' => __('That name is already a standard emoji.')]);
        }

        try {
            return $this->store($user, $name, $image);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('There is already an emoji with that name.')]);
        }
    }

    private function store(User $user, string $name, UploadedFile $image): SlackEmoji
    {
        return DB::transaction(function () use ($user, $name, $image) {
            $existing = SlackEmoji::where('name', $name)->lockForUpdate()->first();
            if ($existing && ($existing->is_from_slack || !$existing->removed_at)) {
                throw ValidationException::withMessages(['name' => __('There is already an emoji with that name.')]);
            }

            $emoji = $existing ?? new SlackEmoji(['name' => $name]);
            $emoji->fill(['is_from_slack' => false, 'created_by_user_id' => $user->id, 'removed_at' => null, 'alias_for' => null, 'url' => null])->save();

            $media = StoreMediaFromFile::run($emoji, [
                'path'         => $image->getRealPath(),
                'originalName' => $name,
                'extension'    => self::EXTENSIONS[$image->getMimeType()] ?? 'png',
                'checksum'     => md5_file($image->getRealPath()),
            ], 'slack_emojis');
            $emoji->update(['media_id' => $media->id]);

            return $emoji;
        });
    }

    public static function isStandard(string $name): bool
    {
        return isset(ResolveSlackEmoji::STANDARD[$name]) || isset(SlackEmojiCatalogue::UNICODE[$name]) || str_starts_with($name, 'skin-tone-');
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::mayAdd($request->user());
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $request->merge(['name' => strtolower(trim((string) $request->input('name'), " \t\n\r\0\x0B:"))]);
    }

    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'regex:'.self::NAME_PATTERN],
            'image' => ['required', 'file', 'mimetypes:image/png,image/gif,image/jpeg,image/webp', 'max:'.self::MAX_KILOBYTES],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'name.regex'      => __('Use lowercase letters, numbers, - and _ only (up to 64), with at least one letter.'),
            'image.mimetypes' => __('Use a PNG, GIF, JPG or WebP image.'),
            'image.max'       => __('The image must be 2 MB or smaller.'),
        ];
    }

    /**
     * @return array{name: string, url: string|null}
     */
    public function asController(ActionRequest $request): array
    {
        $emoji = $this->handle($request->user(), $request->validated('name'), $request->file('image'));

        return ['name' => $emoji->name, 'url' => $emoji->copy?->fullResolutionUrls()['original_url']];
    }
}
