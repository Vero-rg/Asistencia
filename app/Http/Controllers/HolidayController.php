<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class HolidayController extends Controller
{
    /**
     * Display the holidays module.
     */
    public function index(): View
    {
        return view('holidays.index');
    }
}
