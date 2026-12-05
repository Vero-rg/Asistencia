<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

#[Fillable(['key', 'name', 'module', 'description'])]
class Permission extends Model
{
    /**
     * Available permission modules keyed by stored value.
     *
     * @var array<string, string>
     */
    public const MODULES = [
        'users' => 'Usuarios',
        'incidents' => 'Incidencias',
        'schedules' => 'Horarios de personal',
        'holidays' => 'Días festivos',
        'roles' => 'Roles y permisos',
        'general' => 'General',
    ];

    /**
     * Roles that own this permission.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Module options for the Vue island.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function moduleOptions(): array
    {
        return collect(self::MODULES)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    /**
     * Human readable module label.
     */
    public function moduleLabel(): string
    {
        return self::MODULES[$this->module] ?? $this->module;
    }

    /**
     * Build a unique permission key, e.g. "users.crear-usuarios".
     */
    public static function generateKey(string $module, string $name, ?int $ignoreId = null): string
    {
        $base = $module.'.'.(Str::slug($name) ?: 'permiso');
        $key = $base;
        $suffix = 2;

        while (static::query()
            ->where('key', $key)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $key = $base.'-'.$suffix;
            $suffix++;
        }

        return $key;
    }
}
