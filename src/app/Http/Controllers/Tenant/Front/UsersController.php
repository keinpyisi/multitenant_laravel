<?php

namespace App\Http\Controllers\Tenant\Front;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Front\FrontUser;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Class UsersController
 *
 * Handles tenant front-end user listing and diagnostic/testing actions.
 */
class UsersController extends Controller
{
    /**
     * Display a listing of all front-end users.
     *
     * @return View
     */
    public function index()
    {
        $users = FrontUser::all();
        // Use the tenant-specific daily log channel
        log_message('Tenant-specific log started for '.$users);

        return view('tenant.Front.pages.index', compact('users'));
    }

    /**
     * Fetch all users and dump the current authenticated front-end user ID.
     *
     * @return void
     */
    public function datas()
    {
        // User::create([
        //     'login_id' => 'ascon',
        //     'email' => 'ascon@ascon.co.jp',
        //     'user_name' => 'ascon',
        //     'password' => 'asadsadsafd',
        //     'tenant_id' => 1,
        //     'mst_user_auth_id' => 1,
        // ]);
        $users = FrontUser::all();
        // Use the tenant-specific daily log channel
        log_message('Tenant-specific log started for '.$users);
        // Retrieve the authenticated user's ID from the 'tenants' guard
        $userId = Auth::guard('tenants_front')->id();
        dd($userId);
        // dd($users);
    }
}
