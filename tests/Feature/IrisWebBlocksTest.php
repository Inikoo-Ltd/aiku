<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 13 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/*
 * Renders EVERY webpage-scope web block type through the same server pipeline iris
 * uses (StoreModelHasWebBlock default layout → PublishWebpage → getIrisWebBlocks →
 * RefreshGrpAssetUrls), so a per-type handler that fatals (missing import, bad array
 * path, broken resource) fails here instead of in production.
 *
 * Model-bound block types are attached to a webpage of the model they read
 * (product / family / department / sub-department); everything else goes on the
 * storefront webpage.
 */

use App\Actions\Catalogue\Collection\AttachCollectionToModel;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Web\Webpage\UpdateWebpageCanonicalUrl;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesUnderDepartmentPage;
use App\Actions\Catalogue\Product\Json\GetIrisProductsInProductCategory;
use App\Actions\Catalogue\Collection\StoreCollectionWebpage;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\ProductCategory\StoreProductCategoryWebpage;
use App\Actions\Catalogue\ProductCategory\UpdateFamilyDepartment;
use App\Actions\Catalogue\ProductCategory\UpdateFamilySubDepartment;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategory;
use App\Actions\Helpers\Snapshot\StoreWebsiteSnapshot;
use App\Actions\Web\ModelHasWebBlocks\StoreModelHasWebBlock;
use App\Actions\Web\RefreshGrpAssetUrls;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\CloseWebpage;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\Webpage\ReopenWebpage;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Actions\Web\Webpage\WithIrisGetWebpageWebBlocks;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpage;
use App\Http\Middleware\HideRetailPricesFromIrisVisitors;
use App\Actions\Web\WebBlock\Iris\GetIrisWebBlockDepartmentDescription;
use App\Actions\Web\WebBlock\Iris\GetIrisWebBlockFamiliesOverview;
use App\Actions\Web\WebBlock\Iris\GetWebBlockProduct as IrisGetWebBlockProduct;
use App\Actions\Web\WebBlock\Traits\WithFamiliesQuery;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockDepartmentDescription;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockProduct as WorkshopGetWebBlockProduct;
use App\Actions\Web\Website\GetWebsiteWorkshopProduct;
use App\Enums\Catalogue\ProductCategory\FamilyCustomizeEnum;
use App\Enums\Catalogue\ProductCategory\FamilyStorageConditionEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Helpers\Snapshot\SnapshotScopeEnum;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Http\Resources\Catalogue\IrisAuthenticatedProductsInWebpageResource;
use App\Http\Resources\Catalogue\IrisProductsInWebpageResource;
use App\Http\Resources\Web\WebBlockDepartmentResource;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

const PRODUCT_WEBPAGE_BLOCKS = [
    'product',
    'product-1',
    'product-2',
    'product-3',
    'product-4',
    'recommendation-customer-recently-bought-1',
];

const FAMILY_WEBPAGE_BLOCKS = [
    'family',
    'family-1',
    'family-2',
    'family-2-extra-description',
    'family-3',
    'family-3-extra-description',
    'products-1',
    'products-2',
];

const DEPARTMENT_WEBPAGE_BLOCKS = [
    'department',
    'department-description-1',
    'department-description-2',
    'department-description-3',
    'faq-department',
    'top-families',
    'sub-departments-1',
    'sub-departments-2',
    'sub-departments-3',
    'sub-departments-4',
    'families-4',
];

const SUB_DEPARTMENT_WEBPAGE_BLOCKS = [
    'sub-department-1',
    'sub-department-description-1',
];

const COLLECTION_WEBPAGE_BLOCKS = [
    'collection-1',
    'collection-description-1',
    'collections-1',
];

beforeEach(function () {
    loadDBWithWebsite();
    $this->organisation = createOrganisation();
    $this->shop         = createShop($this->organisation)[2];
    $this->website      = createWebsite($this->shop);
    $this->website->update(['status' => true]);
});

test('every webpage web block type renders through the iris pipeline', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;
    $department  = $product->department;

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($department, $subDepartmentData);

    $collection = StoreCollection::make()->action(
        $this->shop,
        [
            'code'        => 'BlockCov',
            'name'        => 'Web block coverage collection',
            'description' => 'Web block coverage collection description',
        ]
    );

    $webpages = [
        'storefront'     => StoreWebpage::make()->action($this->website->storefront, Webpage::factory()->definition()),
        'product'        => StoreProductWebpage::make()->action($product),
        'family'         => StoreProductCategoryWebpage::make()->action($family),
        'department'     => StoreProductCategoryWebpage::make()->action($department),
        'sub_department' => StoreProductCategoryWebpage::make()->action($subDepartment),
        'collection'     => StoreCollectionWebpage::make()->handle($collection),
    ];

    $webpageFor = function (string $code) use ($webpages): Webpage {
        return match (true) {
            in_array($code, PRODUCT_WEBPAGE_BLOCKS)        => $webpages['product'],
            in_array($code, FAMILY_WEBPAGE_BLOCKS)         => $webpages['family'],
            in_array($code, DEPARTMENT_WEBPAGE_BLOCKS)     => $webpages['department'],
            in_array($code, SUB_DEPARTMENT_WEBPAGE_BLOCKS) => $webpages['sub_department'],
            in_array($code, COLLECTION_WEBPAGE_BLOCKS)     => $webpages['collection'],
            default                                        => $webpages['storefront'],
        };
    };

    $webBlockTypes = $this->website->group->webBlockTypes()->where('scope', 'webpage')->orderBy('code')->get();
    expect($webBlockTypes->count())->toBeGreaterThan(0);

    foreach ($webBlockTypes as $position => $webBlockType) {
        StoreModelHasWebBlock::make()->action(
            $webpageFor($webBlockType->code),
            [
                'web_block_type_id' => $webBlockType->id,
                'position'          => $position,
            ]
        );
    }

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $failures      = [];
    $renderedTypes = [];
    foreach ($webpages as $webpage) {
        $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'web block coverage test']);

        foreach (Arr::get($webpage->published_layout, 'web_blocks', []) as $key => $publishedBlock) {
            $type            = Arr::get($publishedBlock, 'type', 'unknown');
            $renderedTypes[] = $type;
            foreach ([false, true] as $isLoggedIn) {
                try {
                    $parsed = $renderer->getIrisWebBlocks($webpage, [$key => $publishedBlock], $isLoggedIn);
                    RefreshGrpAssetUrls::run($parsed);
                } catch (Throwable $e) {
                    $failures[] = sprintf(
                        '%s (loggedIn=%s): %s: %s',
                        $type,
                        $isLoggedIn ? 'yes' : 'no',
                        get_class($e),
                        $e->getMessage()
                    );
                }
            }
        }
    }

    expect($failures)->toBeEmpty(implode("\n", $failures))
        ->and(array_unique($renderedTypes))->toHaveCount($webBlockTypes->count());
});

test('department description block links sub-departments under their department', function () {
    [, $product] = createProduct($this->shop);
    $department  = $product->department;

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($department, $subDepartmentData);
    $subDepartment->update(['state' => ProductCategoryStateEnum::ACTIVE, 'show_in_website' => true]);

    $departmentWebpage    = StoreProductCategoryWebpage::make()->action($department);
    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);
    $subDepartmentWebpage->update(['state' => WebpageStateEnum::LIVE]);
    UpdateWebpageCanonicalUrl::run($subDepartmentWebpage->fresh(), false);

    $webBlock = GetIrisWebBlockDepartmentDescription::run($departmentWebpage->fresh(), ['type' => 'department-description-3']);

    $link = collect(Arr::get(GetWebBlockDepartmentDescription::run($departmentWebpage->fresh(), []), 'web_block.layout.data.fieldValue.sub_departments'))
        ->firstWhere('id', $subDepartment->id);

    expect($webBlock)->not->toBeNull()
        ->and(json_encode($webBlock, JSON_UNESCAPED_SLASHES))->toContain($subDepartmentWebpage->fresh()->canonical_url)
        ->and(parse_url($link->url, PHP_URL_PATH))->toBe(strtolower("/$departmentWebpage->url/$subDepartmentWebpage->url"));
});

test('family extra description block exposes the family customize options', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;

    UpdateProductCategory::make()->action($family, [
        'customize_option' => [
            [
                'key'       => 'packaging',
                'available' => true,
                'moq'       => '£500+',
                'notes'     => 'Multiple packaging formats and sizes.',
            ],
            [
                'key'       => 'fragrance',
                'available' => false,
                'moq'       => '',
                'notes'     => '',
            ],
        ],
    ]);

    $webpage       = StoreProductCategoryWebpage::make()->action($family);
    $webBlockType  = $this->website->group->webBlockTypes()->where('code', 'family-2-extra-description')->firstOrFail();

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'family customize option test']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $publishedBlocks = collect(Arr::get($webpage->published_layout, 'web_blocks', []))
        ->filter(fn ($block) => Arr::get($block, 'type') === 'family-2-extra-description')
        ->all();

    expect($publishedBlocks)->not->toBeEmpty();

    $parsed = $renderer->getIrisWebBlocks($webpage, $publishedBlocks, false);

    $customizeOptions = Arr::get(Arr::first($parsed), 'structure.family.customize_option');

    expect($customizeOptions)->toHaveCount(count(FamilyCustomizeEnum::cases()));

    $rowsByKey = collect($customizeOptions)->keyBy('key');

    expect($rowsByKey->get('packaging'))
        ->toMatchArray([
            'key'       => 'packaging',
            'icon'      => 'fal fa-box',
            'available' => true,
            'moq'       => '£500+',
            'notes'     => 'Multiple packaging formats and sizes.',
        ])
        ->and($rowsByKey->get('fragrance')['available'])->toBeFalse()
        ->and($rowsByKey->get('colour'))
        ->toMatchArray([
            'available' => false,
            'moq'       => '',
            'notes'     => '',
        ]);
});

test('family extra description block flags families of the aroma organisation', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;

    $webpage      = StoreProductCategoryWebpage::make()->action($family);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'family-2-extra-description')->firstOrFail();

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'aroma organisation flag test']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $renderFamilyBlock = function () use ($renderer, $webpage) {
        $publishedBlocks = collect(Arr::get($webpage->published_layout, 'web_blocks', []))
            ->filter(fn ($block) => Arr::get($block, 'type') === 'family-2-extra-description')
            ->all();

        $parsed = $renderer->getIrisWebBlocks($webpage->fresh(), $publishedBlocks, true);

        return Arr::get(Arr::first($parsed), 'structure.family');
    };

    expect(Arr::get($renderFamilyBlock(), 'is_aroma_organisation'))->toBeFalse();

    $family->organisation->update(['slug' => 'aroma']);

    expect(Arr::get($renderFamilyBlock(), 'is_aroma_organisation'))->toBeTrue();
});

test('family extra description block exposes the family storage options', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;

    UpdateProductCategory::make()->action($family, [
        'storage_conditions'  => [
            ['key' => 'storage', 'value' => 'Store in a cool, dry place.'],
            ['key' => 'shelf_life', 'value' => '24 months from manufacture.'],
        ],
        'storage_temperature' => '15°C - 25°C',
        'storage_guidelines'  => [
            ['text' => 'Keep products in their original packaging.'],
            ['text' => 'Protect from heat and sunlight.'],
        ],
    ]);

    $webpage      = StoreProductCategoryWebpage::make()->action($family);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'family-2-extra-description')->firstOrFail();

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'family storage option test']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $publishedBlocks = collect(Arr::get($webpage->published_layout, 'web_blocks', []))
        ->filter(fn ($block) => Arr::get($block, 'type') === 'family-2-extra-description')
        ->all();

    $parsed        = $renderer->getIrisWebBlocks($webpage, $publishedBlocks, true);
    $storageOption = Arr::get(Arr::first($parsed), 'structure.family.storage_option');

    expect(Arr::get($storageOption, 'storage_temperature'))->toBe('15°C - 25°C')
        ->and(Arr::get($storageOption, 'storage_guidelines'))->toHaveCount(2)
        ->and(Arr::get($storageOption, 'storage_conditions'))
        ->toHaveCount(count(FamilyStorageConditionEnum::cases()));

    $conditionsByKey = collect(Arr::get($storageOption, 'storage_conditions'))->keyBy('key');

    expect($conditionsByKey->get('storage'))
        ->toMatchArray([
            'key'   => 'storage',
            'label' => 'Storage',
            'value' => 'Store in a cool, dry place.',
        ])
        ->and($conditionsByKey->get('shelf_life')['value'])->toBe('24 months from manufacture.')
        ->and($conditionsByKey->get('after_opening')['value'])->toBe('');
});

