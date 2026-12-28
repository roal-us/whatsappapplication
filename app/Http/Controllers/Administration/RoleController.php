<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\StoreRoleRequest;
use App\Http\Requests\Administration\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\ActivityLogger;
use App\Support\DataTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    private const SYSTEM_ROLES = ['Super Admin', 'Admin', 'Campaign Manager', 'Operator', 'Viewer'];

    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('manage roles');
        if (! $request->expectsJson()) {
            return view('administration.roles.index', ['permissions' => Permission::query()->orderBy('name')->pluck('name')]);
        }
        if ($request->has('draw')) {
            return DataTable::respond($request, Role::query()->withCount(['permissions', 'users']), ['name'], ['name' => 'name', 'users_count' => 'users_count', 'permissions_count' => 'permissions_count'], fn (Role $role) => [...$role->only(['id', 'name', 'users_count', 'permissions_count']), 'route_id' => $role->getRouteKey(), 'is_system' => in_array($role->name, self::SYSTEM_ROLES, true)]);
        }
        $search = trim($request->string('search')->toString());

        return response()->json(Role::query()->withCount(['permissions', 'users'])->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))->orderBy('name')->paginate(10));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $this->guardEscalation($request);
        $role = Role::create(['name' => $request->string('name')->toString(), 'guard_name' => 'web']);
        $role->syncPermissions($request->input('permissions', []));
        $this->activity->log('role created', 'roles', "Created role {$role->name}.", $role, ['permissions' => $request->input('permissions', [])]);

        return response()->json(['success' => true, 'message' => 'Role created successfully.', 'data' => ['id' => $role->id, 'route_id' => $role->getRouteKey()]], 201);
    }

    public function show(Role $role): JsonResponse
    {
        Gate::authorize('manage roles');

        return response()->json(['data' => ['id' => $role->id, 'route_id' => $role->getRouteKey(), 'name' => $role->name, 'permissions' => $role->permissions()->pluck('name')]]);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        if (in_array($role->name, self::SYSTEM_ROLES, true) && $request->string('name')->toString() !== $role->name) {
            abort(422, 'System role names cannot be changed.');
        }
        $this->guardEscalation($request, $role);
        $role->update(['name' => $request->string('name')->toString()]);
        $role->syncPermissions($role->name === 'Super Admin' ? Permission::all() : $request->input('permissions', []));
        $this->activity->log('role updated', 'roles', "Updated role {$role->name}.", $role, ['permissions' => $request->input('permissions', [])]);

        return response()->json(['success' => true, 'message' => 'Role updated successfully.']);
    }

    public function destroy(Role $role): JsonResponse
    {
        Gate::authorize('manage roles');
        abort_if(in_array($role->name, self::SYSTEM_ROLES, true), 422, 'System roles cannot be deleted.');
        abort_if($role->users()->exists(), 422, 'Reassign users before deleting this role.');
        $role->delete();
        $this->activity->log('role deleted', 'roles', "Deleted role {$role->name}.", $role);

        return response()->json(['success' => true, 'message' => 'Role deleted successfully.']);
    }

    /** Nobody can hand out, or take away, a permission they do not hold themselves. */
    private function guardEscalation(Request $request, ?Role $role = null): void
    {
        if ($request->user()->hasRole('Super Admin')) {
            return;
        }

        abort_if($role?->name === 'Super Admin', 403, 'Only a Super Admin can change this role.');
        $current = $role?->permissions()->pluck('name')->all() ?? [];
        $requested = $request->input('permissions', []);
        $changed = [...array_diff($requested, $current), ...array_diff($current, $requested)];
        $notHeld = array_filter($changed, fn (string $permission) => ! $request->user()->can($permission));
        abort_if($notHeld !== [], 403, 'You cannot change permissions you do not have: '.implode(', ', $notHeld).'.');
    }
}
