<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\StoreUserRequest;
use App\Http\Requests\Administration\UpdateUserRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function index(Request $request): View|JsonResponse
    {
        Gate::authorize('manage users');

        if (! $request->expectsJson()) {
            return view('administration.users.index', [
                'roles' => Role::query()->when(! $request->user()->hasRole('Super Admin'), fn ($query) => $query->where('name', '!=', 'Super Admin'))->orderBy('name')->pluck('name'),
                'permissions' => $request->user()->can('manage permissions') ? Permission::query()->orderBy('name')->pluck('name') : collect(),
                'companies' => $request->user()->hasRole('Super Admin') ? Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : $request->user()->companies()->get(['companies.id', 'name']),
                'canChooseCompanies' => $request->user()->hasRole('Super Admin'),
            ]);
        }

        if ($request->has('draw')) {
            $query = User::query()->with(['roles:id,name', 'companies:id,name'])
                ->when(! $request->user()->hasRole('Super Admin'), fn ($query) => $query->whereHas('companies', fn ($query) => $query->whereKey($request->user()->activeCompanyId())))
                ->when($request->input('role'), fn ($query, $role) => $query->whereHas('roles', fn ($query) => $query->where('name', $role)))
                ->when($request->filled('active'), fn ($query) => $query->where('is_active', $request->boolean('active')));

            return DataTable::respond($request, $query, ['name', 'email'], ['name' => 'name', 'is_active' => 'is_active', 'last_login' => 'last_login_at'], fn (User $user) => [
                ...$user->only(['id', 'name', 'email', 'is_active']), 'route_id' => $user->getRouteKey(), 'role' => $user->roles->first()?->name, 'companies' => $user->companies->pluck('name')->join(', '), 'last_login' => Format::dateTime($user->last_login_at),
            ]);
        }

        $search = trim($request->string('search')->toString());
        $users = User::query()
            ->with('roles:id,name')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%");
            }))
            ->latest('id')
            ->paginate(min(max($request->integer('per_page', 10), 5), 50));

        return response()->json($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $data = $request->safe()->except(['role', 'password_confirmation', 'permissions', 'company_ids']);
            $data['password'] = Hash::make($request->string('password')->toString());
            $user = User::create($data);
            $this->syncAccess($request, $user);
            $this->syncCompanies($request, $user);

            return $user;
        });
        $this->activity->log('user created', 'users', "Created user {$user->name}.", $user, ['role' => $request->input('role')]);

        return response()->json(['success' => true, 'message' => 'User created successfully.', 'data' => ['id' => $user->id, 'route_id' => $user->getRouteKey()]], 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('manage users');
        $this->guardCompany(request(), $user);

        return response()->json(['data' => [
            'id' => $user->id, 'route_id' => $user->getRouteKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->getRoleNames()->first(),
            'is_active' => $user->is_active,
            'permissions' => $user->getDirectPermissions()->pluck('name'),
            'company_ids' => $user->companies()->pluck('companies.id'),
        ]]);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->guardPrivileges($request, $user);
        $this->guardCompany($request, $user);
        abort_if($request->user()->is($user) && ! $request->boolean('is_active'), 422, 'You cannot deactivate your own account.');
        abort_if($request->user()->is($user) && $user->getRoleNames()->first() !== $request->input('role'), 422, 'You cannot change your own role.');
        DB::transaction(function () use ($request, $user): void {
            $user->update($request->safe()->except(['role', 'permissions', 'company_ids']));
            $this->syncAccess($request, $user);
            $this->syncCompanies($request, $user);
        });
        $this->activity->log('user updated', 'users', "Updated user {$user->name}.", $user, ['role' => $request->input('role'), 'fields' => array_keys($user->getChanges())]);

        return response()->json(['success' => true, 'message' => 'User updated successfully.']);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage users');
        abort_if($request->user()->is($user), 422, 'You cannot delete your own account.');
        $this->guardPrivileges($request, $user);
        $this->guardCompany($request, $user);
        $user->delete();
        $this->activity->log('user deleted', 'users', "Deleted user {$user->name}.", $user);

        return response()->json(['success' => true, 'message' => 'User deleted successfully.']);
    }

    /** Nobody may manage an account with more access than their own; otherwise "manage users" would be full access. */
    public static function guardPrivileges(Request $request, User $user): void
    {
        $actor = $request->user();
        $exceeds = $user->hasRole('Super Admin') || $user->getAllPermissions()->contains(fn (Permission $permission) => ! $actor->can($permission->name));
        abort_if($exceeds && ! $actor->hasRole('Super Admin'), 403, 'You cannot manage an account that has more access than yours.');
    }

    private function syncAccess(Request $request, User $user): void
    {
        $user->syncRoles([$request->string('role')->toString()]);
        if ($request->user()->can('manage permissions')) {
            $user->syncPermissions($request->input('permissions', []));
        }
        $this->guardPrivileges($request, $user->unsetRelations());
    }

    private function syncCompanies(Request $request, User $user): void
    {
        $ids = $request->user()->hasRole('Super Admin')
            ? $request->input('company_ids', [$request->user()->activeCompanyId()])
            : [$request->user()->activeCompanyId()];
        $user->companies()->sync(collect($ids)->filter()->mapWithKeys(fn ($id, $index) => [$id => ['is_default' => $index === 0]])->all());
    }

    private function guardCompany(Request $request, User $user): void
    {
        $companyId = $request->user()->activeCompanyId();
        abort_unless(! $companyId || $request->user()->hasRole('Super Admin') || $user->companies()->whereKey($companyId)->exists(), 404);
    }
}