test('family extra description block exposes the labeling guide download route', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;

    UpdateProductCategory::make()->action($family, [
        'labeling_guide_file' => UploadedFile::fake()->create('labeling-guide.pdf', 12, 'application/pdf'),
    ]);

    $webpage      = StoreProductCategoryWebpage::make()->action($family);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'family-2-extra-description')->firstOrFail();

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'labeling guide test']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $publishedBlocks = collect(Arr::get($webpage->published_layout, 'web_blocks', []))
        ->filter(fn ($block) => Arr::get($block, 'type') === 'family-2-extra-description')
        ->all();

    $parsed        = $renderer->getIrisWebBlocks($webpage, $publishedBlocks, true);
    $labelingGuide = Arr::get(Arr::first($parsed), 'structure.family.labeling_guide');

    $media = $family->labelingGuide();

    expect($media)->not->toBeNull()
        ->and(Arr::get($labelingGuide, 'route.name'))->toBe('iris.attach.download')
        ->and(Arr::get($labelingGuide, 'route.parameters.media'))->toBe($media->ulid)
        ->and(route(Arr::get($labelingGuide, 'route.name'), Arr::get($labelingGuide, 'route.parameters')))
        ->toContain($media->ulid);
});

test('family extra description block returns a null labeling guide when no file is attached', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;

    $webpage      = StoreProductCategoryWebpage::make()->action($family);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'family-2-extra-description')->firstOrFail();

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'labeling guide null test']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $publishedBlocks = collect(Arr::get($webpage->published_layout, 'web_blocks', []))
        ->filter(fn ($block) => Arr::get($block, 'type') === 'family-2-extra-description')
        ->all();

    $parsed = $renderer->getIrisWebBlocks($webpage, $publishedBlocks, true);
    $family = Arr::get(Arr::first($parsed), 'structure.family');

    expect($family)->toHaveKey('labeling_guide')
        ->and(Arr::get($family, 'labeling_guide'))->toBeNull();
});

test('workshop product web block keeps the description tabs alongside the website product layout', function () {
    [, $product] = createProduct($this->shop);

    $this->website->update([
        'published_layout' => [
            'product' => [
                'data' => [
                    'fieldValue' => [
                        'setting' => ['product_specs' => true],
                    ],
                ],
            ],
        ],
    ]);

    $webpage = StoreProductWebpage::make()->action($product);

    $parsed = WorkshopGetWebBlockProduct::run($webpage, ['type' => 'product-3']);

    $fieldValue = Arr::get($parsed, 'web_block.layout.data.fieldValue');

    expect(Arr::get($fieldValue, 'setting.product_specs'))->toBeTrue()
        ->and(Arr::get($fieldValue, 'tabs.description'))->toBe($product->description)
        ->and(Arr::get($fieldValue, 'tabs'))->toHaveKeys([
            'customize_option',
            'labeling_guide',
            'storage_option',
            'is_aroma_organisation',
            'marketing_material_route',
            'faq',
        ]);
});

test('website product workshop layout exposes the description tabs', function () {
    [, $product] = createProduct($this->shop);

    $snapshot = StoreWebsiteSnapshot::make()->action($this->website, [
        'scope'  => SnapshotScopeEnum::PRODUCT,
        'layout' => [
            'product' => [
                'code' => 'product-3',
                'data' => [
                    'fieldValue' => [
                        'setting' => ['product_specs' => true],
                    ],
                ],
            ],
        ],
    ]);

    $this->website->update(['unpublished_product_snapshot_id' => $snapshot->id]);

    $workshop = GetWebsiteWorkshopProduct::run($this->website->fresh(), $product);

    $tabs = Arr::get($workshop, 'layout.data.fieldValue.tabs');

    expect($tabs)->not->toBeNull()
        ->and(Arr::get($tabs, 'description'))->toBe($product->description)
        ->and(Arr::get($workshop, 'layout.data.fieldValue.product.id'))->toBe($product->id);
});

test('product web blocks expose the family extra description layout as the description tabs style', function () {
    [, $product] = createProduct($this->shop);

    $this->website->update([
        'published_layout' => [
            'product' => [
                'data' => [
                    'fieldValue' => [
                        'setting' => ['product_specs' => true],
                    ],
                ],
            ],
            'family_description' => [
                'family-2' => [
                    'fieldValue' => ['container' => ['properties' => ['background' => ['color' => '#ffffff']]]],
                ],
                'family-2-extra-description' => [
                    'fieldValue' => [
                        'storage'   => ['title' => 'Storage & Shelf Life'],
                        'container' => ['properties' => ['background' => ['color' => '#f4f4f4']]],
                    ],
                ],
            ],
        ],
    ]);

    $webpage = StoreProductWebpage::make()->action($product);

    $workshopFieldValue = Arr::get(WorkshopGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'web_block.layout.data.fieldValue');
    $irisFieldValue     = Arr::get(IrisGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'structure');

    foreach ([$workshopFieldValue, $irisFieldValue] as $fieldValue) {
        expect(Arr::get($fieldValue, 'setting.product_specs'))->toBeTrue()
            ->and(Arr::get($fieldValue, 'tabs.description'))->toBe($product->description)
            ->and(Arr::get($fieldValue, 'tabs_style.storage.title'))->toBe('Storage & Shelf Life')
            ->and(Arr::get($fieldValue, 'tabs_style.container.properties.background.color'))->toBe('#f4f4f4');
    }
});

test('product web blocks return a null description tabs style when no family extra description is published', function () {
    [, $product] = createProduct($this->shop);

    $this->website->update([
        'published_layout' => [
            'family_description' => [
                'family-1' => [
                    'fieldValue' => ['container' => ['properties' => null]],
                ],
            ],
        ],
    ]);

    $webpage = StoreProductWebpage::make()->action($product);

    $fieldValue = Arr::get(WorkshopGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'web_block.layout.data.fieldValue');

    expect($fieldValue)->toHaveKey('tabs_style')
        ->and(Arr::get($fieldValue, 'tabs_style'))->toBeNull();
});

test('iris product web block gives a guest the product price for the product snippet structured data', function () {
    [, $product] = createProduct($this->shop);

    $webpage = StoreProductWebpage::make()->action($product);

    expect(auth()->check())->toBeFalse();

    $irisProduct = Arr::get(IrisGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'structure.product');

    expect($product->price)->not->toBeNull()
        ->and(Arr::get($irisProduct, 'price'))->toEqual($product->price)
        ->and($irisProduct)->toHaveKey('stock');
});

test('website product workshop layout exposes the family extra description style', function () {
    [, $product] = createProduct($this->shop);

    $snapshot = StoreWebsiteSnapshot::make()->action($this->website, [
        'scope'  => SnapshotScopeEnum::PRODUCT,
        'layout' => [
            'product' => [
                'code' => 'product-3',
                'data' => [
                    'fieldValue' => [
                        'setting' => ['product_specs' => true],
                    ],
                ],
            ],
        ],
    ]);

    $this->website->update([
        'unpublished_product_snapshot_id' => $snapshot->id,
        'published_layout'                => [
            'family_description' => [
                'family-2-extra-description' => [
                    'fieldValue' => ['storage' => ['title' => 'Storage & Shelf Life']],
                ],
            ],
        ],
    ]);

    $workshop = GetWebsiteWorkshopProduct::run($this->website->fresh(), $product);

    expect(Arr::get($workshop, 'layout.data.fieldValue.tabs_style.storage.title'))->toBe('Storage & Shelf Life');
});

test('register dashboard 2 block keeps its default text, style and hero image through the iris pipeline', function () {
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'register-dashboard-2')->firstOrFail();
    $webpage      = StoreWebpage::make()->action($this->website->storefront, Webpage::factory()->definition());

    StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $webBlockType->id,
        'position'          => 0,
    ]);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'register dashboard 2']);

    $renderer = new class () {
        use WithIrisGetWebpageWebBlocks;
    };

    $parsed    = $renderer->getIrisWebBlocks($webpage, Arr::get($webpage->published_layout, 'web_blocks', []), false);
    $structure = Arr::get(array_values($parsed)[0], 'structure');

    expect(array_values($parsed)[0]['type'])->toBe('register-dashboard-2')
        ->and(Arr::get($structure, 'card.button.color'))->toBe('#e87928')
        ->and(Arr::get($structure, 'hero.benefit_border_color'))->toBe('#c8c6c2')
        ->and(Arr::get($structure, 'hero.title'))->toBe('Create your Ancient Wisdom wholesale account')
        ->and(Arr::get($structure, 'hero.benefits'))->toHaveCount(3)
        ->and(Arr::get($structure, 'card.checks'))->toHaveCount(3)
        ->and(Arr::get($structure, 'card.checks.0.icon'))->toBe(['fal', 'check'])
        ->and(Arr::get($structure, 'card.button.link.href'))->toBe('/app/registration-form')
        ->and(Arr::get($structure, 'card.google.show'))->toBeTrue()
        ->and(Arr::get($structure, 'faq.items'))->toHaveCount(6)
        ->and(public_path(ltrim(Arr::get($structure, 'hero.image_url'), '/')))->toBeFile();
});

test('changing a department drops the cache of its product pages without a query per product', function () {
    [, $product] = createProduct($this->shop);
    $department        = $product->department;
    $departmentWebpage = $department->webpage ?? StoreProductCategoryWebpage::make()->action($department);
    $productWebpage    = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $cacheKey          = config('iris.cache.webpage.prefix').'_'.$productWebpage->website_id.'_in_'.$productWebpage->id;

    DB::enableQueryLog();
    DB::flushQueryLog();
    $webpages = BreakWebpageCache::make()->getProductWebpages($department);
    $queries  = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($webpages->pluck('id'))->toContain($productWebpage->id)
        ->and(BreakWebpageCache::make()->getProductWebpages($product->family)->pluck('id'))->toContain($productWebpage->id)
        ->and($queries)->toBe(1);

    Cache::put($cacheKey, 'product as it was');
    BreakWebpageCache::run($departmentWebpage->fresh(), true);

    expect(Cache::has($cacheKey))->toBeFalse();
});

test('changing a family drops the cache of the department and sub-department pages that list it', function () {
    [, $product] = createProduct($this->shop);
    $family      = $product->family;
    $department  = $product->department;

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($department, $subDepartmentData);

    $otherDepartmentData = ProductCategory::factory()->definition();
    data_set($otherDepartmentData, 'type', ProductCategoryTypeEnum::DEPARTMENT->value);
    $otherDepartment = StoreProductCategory::make()->action($this->shop, $otherDepartmentData);

    UpdateFamilySubDepartment::make()->action($family, ['sub_department_id' => $subDepartment->id]);
    $family->refresh();

    $familyWebpage        = StoreProductCategoryWebpage::make()->action($family);
    $departmentWebpage    = StoreProductCategoryWebpage::make()->action($department);
    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);

    expect(BreakWebpageCache::make()->getFamilyListingWebpages($family)->pluck('id'))
        ->toContain($departmentWebpage->id)
        ->toContain($subDepartmentWebpage->id);

    $cacheKey = fn (Webpage $webpage, string $side): string => config('iris.cache.webpage.prefix')
        .'_'.$webpage->website_id.'_'.$side.'_'.$webpage->id;

    $warmListings = function (Webpage ...$listings) use ($cacheKey) {
        foreach ($listings as $listing) {
            foreach (['in', 'out'] as $side) {
                Cache::put($cacheKey($listing, $side), 'families as they were');
            }
        }
    };

    $expectRebuilt = function (string $after, Webpage ...$listings) use ($cacheKey) {
        foreach ($listings as $listing) {
            foreach (['in', 'out'] as $side) {
                expect(Cache::has($cacheKey($listing, $side)))
                    ->toBeFalse($listing->url.' ('.$side.') still cached after '.$after);
            }
        }
    };

    $warmListings($departmentWebpage, $subDepartmentWebpage);
    PublishWebpage::make()->action($familyWebpage, ['comment' => 'family goes live']);
    $expectRebuilt('publishing the family webpage', $departmentWebpage, $subDepartmentWebpage);

    PublishWebpage::make()->action($departmentWebpage, ['comment' => 'department goes live']);

    $warmListings($departmentWebpage, $subDepartmentWebpage);
    CloseWebpage::make()->action($familyWebpage, [
        'redirect_type' => RedirectTypeEnum::PERMANENT->value,
        'to_webpage_id' => $departmentWebpage->id,
    ]);
    $expectRebuilt('closing the family webpage', $departmentWebpage, $subDepartmentWebpage);

    $warmListings($departmentWebpage, $subDepartmentWebpage);
    ReopenWebpage::run($familyWebpage);
    $expectRebuilt('reopening the family webpage', $departmentWebpage, $subDepartmentWebpage);

    $warmListings($departmentWebpage, $subDepartmentWebpage);
    UpdateFamilyDepartment::make()->action($family, ['department_id' => $otherDepartment->id]);
    $expectRebuilt('moving the family to another department', $departmentWebpage, $subDepartmentWebpage);
});

