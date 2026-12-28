<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\OpaqueId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('activity.index', ['users' => User::query()->orderBy('name')->get(['id', 'name']), 'modules' => ActivityLog::query()->distinct()->orderBy('module')->pluck('module')]);
        }

        $userId = OpaqueId::decodeOrLegacy($request->input('user_id'), 'users');
        $query = ActivityLog::query()
            ->when($userId, fn ($query, $id) => $query->where('user_id', $id))
            ->when($request->input('module'), fn ($query, $module) => $query->where('module', $module));

        return DataTable::respond($request, $query, ['user_name', 'action', 'description'], ['user' => 'user_name', 'action' => 'action', 'module' => 'module', 'created' => 'created_at'], fn (ActivityLog $log) => [
            'user' => $log->user_name, 'action' => $log->action, 'module' => $log->module, 'description' => $log->description, 'subject_id' => $log->subject_id, 'changes' => $log->changes, 'ip' => $log->ip_address, 'created' => Format::dateTime($log->created_at),
        ]);
    }
}
