<?php

namespace App\Events;

use App\Http\Resources\Helpers\ImageResource;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;

class GenerateGptImagesProgressEvent implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public array $images;
    private int $userId;
    private ?string $errorMessage;

    public function __construct(array $images, int $userId, ?string $errorMessage = null)
    {
        $this->userId = $userId;
        $this->images = $images;
        $this->errorMessage = $errorMessage;
    }

    public function broadcastWith(): array
    {
        if (blank($this->images)) {
            return [
                'images'  => [],
                'status'  => 'failed',
                'message' => $this->errorMessage
            ];
        }

        return ImageResource::make(Arr::first($this->images))->getArray();
    }

    public function broadcastAs(): string
    {
        return 'action-progress';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('retina.image.generation.' . $this->userId)
        ];
    }
}
