<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Show the administrative dashboard.
     */
    public function __invoke(Request $request): View
    {
        return view('dashboard', [
            'user' => $request->user(),
            'usersCount' => User::count(),
            'verifiedUsersCount' => User::whereNotNull('email_verified_at')->count(),
            'recentUsers' => User::latest()->take(5)->get(),
        ]);
    }
}
