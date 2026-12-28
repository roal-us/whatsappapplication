<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['sessions' => $this->sessions($request)]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse|JsonResponse
    {
        $request->user()->fill($request->validated())->save();

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Profile updated successfully.'])
            : back()->with('status', 'Profile updated successfully.');
    }

    public function updatePassword(UpdatePasswordRequest $request, ActivityLogger $activity): RedirectResponse|JsonResponse
    {
        $request->user()->update(['password' => Hash::make($request->string('password')->toString())]);
        $activity->log('password changed', 'authentication', 'Changed their own password.', $request->user());

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Password updated successfully.'])
            : back()->with('status', 'Password updated successfully.');
    }

    public function destroySessions(Request $request, ActivityLogger $activity): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password']]);
        Auth::logoutOtherDevices($data['current_password']);
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        $activity->log('sessions ended', 'authentication', 'Signed out of all other devices.', $request->user());

        return $this->success('All other devices were signed out.');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function sessions(Request $request): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table(config('session.table'))->where('user_id', $request->user()->id)->latest('last_activity')->limit(10)->get()->map(fn (object $session) => [
            'ip' => $session->ip_address,
            'agent' => str((string) $session->user_agent)->limit(80)->toString(),
            'last_active' => Carbon::createFromTimestamp($session->last_activity)->diffForHumans(),
            'is_current' => $session->id === $request->session()->getId(),
        ]);
    }
}
