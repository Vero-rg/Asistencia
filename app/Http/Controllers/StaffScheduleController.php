<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class StaffScheduleController extends Controller
{
    /**
     * Display the staff schedules module.
     */
    public function index(): View
    {
        return view('schedules.index');
    }
}
