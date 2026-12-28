<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserStatusController extends Controller
{
    public function __invoke(Request $request, User $user, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('manage users');
        UserController::guardPrivileges($request, $user);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        abort_if($request->user()->is($user) && ! $data['is_active'], 422, 'You cannot deactivate your own account.');
        $user->update($data);
        $activity->log($user->is_active ? 'user activated' : 'user deactivated', 'users', "Changed the status of {$user->name}.", $user);

        return response()->json(['success' => true, 'message' => $user->is_active ? 'User activated.' : 'User deactivated.']);
    }
}