test('families that sold the same are listed newest first', function () {
    [, $product] = createProduct($this->shop);

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($product->department, $subDepartmentData);

    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);

    $families = [];
    foreach (['older' => 20, 'newer' => 2] as $label => $daysAgo) {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($subDepartment, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update([
            'created_at'      => now()->subDays($daysAgo),
            'state'           => ProductCategoryStateEnum::ACTIVE->value,
            'show_in_website' => true,
        ]);

        PublishWebpage::make()->action(
            StoreProductCategoryWebpage::make()->action($family),
            ['comment' => 'family goes live']
        );

        $families[$label] = $family->fresh();
    }

    $runner = new class () {
        use WithFamiliesQuery;
    };

    $listed = $runner->getFamilyList($subDepartmentWebpage, ['product_categories.code'])
        ->addSelect(DB::raw('yearly_sales.total_sales'))
        ->get();

    expect($listed->pluck('total_sales')->unique())->toHaveCount(1)
        ->and($listed->pluck('code')->all())
        ->toBe([$families['newer']->code, $families['older']->code]);
});

test('the families block leads with the hand picked order and falls back to latest arrivals', function () {
    [, $product] = createProduct($this->shop);

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($product->department, $subDepartmentData);

    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);

    $families = [];
    foreach (['oldest' => 30, 'middle' => 20, 'newest' => 2] as $label => $daysAgo) {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($subDepartment, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update(['created_at' => now()->subDays($daysAgo), 'state' => ProductCategoryStateEnum::ACTIVE->value]);

        PublishWebpage::make()->action(
            StoreProductCategoryWebpage::make()->action($family),
            ['comment' => 'family goes live']
        );

        $families[$label] = $family->fresh();
    }

    $runner = new class () {
        use WithFamiliesQuery;
    };

    $codesInCuratedOrder = fn () => $runner
        ->getFamilyList($subDepartmentWebpage, ['product_categories.code'], true)
        ->get()
        ->pluck('code')
        ->all();

    expect($codesInCuratedOrder())
        ->toBe([$families['newest']->code, $families['middle']->code, $families['oldest']->code]);

    DB::table('product_categories')->where('id', $families['oldest']->id)->update(['website_position' => 1]);

    expect($codesInCuratedOrder())
        ->toBe([$families['oldest']->code, $families['newest']->code, $families['middle']->code]);
});

test('the top families block keeps ranking by sales and ignores the hand picked order', function () {
    [, $product] = createProduct($this->shop);

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($product->department, $subDepartmentData);

    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);

    $families = [];
    foreach (['older' => 20, 'newer' => 2] as $label => $daysAgo) {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($subDepartment, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update(['created_at' => now()->subDays($daysAgo), 'state' => ProductCategoryStateEnum::ACTIVE->value]);

        PublishWebpage::make()->action(
            StoreProductCategoryWebpage::make()->action($family),
            ['comment' => 'family goes live']
        );

        $families[$label] = $family->fresh();
    }

    DB::table('product_categories')->where('id', $families['older']->id)->update(['website_position' => 1]);

    $runner = new class () {
        use WithFamiliesQuery;
    };

    $listed = $runner->getFamilyList($subDepartmentWebpage, ['product_categories.code'])->get();

    expect($listed->pluck('code')->all())
        ->toBe([$families['newer']->code, $families['older']->code]);
});

test('the families overview block leads with the hand picked order too', function () {
    [, $product] = createProduct($this->shop);

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($product->department, $subDepartmentData);

    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);

    $families = [];
    foreach (['oldest' => 30, 'middle' => 20, 'newest' => 2] as $label => $daysAgo) {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($subDepartment, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update(['created_at' => now()->subDays($daysAgo), 'state' => ProductCategoryStateEnum::ACTIVE->value]);

        PublishWebpage::make()->action(
            StoreProductCategoryWebpage::make()->action($family),
            ['comment' => 'family goes live']
        );

        $families[$label] = $family->fresh();
    }

    $listedCodes = function () use ($subDepartmentWebpage) {
        $block = GetIrisWebBlockFamiliesOverview::run($subDepartmentWebpage, [
            'type'      => 'families-1-overview',
            'web_block' => ['layout' => ['data' => ['fieldValue' => []]]],
        ]);

        return Arr::pluck(Arr::get($block, 'structure.families', []), 'code');
    };

    expect($listedCodes())
        ->toBe([$families['newest']->code, $families['middle']->code, $families['oldest']->code]);

    DB::table('product_categories')->where('id', $families['oldest']->id)->update(['website_position' => 1]);

    expect($listedCodes())
        ->toBe([$families['oldest']->code, $families['newest']->code, $families['middle']->code]);
});

test('the families under a department page default to the hand picked order', function () {
    [, $product] = createProduct($this->shop);

    $subDepartmentData = ProductCategory::factory()->definition();
    data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
    $subDepartment = StoreProductCategory::make()->action($product->department, $subDepartmentData);

    $families = [];
    foreach (['oldest' => 30, 'middle' => 20, 'newest' => 2] as $label => $daysAgo) {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($subDepartment, $familyData);

        DB::table('product_categories')->where('id', $family->id)->update(['created_at' => now()->subDays($daysAgo), 'state' => ProductCategoryStateEnum::ACTIVE->value]);

        PublishWebpage::make()->action(
            StoreProductCategoryWebpage::make()->action($family),
            ['comment' => 'family goes live']
        );

        $families[$label] = $family->fresh();
    }

    $listedCodes = fn () => collect(GetFamiliesUnderDepartmentPage::run($subDepartment)->items())
        ->pluck('code')
        ->all();

    expect($listedCodes())
        ->toBe([$families['newest']->code, $families['middle']->code, $families['oldest']->code]);

    DB::table('product_categories')->where('id', $families['oldest']->id)->update(['website_position' => 1]);

    expect($listedCodes())
        ->toBe([$families['oldest']->code, $families['newest']->code, $families['middle']->code]);
});

test('cached family product list carries the same shop-wide offer prices as the logged-in list', function () {
    [, $product] = createProduct($this->shop);

    DB::table('products')->where('id', $product->id)->update([
        'price'              => 20,
        'available_quantity' => 10,
        'offers_data'        => json_encode(['number_offers' => 1, 'best_percentage_off' => ['percentage_off' => 0.1]]),
    ]);

    PublishWebpage::make()->action(StoreProductWebpage::make()->action($product), ['comment' => 'product goes live']);

    $row = collect(GetIrisProductsInProductCategory::run(productCategory: $product->family)->items())
        ->firstWhere('id', $product->id);

    expect($row)->not->toBeNull();

    $cached    = (new IrisProductsInWebpageResource($row))->toArray(request());
    $loggedIn  = (new IrisAuthenticatedProductsInWebpageResource($row))->toArray(request());
    $offerKeys = [
        'family_id',
        'is_coming_soon',
        'is_golden_product',
        'variant',
        'variant_axis_label',
        'product_offers_data',
        'discounted_price',
        'discounted_price_per_unit',
        'discounted_profit',
        'discounted_profit_per_unit',
        'discounted_margin',
        'discounted_percentage',
        'step_discount',
    ];

    expect(Arr::only($cached, $offerKeys))->toBe(Arr::only($loggedIn, $offerKeys))
        ->and($cached)->toHaveKeys($offerKeys)
        ->and($cached['discounted_price'])->toEqual(18.0)
        ->and($cached['product_offers_data']['number_offers'])->toBe(1)
        ->and($cached['family_id'])->toBe($product->family_id);
});

test('logged-in product list prices a basket line of a fractional-units product per unit', function () {
    [, $product] = createProduct($this->shop);

    DB::table('products')->where('id', $product->id)->update([
        'units'              => 0.5,
        'available_quantity' => 10,
    ]);

    PublishWebpage::make()->action(StoreProductWebpage::make()->action($product), ['comment' => 'product goes live']);

    $row = collect(GetIrisProductsInProductCategory::run(productCategory: $product->family)->items())
        ->firstWhere('id', $product->id);

    $row->quantity_ordered = 2;
    $row->net_amount       = 10;

    $prices = (new IrisAuthenticatedProductsInWebpageResource($row))->toArray(request());

    expect($prices['offer_price_per_unit'])->toEqual(10.0)
        ->and($prices['price_per_unit'])->toEqual(round((float) $row->price / 0.5, 2));
});

test('logged-in product list reads the customer favourites and back in stock reminders once for the whole list, with the same flags as one product at a time', function () {
    [, $seed]   = createProduct($this->shop);
    $newProduct = function () use ($seed) {
        $product = \App\Actions\Catalogue\Product\StoreProduct::make()->action($seed->family, array_merge(
            \App\Models\Catalogue\Product::factory()->definition(),
            ['trade_units' => [['id' => $seed->tradeUnits->first()->id, 'quantity' => 1]], 'price' => 100]
        ));
        $product = \App\Actions\Catalogue\Product\UpdateProduct::make()->action($product, ['state' => \App\Enums\Catalogue\Product\ProductStateEnum::ACTIVE]);
        DB::table('products')->where('id', $product->id)->update(['available_quantity' => 10]);

        return $product->refresh();
    };
    [$favouriteProduct, $remindedProduct, $plainProduct] = [$newProduct(), $newProduct(), $newProduct()];
    $customer = createOwnCustomer($this->shop, 'iris-product-list-flags');

    \App\Actions\CRM\Favourite\StoreFavourite::make()->action($customer, $favouriteProduct, []);
    $reminder = \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($customer, $remindedProduct, [], strict: false);

    $products = [$favouriteProduct, $remindedProduct, $plainProduct];
    foreach ($products as $product) {
        PublishWebpage::make()->action(StoreProductWebpage::make()->action($product), ['comment' => 'product goes live']);
    }
    $rows = fn () => collect($products)->map(
        fn ($product) => collect(GetIrisProductsInProductCategory::run(productCategory: $product->family)->items())->firstWhere('id', $product->id)
    );

    request()->setUserResolver(fn () => (object) ['customer' => $customer]);
    $flagKeys = ['id', 'is_favourite', 'is_back_in_stock', 'back_in_stock_id'];

    $oneAtATime = $rows()->map(fn ($row) => Arr::only((new IrisAuthenticatedProductsInWebpageResource($row))->toArray(request()), $flagKeys))->all();

    $lookups = 0;
    DB::listen(function ($query) use (&$lookups) {
        if (preg_match('/from "(favourites|back_in_stock_reminders)"/', $query->sql)) {
            $lookups++;
        }
    });
    $asList = collect(IrisAuthenticatedProductsInWebpageResource::collection($rows())->resolve(request()))
        ->map(fn ($item) => Arr::only($item, $flagKeys))
        ->all();

    request()->setUserResolver(fn () => null);

    expect($asList)->toBe($oneAtATime)
        ->and($lookups)->toBe(2)
        ->and($asList[0]['is_favourite'])->toBeTrue()
        ->and($asList[1]['is_back_in_stock'])->toBeTrue()
        ->and($asList[1]['back_in_stock_id'])->toBe($reminder->id)
        ->and($asList[2]['is_favourite'])->toBeFalse()
        ->and($asList[2]['is_back_in_stock'])->toBeFalse();
});

test('department web block renders when the department lost its webpage link', function () {
    [, $product] = createProduct($this->shop);
    $department  = $product->department;
    $department->setRelation('webpage', null);

    expect(WebBlockDepartmentResource::make($department)->resolve())->toHaveKey('url', null);
});

test('iris product web block does not expose other customers back in stock reminders', function () {
    [, $product] = createProduct($this->shop);
    $customer = createCustomer($this->shop);

    \App\Actions\Comms\BackInStockReminder\StoreBackInStockReminder::make()->action($customer, $product, [], strict: false);

    $webpage = StoreProductWebpage::make()->action($product);

    $irisProduct = Arr::get(IrisGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'structure.product');

    expect(Arr::get($irisProduct, 'is_back_in_stock'))->toBeFalse();
});

test('iris product web block exposes the product family id so the member price can react to the family basket', function () {
    [, $product] = createProduct($this->shop);

    $webpage = StoreProductWebpage::make()->action($product);

    $irisProduct = Arr::get(IrisGetWebBlockProduct::run($webpage, ['type' => 'product-3']), 'structure.product');

    expect($product->family_id)->not->toBeNull()
        ->and(Arr::get($irisProduct, 'family_id'))->toBe($product->family_id);
});

