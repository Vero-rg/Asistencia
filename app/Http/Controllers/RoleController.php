<?php

namespace App\Http\Controllers;

use App\Http\Requests\PermissionRequest;
use App\Http\Requests\RoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    /**
     * Display the roles and permissions module.
     */
    public function index(): View
    {
        $roles = $this->roles();
        $permissions = $this->permissions();

        return view('roles.index', [
            'vueProps' => [
                'roles' => $roles->map(fn (Role $role) => $this->presentRole($role))->values()->all(),
                'permissions' => $permissions
                    ->map(fn (Permission $permission) => $this->presentPermission($permission))
                    ->values()
                    ->all(),
                'modules' => Permission::moduleOptions(),
                'stats' => [
                    'roles' => $roles->count(),
                    'permissions' => $permissions->count(),
                    'assignments' => $roles->sum(fn (Role $role): int => $role->permissions->count()),
                    'users' => User::query()->whereNotNull('role_id')->count(),
                ],
                'storeUrl' => route('roles.store'),
                'permissionStoreUrl' => route('roles.permissions.store'),
            ],
        ]);
    }

    /**
     * Store a newly created role.
     */
    public function store(RoleRequest $request): JsonResponse
    {
        $data = $request->validated();

        $role = Role::create([
            'name' => $data['name'],
            'slug' => Role::generateSlug($data['name']),
            'description' => $data['description'] ?? null,
        ]);

        $role->syncPermissions($data['permissions'] ?? []);

        return response()->json([
            'message' => 'Rol creado correctamente.',
            ...$this->statePayload(),
        ], 201);
    }

    /**
     * Update the given role.
     */
    public function update(RoleRequest $request, Role $role): JsonResponse
    {
        $data = $request->validated();

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        if ($role->isAdmin()) {
            $role->permissions()->sync(Permission::query()->pluck('id')->all());
        } else {
            $role->syncPermissions($data['permissions'] ?? []);
        }

        return response()->json([
            'message' => 'Rol actualizado correctamente.',
            ...$this->statePayload(),
        ]);
    }

    /**
     * Delete the given role.
     */
    public function destroy(Role $role): JsonResponse
    {
        if ($role->isAdmin()) {
            return response()->json([
                'message' => 'El rol Administrador no se puede eliminar.',
            ], 422);
        }

        if ($role->users()->exists()) {
            return response()->json([
                'message' => 'No puedes eliminar un rol con usuarios asignados. Reasigna primero a esos usuarios.',
            ], 422);
        }

        $role->permissions()->detach();
        $role->delete();

        return response()->json([
            'message' => 'Rol eliminado correctamente.',
            'deleted_id' => $role->id,
            ...$this->statePayload(),
        ]);
    }

    /**
     * Store a newly created permission.
     */
    public function storePermission(PermissionRequest $request): JsonResponse
    {
        $data = $request->validated();

        Permission::create([
            'key' => Permission::generateKey($data['module'], $data['name']),
            'name' => $data['name'],
            'module' => $data['module'],
            'description' => $data['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Permiso creado correctamente.',
            ...$this->statePayload(),
        ], 201);
    }

    /**
     * Update the given permission.
     */
    public function updatePermission(PermissionRequest $request, Permission $permission): JsonResponse
    {
        $data = $request->validated();

        $permission->update([
            'key' => Permission::generateKey($data['module'], $data['name'], $permission->id),
            'name' => $data['name'],
            'module' => $data['module'],
            'description' => $data['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Permiso actualizado correctamente.',
            ...$this->statePayload(),
        ]);
    }

    /**
     * Delete the given permission.
     */
    public function destroyPermission(Permission $permission): JsonResponse
    {
        $permission->roles()->detach();
        $permission->delete();

        return response()->json([
            'message' => 'Permiso eliminado correctamente.',
            'deleted_id' => $permission->id,
            ...$this->statePayload(),
        ]);
    }

    /**
     * Current roles with their permission and user counts.
     *
     * @return Collection<int, Role>
     */
    protected function roles(): Collection
    {
        return Role::query()
            ->with('permissions')
            ->withCount(['users', 'permissions'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Current permissions with their role counts.
     *
     * @return Collection<int, Permission>
     */
    protected function permissions(): Collection
    {
        return Permission::query()
            ->withCount('roles')
            ->orderBy('module')
            ->orderBy('name')
            ->get();
    }

    /**
     * Fresh state returned after every mutation so the island stays in sync.
     *
     * @return array{roles: array<int, array<string, mixed>>, permissions: array<int, array<string, mixed>>}
     */
    protected function statePayload(): array
    {
        return [
            'roles' => $this->roles()
                ->map(fn (Role $role) => $this->presentRole($role))
                ->values()
                ->all(),
            'permissions' => $this->permissions()
                ->map(fn (Permission $permission) => $this->presentPermission($permission))
                ->values()
                ->all(),
        ];
    }

    /**
     * Shape a role for the Vue island.
     *
     * @return array<string, mixed>
     */
    protected function presentRole(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'description' => $role->description,
            'is_admin' => $role->isAdmin(),
            'users_count' => (int) ($role->users_count ?? $role->users()->count()),
            'permissions_count' => (int) ($role->permissions_count ?? $role->permissions->count()),
            'permission_keys' => $role->permissionKeys(),
            'update_url' => route('roles.update', $role),
            'delete_url' => route('roles.destroy', $role),
        ];
    }

    /**
     * Shape a permission for the Vue island.
     *
     * @return array<string, mixed>
     */
    protected function presentPermission(Permission $permission): array
    {
        return [
            'id' => $permission->id,
            'key' => $permission->key,
            'name' => $permission->name,
            'module' => $permission->module,
            'module_label' => $permission->moduleLabel(),
            'description' => $permission->description,
            'roles_count' => (int) ($permission->roles_count ?? $permission->roles()->count()),
            'update_url' => route('roles.permissions.update', $permission),
            'delete_url' => route('roles.permissions.destroy', $permission),
        ];
    }
}
