<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells the person's own devices which note changed: ids and the version only, never any text. Plain is a
 * normal note, otherwise it is one of the Hidden folder. A note without a
 * version was deleted. Categories means the person's note categories changed: the field is only sent then.
 */
class StaffNotesChanged implements ShouldBroadcastNow, ShouldRescue, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public int $userId, public ?string $noteId = null, public ?int $version = null, public bool $isKeyChanged = false, public bool $isPlain = false, public bool $isCategories = false)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('grp.personal.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'staff-notes-changed';
    }

    /**
     * @return array{note_id: string|null, version: int|null, key_changed: bool, plain: bool, categories?: true}
     */
    public function broadcastWith(): array
    {
        return ['note_id' => $this->noteId, 'version' => $this->version, 'key_changed' => $this->isKeyChanged, 'plain' => $this->isPlain, ...($this->isCategories ? ['categories' => true] : [])];
    }
}
