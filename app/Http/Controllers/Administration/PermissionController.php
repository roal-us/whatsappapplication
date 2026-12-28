<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\StorePermissionRequest;
use App\Http\Requests\Administration\UpdatePermissionRequest;
use App\Models\Permission;
use App\Services\ActivityLogger;
use App\Support\DataTable;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('manage permissions');
        if (! $request->expectsJson()) {
            return view('administration.permissions.index');
        }
        if ($request->has('draw')) {
            return DataTable::respond($request, Permission::query()->withCount('roles'), ['name'], ['name' => 'name', 'roles_count' => 'roles_count'], fn (Permission $permission) => [...$permission->only(['id', 'name', 'roles_count']), 'route_id' => $permission->getRouteKey(), 'is_built_in' => in_array($permission->name, Permissions::BUILT_IN, true)]);
        }
        $search = trim($request->string('search')->toString());

        return response()->json(Permission::query()->withCount('roles')->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))->orderBy('name')->paginate(15));
    }

    public function store(StorePermissionRequest $request): JsonResponse
    {
        $permission = Permission::create(['name' => $request->string('name')->toString(), 'guard_name' => 'web']);
        $this->activity->log('permission created', 'roles', "Created permission {$permission->name}.", $permission);

        return response()->json(['success' => true, 'message' => 'Permission created successfully.', 'data' => ['id' => $permission->id, 'route_id' => $permission->getRouteKey()]], 201);
    }

    public function show(Permission $permission): JsonResponse
    {
        Gate::authorize('manage permissions');

        return response()->json(['data' => ['id' => $permission->id, 'route_id' => $permission->getRouteKey(), 'name' => $permission->name]]);
    }

    public function update(UpdatePermissionRequest $request, Permission $permission): JsonResponse
    {
        abort_if(in_array($permission->name, Permissions::BUILT_IN, true), 422, 'Built-in permissions cannot be renamed or deleted.');
        $permission->update(['name' => $request->string('name')->toString()]);
        $this->activity->log('permission renamed', 'roles', "Renamed a permission to {$permission->name}.", $permission);

        return response()->json(['success' => true, 'message' => 'Permission updated successfully.']);
    }

    public function destroy(Permission $permission): JsonResponse
    {
        Gate::authorize('manage permissions');
        abort_if($permission->roles()->exists(), 422, 'Remove this permission from all roles before deleting it.');
        abort_if(in_array($permission->name, Permissions::BUILT_IN, true), 422, 'Built-in permissions cannot be renamed or deleted.');
        $permission->delete();
        $this->activity->log('permission deleted', 'roles', "Deleted permission {$permission->name}.", $permission);

        return response()->json(['success' => true, 'message' => 'Permission deleted successfully.']);
    }
}
