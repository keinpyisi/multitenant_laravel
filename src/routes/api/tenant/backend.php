<?php

/**
 * Tenant Back-End API Routes
 *
 * This route group manages tenant-specific back-end APIs, including authentication
 * and client detail management (e.g. update, language settings).
 *
 * Route Prefix: /backend/{tenant}
 * Route Name Prefix: tenant.
 * Middleware:
 *  - set.maitainence: Global maintenance mode check
 *  - set.api.tenant: Sets tenant context based on domain or subdomain
 *  - tenant.auth: Ensures authenticated tenant session
 *  - check.api.auth: Authenticates API token or session credentials
 */
use App\Enums\ACCESS;
use App\Http\Controllers\Tenant\Back\AuthController;
use App\Http\Controllers\Tenant\Back\Json\UserJson;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/notification', [NotificationController::class, 'webhook'])->middleware(['throttle:30,1']);
// TEAMSのOAUTH用　仕様によって必要じゃないかも
// Route::get('/webhooks/teams/redirect', [TeamsController::class, 'teamsToken'])->name('teams.oauth.callback');

Route::prefix(ACCESS::BACKEND->value.'/{tenant}')
    ->middleware(['set.maitainence', 'set.api.tenant', MeasureExecutionTime::class, ServerMonitorMiddleware::class]) // Middleware to load tenant
    ->name('tenant.')
    ->group(function () {
        Route::post('login', [AuthController::class, 'back_api_login'])->name('back.user.login');
        Route::post('logout', [AuthController::class, 'logout_api'])->name('back.user.logout');

        Route::middleware(['tenant.auth'])->group(function () {
            Route::middleware(['check.api.auth', 'set.tenant.settings', 'server.monitor', 'track.activity'])
              //  Route::middleware(['set.tenant.settings']) // Use the middleware name here
                ->group(function () {
                    // Route::controller(CategoryJson::class)->group(function () {});
                    // Controllerごとに　グループ分け
                    Route::controller(TenantJson::class)->group(function () {
                        Route::post('cache/clear', 'clearCache')->name('api.client.clearCache');
                        Route::get('tenant/{tenant_id}', 'show')->name('api.client.show');
                        Route::put('tenant/{tenant_id}', 'update')->name('api.client.update');
                        Route::get('tenant/{tenant_id}/langs', 'lang_show')->name('api.client.lang_show');
                        Route::put('tenant/{tenant_id}/langs', 'lang_update')->name('api.client.lang_update');
                        Route::put('tenant/{tenant_id}/colors', 'color_update')->name('api.client.color_update');
                        Route::get('tenant/{tenant_name}/maitainence', 'get_one_maitainence')->name(
                            'api.client.get_one_maitainence',
                        );
                        Route::post('tenant/{tenant_name}/maitainence', 'update_one_maitainence')->name(
                            'api.client.update_one_maitainence',
                        );

                        Route::get('tenants/{tenant_name}/basic-auth', 'getBasicAuth')->name('api.client.get_basic_auth');
                        Route::post('tenants/{tenant_name}/basic-auth/toggle', 'toggleBasicAuth')->name(
                            'api.client.toggle_basic_auth',
                        );
                        Route::post('tenants/{tenant_name}/basic-auth', 'saveOrUpdateHtpasswdEntry')->name(
                            'api.client.set_basic_auth',
                        );

                        Route::get('tenants/{tenant_name}/notification-config', 'getNotifications')->name(
                            'api.client.loadNotifications',
                        );
                        Route::post('tenants/{tenant_name}/notification-config/toggle', 'toggleNotifications')->name(
                            'api.client.toggleNotis',
                        );
                    });
                    
                    Route::controller(UserJson::class)->group(function () {
                        Route::get('users/online', 'onlineUsers')->name('api.users.online');
                        Route::get('users', 'index')->name('api.users.index');
                        Route::get('users/{id}', 'show')->name('api.users.show');
                        Route::post('users', 'store')->name('api.users.store');
                        Route::put('users/{id}', 'update')->name('api.users.update');
                        Route::delete('users/{id}', 'destroy')->name('api.users.destroy');
                        Route::put('user/password', 'reset_passsword')->name('api.users.reset_passsword');
                        Route::post('user/import', 'import_user')->name('api.users.import');
                        Route::get('user/export-csv', 'exportCsv')->name('api.users.export-csv');
                    });
                    Route::controller(GuardsJson::class)->group(function () {
                        Route::get('guards', 'index')->name('tenant.api.guards.index');
                        Route::post('guards', 'store')->name('tenant.api.guards.store');
                        Route::put('guards/{permission_id}/permissions', 'permission_update')->name(
                            'tenant.api.guards.permissions.update',
                        );
                        Route::delete('guards/{permission_id}/permissions', 'permission_destroy')->name(
                            'tenant.api.guards.permissions.delete',
                        );
                        Route::get('guards/{role_id}', 'show')->name('tenant.api.guards.show');
                        Route::put('guards_role/{role_id}', 'update')->name('tenant.api.guards.update');
                        Route::delete('guards/{role_id}', 'destroy')->name('tenant.api.guards.destroy');

                        Route::post('guards/{role_id}/sync', 'syncPermissions')->name('tenant.api.guards.sync');
                        Route::post('guard/permissions', 'permission_store')->name('tenant.api.guards.permissions.store');
                        Route::get('guard/permissions', 'getAllPermissions')->name('tenant.api.guards.getAllPermissions');
                        Route::get('guard/by-guard', 'getRolesByGuard')->name('tenant.api.guards.getRolesByGuard');
                        Route::post('guards_users/{id}/roles', 'assignRole')->name('api.users.assign-roles');
                        Route::post('guards_users/{id}/permissions', 'assignPermissions')->name('api.users.assign-permissions');
                        Route::put('guards_users/{id}/permissions', 'updatePermissions')->name('api.users.update-permissions');
                        Route::put('guards_users/{id}/roles', 'updateRoles')->name('api.users.update-roles');
                        Route::delete('guards_users/{id}/roles', 'removeRoles')->name('api.users.remove-roles');
                        Route::delete('guards_users/{id}/permissions', 'removePermissions')->name('api.users.remove-permissions');
                    });

                    Route::controller(NotificationController::class)->group(function () {
                        Route::get('/notifications', 'index')->name('notifications.index'); // list (initial & polling)
                        Route::post('/notifications/read', 'markRead')->name('notifications.read'); // optional: mark read
                        Route::post('notifications/test/teams', 'test_teams')->name('notifications.test_teams');

                        Route::post('notifications/test/zoom', 'test_zooms')->name('notifications.test_zooms');
                    });

                    Route::controller(NotificationStreamController::class)->group(function () {
                        Route::get('/sse/notifications', 'stream')->name('notifications.stream'); // SSE stream
                    });
                });
        });
    });
