<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /**
     * Secciones del módulo de configuraciones y el permiso que exige cada una.
     *
     * @var array<string, string>
     */
    public const SECTIONS = [
        'schedules' => 'schedules.view',
        'holidays' => 'holidays.view',
        'roles' => 'roles.view',
    ];

    /**
     * Manda a la primera sección de configuraciones que el usuario puede ver.
     */
    public function index(Request $request): RedirectResponse
    {
        foreach (self::SECTIONS as $section => $permission) {
            if ($request->user()?->hasPermission($permission)) {
                return redirect()->route("settings.{$section}");
            }
        }

        abort(403);
    }
}