test('iris variant products list leaves out the variant products that are not for sale', function () {
    [, $forSaleProduct] = createProduct($this->shop);
    $forSaleProduct->updateQuietly(['is_for_sale' => true]);

    $notForSaleProduct = $forSaleProduct->replicate();
    $notForSaleProduct->fill([
        'code'        => $forSaleProduct->code.'-NFS',
        'slug'        => $forSaleProduct->slug.'-nfs',
        'is_for_sale' => false,
    ])->saveQuietly();

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $forSaleProduct->group_id,
        'code'     => $forSaleProduct->code,
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'        => $forSaleProduct->group_id,
        'organisation_id' => $forSaleProduct->organisation_id,
        'shop_id'         => $forSaleProduct->shop_id,
        'family_id'       => $forSaleProduct->family_id,
        'code'            => $forSaleProduct->code,
        'leader_id'       => $forSaleProduct->id,
        'data'            => ['products' => []],
    ]);
    $forSaleProduct->updateQuietly(['variant_id' => $variant->id]);
    $notForSaleProduct->updateQuietly(['variant_id' => $variant->id]);

    $variant->updateQuietly(['data' => ['products' => [
        $forSaleProduct->id    => ['product' => ['id' => $forSaleProduct->id]],
        $notForSaleProduct->id => ['product' => ['id' => $notForSaleProduct->id]],
    ]]]);

    $productIds = collect(\App\Actions\Catalogue\Product\Json\GetProductsOfVariant::run($variant)['products'])->pluck('id');

    $variantAndProducts = \App\Actions\Catalogue\Product\Json\GetVariantAndProducts::run($variant);

    expect($productIds->all())->toBe([$forSaleProduct->id])
        ->and(collect($variantAndProducts['products'])->pluck('id')->all())->toBe([$forSaleProduct->id])
        ->and(collect($variantAndProducts['variant_data']['products'])->keys()->all())->toBe([$forSaleProduct->id]);
});

test('iris variant products list sends the pre-order of an out of stock back-order variant (HELP-4100)', function () {
    $originalSettings = $this->shop->settings;
    $this->shop->update(['settings' => array_merge($originalSettings ?? [], ['pre_orders' => ['enabled' => true]])]);

    try {
        [, $product] = createProduct($this->shop);
        $product->updateQuietly(['is_for_sale' => true, 'is_back_order' => true, 'available_quantity' => 0]);

        $masterVariant = \App\Models\Masters\MasterVariant::create([
            'group_id' => $product->group_id,
            'code'     => $product->code,
            'data'     => ['products' => []],
        ]);

        $variant = \App\Models\Catalogue\Variant::create([
            'master_variant_id' => $masterVariant->id,
            'group_id'          => $product->group_id,
            'organisation_id'   => $product->organisation_id,
            'shop_id'           => $product->shop_id,
            'family_id'         => $product->family_id,
            'code'              => $product->code,
            'leader_id'         => $product->id,
            'data'              => ['products' => [$product->id => ['product' => ['id' => $product->id]]]],
        ]);
        $product->updateQuietly(['variant_id' => $variant->id]);

        $variantProduct = \App\Actions\Catalogue\Product\Json\GetProductsOfVariant::run($variant)['products'][0];

        expect($variantProduct['stock'])->toEqual(0)
            ->and($variantProduct['pre_order']['type'])->toBe('back_order')
            ->and($variantProduct['pre_order']['available_label'])->not->toBeEmpty()
            ->and($variantProduct['pre_order'])->not->toHaveKey('lead_time_days');
    } finally {
        $this->shop->update(['settings' => $originalSettings]);
    }
});

test('iris variant products list sends the offers and step discount each variant needs to price the selection', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true, 'price' => 10]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $product->group_id,
        'code'     => $product->code,
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $product->group_id,
        'organisation_id'   => $product->organisation_id,
        'shop_id'           => $product->shop_id,
        'family_id'         => $product->family_id,
        'code'              => $product->code,
        'leader_id'         => $product->id,
        'data'              => ['products' => [$product->id => ['product' => ['id' => $product->id]]]],
    ]);
    $product->updateQuietly(['variant_id' => $variant->id]);

    \App\Actions\Discounts\Offer\StoreProductStepDiscount::make()->action($product, [
        'steps'    => [
            ['min_quantity' => 5, 'percentage_off' => 0.25],
            ['min_quantity' => 1, 'percentage_off' => 0.15],
        ],
        'duration' => 'interval',
        'start_at' => now(),
        'end_at'   => now()->addDays(14)->toDateTimeString(),
    ]);

    $variantProduct = \App\Actions\Catalogue\Product\Json\GetVariantAndProducts::run($variant)['products'][0];

    expect($variantProduct)->toHaveKeys(['offers_data', 'family_id', 'is_golden_product'])
        ->and($variantProduct['family_id'])->toBe($product->family_id)
        ->and(collect($variantProduct['step_discount']['steps'])->pluck('min_quantity')->all())->toBe([1, 5])
        ->and(collect($variantProduct['step_discount']['steps'])->pluck('price')->all())->toEqual([8.5, 7.5]);

    $productPageSize = collect(\App\Actions\Catalogue\Product\Json\GetProductsOfVariant::run($variant)['products'])->firstWhere('id', $variantProduct['id']);

    expect(collect($productPageSize['step_discount']['steps'])->pluck('min_quantity')->all())->toBe([1, 5]);
});

test('the product page step discount keeps the pack size of a product sold in half units', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true, 'price' => 1.6, 'units' => 0.5, 'unit' => 'KG']);

    \App\Actions\Discounts\Offer\StoreProductStepDiscount::make()->action($product, [
        'steps'    => [
            ['min_quantity' => 1, 'percentage_off' => 0.1],
            ['min_quantity' => 5, 'percentage_off' => 0.25],
        ],
        'duration' => 'interval',
        'start_at' => now(),
        'end_at'   => now()->addDays(14)->toDateTimeString(),
    ]);

    $productDetail = \App\Actions\Iris\Catalogue\GetProductDetail::make()->jsonResponse($product->refresh(), \Lorisleiva\Actions\ActionRequest::createFrom(request()));

    expect($productDetail['step_discount']['units'])->toEqual(0.5)
        ->and($productDetail['step_discount']['unit'])->toBe('KG')
        ->and(collect($productDetail['step_discount']['steps'])->pluck('price_per_unit')->all())->toEqual([2.88, 2.4]);
});

test('a variant leader is searchable by the codes of its other options', function () {
    [, $leader] = createProduct($this->shop);
    $leader->updateQuietly(['is_for_sale' => true]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $leader->group_id,
        'code'     => $leader->code,
        'data'     => ['products' => []],
    ]);
    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $leader->group_id,
        'organisation_id'   => $leader->organisation_id,
        'shop_id'           => $leader->shop_id,
        'family_id'         => $leader->family_id,
        'code'              => $leader->code,
        'leader_id'         => $leader->id,
        'data'              => ['products' => []],
    ]);

    $options = collect(['RED', 'BLUE', 'GONE'])->map(function (string $suffix) use ($leader, $variant) {
        $option = $leader->replicate(['slug', 'webpage_id', 'is_variant_leader']);
        $option->forceFill([
            'code'              => $leader->code.'-'.$suffix,
            'slug'              => strtolower($leader->slug.'-'.$suffix),
            'name'              => 'Option '.$suffix,
            'variant_id'        => $variant->id,
            'is_variant_leader' => false,
            'is_minion_variant' => true,
            'is_for_sale'       => $suffix !== 'GONE',
        ])->saveQuietly();

        return $option;
    });
    $leader->updateQuietly(['variant_id' => $variant->id, 'is_variant_leader' => true]);

    expect($leader->fresh()->toSearchableArray()['variant_codes'])->toBe($leader->code.'-BLUE Option BLUE | '.$leader->code.'-RED Option RED')
        ->and($options->first()->fresh()->toSearchableArray()['variant_codes'])->toBe('');
});

test('a shop variant keeps its own product order or follows its master order', function () {
    [, $leader] = createProduct($this->shop);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $leader->group_id,
        'code'     => $leader->code,
        'data'     => ['products' => []],
    ]);
    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $leader->group_id,
        'organisation_id'   => $leader->organisation_id,
        'shop_id'           => $leader->shop_id,
        'family_id'         => $leader->family_id,
        'code'              => $leader->code,
        'leader_id'         => $leader->id,
        'data'              => ['products' => []],
    ]);
    $leader->updateQuietly(['variant_id' => $variant->id, 'is_variant_leader' => true]);

    $option = $leader->replicate(['slug', 'webpage_id', 'is_variant_leader']);
    $option->forceFill(['code' => $leader->code.'-B', 'slug' => strtolower($leader->slug.'-b'), 'variant_id' => $variant->id, 'is_variant_leader' => false])->saveQuietly();

    $masterOption = \App\Models\Masters\MasterAsset::whereNotNull('id')->first();
    $masterOption?->updateQuietly(['master_variant_id' => $masterVariant->id, 'index_under_master_variant' => 7]);
    $option->updateQuietly(['master_product_id' => $masterOption?->id]);

    \App\Actions\Catalogue\Variant\UpdateVariantProductOrder::run($variant, ['products' => [
        ['id' => $option->id, 'index' => 0],
        ['id' => $leader->id, 'index' => 1],
    ]]);

    expect($variant->fresh()->follow_master_variant_order)->toBeFalse()
        ->and($option->fresh()->index_under_variant)->toBe(0)
        ->and($leader->fresh()->index_under_variant)->toBe(1)
        ->and($variant->fresh()->allProduct->pluck('id')->all())->toBe([$option->id, $leader->id])
        ->and(\App\Http\Resources\Web\ProductOfVariantResource::make($option->fresh())->toArray(request())['variant_position'])->toBe(0);

    \App\Actions\Catalogue\Variant\UpdateVariantProductOrder::run($variant, ['follow_master_variant_order' => true]);

    expect($variant->fresh()->follow_master_variant_order)->toBeTrue()
        ->and($option->fresh()->index_under_variant)->toBe($masterOption ? 7 : 0);
});

test('iris product lists name the first variant axis so the choose button can read choose size', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true, 'price' => 10, 'available_quantity' => 10]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $product->group_id,
        'code'     => $product->code,
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $product->group_id,
        'organisation_id'   => $product->organisation_id,
        'shop_id'           => $product->shop_id,
        'family_id'         => $product->family_id,
        'code'              => $product->code,
        'leader_id'         => $product->id,
        'data'              => [
            'variants' => [
                ['label' => 'Size', 'options' => ['S', 'M']],
                ['label' => 'Colour', 'options' => ['Red', 'Blue']],
            ],
            'products' => [$product->id => ['product' => ['id' => $product->id]]],
        ],
    ]);
    $product->updateQuietly(['variant_id' => $variant->id, 'is_variant_leader' => true]);

    PublishWebpage::make()->action(StoreProductWebpage::make()->action($product), ['comment' => 'product goes live']);

    $row = collect(GetIrisProductsInProductCategory::run(productCategory: $product->family)->items())
        ->firstWhere('id', $product->id);

    $variantProduct = \App\Actions\Catalogue\Product\Json\GetVariantAndProducts::run($variant)['products'][0];

    expect($row)->not->toBeNull()
        ->and((new IrisProductsInWebpageResource($row))->toArray(request())['variant_axis_label'])->toBe('Size')
        ->and($variantProduct['variant_axis_label'])->toBe('Size')
        ->and((new IrisProductsInWebpageResource($row))->toArray(request())['variant_title'])->toBe($product->name)
        ->and($variantProduct['variant_title'])->toBe($product->name);
});

test('master variant label is dispatched to each shop variant translated and titles the product card', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true, 'price' => 10, 'available_quantity' => 10]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $product->group_id,
        'code'     => $product->code,
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $product->group_id,
        'organisation_id'   => $product->organisation_id,
        'shop_id'           => $product->shop_id,
        'family_id'         => $product->family_id,
        'code'              => $product->code,
        'leader_id'         => $product->id,
        'data'              => ['products' => [$product->id => ['product' => ['id' => $product->id]]]],
    ]);
    $product->updateQuietly(['variant_id' => $variant->id, 'is_variant_leader' => true]);

    Queue::fake();

    \App\Actions\Masters\MasterVariant\UpdateMasterVariant::make()->action($masterVariant, ['label' => 'Compass of Life T-shirt']);

    expect($masterVariant->refresh()->label)->toBe('Compass of Life T-shirt');
    \App\Actions\Catalogue\Variant\TranslateVariantLabel::assertPushed(1);

    \App\Actions\Helpers\Translations\Translate::shouldRun()->andReturn('Tričko Kompas života');

    \App\Actions\Catalogue\Variant\TranslateVariantLabel::run($variant, 'Compass of Life T-shirt');

    PublishWebpage::make()->action(StoreProductWebpage::make()->action($product), ['comment' => 'product goes live']);

    $row = collect(GetIrisProductsInProductCategory::run(productCategory: $product->family)->items())
        ->firstWhere('id', $product->id);

    expect($variant->refresh()->label)->toBe('Tričko Kompas života')
        ->and((new IrisProductsInWebpageResource($row))->toArray(request())['variant_title'])->toBe('Tričko Kompas života')
        ->and(\App\Actions\Catalogue\Product\Json\GetVariantAndProducts::run($variant)['products'][0]['variant_title'])->toBe('Tričko Kompas života');
});

