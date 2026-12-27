<?php

/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created: Mon, 07 Dec 2026
 * Copyright (c) 2026, Inikoo
 */

use App\Actions\Web\Redirect\RepointRedirectsFromSpreadsheet;
use App\Actions\Web\Redirect\StoreRedirect;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Redirect;
use App\Models\Web\Webpage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

use function Pest\Laravel\artisan;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list($this->organisation, $this->user, $this->shop) = createShop();

    $this->website = createWebsite($this->shop);
    $this->home    = $this->website->storefront;
    $this->home->update(['state' => WebpageStateEnum::LIVE]);

    $this->target = StoreWebpage::make()->action($this->home, Webpage::factory()->definition());
    $this->target->update(['state' => WebpageStateEnum::LIVE]);

    $this->toStorefront    = redirectToSpreadsheetTarget($this->home, $this->home);
    $this->toOtherPage     = redirectToSpreadsheetTarget($this->home, $this->target);
    $this->liveAgainSource = StoreWebpage::make()->action($this->home, Webpage::factory()->definition());
    $this->liveAgain       = StoreRedirect::make()->action($this->liveAgainSource, ['type' => RedirectTypeEnum::PERMANENT, 'to_webpage_id' => $this->home->id]);
    $this->liveAgainSource->update(['state' => WebpageStateEnum::LIVE]);

    $this->file = tempnam(sys_get_temp_dir(), 'redirects').'.xlsx';
    $sheet      = ($spreadsheet = new Spreadsheet())->getActiveSheet();
    $sheet->fromArray([
        ['Type', 'From URL', 'From Path', 'To Webpage Code', 'To Webpage URL', 'New URL Destination', 'Relevance Level'],
        ['301', strtoupper($this->toStorefront->from_url), '', 'storefront', '', $this->target->canonical_url.'/', 'High'],
        ['301', $this->toOtherPage->from_url, '', 'storefront', '', $this->target->canonical_url, 'High'],
        ['301', $this->liveAgain->from_url, '', 'storefront', '', $this->target->canonical_url, 'High'],
        ['301', 'https://'.$this->website->domain.'/no-such-redirect-xyz', '', 'storefront', '', $this->target->canonical_url, 'High'],
        ['301', 'https://'.$this->website->domain.'/no-such-redirect-xyz', '', 'storefront', '', 'https://'.$this->website->domain.'/not-a-live-page-xyz', 'Low'],
    ]);
    (new Xlsx($spreadsheet))->save($this->file);
});

afterEach(function () {
    @unlink($this->file);
});

function redirectToSpreadsheetTarget(Webpage $home, Webpage $to): Redirect
{
    $closedPage = StoreWebpage::make()->action($home, Webpage::factory()->definition());

    return StoreRedirect::make()->action($closedPage, ['type' => RedirectTypeEnum::PERMANENT, 'to_webpage_id' => $to->id]);
}

test('a dry run reports every row and changes nothing, HELP-5115', function () {
    $statuses = RepointRedirectsFromSpreadsheet::run($this->file, [$this->website->slug])->pluck('status')->all();

    expect($statuses)->toBe([
        'change',
        'unchanged',
        'skipped: the old page is live again',
        'error: no redirect from this url',
        'error: no redirect from this url',
    ])->and($this->toStorefront->refresh()->to_webpage_id)->toBe($this->home->id);
});

test('apply re-points only the redirects still going to the storefront, and a second run changes nothing, HELP-5115', function () {
    artisan('website:repoint_redirects_from_spreadsheet', ['file' => $this->file, '--website' => [$this->website->slug], '--apply' => true])->assertSuccessful();

    expect($this->toStorefront->refresh()->to_webpage_id)->toBe($this->target->id)
        ->and($this->liveAgain->refresh()->to_webpage_id)->toBe($this->home->id);

    expect(RepointRedirectsFromSpreadsheet::run($this->file, [$this->website->slug], true)->pluck('status')->first())->toBe('unchanged');
});

test('rows of websites not asked for are left out, HELP-5115', function () {
    expect(RepointRedirectsFromSpreadsheet::run($this->file, ['some-other-website'])->isEmpty())->toBeTrue();
});

test('a csv with Old URL and New URL columns re-points any redirect, matches by last path segment and creates the missing ones, HELP-5257', function () {
    $other   = StoreWebpage::make()->action($this->home, Webpage::factory()->definition());
    $other->update(['state' => WebpageStateEnum::LIVE]);
    $domain  = 'https://www.'.$this->website->domain;
    $csv     = tempnam(sys_get_temp_dir(), 'redirects').'.csv';
    file_put_contents($csv, implode("\n", [
        'Old URL,New URL',
        $this->toOtherPage->from_url.','.$other->canonical_url,
        $domain.'/old-folder/'.$this->toStorefront->from_path.','.$other->canonical_url,
        $domain.'/old-offer-xyz,'.$other->canonical_url,
        $domain.'/'.$this->target->url.','.$other->canonical_url,
    ]));

    expect(RepointRedirectsFromSpreadsheet::run($csv, [$this->website->slug])->pluck('status')->all())->toBe([
        'skipped: no longer points to the storefront',
        'change',
        'error: no redirect from this url',
        'error: no redirect from this url',
    ]);

    expect(RepointRedirectsFromSpreadsheet::run($csv, [$this->website->slug], true, true, true)->pluck('status')->all())->toBe([
        'changed',
        'changed',
        'created',
        'skipped: the old url is a live page',
    ]);

    $created = Redirect::where('website_id', $this->website->id)->where('from_path', 'old-offer-xyz')->firstOrFail();
    expect($this->toOtherPage->refresh()->to_webpage_id)->toBe($other->id)
        ->and($this->toStorefront->refresh()->to_webpage_id)->toBe($other->id)
        ->and($created->to_webpage_id)->toBe($other->id)
        ->and($created->type)->toBe(RedirectTypeEnum::PERMANENT)
        ->and(RepointRedirectsFromSpreadsheet::run($csv, [$this->website->slug], true, true, true)->pluck('status')->take(3)->all())->toBe(['unchanged', 'unchanged', 'unchanged']);

    @unlink($csv);
});

test('rows whose old urls end with the same path are refused, HELP-5257', function () {
    $csv = tempnam(sys_get_temp_dir(), 'redirects').'.csv';
    file_put_contents($csv, implode("\n", [
        'Old URL,New URL',
        'https://www.'.$this->website->domain.'/a/same-ending-xyz,'.$this->target->canonical_url,
        'https://www.'.$this->website->domain.'/b/same-ending-xyz,'.$this->home->canonical_url,
    ]));

    expect(RepointRedirectsFromSpreadsheet::run($csv, [$this->website->slug], true, true, true)->pluck('status')->unique()->all())->toBe(['error: several rows end with the same path'])
        ->and(Redirect::where('website_id', $this->website->id)->where('from_path', 'same-ending-xyz')->exists())->toBeFalse();

    @unlink($csv);
});

test('a From URL and Recommended Destination URL sheet is read, HELP-5277', function () {
    $csv = tempnam(sys_get_temp_dir(), 'redirects').'.csv';
    file_put_contents($csv, implode("\n", [
        'From URL,Recommended Destination URL',
        $this->toStorefront->from_url.','.$this->target->canonical_url,
    ]));

    expect(RepointRedirectsFromSpreadsheet::run($csv, [$this->website->slug])->pluck('status')->all())->toBe(['change']);

    @unlink($csv);
});
