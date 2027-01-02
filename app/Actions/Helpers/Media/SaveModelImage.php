<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Jun 2024 13:34:03 Central European Summer Time, Plane Abu Dhabi - Kuala Lumpur
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Media;

use App\Actions\Catalogue\Collection\UpdateCollectionWebImages;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategoryWebImages;
use App\Models\Billables\Packaging;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffTeamReferendumOption;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use App\Models\Helpers\Brand;
use App\Models\Helpers\Tag;
use App\Models\HumanResources\Employee;
use App\Models\Masters\Competitor;
use App\Models\Masters\CompetitorPriceCheck;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterProductCategory;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Guest;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Web\AnnouncementTemplate;
use App\Models\Web\ModelHasContent;
use App\Models\Web\WebBlockType;
use App\Models\Web\Webpage;
use App\Models\GoodsIn\UnidentifiedReturn;
use App\Models\SupplyChain\SupplierPortalProfile;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use stdClass;

class SaveModelImage
{
    use AsAction;

    public function handle(
        User|WebUser|Agent|Supplier|Employee|Guest|Customer|Group|Organisation|Shop|WebBlockType|MasterProductCategory|MasterCollection|ProductCategory|Webpage|Collection|ModelHasContent|Tag|Brand|AnnouncementTemplate|Packaging|UnidentifiedReturn|SupplierPortalProfile|Competitor|CompetitorPriceCheck|StaffConversation|StaffTeamReferendumOption $model,
        array $imageData,
        string $scope = 'image',
        string $foreignKeyMedia = 'image_id'
    ): User|WebUser|Agent|Supplier|Employee|Guest|Customer|Group|Organisation|Shop|WebBlockType|MasterProductCategory|MasterCollection|ProductCategory|Webpage|Collection|ModelHasContent|Tag|Brand|AnnouncementTemplate|Packaging|UnidentifiedReturn|SupplierPortalProfile|Competitor|CompetitorPriceCheck|StaffConversation|StaffTeamReferendumOption {
        $oldImage = $model->image;

        $checksum = md5_file($imageData['path']);

        if ($oldImage && $oldImage->checksum == $checksum) {
            return $model;
        }

        data_set($imageData, 'checksum', $checksum);

        /**
         * A person's own photograph is not stock the rest of the group may pick from: the image
         * galleries list every media in the group whose collection is `image`, so a staff avatar
         * kept there is offered to whoever is building a web page. Personal portraits get their
         * own collection, and so does a competitor's homepage screenshot; a shop logo stays where
         * marketing can reach it.
         */
        $collection = match (true) {
            $model instanceof User,
            $model instanceof WebUser,
            $model instanceof Employee,
            $model instanceof Guest => 'avatar',
            $model instanceof Competitor,
            $model instanceof CompetitorPriceCheck => 'competitor',
            $model instanceof StaffConversation, $model instanceof StaffTeamReferendumOption => 'verba_crest',
            default => 'image',
        };

        $media = StoreMediaFromFile::run($model, $imageData, $collection);

        if ($oldImage && $oldImage->id == $media->id) {
            return $model;
        }

        $group_id        = $model->group_id;
        $organisation_id = $model->organisation_id;
        if ($model instanceof Group) {
            $group_id = $model->id;
        }
        if ($model instanceof Organisation) {
            $organisation_id = $model->id;
        }


        if ($media) {
            $model->updateQuietly([$foreignKeyMedia => $media->id]);


            $model->images()->sync(
                [
                    $media->id => [
                        'group_id'        => $group_id,
                        'organisation_id' => $organisation_id,
                        'scope'           => $scope,
                        'data'            => json_encode(new stdClass())
                    ]
                ]
            );
            $model->refresh();
            if ($model instanceof ProductCategory) {
                UpdateProductCategoryWebImages::run($model);
            } elseif ($model instanceof Collection) {
                UpdateCollectionWebImages::run($model);
            }


            if ($oldImage && DB::table('model_has_media')->where('media_id', $oldImage->id)->doesntExist()) {
                $oldImage->delete();
            }
        }

        return $model;
    }

}
