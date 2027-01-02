<?php

namespace App\Actions\Catalogue\Shop\External\Faire;

use App\Actions\OrgAction;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Decorators\JobDecorator;
use RuntimeException;

class UpdateFaireProductInventoryQuantity extends OrgAction
{
    public string $jobQueue = 'hydrators-slave';
    public int $jobTries = 7;

    /**
     * Faire refuses updates above its rate limit, and a bulk stock change goes over it. The random part spreads the retries.
     *
     * @return array<int, int>
     */
    public function getJobBackoff(): array
    {
        return array_map(fn (int $seconds) => $seconds + random_int(0, $seconds), [30, 60, 120, 300, 600, 1200]);
    }

    /**
     * Over the rate limit, or no answer: the stock is sent again later without an error report, until the last try.
     */
    public function asJob(JobDecorator $job, Product $product): void
    {
        try {
            $this->handle($product);
        } catch (RuntimeException|ConnectionException $exception) {
            $isPassing = $exception instanceof ConnectionException || in_array($exception->getCode(), [429, 503], true);

            if (!$isPassing || $job->attempts() >= $this->jobTries) {
                throw $exception;
            }

            $job->release($this->getJobBackoff()[$job->attempts() - 1]);
        }
    }

    public function handle(Product $product): void
    {
        if (!$product->marketplace_id) {
            return;
        }

        if ($product->state == ProductStateEnum::IN_PROCESS || $product->state == ProductStateEnum::DISCONTINUED) {
            return;
        }

        $shop = $product->shop;

        $availableQuantity = $product->available_quantity * $product->units;

        $inventories = [
            [
                'product_variant_id' => $product->marketplace_id,
                'on_hand_quantity'   => $availableQuantity
            ]
        ];

        $response = $shop->updateInventoryQuantity($inventories);

        if (Arr::get($response, 'success') === false && Arr::has($response, 'status')) {
            throw new RuntimeException("Faire refused the stock of product $product->slug: HTTP {$response['status']} ".json_encode($response['error']), $response['status']);
        }

        if ($refusals = Arr::get($response, 'bulk_validation_errors')) {
            throw new RuntimeException("Faire refused the stock of product $product->slug: ".json_encode($refusals));
        }
    }

    public string $commandSignature = 'faire:inventory {model}';

    public function asCommand(Command $command): int
    {
        $shop = Shop::where('slug', $command->argument('model'))->first();
        if ($shop) {
            $command->info("Updating inventory for shop $shop->name");
            foreach ($shop->products as $product) {
                $command->info("Queueing inventory update for product $product->code");
                static::dispatch($product);
            }

            return 0;
        }


        $product = Product::where('slug', $command->argument('model'))->firstOrFail();
        $command->info("Updating inventory for product $product->name");
        $this->handle($product);

        return 0;
    }


}
