<?php

namespace App\Http\Controllers;

use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('notifications.index');
        }

        $query = $request->user()->notifications()->getQuery()->when($request->input('state') === 'unread', fn ($query) => $query->whereNull('read_at'));

        return DataTable::respond($request, $query, ['data'], ['created' => 'created_at'], $this->present(...));
    }

    public function recent(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'unread' => $request->user()->unreadNotifications()->count(),
            'items' => $request->user()->notifications()->limit(8)->get()->map($this->present(...)),
        ]]);
    }

    /** Mark one notification, or all of them when no ID is sent. */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $request->user()->unreadNotifications()->when($data['id'] ?? null, fn ($query, $id) => $query->whereKey($id))->update(['read_at' => now()]);

        return $this->success(isset($data['id']) ? 'Marked as read.' : 'All notifications marked as read.');
    }

    /** @return array<string, mixed> */
    private function present(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id, 'title' => $notification->data['title'] ?? '', 'body' => $notification->data['body'] ?? '', 'severity' => $notification->data['severity'] ?? 'info',
            'url' => $notification->data['url'] ?? null, 'is_read' => $notification->read_at !== null, 'created' => Format::dateTime($notification->created_at), 'ago' => $notification->created_at->diffForHumans(),
        ];
    }
}
