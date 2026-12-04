<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

class UserController extends Controller
{
    /**
     * Display the user management module.
     */
    public function index(): View
    {
        return view('users.index', [
            'usersCount' => User::count(),
        ]);
    }
}
