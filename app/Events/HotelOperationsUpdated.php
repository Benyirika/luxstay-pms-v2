<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HotelOperationsUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $area;
    public string $message;
    public ?int $branchId;

    public function __construct(string $area, string $message, ?int $branchId = null)
    {
        $this->area = $area;
        $this->message = $message;
        $this->branchId = $branchId;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('luxstay.operations'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'operations.updated';
    }
}