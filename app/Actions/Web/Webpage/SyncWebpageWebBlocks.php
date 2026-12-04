<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Web\ModelHasWebBlocks\DeleteModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\StoreModelHasWebBlock;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Makes the draft blocks of a page match a list, through the workshop's own actions: blocks missing from the list are
 * deleted, entries without a block on the page are created from their layout (taking the pictures of the web block
 * they came from), the rest get their layout and visibility, and every block takes its place in the list.
 */
class SyncWebpageWebBlocks
{
    use AsAction;

    /**
     * Every block of the page in order, in the shape handle() takes.
     *
     * @return array<int, array{id: int, web_block_id: int, web_block_type_id: int, type: string, show: bool, show_logged_in: bool, show_logged_out: bool, layout: array}>
     */
    public static function state(Webpage $webpage): array
    {
        return $webpage->modelHasWebBlocks()->with('webBlock.webBlockType')->orderBy('position')->orderBy('id')->get()
            ->map(fn (ModelHasWebBlocks $block) => [
                'id'                => $block->id,
                'web_block_id'      => $block->web_block_id,
                'web_block_type_id' => $block->webBlock->web_block_type_id,
                'type'              => $block->webBlock->webBlockType->code,
                'show'              => (bool) $block->show,
                'show_logged_in'    => (bool) $block->show_logged_in,
                'show_logged_out'   => (bool) $block->show_logged_out,
                'layout'            => json_decode(json_encode($block->webBlock->layout), true) ?? [],
            ])->values()->all();
    }

    /**
     * @param  array<int, array{id?: ?int, web_block_id?: ?int, web_block_type_id: int, show: bool, show_logged_in: bool, show_logged_out: bool, layout: array}>  $blocks
     */
    public function handle(Webpage $webpage, array $blocks): void
    {
        $current = $webpage->modelHasWebBlocks()->with('webBlock')->get()->keyBy('id');
        $orderBefore = $current->sortBy([['position', 'asc'], ['id', 'asc']])->keys()->all();

        foreach ($current->except(array_filter(array_column($blocks, 'id'))) as $block) {
            DeleteModelHasWebBlocks::make()->action($block, []);
        }

        $positions = [];
        $order     = [];
        foreach (array_values($blocks) as $index => $wanted) {
            $block = isset($wanted['id']) ? $current->get($wanted['id']) : null;
            if (!$block) {
                $block = StoreModelHasWebBlock::make()->action($webpage->refresh(), ['web_block_type_id' => $wanted['web_block_type_id'], 'layout' => $wanted['layout'], 'position' => $index]);
                if (!empty($wanted['web_block_id'])) {
                    $this->copyPictures($wanted['web_block_id'], $block->web_block_id);
                }
            }

            $unchanged = json_decode(json_encode($block->webBlock->layout), true) == $wanted['layout']
                && (bool) $block->show === $wanted['show']
                && (bool) $block->show_logged_in === $wanted['show_logged_in']
                && (bool) $block->show_logged_out === $wanted['show_logged_out'];
            if (!$unchanged) {
                UpdateModelHasWebBlocks::make()->action($block, Arr::only($wanted, ['layout', 'show', 'show_logged_in', 'show_logged_out']));
            }

            $positions[$block->web_block_id] = ['position' => $index];
            $order[]                          = $block->id;
        }

        if ($positions && $order !== $orderBefore) {
            ReorderWebBlocks::make()->action($webpage->refresh(), ['positions' => $positions]);
        }
    }

    private function copyPictures(int $fromWebBlockId, int $toWebBlockId): void
    {
        $rows = DB::table('model_has_media')->where('model_type', 'WebBlock')->where('model_id', $fromWebBlockId)->get()
            ->map(fn (object $row) => [
                ...Arr::except((array) $row, ['id']),
                'model_id'        => $toWebBlockId,
                'source_id'       => null,
                'fetched_at'      => null,
                'last_fetched_at' => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ])
            ->all();

        if ($rows) {
            DB::table('model_has_media')->insert($rows);
        }
    }
}
