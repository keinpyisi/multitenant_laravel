<?php

namespace App\Http\Traits;

use App\Http\Converters\Admin\Json\MaitainenceConverter;
use App\Http\Converters\Admin\Json\UserConverter as AdminUserConverter;
use App\Http\Converters\Admin\Json\UserTenentConverter;
use App\Http\Converters\Tenant\Back\Json\GuardsConverter;
use App\Http\Interfaces\Admin\Back\Json\MaitainenceInterface;
use App\Http\Interfaces\Admin\Back\Json\UserInterface as AdminUserInterface;
use App\Http\Interfaces\Admin\Back\Json\UserTenentInterface;
use App\Http\Interfaces\Tenant\Back\Json\GuardsInterface;
use App\Http\Repositories\Admin\Back\Json\MaitainenceRepository;
use App\Http\Repositories\Admin\Back\Json\TenantRepository as AdminTenantRepository;
use App\Http\Repositories\Admin\Back\Json\UserRepositoy;
use App\Http\Repositories\Admin\Back\Json\UserTenentRepository;
use App\Http\Repositories\Tenant\Back\Json\GuardsRepository;
use App\Http\Services\Admin\Back\Json\MaitainenceService;
use App\Http\Services\Admin\Back\Json\TenantService as AdminTenantService;
use App\Http\Services\Admin\Back\Json\UserService as AdminUserService;
use App\Http\Services\Admin\Back\Json\UserTenantService;
use App\Http\Services\Tenant\Back\Json\GuardsService;

/**
 * Trait FileBindingTraits
 *
 * Provides a centralized method for returning a list of service and interface bindings
 * used by the Laravel application's `AppServiceProvider`. This trait helps organize
 * and manage the binding of services to their corresponding repositories or converters.
 *
 * ### Responsibilities:
 * - Returns an associative array of bindings.
 * - Groups bindings into two categories:
 *   - **Service bindings**: Service classes bound to their corresponding repository implementations.
 *   - **Interface bindings**: Interface classes (often used for response formatting or dependency inversion)
 *     bound to their respective converter implementations.
 *
 * ### Usage:
 * Typically used in `AppServiceProvider` like so:
 * ```php
 * public function register()
 * {
 *     foreach ($this->getBindings() as $abstract => [$concrete]) {
 *         $this->app->bind($abstract, $concrete);
 *     }
 * }
 * ```
 *
 *
 * @method array getBindings()
 *                             Returns an array of bindings where the key is a service or interface class, and the value is an array
 *                             with a single concrete implementation (usually a repository or converter).
 *
 * @example
 * [
 *     StoreService::class => [StoreRepository::class],
 *     StoreInterface::class => [StoreConverter::class],
 *     ...
 * ]
 */
trait FileBindingTraits
{
    /**
     * Get a list of class bindings to be registered in the Laravel service container.
     *
     * @return array<class-string, array{0: class-string}>
     *                                                     Associative array where each key is a service or interface and the value is an array
     *                                                     containing the corresponding repository or converter class.
     */
    public function getBindings()
    {
        $bindings = [
            // service bindings (inject repository)
            GuardsService::class => [GuardsRepository::class],
           
            // Admin
            MaitainenceService::class => [MaitainenceRepository::class],
            AdminUserService::class => [UserRepositoy::class],
            UserTenantService::class => [UserTenentRepository::class],
            AdminTenantService::class => [AdminTenantRepository::class],

            // interface (response formatter) bindings (inject converter)
            GuardsInterface::class => [GuardsConverter::class],
            // Admin
            MaitainenceInterface::class => [MaitainenceConverter::class],
            AdminUserInterface::class => [AdminUserConverter::class],
            UserTenentInterface::class => [UserTenentConverter::class],
        ];

        return $bindings;
    }
}
