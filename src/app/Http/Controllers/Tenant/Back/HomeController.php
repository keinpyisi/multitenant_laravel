<?php

namespace App\Http\Controllers\Tenant\Back;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Class HomeController
 *
 * Dummy controller for the tenant dashboard.
 */
class HomeController extends Controller
{
    /**
     * Display the tenant dashboard home page.
     *
     * @return \Illuminate\Http\Response|string
     */
    public function index()
    {
        return response("<h1>Welcome to the Tenant Dashboard</h1><p>Tenant: " . current_tenant() . "</p><a href='" . route('tenant.users.logout', ['tenant' => current_tenant()]) . "' onclick='event.preventDefault(); document.getElementById(\"logout-form\").submit();'>Logout</a><form id='logout-form' action='" . route('tenant.users.logout', ['tenant' => current_tenant()]) . "' method='POST' style='display: none;'>" . csrf_field() . "</form>");
    }
}