test('shop can translate its variant label and the master label no longer overwrites it', function () {
    [, $product] = createProduct($this->shop);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $product->group_id,
        'code'     => $product->code,
        'label'    => 'Compass of Life T-shirt',
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $product->group_id,
        'organisation_id'   => $product->organisation_id,
        'shop_id'           => $product->shop_id,
        'family_id'         => $product->family_id,
        'code'              => $product->code,
        'leader_id'         => $product->id,
        'data'              => ['products' => [$product->id => ['product' => ['id' => $product->id]]]],
    ]);
    $product->updateQuietly(['variant_id' => $variant->id, 'is_variant_leader' => true]);

    \App\Actions\Catalogue\Variant\UpdateVariant::make()->action($variant, [
        'label'             => 'Tričko Kompas života',
        'is_label_reviewed' => true,
    ]);

    \App\Actions\Catalogue\Variant\TranslateVariantLabel::run($variant->refresh(), 'Compass of Life T-shirt v2');

    expect($variant->refresh()->label)->toBe('Tričko Kompas života')
        ->and($variant->is_label_reviewed)->toBeTrue()
        ->and($product->refresh()->variant_id)->toBe($variant->id);
});

test('iris basket endpoints send the quantity ordered as a number so the basket buttons can add to it', function () {
    $customer = createCustomer($this->shop);
    [, $product] = createProduct($this->shop);

    $order       = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, \App\Models\Ordering\Order::factory()->definition());
    $transaction = \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, ['quantity_ordered' => 1]);
    $customer->updateQuietly(['current_order_in_basket_id' => $order->id]);

    $basketLine  = \App\Actions\Catalogue\Product\Json\GetIrisBasketTransactions::run($customer->refresh())[$product->id];
    $productData = \App\Actions\Iris\Basket\GetIrisBasketTransactionProductData::run($transaction);

    expect($basketLine['quantity_ordered'])->toBe(1.0)
        ->and($basketLine['quantity_ordered_new'])->toBe(1.0)
        ->and($productData['quantity_ordered'])->toBe(1.0)
        ->and($productData['quantity_ordered_new'])->toBe(1.0);
});

test('iris side basket sends the customer credit balance', function () {
    $customer = createCustomer($this->shop);
    [, $product] = createProduct($this->shop);

    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action($customer, \App\Models\Ordering\Order::factory()->definition());
    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action($order, $product->historicAsset, ['quantity_ordered' => 1]);
    $customer->updateQuietly(['balance' => 25.50]);

    $fetchBasket = \App\Actions\Iris\Basket\FetchIrisEcomBasket::make();
    (fn () => $this->shop = $order->shop)->call($fetchBasket);

    $sideBasket   = $fetchBasket->jsonResponse($order->refresh());
    $productsLine = $sideBasket['order_summary'][0][0];

    expect((float) $sideBasket['balance'])->toBe(25.5)
        ->and($productsLine['label'])->toBe('Products')
        ->and($productsLine['quantity'])->toBe(1);
});

test('department families list takes collection families only from active collections attached to the department', function () {
    [, $product]       = createProduct($this->shop);
    $department        = $product->department;
    $departmentFamily  = $product->family;

    $otherDepartmentData = ProductCategory::factory()->definition();
    data_set($otherDepartmentData, 'type', ProductCategoryTypeEnum::DEPARTMENT->value);
    $otherDepartment = StoreProductCategory::make()->action($this->shop, $otherDepartmentData);

    $storeOtherFamily = function () use ($otherDepartment): ProductCategory {
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);

        return StoreProductCategory::make()->action($otherDepartment, $familyData);
    };

    $familyFromDepartmentCollection = $storeOtherFamily();
    $familyFromOtherModelCollection = $storeOtherFamily();
    $familyFromInactiveCollection   = $storeOtherFamily();

    $families = [$departmentFamily, $familyFromDepartmentCollection, $familyFromOtherModelCollection, $familyFromInactiveCollection];
    foreach ($families as $family) {
        StoreProductCategoryWebpage::make()->action($family);
    }
    DB::table('product_categories')->whereIn('id', collect($families)->pluck('id'))->update(['show_in_website' => true, 'state' => 'active']);
    DB::table('webpages')->where('model_type', 'ProductCategory')->whereIn('model_id', collect($families)->pluck('id'))->update(['state' => 'live']);

    $collectionHolding = function (string $code, string $state, string $attachedModelType, ProductCategory $family) use ($department) {
        $collection = StoreCollection::make()->action($this->shop, [
            'code'        => $code,
            'name'        => $code,
            'description' => $code,
        ]);
        DB::table('collections')->where('id', $collection->id)->update(['state' => $state]);

        DB::table('model_has_collections')->where('collection_id', $collection->id)->delete();
        DB::table('model_has_collections')->insert([
            'collection_id' => $collection->id,
            'model_type'    => $attachedModelType,
            'model_id'      => $department->id,
            'type'          => 'department',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
        DB::table('collection_has_models')->insert([
            'collection_id' => $collection->id,
            'model_type'    => 'ProductCategory',
            'model_id'      => $family->id,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    };

    $collectionHolding('DeptCol', 'active', 'ProductCategory', $familyFromDepartmentCollection);
    $collectionHolding('OtherCol', 'active', 'Shop', $familyFromOtherModelCollection);
    $collectionHolding('OffCol', 'inactive', 'ProductCategory', $familyFromInactiveCollection);

    $listedFamilyIds = GetFamiliesUnderDepartmentPage::run($department->refresh())->pluck('id');

    expect($listedFamilyIds)
        ->toContain($departmentFamily->id)
        ->toContain($familyFromDepartmentCollection->id)
        ->not->toContain($familyFromOtherModelCollection->id)
        ->not->toContain($familyFromInactiveCollection->id);

    $otherCode = $this->shop->language->code === 'de' ? 'fr' : 'de';
    DB::table('product_categories')->where('id', $departmentFamily->id)->update(['name' => 'Essential oils', 'name_i8n' => json_encode([$otherCode => 'Ätherische Öle'])]);
    $familyName = fn () => GetFamiliesUnderDepartmentPage::run($department)->firstWhere('id', $departmentFamily->id)->name;

    \App\Helpers\WebsiteLanguage::set($this->shop, $otherCode);
    expect($familyName())->toBe('Ätherische Öle');

    request()->attributes->remove('website_translation_locale');
    expect($familyName())->toBe('Essential oils');
});

test('iris variant shows its option groups and options in the shop language and still matches each product to its options', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $product->group_id,
        'code'     => $product->code.'-plug',
        'data'     => ['products' => []],
    ]);

    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id'   => $masterVariant->id,
        'group_id'            => $product->group_id,
        'organisation_id'     => $product->organisation_id,
        'shop_id'             => $product->shop_id,
        'family_id'           => $product->family_id,
        'code'                => $product->code.'-plug',
        'leader_id'           => $product->id,
        'data'                => [
            'groupBy'  => 'Plug',
            'variants' => [['label' => 'Plug', 'options' => ['UK Plug', 'EU Plug']]],
            'products' => [$product->id => ['Plug' => 'EU Plug', 'is_leader' => true, 'product' => ['id' => $product->id]]],
        ],
        'option_translations' => ['Plug' => 'Wtyczka', 'EU Plug' => 'Wtyczka UE', 'UK Plug' => ''],
    ]);
    $product->updateQuietly(['variant_id' => $variant->id]);

    $variantAndProducts = \App\Actions\Catalogue\Product\Json\GetVariantAndProducts::run($variant);

    expect(\App\Actions\Catalogue\Variant\LocaliseVariantData::make()->terms($variant->data))->toBe(['Plug', 'UK Plug', 'EU Plug'])
        ->and($variantAndProducts['variant_data']['variants'])->toBe([['label' => 'Wtyczka', 'options' => ['UK Plug', 'Wtyczka UE']]])
        ->and($variantAndProducts['variant_data']['products'][$product->id]['Wtyczka'])->toBe('Wtyczka UE')
        ->and($variantAndProducts['variant_data']['products'][$product->id])->not->toHaveKey('Plug')
        ->and($variantAndProducts['products'][0]['variant_axis_label'])->toBe('Wtyczka');

    \App\Actions\Catalogue\Variant\UpdateVariant::make()->action($variant, ['option_translations' => ['Plug' => 'Wtyczka', 'UK Plug' => 'Wtyczka UK', 'EU Plug' => '', '0.5kg' => '0,5 kg']]);

    expect($variant->refresh()->option_translations)->toEqual(['Plug' => 'Wtyczka', 'UK Plug' => 'Wtyczka UK', '0.5kg' => '0,5 kg']);
});

test('logged-out product page leaves out the rrp, what is worked out from it and the product documents (HELP-4214)', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['rrp' => 30, 'is_for_sale' => true]);
    createAttachedMedia('Product', $product->id, 'sds');

    $webpage      = $product->refresh()->webpage ?? StoreProductWebpage::make()->action($product);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'product-3')->firstOrFail();
    StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id, 'position' => 0]);
    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'rrp visibility test']);

    $productInBlocks = fn (array $webpageData) => collect($webpageData['web_blocks'])
        ->map(fn ($block) => Arr::get($block, 'structure.product'))
        ->filter()
        ->first();

    $loggedOut = ShowIrisWebpage::make()->getWebpageData($webpage->id, [], false);
    $loggedIn  = ShowIrisWebpage::make()->getWebpageData($webpage->id, [], true);

    expect($productInBlocks($loggedOut))->toHaveKey('price')
        ->not->toHaveKeys(['rrp', 'rrp_per_unit', 'margin', 'profit', 'profit_per_unit', 'attachments'])
        ->and($productInBlocks($loggedIn))->toHaveKeys(['rrp', 'rrp_per_unit', 'margin', 'profit', 'attachments'])
        ->and($productInBlocks($loggedIn)['attachments'])->not->toBeEmpty()
        ->and($loggedOut['is_different_when_logged_in'])->toBeTrue()
        ->and($loggedIn['is_different_when_logged_in'])->toBeTrue();
});

test('hiding retail prices keeps a web block margin style that has no rrp beside it (HELP-4214)', function () {
    $hidden = HideRetailPricesFromIrisVisitors::withoutHiddenKeys([
        'container' => ['properties' => ['margin' => ['top' => 10], 'profit' => 'kept']],
        'products'  => [['code' => 'A-1', 'rrp' => 10, 'margin' => '20%', 'profit' => 2, 'labeling_guide' => ['label' => 'x']]],
    ]);

    expect($hidden['container']['properties'])->toBe(['margin' => ['top' => 10], 'profit' => 'kept'])
        ->and($hidden['products'][0])->toBe(['code' => 'A-1']);
});

test('iris product detail json leaves out the documents and discounted profit for visitors only (HELP-4214)', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['rrp' => 30]);
    createAttachedMedia('Product', $product->id, 'sds');
    $url = 'http://'.$this->website->domain.'/catalogue/product/'.$product->slug;

    $visitor = $this->getJson($url)->assertOk()->json();

    $this->actingAs(createWebUser(createCustomer($this->shop)), 'retina');
    $customer = $this->getJson($url)->assertOk()->json();

    expect($visitor)->toHaveKey('discounted_price')
        ->not->toHaveKeys(['attachments', 'discounted_profit', 'discounted_margin'])
        ->and($customer)->toHaveKeys(['attachments', 'discounted_profit', 'discounted_margin']);
});

