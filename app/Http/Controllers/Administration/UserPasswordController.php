<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserPasswordController extends Controller
{
    public function __invoke(Request $request, User $user, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('manage users');
        UserController::guardPrivileges($request, $user);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);
        $user->update(['password' => Hash::make($data['password'])]);
        $activity->log('password reset', 'users', "Reset the password of {$user->name}.", $user);

        return response()->json(['success' => true, 'message' => 'Password reset successfully.']);
    }
}
