<?php

namespace App\Http\Traits;

use App\Models\Tenant\Back\RecentActivity;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

trait TracksActivityTrait
{
    /**
     * Add a recent activity entry to the activity log.
     *
     * This method stores a new activity record for the current user, system, or tenant,
     * and can optionally include metadata for auditing, display, or analytics purposes.
     *
     * @param  string  $message  A human-readable description of the activity (e.g. "Created a product").
     * @param  mixed  $meta  Optional structured metadata to store alongside the activity.
     *                       Typically an array, but models / scalars are also accepted.
     * @param  int|null  $userId  Optional user ID to associate with the activity.
     *                            If null, the current authenticated user (if any) will be used.
     *
     * @example
     * $this->addRecentActivity('Deleted order', ['order_id' => 987]);
     * $this->addRecentActivity('Logged in', null, $userId);
     * $this->addRecentActivity('Created order', $orderModel);
     */
    public function addRecentActivity(string $message, mixed $meta = [], ?int $userId = null, mixed $target = null, ?string $type = null)
    {
        DB::beginTransaction();

        try {
            if ($type === null) {
                $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? null;
                $type = $caller ? ($caller['class'] ?? 'Global').'@'.($caller['function'] ?? 'unknown') : null;
            }

            // Normalize meta:
            // - If it's a model, store basic id/type and also use it as default target.
            // - If it's a scalar, wrap it.
            if ($meta instanceof Model) {
                $target = $target ?? $meta;
                $meta = [
                    'target_id' => $meta->getKey(),
                    'target_type' => get_class($meta),
                ];
            } elseif ($meta === null) {
                $meta = [];
            } elseif (! is_array($meta)) {
                $meta = ['value' => $meta];
            }

            $params = [
                'message' => $message,
                'meta' => $meta,
                'user_id' => $userId ?? (current_user() ? current_user()->id : null),
                'type' => $type,
                'ip_address' => request()->ip(),
            ];

            if ($target instanceof Model) {
                $params['target_id'] = $target->getKey();
                $params['target_type'] = get_class($target);
            }

            //RecentActivity::create($params);

            DB::commit();
        } catch (Exception $ex) {
            DB::rollBack();
            log_message($ex);

            return $ex;
        }
    }

    /**
     * Get recent activities from the last 10 months with pagination.
     *
     * This method retrieves a paginated list of recent activity entries recorded in the system
     * within the past 10 months. It returns selected columns (`message`, `meta`, `updated_at`)
     * and orders them in descending order of creation date.
     *
     * @param  int  $perPage  The number of items to display per page.
     * @return LengthAwarePaginator Paginated recent activity records.
     *
     * @example
     * $activities = $this->getRecentActivities(15);
     * foreach ($activities as $activity) {
     *     echo $activity->message;
     * }
     */
    public function getRecentActivities(int $perPage = 15): LengthAwarePaginator
    {
        Carbon::setLocale('ja');

        $tenMonthsAgo = Carbon::now()->subMonths(10);

        // $activities = RecentActivity::with('user:id,user_name')
        //     ->select(['id', 'user_id', 'type', 'message', 'meta', 'updated_at'])
        //     ->where('created_at', '>=', $tenMonthsAgo)
        //     ->orderBy('created_at', 'desc')
        //     ->paginate($perPage);

        // Method-name → simple action_type keyword understood by the frontend icon map
        $actionKeywordMap = [
            // create
            'store' => 'create',
            'create' => 'create',
            // update
            'update' => 'update',
            'edit' => 'update',
            'updatestatus' => 'update',
            'changestatus' => 'update',
            'updateorder' => 'update',
            'reorder' => 'update',
            'sync' => 'update',
            // delete
            'destroy' => 'delete',
            'delete' => 'delete',
            'remove' => 'delete',
            'bulkdestroy' => 'delete',
            // approve / workflow
            'approve' => 'approve',
            'confirm' => 'approve',
            // reject
            'reject' => 'reject',
            'cancel' => 'reject',
            // auth
            'login' => 'login',
            'logout' => 'logout',
            // export / download
            'export' => 'export',
            'download' => 'export',
            // import / upload
            'import' => 'import',
            'upload' => 'import',
            // duplicate / copy
            'duplicate' => 'duplicate',
            'clone' => 'duplicate',
            'copy' => 'duplicate',
            // publish
            'publish' => 'publish',
            // unpublish
            'unpublish' => 'unpublish',
        ];

        // Map and format updated_at; expose causer info from the related user
        $activities->getCollection()->transform(function ($activity) use ($actionKeywordMap) {
            $activity->updated_at_human = $activity->updated_at
                ? \Illuminate\Support\Carbon::parse($activity->updated_at)->diffForHumans()
                : 'N/A';

            $activity->causer_id = $activity->user?->id;
            $activity->causer_name = $activity->user?->user_name;

            // Derive action_type from "ClassName@method" → lowercase method → keyword
            $method = null;
            if ($activity->type && str_contains($activity->type, '@')) {
                $method = strtolower(last(explode('@', $activity->type)));
            }
            $activity->action_type = $method ? ($actionKeywordMap[$method] ?? $method) : null;

            // Don't leak the full relation object or raw type to the frontend
            unset($activity->user, $activity->type);

            return $activity;
        });

        return $activities;
    }
}