test('logged-out family page product list leaves out the rrp (HELP-4214)', function () {
    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['rrp' => 30, 'price' => 10, 'available_quantity' => 5, 'is_for_sale' => true]);
    $productWebpage = $product->refresh()->webpage ?? StoreProductWebpage::make()->action($product);
    PublishWebpage::make()->action($productWebpage, ['comment' => 'rrp visibility test']);

    $webpage      = StoreProductCategoryWebpage::make()->action($product->family);
    $webBlockType = $this->website->group->webBlockTypes()->where('code', 'products-1')->firstOrFail();
    StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id, 'position' => 0]);
    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'rrp visibility test']);

    $productsInBlocks = function (array $webpageData) {
        $products = collect($webpageData['web_blocks'])->map(fn ($block) => Arr::get($block, 'structure.products'))->filter()->first();

        return $products instanceof Responsable ? $products->toResponse(request())->getData(true) : $products;
    };

    $loggedOut = $productsInBlocks(ShowIrisWebpage::make()->getWebpageData($webpage->id, [], false));
    $loggedIn  = $productsInBlocks(ShowIrisWebpage::make()->getWebpageData($webpage->id, [], true));

    expect($loggedOut['data'])->not->toBeEmpty()
        ->and($loggedOut['data'][0])->toHaveKey('code')->not->toHaveKeys(['rrp', 'rrp_per_unit'])
        ->and($loggedIn['data'][0])->toHaveKeys(['rrp', 'rrp_per_unit']);
});

test('switching a variant off closes the page of a former leader that is not for sale', function () {
    [, $leader] = createProduct($this->shop);
    $this->website->refresh()->storefront->update(['state' => WebpageStateEnum::LIVE]);

    $masterVariant = \App\Models\Masters\MasterVariant::create([
        'group_id' => $leader->group_id,
        'code'     => $leader->code,
        'data'     => ['products' => []],
    ]);
    $variant = \App\Models\Catalogue\Variant::create([
        'master_variant_id' => $masterVariant->id,
        'group_id'          => $leader->group_id,
        'organisation_id'   => $leader->organisation_id,
        'shop_id'           => $leader->shop_id,
        'family_id'         => $leader->family_id,
        'code'              => $leader->code,
        'leader_id'         => $leader->id,
        'status'            => true,
        'data'              => ['products' => [$leader->id => ['product' => ['id' => $leader->id]]]],
    ]);
    $leader->updateQuietly([
        'variant_id'        => $variant->id,
        'is_variant_leader' => true,
        'is_for_sale'       => true,
        'is_main'           => true,
        'state'             => \App\Enums\Catalogue\Product\ProductStateEnum::ACTIVE,
        'status'            => \App\Enums\Catalogue\Product\ProductStatusEnum::NOT_FOR_SALE,
    ]);
    $webpage = StoreProductWebpage::make()->action($leader);
    $webpage->update(['state' => WebpageStateEnum::LIVE]);

    \App\Actions\Catalogue\Variant\UpdateVariant::make()->action($variant, ['status' => false]);

    $leader->refresh();

    expect($leader->is_variant_leader)->toBeFalse()
        ->and($leader->is_for_sale)->toBeFalse()
        ->and($webpage->refresh()->state)->toBe(WebpageStateEnum::CLOSED);
});

test('closing a page with an old redirect repoints it and forgets the cached path, as does reopening', function () {
    [, $product] = createProduct($this->shop);
    $this->website->refresh()->storefront->update(['state' => WebpageStateEnum::LIVE]);

    $webpage = StoreProductWebpage::make()->action($product);
    $webpage->update(['state' => WebpageStateEnum::LIVE]);

    \App\Models\Web\Redirect::create([
        'group_id'        => $webpage->group_id,
        'organisation_id' => $webpage->organisation_id,
        'shop_id'         => $webpage->shop_id,
        'website_id'      => $webpage->website_id,
        'type'            => RedirectTypeEnum::PERMANENT,
        'from_path'       => $webpage->url,
        'from_url'        => $webpage->canonical_url,
        'to_webpage_id'   => $this->website->storefront->id,
    ]);

    $pathKey = config('iris.cache.webpage_path.prefix').'_'.$webpage->website_id.'_'.strtolower($webpage->url);

    Cache::put($pathKey, $webpage->id, 3600);
    CloseWebpage::make()->action($webpage, [
        'redirect_type' => RedirectTypeEnum::PERMANENT->value,
        'to_webpage_id' => $this->website->storefront->id,
    ]);
    expect(Cache::has($pathKey))->toBeFalse();

    $familyWebpage = StoreProductCategoryWebpage::make()->action($product->family);
    $familyWebpage->update(['state' => WebpageStateEnum::LIVE]);
    ReopenWebpage::run($webpage->refresh());
    $redirect = \App\Models\Web\Redirect::create([
        'group_id'        => $webpage->group_id,
        'organisation_id' => $webpage->organisation_id,
        'shop_id'         => $webpage->shop_id,
        'website_id'      => $webpage->website_id,
        'type'            => RedirectTypeEnum::PERMANENT,
        'from_path'       => $webpage->url,
        'from_url'        => $webpage->canonical_url,
        'from_webpage_id' => $webpage->id,
        'to_webpage_id'   => $this->website->storefront->id,
    ]);
    CloseWebpage::make()->action($webpage->refresh(), [
        'redirect_type' => RedirectTypeEnum::PERMANENT->value,
        'to_webpage_id' => $familyWebpage->id,
    ]);
    expect($redirect->refresh()->to_webpage_id)->toBe($familyWebpage->id)
        ->and($webpage->refresh()->redirect_webpage_id)->toBe($familyWebpage->id);

    Cache::put($pathKey, 0, 3600);
    ReopenWebpage::run($webpage->refresh());
    expect(Cache::has($pathKey))->toBeFalse();
});

test('a closed page with an empty live layout is published when it reopens', function (string $route, bool $hasOldTemplate) {
    [, $product] = createProduct($this->shop);
    $user        = createAdminGuest($this->organisation->group)->getUser();
    $this->actingAs($user);
    $this->website->refresh()->storefront->update(['state' => WebpageStateEnum::LIVE]);

    $webpage  = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $template = \App\Actions\Web\Website\Layouts\FetchUsedProductWebBlock::run($webpage->website);

    if ($hasOldTemplate) {
        $oldTemplate = collect(\App\Enums\Web\WebBlockType\WebBlockTemplateEnum::PRODUCT->templateCodes())->first(fn (string $code) => $code !== $template);
        $webpage->webBlocks()->whereHas('webBlockType', fn ($query) => $query->where('code', $template))->firstOrFail()
            ->update(['web_block_type_id' => \App\Models\Web\WebBlockType::where('code', $oldTemplate)->firstOrFail()->id]);
    } else {
        $webpage->modelHasWebBlocks()->delete();
    }
    $webpage->update(['state' => WebpageStateEnum::CLOSED, 'published_layout' => ['web_blocks' => []]]);
    $webpage->refresh();

    match ($route) {
        'reopen' => ReopenWebpage::run($webpage),
        'update' => \App\Actions\Web\Webpage\UpdateWebpage::make()->action($webpage, ['state_data' => ['state' => WebpageStateEnum::LIVE->value]]),
    };

    $types = collect($webpage->refresh()->published_layout['web_blocks'])->pluck('type');

    expect($webpage->state)->toBe(WebpageStateEnum::LIVE)
        ->and($types->first())->toBe($template)
        ->and($types->filter(fn (string $type) => str_starts_with($type, 'product-')))->toHaveCount(1)
        ->and($webpage->is_dirty)->toBeFalse()
        ->and(\App\Models\Tasks\StaffTask::where('data->kind', \App\Actions\Web\Webpage\AskWebEditorsToReviewWebpage::TASK_KIND)->where('data->shop_id', $webpage->shop_id)->exists())->toBeFalse();
})->with(['reopen', 'update'])->with(['no blocks' => false, 'old template' => true]);

test('reopening a page that has live content leaves its unpublished changes unpublished', function () {
    [, $product] = createProduct($this->shop);
    $webpage     = $product->webpage ?? StoreProductWebpage::make()->action($product);
    PublishWebpage::make()->action($webpage, ['comment' => 'live']);
    $webpage->refresh()->modelHasWebBlocks()->orderByDesc('position')->first()->delete();
    \App\Actions\Web\Webpage\UpdateWebpageContent::run($webpage->refresh());
    $webpage->update(['state' => WebpageStateEnum::CLOSED]);
    $liveSnapshotId = $webpage->refresh()->live_snapshot_id;
    $liveLayout     = $webpage->published_layout;

    ReopenWebpage::run($webpage);

    expect($webpage->refresh()->state)->toBe(WebpageStateEnum::LIVE)
        ->and($webpage->live_snapshot_id)->toBe($liveSnapshotId)
        ->and($webpage->published_layout)->toEqual($liveLayout)
        ->and($webpage->is_dirty)->toBeTrue();
});

test('a collection only under departments gets its canonical url under the department it was attached to first', function () {
    [, $product]     = createProduct($this->shop);
    $firstDepartment = $product->department;

    $secondDepartmentData = ProductCategory::factory()->definition();
    data_set($secondDepartmentData, 'type', ProductCategoryTypeEnum::DEPARTMENT->value);
    $secondDepartment = StoreProductCategory::make()->action($this->shop, $secondDepartmentData);

    $firstDepartmentWebpage = $firstDepartment->webpage ?? StoreProductCategoryWebpage::make()->action($firstDepartment);
    $secondDepartment->webpage ?? StoreProductCategoryWebpage::make()->action($secondDepartment);

    $collection = StoreCollection::make()->action($this->shop, [
        'code' => 'DeptOnly'.uniqid(),
        'name' => 'Collection under departments only',
    ]);
    AttachCollectionToModel::make()->action($firstDepartment, $collection);
    AttachCollectionToModel::make()->action($secondDepartment, $collection);

    $collectionWebpage = $collection->refresh()->webpage ?? StoreCollectionWebpage::make()->handle($collection);

    $canonicalUrl = UpdateWebpageCanonicalUrl::run($collectionWebpage->refresh(), false);

    expect($canonicalUrl)->toEndWith('/'.strtolower($firstDepartmentWebpage->url.'/'.$collectionWebpage->url));
});

function fakeWebVideoStorage(): void
{
    config(['filesystems.disks.catalogue-iris-r2.url' => 'storage.aiku.test']);
    Illuminate\Support\Facades\Storage::fake('catalogue-iris-r2');
}

function instagramReelPost(App\Models\Catalogue\Shop $shop, string $shortcode, string $mediaId): App\Models\CRM\SocialMediaPost
{
    $account = App\Models\CRM\SocialMediaAccount::firstOrCreate(
        ['shop_id' => $shop->id, 'platform' => App\Enums\CRM\SocialMedia\SocialMediaPlatformEnum::INSTAGRAM, 'external_id' => 'ig-'.$shop->id],
        ['group_id' => $shop->group_id, 'organisation_id' => $shop->organisation_id, 'name' => $shop->name]
    );

    return $account->posts()->create([
        'external_id'  => $mediaId,
        'type'         => App\Enums\CRM\SocialMedia\SocialMediaPostTypeEnum::REEL,
        'permalink'    => 'https://www.instagram.com/reel/'.$shortcode.'/',
        'published_at' => now(),
    ]);
}

test('video carousel copies a pasted instagram reel of a synced shop account to the public bucket', function () {
    fakeWebVideoStorage();
    $shortcode = 'Reel'.Illuminate\Support\Str::random(8);
    $mediaId   = (string) random_int(10 ** 15, 10 ** 16);
    instagramReelPost($this->shop, $shortcode, $mediaId);

    Illuminate\Support\Facades\Http::fake([
        'graph.facebook.com/*/'.$mediaId.'*' => Illuminate\Support\Facades\Http::response([
            'id'            => $mediaId,
            'media_type'    => 'VIDEO',
            'permalink'     => 'https://www.instagram.com/reel/'.$shortcode.'/',
            'media_url'     => 'https://scontent.cdninstagram.com/reel.mp4',
            'thumbnail_url' => 'https://scontent.cdninstagram.com/reel.jpg',
        ]),
        'scontent.cdninstagram.com/reel.mp4' => Illuminate\Support\Facades\Http::response('mp4-bytes-'.$shortcode),
        'scontent.cdninstagram.com/reel.jpg' => Illuminate\Support\Facades\Http::response('jpg-bytes-'.$shortcode),
    ]);

    $source = App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($this->shop, 'https://www.instagram.com/reel/'.$shortcode.'/?igsh=abc');

    $videoKey = 'web-videos/'.md5('mp4-bytes-'.$shortcode).'.mp4';
    expect($source['platform'])->toBe('instagram')
        ->and($source['video_url'])->toBe('https://storage.aiku.test/'.$videoKey)
        ->and($source['poster_url'])->toBe('https://storage.aiku.test/web-videos/'.md5('jpg-bytes-'.$shortcode).'.jpg')
        ->and($source['permalink'])->toBe('https://www.instagram.com/reel/'.$shortcode.'/');
    Illuminate\Support\Facades\Storage::disk('catalogue-iris-r2')->assertExists($videoKey);
    Illuminate\Support\Facades\Http::assertSent(fn ($request) => !str_contains($request->url(), 'graph.facebook.com') || (!str_contains($request->url(), 'access_token') && $request->hasHeader('Authorization')));
});

