<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class RoleController extends Controller
{
    /**
     * Display the roles and permissions module.
     */
    public function index(): View
    {
        return view('roles.index');
    }
}
