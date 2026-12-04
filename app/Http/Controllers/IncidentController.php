<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class IncidentController extends Controller
{
    /**
     * Display the incidents module.
     */
    public function index(): View
    {
        return view('incidents.index');
    }
}
