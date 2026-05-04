<?php

// app/Facades/Tenant.php

namespace App\Http\Facades;

use Illuminate\Support\Facades\Facade;

class Tenant extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'tenant'; // matches the app()->instance('tenant', ...)
    }
}
