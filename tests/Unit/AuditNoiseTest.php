<?php

use App\Audits\Redactors\PasswordRedactor;
use App\Models\CRM\WebUser;
use App\Models\Dropshipping\Portfolio;

it('skips credential keys from custom audits', function (string $key, bool $skipped) {
    expect((bool) preg_match(PasswordRedactor::SECRET_KEY_PATTERN, $key))->toBe($skipped);
})->with([
    ['settings.credentials.ebay_access_token', true],
    ['settings.credentials.ebay_token_expires_at', true],
    ['settings.pricing.value', false],
    ['settings.shipping.hold_until_shipping_paid', false],
    ['settings.shopping_assistant.enabled', false],
    ['settings.kiosk.pin', true],
    ['settings.kiosk.user_pin', true],
    ['settings.kiosk.pincode', true],
    ['settings.checkout_com.webhook_auth.production.authorization', true],
    ['settings.checkout_com.webhook_auth.production.signature', true],
    ['settings.letter_of_authorisation.signature_media_id', false],
]);

it('keeps platform sync flags and touch timestamps out of the portfolio audit allowlist', function () {
    $auditInclude = (new ReflectionClass(Portfolio::class))->getDefaultProperties()['auditInclude'];

    expect($auditInclude)
        ->not->toContain('platform_status', 'exist_in_platform', 'has_valid_platform_product_id', 'number_platform_possible_matches', 'last_added_at')
        ->toContain('status', 'sku');
});

it('audits the web user language so a change of dashboard language can be traced', function () {
    $auditInclude = (new ReflectionClass(WebUser::class))->getDefaultProperties()['auditInclude'];

    expect($auditInclude)->toContain('language_id');
});
