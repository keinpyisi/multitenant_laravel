<?php

namespace App\Http\Facades;

use Illuminate\Support\Facades\Facade;

class TenantContext extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'tenant.context';
    }
}