test('video carousel asks for an upload when instagram withholds the reel video', function () {
    fakeWebVideoStorage();
    $shortcode = 'Music'.Illuminate\Support\Str::random(8);
    $mediaId   = (string) random_int(10 ** 15, 10 ** 16);
    instagramReelPost($this->shop, $shortcode, $mediaId);

    Illuminate\Support\Facades\Http::fake([
        'graph.facebook.com/*' => Illuminate\Support\Facades\Http::response(['id' => $mediaId, 'media_type' => 'VIDEO', 'thumbnail_url' => 'https://x/y.jpg']),
    ]);

    expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($this->shop, 'https://www.instagram.com/reel/'.$shortcode.'/'))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'Upload the video file instead');
});

test('video carousel refuses a reel that is on none of our instagram accounts without asking meta for it', function () {
    Illuminate\Support\Facades\Http::fake();
    $shop = $this->shop;
    $shop->update(['settings' => array_merge($shop->settings ?? [], ['meta_social' => null])]);

    expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($shop, 'https://www.instagram.com/reel/NotOurs'.Illuminate\Support\Str::random(6).'/'))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'no Instagram account connected');
    Illuminate\Support\Facades\Http::assertNothingSent();
});

test('video carousel finds an old reel around the date its shortcode encodes', function () {
    fakeWebVideoStorage();
    $shop = $this->shop;
    $shop->update(['settings' => array_merge($shop->settings ?? [], ['meta_social' => ['instagram_account_id' => '17840000000000001', 'access_token' => 'token']])]);

    Illuminate\Support\Facades\Http::fake([
        'graph.facebook.com/*' => fn ($request) => Illuminate\Support\Facades\Http::response(['data' => isset($request->data()['since']) ? [[
            'id'         => '1',
            'media_type' => 'VIDEO',
            'permalink'  => 'https://www.instagram.com/reel/C8W7HjrMfds/',
            'media_url'  => 'https://scontent.cdninstagram.com/old.mp4',
        ]] : []]),
        'scontent.cdninstagram.com/old.mp4' => Illuminate\Support\Facades\Http::response('old-reel'),
    ]);

    $source = App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($shop, 'https://www.instagram.com/reel/C8W7HjrMfds/?utm_source=ig_web_copy_link');

    expect($source['video_url'])->toBe('https://storage.aiku.test/web-videos/'.md5('old-reel').'.mp4');
    Illuminate\Support\Facades\Http::assertSentCount(2);
    Illuminate\Support\Facades\Http::assertSent(fn ($request) => (int) ($request->data()['since'] ?? 0) === Illuminate\Support\Carbon::parse('2024-06-17 13:08:59 UTC')->timestamp
        && (int) $request->data()['until'] === Illuminate\Support\Carbon::parse('2024-07-18 13:08:59 UTC')->timestamp);
});

test('video carousel stops looking for a reel when the lookup time runs out', function () {
    $this->freezeTime();
    $shop = $this->shop;
    $shop->update(['settings' => array_merge($shop->settings ?? [], ['meta_social' => ['instagram_account_id' => '17840000000000001', 'access_token' => 'token']])]);

    Illuminate\Support\Facades\Http::fake(function () {
        $this->travel(4)->seconds();

        return Illuminate\Support\Facades\Http::response(['data' => [], 'paging' => ['cursors' => ['after' => 'next'], 'next' => 'https://graph.facebook.com/next']]);
    });

    expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($shop, 'https://www.instagram.com/reel/C8W7HjrMfdt/'))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'was not found');
    Illuminate\Support\Facades\Http::assertSentCount(3);
});

test('video carousel keeps a tiktok video id for the tiktok player and copies its cover', function () {
    fakeWebVideoStorage();
    Illuminate\Support\Facades\Http::fake([
        'www.tiktok.com/oembed*'      => Illuminate\Support\Facades\Http::response(['thumbnail_url' => 'https://p16.tiktokcdn.com/cover.jpeg']),
        'p16.tiktokcdn.com/cover.jpeg' => Illuminate\Support\Facades\Http::response('tiktok-cover'),
    ]);

    $source = App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($this->shop, 'https://www.tiktok.com/@hophare/video/7301234567890123456?lang=en');

    expect($source)->toMatchArray([
        'platform'   => 'tiktok',
        'tiktok_id'  => '7301234567890123456',
        'video_url'  => null,
        'poster_url' => 'https://storage.aiku.test/web-videos/'.md5('tiktok-cover').'.jpg',
    ]);
});

test('video carousel turns down links that are not an instagram reel or a tiktok video', function () {
    Illuminate\Support\Facades\Http::fake();

    foreach (['https://vm.tiktok.com/ZMabc/', 'https://www.youtube.com/watch?v=x', 'https://evil.test/instagram.com/reel/abc/'] as $url) {
        expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()->handle($this->shop, $url))
            ->toThrow(Illuminate\Validation\ValidationException::class);
    }
    Illuminate\Support\Facades\Http::assertNothingSent();
});

test('video carousel stores an uploaded mp4 once on the public bucket', function () {
    fakeWebVideoStorage();
    $file = UploadedFile::fake()->createWithContent('reel.mp4', 'uploaded-'.Illuminate\Support\Str::random(8));

    $first  = App\Actions\Web\ModelHasWebBlocks\UploadVideoToModelHasWebBlocks::make()->handle($file);
    $second = App\Actions\Web\ModelHasWebBlocks\UploadVideoToModelHasWebBlocks::make()->handle($file);

    expect($first['platform'])->toBe('upload')
        ->and($first['video_url'])->toStartWith('https://storage.aiku.test/web-videos/')
        ->and($first['video_url'])->toEndWith('.mp4')
        ->and($second['video_url'])->toBe($first['video_url'])
        ->and(Illuminate\Support\Facades\Storage::disk('catalogue-iris-r2')->allFiles('web-videos'))->toHaveCount(1);
});

test('video carousel upload and link routes carry the web block they belong to', function () {
    foreach (['videos.store' => '/videos', 'social_videos.store' => '/social-videos'] as $name => $path) {
        expect(route('grp.models.model_has_web_block.'.$name, ['modelHasWebBlocks' => 4978], false))
            ->toBe('/models/model-has-web-block/4978'.$path);
    }
});

test('video carousel never matches a pasted instagram link to another post through a wildcard or partial shortcode', function () {
    Illuminate\Support\Facades\Http::fake();
    instagramReelPost($this->shop, 'Wild'.Illuminate\Support\Str::random(8), (string) random_int(10 ** 15, 10 ** 16));
    $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['meta_social' => null])]);

    foreach (['https://www.instagram.com/reel/________/', 'https://www.instagram.com/reel/%%%%%%%%/', 'https://www.instagram.com/reel/p/', 'https://www.instagram.com/reel/Wild/'] as $url) {
        expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()->handle($this->shop, $url))
            ->toThrow(Illuminate\Validation\ValidationException::class);
    }
    Illuminate\Support\Facades\Http::assertNothingSent();
});

test('video carousel refuses an instagram post that is not a video', function () {
    fakeWebVideoStorage();
    $shortcode = 'Image'.Illuminate\Support\Str::random(8);
    $mediaId   = (string) random_int(10 ** 15, 10 ** 16);
    instagramReelPost($this->shop, $shortcode, $mediaId);

    Illuminate\Support\Facades\Http::fake([
        'graph.facebook.com/*' => Illuminate\Support\Facades\Http::response(['id' => $mediaId, 'media_type' => 'IMAGE', 'media_url' => 'https://scontent.cdninstagram.com/photo.jpg']),
    ]);

    expect(fn () => App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks::make()
        ->handle($this->shop, 'https://www.instagram.com/p/'.$shortcode.'/'))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'not a video');
    expect(Illuminate\Support\Facades\Storage::disk('catalogue-iris-r2')->allFiles('web-videos'))->toBeEmpty();
});

function copyIrisProduct(App\Models\Catalogue\Product $product, string $code, array $attributes = []): App\Models\Catalogue\Product
{
    $copy = $product->replicate(['asset_id', 'current_historic_asset_id', 'source_id', 'webpage_id', 'url', 'master_product_id'])->forceFill([
        'code'               => $code,
        'slug'               => strtolower($code).'-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)),
        'name'               => 'Name '.$code,
        'is_for_sale'        => true,
        'is_golden_product'  => false,
        'index_under_family' => null,
        ...$attributes,
    ]);
    $copy->saveQuietly();

    return $copy;
}

function copyIrisWebpage(Webpage $webpage, string $url, array $attributes = []): Webpage
{
    $copy = $webpage->replicate(['source_id', 'live_snapshot_id', 'unpublished_snapshot_id'])->forceFill([
        'code'          => $url,
        'slug'          => $url.'-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)),
        'url'           => $url,
        'canonical_url' => 'https://www.example.test/'.$url,
        'state'         => WebpageStateEnum::LIVE,
        ...$attributes,
    ]);
    $copy->saveQuietly();

    return $copy;
}

function failingOnMissingAttributes(Closure $callback): mixed
{
    Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes();
    try {
        return $callback();
    } finally {
        Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(false);
    }
}

function countingQueries(Closure $callback, string $containing = ''): array
{
    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();
    $result  = $callback();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, $containing));
    DB::connection()->disableQueryLog();

    return [$result, $queries->values()->all()];
}

test('family marketing images come from the family first and the department only fills the gaps, as in one single sorted query', function () {
    [, $product] = createProduct($this->shop);
    $family     = $product->family;
    $department = $family->department;
    DB::table('products')->where('shop_id', $this->shop->id)->update(['is_for_sale' => false]);

    $otherFamily = StoreProductCategory::make()->action($department, array_merge(ProductCategory::factory()->definition(), ['type' => ProductCategoryTypeEnum::FAMILY->value]));

    $gallery = fn (string $name) => ['main' => ['gallery' => ['original' => $name, 'avif' => $name.'.avif', 'webp' => $name.'.webp']]];
    $add     = fn (string $code, ?int $familyId, array $attributes = []) => copyIrisProduct($product, $code, [
        'family_id'     => $familyId,
        'department_id' => $department->id,
        'web_images'    => $gallery($code),
        ...$attributes,
    ]);

    $images = fn (ProductCategory $family) => App\Http\Resources\Web\WebBlockFamilyResource::getTabsData($family)['marketing_images'];
    $before = fn (ProductCategory $family) => App\Models\Catalogue\Product::where(function ($query) use ($family) {
        $query->where('family_id', $family->id);
        if ($family->department_id) {
            $query->orWhere('department_id', $family->department_id);
        }
    })
        ->where('is_for_sale', true)
        ->where('state', '!=', App\Enums\Catalogue\Product\ProductStateEnum::DISCONTINUED->value)
        ->whereNotNull('web_images->main->gallery')
        ->orderByRaw('family_id = ? desc', [$family->id])
        ->orderByDesc('is_golden_product')
        ->orderBy('id')
        ->limit(5)
        ->pluck('web_images')
        ->map(fn (?array $webImages) => Arr::only(Arr::get($webImages, 'main.gallery') ?? [], ['avif', 'avif_2x', 'original', 'original_2x']))
        ->filter()
        ->values()
        ->all();

    $add('DEP1', $otherFamily->id);
    $add('DEP2', $otherFamily->id);
    $add('DEP3', $otherFamily->id);
    $add('DEPGOLD', $otherFamily->id, ['is_golden_product' => true]);
    $add('DEPOFF', $otherFamily->id, ['is_for_sale' => false, 'is_golden_product' => true]);
    $add('DEPBARE', $otherFamily->id, ['web_images' => ['main' => []], 'is_golden_product' => true]);

    expect(array_column($images($family), 'original'))->toBe(['DEPGOLD', 'DEP1', 'DEP2', 'DEP3'])
        ->and($images($family))->toBe($before($family));

    $add('FAM1', $family->id);
    $add('FAMEMPTY', $family->id, ['web_images' => ['main' => ['gallery' => []]]]);
    $add('FAMGOLD', $family->id, ['is_golden_product' => true]);

    [$filled, $queries] = countingQueries(fn () => $images($family), 'is_golden_product');
    expect(array_column($filled, 'original'))->toBe(['FAMGOLD', 'FAM1', 'DEPGOLD', 'DEP1'])
        ->and($filled)->toBe($before($family))
        ->and($filled[0])->toEqual(['original' => 'FAMGOLD', 'avif' => 'FAMGOLD.avif'])
        ->and($queries)->toHaveCount(2);

    $withoutDepartment = (clone $family)->forceFill(['department_id' => null]);
    expect(array_column($images($withoutDepartment), 'original'))->toBe(['FAMGOLD', 'FAM1'])
        ->and($images($withoutDepartment))->toBe($before($withoutDepartment));

    $loose = $add('LOOSE', null);
    expect(array_column($images($family), 'original'))->toBe(['FAMGOLD', 'FAM1', 'DEPGOLD', 'DEP1']);
    DB::table('products')->where('id', $loose->id)->update(['is_golden_product' => true]);
    DB::table('products')->where('code', 'DEPGOLD')->update(['is_golden_product' => false]);
    expect(array_column($images($family), 'original'))->toBe(['FAMGOLD', 'FAM1', 'LOOSE', 'DEP1']);
    $loose->forceDelete();

    $add('FAM2', $family->id);
    $add('FAM3', $family->id);
    $add('FAM4', $family->id);

    [$ownOnly, $queries] = countingQueries(fn () => $images($family), 'is_golden_product');
    expect(array_column($ownOnly, 'original'))->toBe(['FAMGOLD', 'FAM1', 'FAM2', 'FAM3'])
        ->and($ownOnly)->toBe($before($family))
        ->and($queries)->toHaveCount(1);
});

