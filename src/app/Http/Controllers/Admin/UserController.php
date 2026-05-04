<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Class UserController
 *
 * Handles administrative operations related to users and tenants from the admin panel.
 * This includes user listing, creation form rendering, and tenant-specific user data viewing.
 */
class UserController extends Controller
{
    private Request $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * Display the admin user listing page.
     *
     * This method prepares and shares JavaScript and CSS dependencies as well as
     * authenticated user information with the view.
     *
     * @return View
     */
    public function index()
    {
        $header_js_defines = ['resources/js/admins/users/index.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];
        $header_js_variables = [
            'auth' => Auth::guard('web')->user(),
        ];

        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);
        view()->share('header_js_variables', $header_js_variables);

        // Return the view with the paginated tenants
        return view('admin.pages.admins.users.list');
    }
}
