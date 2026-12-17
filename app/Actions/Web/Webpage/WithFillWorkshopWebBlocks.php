<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 13 Jun 2025 15:31:13 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Web\WebBlock\Iris\GetIrisAutoBanner;
use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteFeaturedLines;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Actions\Web\WebBlock\Workshop\GetBlockSubDepartment;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockCollection;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockFamiliesOverview;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockSubDepartments;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockFamilies;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockFamilyDescription;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockSeeAlso;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockRecommendationsCRB;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockBlog;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockBlogCategories;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockBlogList;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockDepartmentDescription;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockRecommendationsFromMaster;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockRecommendationsProductCategoriesFromMaster;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockInternalRecommendations;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockProduct;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockProducts;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockFamiliesFour;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockSubDepartmentsThree;
use App\Actions\Web\WebBlock\Workshop\GetFaqDepartment;
use App\Actions\Web\WebBlock\Workshop\GetTopFamilies;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockAppointment;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockForgotPassword;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockLogin;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockRegister;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockRegisterDashboard;
use Illuminate\Support\Arr;

trait WithFillWorkshopWebBlocks
{
    public function fillWebBlock($webpage, $parsedWebBlocks, $key, $webBlock, bool $isIris = true)
    {
        $webBlockType = Arr::get($webBlock, 'type');


        if (in_array($webBlockType, ['department-description-1', 'department-description-2', 'department-description-3'])) {
            $departmentData = GetWebBlockDepartmentDescription::run($webpage, $webBlock);
            if ($departmentData) {
                $parsedWebBlocks[$key] = $departmentData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } elseif ($webBlockType == 'sub-department-description-1') {
            $parsedWebBlocks[$key] = GetBlockSubDepartment::run($webpage, $webBlock);
        } elseif ($webBlockType == 'collection-description-1') {
            $parsedWebBlocks[$key] = GetWebBlockCollection::run($webpage, $webBlock);
        } elseif (str_starts_with($webBlockType, 'families-') && str_ends_with($webBlockType, '-overview')) {
            $parsedWebBlocks[$key] = GetWebBlockFamiliesOverview::run($webpage, $webBlock);
        } elseif ($webBlockType == 'sub-departments-3') {
            $webBlockData = GetWebBlockSubDepartmentsThree::run($webpage, $webBlock);
            if ($webBlockData) {
                $parsedWebBlocks[$key] = $webBlockData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } elseif (str_contains($webBlockType, 'sub-departments-')) {
            $parsedWebBlocks[$key] = GetWebBlockSubDepartments::run($webpage, $webBlock);
        } elseif ($webBlockType == 'families-4') {
            $webBlockData = GetWebBlockFamiliesFour::run($webpage, $webBlock);
            if ($webBlockData) {
                $parsedWebBlocks[$key] = $webBlockData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } elseif (str_contains($webBlockType, 'families-')) {
            $parsedWebBlocks[$key] = GetWebBlockFamilies::run($webpage, $webBlock);
        } elseif (str_contains($webBlockType, 'products-')) {
            $parsedWebBlocks[$key] = GetWebBlockProducts::run($webpage, $webBlock);
        } elseif ($webBlockType == 'family-1') {
            $parsedWebBlocks[$key] = GetWebBlockFamilyDescription::run($webpage, $webBlock);
        } elseif (in_array($webBlockType, ['family-2', 'family-2-extra-description', 'family-3', 'family-3-extra-description'])) {
            $parsedWebBlocks[$key] = GetWebBlockFamilyDescription::run($webpage, $webBlock);
        } elseif (str_starts_with($webBlockType, 'product-')) {
            $parsedWebBlocks[$key] = GetWebBlockProduct::run($webpage, $webBlock, $isIris);
        } elseif ($webBlockType == 'see-also-1') {
            $parsedWebBlocks[$key] = GetWebBlockSeeAlso::run($webpage, $webBlock);
        } elseif ($webBlockType == 'blog') {
            $parsedWebBlocks[$key] = GetWebBlockBlog::run($webpage, $webBlock);
        } elseif ($webBlockType == 'blog-list') {
            $parsedWebBlocks[$key] = GetWebBlockBlogList::run($webpage, $webBlock);
        } elseif ($webBlockType == 'blog-categories') {
            $parsedWebBlocks[$key] = GetWebBlockBlogCategories::run($webpage, $webBlock);
        } elseif ($webBlockType == 'appointment-1') {
            $parsedWebBlocks[$key] = GetWebBlockAppointment::run($webpage, $webBlock);
        } elseif ($webBlockType == 'login') {
            $parsedWebBlocks[$key] = GetWebBlockLogin::run($webpage, $webBlock);
        } elseif ($webBlockType == 'register') {
            $parsedWebBlocks[$key] = GetWebBlockRegister::run($webpage, $webBlock);
        } elseif (in_array($webBlockType, ['register-dashboard', 'register-dashboard-2'])) {
            $parsedWebBlocks[$key] = GetWebBlockRegisterDashboard::run($webpage, $webBlock);
        } elseif ($webBlockType == 'forgot-password') {
            $parsedWebBlocks[$key] = GetWebBlockForgotPassword::run($webpage, $webBlock);
        } elseif ($webBlockType == 'recommendation-customer-recently-bought-1') {
            $parsedWebBlocks[$key] = GetWebBlockRecommendationsCRB::run($webpage, $webBlock);
        } elseif ($webBlockType == 'recommendation-from-master') {
            $parsedWebBlocks[$key] = GetWebBlockRecommendationsFromMaster::run($webpage, $webBlock);
        } elseif ($webBlockType == 'recommendation-product-category-from-master') {
            $webBlockData = GetWebBlockRecommendationsProductCategoriesFromMaster::run($webpage, $webBlock);
            if ($webBlockData) {
                $parsedWebBlocks[$key] = $webBlockData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } elseif (in_array($webBlockType, ['luigi-last-seen-1', 'luigi-item-alternatives-1'])) {
            $parsedWebBlocks[$key] = GetWebBlockInternalRecommendations::run($webpage, $webBlock);
        } elseif ($webBlockType == 'faq-department') {
            $webBlockData = GetFaqDepartment::run($webpage, $webBlock);
            if ($webBlockData) {
                $parsedWebBlocks[$key] = $webBlockData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } elseif ($webBlockType == GetIrisAutoBanner::TYPE) {
            data_set($webBlock, 'web_block.layout.data.fieldValue.lines', GetWebsiteFeaturedLines::run($webpage->website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT));
            $parsedWebBlocks[$key] = $webBlock;
        } elseif ($webBlockType == 'top-families') {
            $webBlockData = GetTopFamilies::run($webpage, $webBlock);
            if ($webBlockData) {
                $parsedWebBlocks[$key] = $webBlockData;
            } else {
                unset($parsedWebBlocks[$key]);
            }
        } else {
            $parsedWebBlocks[$key] = $webBlock;
        }

        return $parsedWebBlocks;
    }
}
