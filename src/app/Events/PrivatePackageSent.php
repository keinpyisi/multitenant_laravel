<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/**
 * Class PrivatePackageSent
 *
 * Broadcasts a private event when a package is sent to a specific user within a tenant.
 *
 * Broadcast channel: delivery.{tenantSlug}.{user_id}
 * Event alias: PackageSent
 * Payload: ['status', 'data', 'user_id', 'tenant']
 */
class PrivatePackageSent implements ShouldBroadcast
{
    /**
     * Create a new event instance.
     *
     * @param  string  $status  Status of the delivery (e.g., "sent", "failed")
     * @param  array  $data  Additional payload data related to the package
     * @param  string  $tenantSlug  Identifier for the tenant
     * @param  string  $user_id  ID of the user receiving the event
     */
    public function __construct(
        public string $status,
        public array $data,
        protected string $tenantSlug,
        protected string $user_id,
    ) {}

    /**
     * Get the private channel the event should broadcast on.
     *
     * @return Channel[] List of channels the event will broadcast to
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("delivery.{$this->tenantSlug}.{$this->user_id}")];
    }

    /**
     * Define a custom event alias to use when broadcasting.
     *
     * @return string The alias used for the event on the frontend
     */
    public function broadcastAs(): string
    {
        return 'PackageSent';
    }

    /**
     * Define the data sent with the broadcast.
     *
     * @return array Broadcast payload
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
