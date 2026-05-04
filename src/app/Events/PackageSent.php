<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Class PackageSent
 *
 * Broadcasts a real-time event when a package is sent.
 * Intended for tenant-specific delivery updates via WebSocket (e.g., Laravel Echo or Reverb).
 *
 * Broadcasts on: delivery.{tenantSlug}
 * Event name: PackageSent
 * Payload: ['status', 'data', 'user_id', 'tenant']
 */
class PackageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  string  $status  The delivery status (e.g., 'sent', 'delivered', 'failed')
     * @param  array  $data  The delivery data payload (e.g., package ID, time)
     * @param  string  $tenantSlug  The tenant slug used for scoping the broadcast
     * @param  string  $user_id  The ID of the user receiving the update
     */
    public function __construct(
        public string $status,
        public array $data,
        protected string $tenantSlug,
        protected string $user_id,
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return Channel[] The array of broadcast channels
     */
    public function broadcastOn(): array
    {
        return [new Channel("delivery.{$this->tenantSlug}")];
    }

    /**
     * Customize the event name when broadcasting.
     *
     * @return string The broadcast event alias
     */
    public function broadcastAs(): string
    {
        return 'PackageSent';
    }

    /**
     * Define the data to broadcast with the event.
     *
     * @return array The broadcast payload
     */
    public function broadcastWith(): array
    {
        return [
            'status' => $this->status,
            'data' => $this->data,
            'user_id' => $this->user_id,
            'tenant' => $this->tenantSlug,
        ];
    }
}
