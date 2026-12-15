<?php

/*
 * Author: Yudhistira Arya
 * Created: Tue, 15 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\StaticWebsite\UI;

use App\Actions\OrgAction;
use App\Models\Web\StaticWebsite;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The settings of an info website, for the group's webmasters.
 */
class EditStaticWebsite extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo('group-webmaster.edit');
    }

    public function asController(StaticWebsite $staticWebsite, ActionRequest $request): StaticWebsite
    {
        $this->initialisationFromGroup(group(), $request);
        abort_unless($staticWebsite->group_id === $this->group->id, 404);

        return $staticWebsite;
    }

    public function htmlResponse(StaticWebsite $staticWebsite, ActionRequest $request): Response
    {
        $hasOwnToken = filled(data_get($staticWebsite->settings, 'instagram.access_token'));

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('Edit info website'),
                'breadcrumbs' => ShowStaticWebsite::make()->getBreadcrumbs($staticWebsite, [
                    'route' => ['name' => 'grp.marketing.info_websites.edit', 'parameters' => [$staticWebsite->slug]],
                    'label' => __('Edit'),
                ]),
                'pageHead'    => [
                    'title'   => $staticWebsite->name,
                    'model'   => __('Info website'),
                    'icon'    => ['icon' => 'fal fa-globe', 'title' => __('Info website')],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => ['name' => 'grp.marketing.info_websites.show', 'parameters' => [$staticWebsite->slug]],
                        ],
                    ],
                ],
                'formData'    => [
                    'blueprint' => [
                        [
                            'label'       => __('Instagram'),
                            'title'       => __('Instagram'),
                            'icon'        => 'fa-brands fa-instagram',
                            'information' => __('The brand\'s Instagram account, whose reels the video carousels of this website can show.'),
                            'fields'      => [
                                'instagram_account_id'   => [
                                    'type'        => 'input',
                                    'label'       => __('Instagram account ID'),
                                    'placeholder' => __('The Instagram professional account ID, digits only'),
                                    'information' => __('Clearing it also forgets the access token.'),
                                    'value'       => (string) data_get($staticWebsite->settings, 'instagram.account_id', ''),
                                ],
                                'instagram_access_token' => [
                                    'type'        => 'purePassword',
                                    'label'       => __('Access token'),
                                    'placeholder' => $hasOwnToken ? __('Saved; type a new one to replace it') : __('Leave empty to use the Meta token of the installation'),
                                    'information' => __('A Meta token that can read this Instagram account; it is stored encrypted.'),
                                    'value'       => '',
                                ],
                            ],
                        ],
                    ],
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.static_website.update',
                            'parameters' => [$staticWebsite->id],
                        ],
                    ],
                ],
            ]
        );
    }
}