test('previous and next product links are the same as when the whole family is loaded, in the shop language and in another one', function () {
    [, $product] = createProduct($this->shop);
    DB::table('products')->where('shop_id', $this->shop->id)->update(['is_for_sale' => false]);
    $template  = StoreProductWebpage::make()->action($product);
    $otherCode = $this->shop->language->code === 'de' ? 'fr' : 'de';

    $add = function (string $code, int $index, array $attributes = [], ?array $webpageAttributes = []) use ($product, $template) {
        $copy = copyIrisProduct($product, $code, ['index_under_family' => $index, ...$attributes]);
        if ($webpageAttributes !== null) {
            copyIrisWebpage($template, strtolower($code), ['model_type' => 'Product', 'model_id' => $copy->id, ...$webpageAttributes]);
        }

        return $copy;
    };

    $products = [
        $add('NAVC', 1, ['name_i8n' => [$otherCode => 'Dritter']]),
        $add('NAVB', 2, ['name_i8n' => []]),
        $add('NAVCLOSED', 3, [], ['state' => WebpageStateEnum::CLOSED]),
        $add('NAVNOURL', 4, [], ['canonical_url' => null]),
        $add('NAVNOPAGE', 5, [], null),
        $add('NAVA', 6, ['name_i8n' => [$otherCode => 'Erster']]),
        $add('NAVOFF', 7, ['is_for_sale' => false]),
        $add('NAVD', 8),
    ];

    $before = function (Webpage $webpage): ?array {
        $siblings = App\Models\Catalogue\Product::where('family_id', $webpage->model->family_id)
            ->where(fn ($query) => $query->whereNull('variant_id')->orWhere('is_variant_leader', true))
            ->where(fn ($query) => $query->where('is_for_sale', true)->orWhere('is_variant_leader', true))
            ->orderBy('index_under_family')
            ->orderBy('code')
            ->get()
            ->map(fn ($sibling) => [
                'id'      => $sibling->id,
                'webpage' => Webpage::where('model_type', 'Product')->where('model_id', $sibling->id)->where('website_id', $webpage->website_id)->where('state', WebpageStateEnum::LIVE)->first(),
                'label'   => App\Helpers\WebsiteLanguage::text($sibling, 'name'),
            ])
            ->filter(fn (array $sibling) => $sibling['webpage'] && ($sibling['webpage']->canonical_url || $sibling['id'] === $webpage->model_id))
            ->values();

        $current = $siblings->search(fn (array $sibling) => $sibling['id'] === $webpage->model_id);
        if ($current === false) {
            return null;
        }
        $link = fn (?array $sibling) => $sibling ? ['label' => $sibling['label'], 'url' => $sibling['webpage']->canonical_url] : null;

        return ['previous' => $link($siblings->get($current - 1)), 'next' => $link($siblings->get($current + 1))];
    };

    $navigation = fn (Webpage $webpage) => failingOnMissingAttributes(fn () => ShowIrisWebpage::make()->getIrisProductNavigation($webpage));
    $webpages   = Webpage::where('model_type', 'Product')->whereIn('model_id', collect($products)->pluck('id'))->get();

    foreach ([null, $otherCode] as $locale) {
        if ($locale) {
            App\Helpers\WebsiteLanguage::set($this->shop, $locale);
        }
        foreach ($webpages as $webpage) {
            expect($navigation($webpage))->toBe($before($webpage));
        }
    }

    $middle = $webpages->firstWhere('url', 'navb');
    [$translated, $queries] = countingQueries(fn () => $navigation($middle->fresh()));
    expect($translated)->toBe([
        'previous' => ['label' => 'Dritter', 'url' => 'https://www.example.test/navc'],
        'next'     => ['label' => 'Erster', 'url' => 'https://www.example.test/nava'],
    ])->and($queries)->toHaveCount(4);

    request()->attributes->remove('website_translation_locale');
    expect($navigation($middle)['previous']['label'])->toBe('Name NAVC');
});

test('breadcrumbs find each parent page as before, reading a live one once', function () {
    [, $product] = createProduct($this->shop);
    $webpage = StoreProductWebpage::make()->action($product);
    $webpage->update(['state' => WebpageStateEnum::LIVE]);
    $webpage = $webpage->fresh();

    $live   = copyIrisWebpage($webpage, 'live-parent', ['model_type' => null, 'model_id' => null, 'title' => 'Live parent']);
    $closed = copyIrisWebpage($webpage, 'closed-parent', ['model_type' => null, 'model_id' => null, 'state' => WebpageStateEnum::CLOSED]);
    $gone   = copyIrisWebpage($webpage, 'gone-parent', ['model_type' => null, 'model_id' => null]);
    $gone->deleteQuietly();

    $redirect = fn (string $path, int $webpageId) => DB::table('redirects')->insert([
        'group_id'        => $webpage->group_id,
        'organisation_id' => $webpage->organisation_id,
        'shop_id'         => $webpage->shop_id,
        'website_id'      => $webpage->website_id,
        'type'            => RedirectTypeEnum::PERMANENT->value,
        'from_path'       => $path,
        'from_url'        => 'https://www.example.test/'.$path,
        'to_webpage_id'   => $webpageId,
    ]);
    $redirect('old-parent', $live->id);
    $redirect('Old-Case', $live->id);
    $redirect('to-self', $webpage->id);
    $redirect('to-closed', $closed->id);
    $redirect('to-gone', $gone->id);

    $before = function (string $path) use ($webpage): ?int {
        $id = ShowIrisWebpage::make()->getWebpageID($webpage->website, $path);

        return $id == $webpage->id ? null : Webpage::find($id)?->id;
    };

    $paths = ['live-parent', 'LIVE-Parent', 'closed-parent', 'gone-parent', 'old-parent', 'Old-Case', 'old-case', 'to-self', 'to-closed', 'to-gone', 'no-such-page', $webpage->url];
    $found = array_map(fn (string $path) => ShowIrisWebpage::make()->getPathWebpage($webpage, $path)?->id, $paths);

    expect($found)->toBe(array_map($before, $paths))
        ->and($found)->toBe([$live->id, $live->id, null, null, $live->id, $live->id, null, null, $closed->id, null, null, null])
        ->and(ShowIrisWebpage::make()->getPathWebpage($webpage, 'live-parent')->getAttributes())->toEqual(Webpage::find($live->id)->getAttributes());

    [$breadcrumbs, $queries] = countingQueries(fn () => failingOnMissingAttributes(fn () => ShowIrisWebpage::make()->getIrisBreadcrumbs($webpage, ['live-parent', 'no-such-page'])), 'from "webpages"');
    expect(array_column(array_column($breadcrumbs, 'simple'), 'url'))->toBe(['/', $live->canonical_url, $webpage->canonical_url])
        ->and($queries)->toHaveCount(2);
});

test('short image links use the same homepage address when only its address is read', function (string $environment, bool $hasStorefront) {
    config(['img-proxy.base_url' => 'https://media.example.test']);
    $this->website->update(['settings' => array_merge($this->website->settings ?? [], ['short_image_urls' => true])]);
    $this->website->storefront->update(['canonical_url' => 'https://www.home-address.test']);
    if (!$hasStorefront) {
        DB::table('websites')->where('id', $this->website->id)->update(['storefront_id' => null]);
    }

    $encodedId = new Tuupola\Base32(['characters' => Tuupola\Base32::CROCKFORD, 'padding' => false, 'crockford' => true])->encode('0000000123');
    $source    = rtrim(strtr(base64_encode('s3://media/'.substr($encodedId, -2).'/'.substr($encodedId, -4, 2).'/'.$encodedId.'/photo.jpg'), '+/', '-_'), '=');
    $data      = ['picture' => 'https://media.example.test/signature/rs::300:300::/'.$source.'.avif'];

    app()->detectEnvironment(fn () => $environment);
    try {
        $website  = App\Models\Web\Website::find($this->website->id);
        $homepage = $website->storefront?->getCanonicalUrl() ?? $website->getUrl();
        $expected = App\Actions\Helpers\Images\ShortenWebsiteImageUrls::run($data, $website, ShowIrisWebpage::make()->getEnvironmentUrl($homepage));

        $shortened = failingOnMissingAttributes(fn () => (new ReflectionMethod(ShowIrisWebpage::class, 'withShortImageUrls'))
            ->invoke(ShowIrisWebpage::make(), $data, App\Models\Web\Website::find($this->website->id)));
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect($shortened)->toBe($expected)->not->toBe($data);
    if ($environment === 'testing' && $hasStorefront) {
        expect($shortened['picture'])->toStartWith('https://www.home-address.test/i/');
    }
})->with([
    'homepage'                  => ['testing', true],
    'homepage on a local copy'  => ['local', true],
    'website without homepage'  => ['testing', false],
]);

test('catalogue product rows are the same with their webpages read together', function () {
    [, $product] = createProduct($this->shop);
    DB::table('products')->where('shop_id', $this->shop->id)->update(['is_for_sale' => false]);
    $template = StoreProductWebpage::make()->action($product);

    foreach (['CATA', 'CATB', 'CATC'] as $code) {
        $copy = copyIrisProduct($product, $code);
        copyIrisWebpage($template, strtolower($code), ['model_type' => 'Product', 'model_id' => $copy->id]);
    }
    $collidingFamilyPage = copyIrisWebpage($template, 'not-a-product', ['model_type' => 'ProductCategory', 'model_id' => $copy->id]);
    $deletedOnly         = copyIrisProduct($product, 'CATD');
    copyIrisWebpage($template, 'catd', ['model_type' => 'Product', 'model_id' => $deletedOnly->id])->deleteQuietly();

    $request = Lorisleiva\Actions\ActionRequest::createFrom(request());
    $request->merge(['website' => $this->website]);
    $list = fn () => App\Actions\Iris\Catalogue\IndexIrisCatalogue::make()->initialisation($request)->handle([
        'scope'      => 'product',
        'parent'     => 'family',
        'parent_key' => $product->family_id,
    ]);
    $rows = fn ($products) => json_decode(json_encode(App\Http\Resources\Catalogue\ProductsResource::collection($products)->resolve()), true);

    $products = $list();
    $urls     = failingOnMissingAttributes(fn () => collect($products->items())->mapWithKeys(fn ($item) => [$item->code => $item->webpage?->canonical_url])->sortKeys()->all());
    expect($urls)->toBe([
        'CATA' => 'https://www.example.test/cata',
        'CATB' => 'https://www.example.test/catb',
        'CATC' => 'https://www.example.test/catc',
        'CATD' => null,
    ])->and($collidingFamilyPage->canonical_url)->not->toBe($urls['CATC'])
        ->and(collect($products->toArray()['data'])->filter(fn (array $row) => array_key_exists('webpage', $row)))->toBeEmpty();

    [$together, $queriesTogether] = countingQueries(fn () => $rows($products), 'from "webpages"');
    collect($products->items())->each(fn ($item) => $item->unsetRelation('webpage'));
    [$oneByOne, $queriesOneByOne] = countingQueries(fn () => $rows($products), 'from "webpages"');

    expect($together)->toBe($oneByOne)->toHaveCount(4)
        ->and($queriesTogether)->toBeEmpty()
        ->and(count($queriesOneByOne))->toBeGreaterThanOrEqual(4);
});
