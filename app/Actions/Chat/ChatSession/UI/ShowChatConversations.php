<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:08:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession\UI;

use App\Actions\Chat\ChatSession\IndexChatConversations;
use App\Actions\OrgAction;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\UI\WithInertia;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Http\Resources\CRM\Livechat\ChatSessionResource;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use App\Actions\Chat\WithChatAgentAuthorisation;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowChatConversations extends OrgAction
{
    use WithChatAgentAuthorisation;

    use AsAction;
    use WithInertia;

    public function authorize(ActionRequest $request): bool
    {
        return $this->userCanWorkChatOnOrganisation($request->user(), $this->organisation)
            || $this->userSupervisesChatOnOrganisation($request->user(), $this->organisation);
    }

    public function handle(Organisation $organisation): Organisation
    {
        return $organisation;
    }

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation);
    }

    public function htmlResponse(Organisation $organisation, ActionRequest $request): Response
    {
        $chatSessions = IndexChatConversations::make()->handle($organisation);

        $exportRoute = $this->userSupervisesChatOnOrganisation($request->user(), $organisation)
            ? [
                'name'       => 'grp.org.chat.conversations.export',
                'parameters' => $request->route()->originalParameters(),
            ]
            : null;

        return Inertia::render(
            'Org/Chat/Conversations',
            [
                'breadcrumbs' => $this->getBreadcrumbs($request->route()->getName(), $request->route()->originalParameters()),
                'title'       => __('Conversations'),
                'pageHead'    => [
                    'title'   => __('Conversations'),
                    'icon'    => [
                        'icon'  => ['fal', 'fa-comments'],
                        'title' => __('Conversations'),
                    ],
                    'actions' => $exportRoute ? [
                        [
                            'type'  => 'button',
                            'style' => 'secondary',
                            'label' => __('Export Data'),
                            'icon'  => ['fal', 'fa-file-download'],
                            'route' => $exportRoute,
                        ],
                    ] : [],
                ],
                'exportRoute' => $exportRoute,
                'exportOptions' => $exportRoute ? self::exportOptions() : null,
                'shops' => $organisation->shops()
                    ->orderBy('name')
                    ->where('state', ShopStateEnum::OPEN)
                    ->get()
                    ->map(fn ($shop) => [
                        'id'   => $shop->id,
                        'name' => $shop->name,
                        'code' => $shop->code,
                    ]),
                'data' => ChatSessionResource::collection($chatSessions),
            ]
        )->table(IndexChatConversations::make()->tableStructure());
    }

    /**
     * @return array<string, array<int, array{label: string, value: string|null, description?: string}>>
     */
    public static function exportOptions(): array
    {
        return [
            'shops'      => [
                ['label' => __('All shops'), 'value' => null],
            ],
            'statuses'   => [
                ['label' => __('Closed only (recommended)'), 'value' => 'closed'],
                ['label' => __('All statuses'), 'value' => ''],
            ],
            'sentiments' => [
                ['label' => __('All sentiments'), 'value' => null],
                ['label' => __('Positive only'), 'value' => 'positive'],
                ['label' => __('Neutral only'), 'value' => 'neutral'],
                ['label' => __('Negative only'), 'value' => 'negative'],
            ],
            'formats'    => [
                ['label' => 'CSV', 'value' => 'csv', 'description' => __('Spreadsheet')],
                ['label' => 'JSONL', 'value' => 'jsonl', 'description' => __('OpenAI / Fine-tuning')],
            ],
        ];
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return array_merge(
            ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-comments',
                        'route' => [
                            'name'       => 'grp.org.chat.conversations.show',
                            'parameters' => $routeParameters,
                        ],
                        'label' => __('Conversations'),
                    ],
                ],
            ]
        );
    }
}
