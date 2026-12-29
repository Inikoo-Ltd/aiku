<?php

use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Queue;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * The sync queue, except that the hydrators counting for a whole group, organisation, shop or customer wait until the
 * test ends. Their unique lock then drops the repeats, as in production, where they wait in a real queue.
 */
class HeldStatisticsQueue extends SyncQueue
{
    private const string STATISTICS_HYDRATORS = '#\\\\(Group|Organisation|Shop|Customer|PostRoom)\\\\Hydrators\\\\#';

    private array $held = [];

    public function push($job, $data = '', $queue = null)
    {
        if ($job instanceof JobDecorator && preg_match(self::STATISTICS_HYDRATORS, get_class($job->getAction()))) {
            $this->held[] = [$job, $data, $queue];

            return 0;
        }

        return parent::push($job, $data, $queue);
    }

    public function runHeld(): void
    {
        while ($held = array_shift($this->held)) {
            parent::push(...$held);
        }
    }
}

/**
 * For files whose tests move orders through many states: counting after each step was a fifth of their queries. A test that
 * checks one of those counters calls runHeldStatistics() first.
 */
function holdStatisticsUntilTheTestEnds(PHPUnit\Framework\TestCase $test): void
{
    Queue::extend('sync', fn () => new class () implements ConnectorInterface {
        public function connect(array $config)
        {
            return new HeldStatisticsQueue($config['after_commit'] ?? null);
        }
    });

    $queue = Queue::connection('sync');
    app()->instance(HeldStatisticsQueue::class, $queue);

    (fn () => $this->beforeApplicationDestroyed(fn () => $queue->runHeld()))->call($test);
}

function runHeldStatistics(): void
{
    app(HeldStatisticsQueue::class)->runHeld();
}
