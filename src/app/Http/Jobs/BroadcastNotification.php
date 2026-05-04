<?php

namespace App\Http\Jobs;

use App\Events\PackageSent;
use App\Events\PrivatePackageSent;
use App\Http\Jobs\System\TenantJob;
use App\Http\Traits\DBTraits;
use Exception;
use Illuminate\Support\Facades\Log;

/**
 * Job to broadcast notifications in a tenant-aware context.
 *
 * This job fires either a public or private event (`PackageSent` or `PrivatePackageSent`)
 * depending on the `$private_noti` flag, using the correct PostgreSQL schema.
 */
class BroadcastNotification extends TenantJob
{
    use DBTraits;

    /**
     * @var int User ID who should receive the notification
     */
    protected $userId;

    /**
     * @var array Payload to send with the notification
     */
    protected $data;

    /**
     * @var string Tenant schema name
     */
    protected $tenent_name;

    /**
     * @var bool Whether the notification is private
     */
    protected $private_noti;

    /**
     * Create a new job instance.
     *
     * @param  string  $tenent_name  Tenant schema name
     * @param  int  $userId  ID of the user receiving the notification
     * @param  array  $data  Notification payload
     * @param  bool|null  $private_noti  Whether to broadcast as a private event
     */
    public function __construct($tenent_name, $userId, $data, $private_noti)
    {
        // Always call parent constructor first to set up tenant context
        parent::__construct();
        // Log::debug('BroadcastNotification Constructor', ['private' => $private]);
        if (! isset($userId) || empty($userId)) {
            $userId = 0;
        }
        $this->userId = $userId;
        $this->data = $data;
        $this->tenent_name = $tenent_name;
        $this->private_noti = $private_noti;
        if ($this->private_noti == null || empty($this->private_noti)) {
            $this->private_noti = false;
        }
        // Log::error('private_noti',[$this->private_noti]);
    }

    /**
     * {@inheritdoc}
     *
     * Fires either:
     * - `PackageSent` for public broadcasts
     * - `PrivatePackageSent` for private broadcasts
     *
     * @return void
     *
     * @throws Exception
     */
    public function execute()
    {
        try {
            // Check if tenant is available
            if (! isset($this->tenent_name) || empty($this->tenent_name)) {
                Log::error('Tenant not available in job execution');

                return;
            }
            if ($this->private_noti == null || empty($this->private_noti)) {
                $this->private_noti = false;
            }
            // Log::error('private_noti exe',[$this->private_noti]);

            // Access tenant context
            // $tenant = $this->tenent_name;
            $this->changeDB($this->tenent_name);

            // event(new PackageSent('delivered', $this->data, $tenant, $this->userId));
            //   event(new PackageSent('delivered', $this->data, $tenant, $this->userId));
            if ($this->private_noti) {
                event(new PrivatePackageSent('private_delivered', $this->data, $this->tenent_name, $this->userId));
            } else {
                event(new PackageSent('delivered', $this->data, $this->tenent_name, $this->userId));
            }
        } catch (Exception $e) {
            Log::error('Error in BroadcastNotification', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}
