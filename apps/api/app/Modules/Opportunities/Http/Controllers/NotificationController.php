<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;

/**
 * The signed-in person's own notification list for one workspace (M3.8, D-102 item D6, D-113).
 * Nobody else can read or change it.
 */
class NotificationController extends Controller
{
    /** M7.8a added mentorship; M8.10 (N1, D-262) learning, open to every signed-in account. */
    public const WORKSPACES = ['talent', 'employer', 'mentorship', 'learning'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace' => ['required', Rule::in(self::WORKSPACES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $request->user()->notifications()->where('data->workspace', $data['workspace']);
        $page = (clone $query)->latest()->orderByDesc('id')->paginate(20, ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'kind' => $n->data['kind'] ?? null,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '',
                'link' => $n->data['link'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->toIso8601ZuluString(),
            ])->all(),
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** M3.10.4 (D-134 T7): unread counts per workspace, for the header. */
    public function unread(Request $request): JsonResponse
    {
        $counts = $request->user()->unreadNotifications()->reorder()->whereIn('data->workspace', self::WORKSPACES)
            ->selectRaw("data->>'workspace' AS workspace, count(*) AS n")->groupByRaw("data->>'workspace'")->pluck('n', 'workspace');

        return response()->json(['data' => collect(self::WORKSPACES)->mapWithKeys(fn (string $w) => [$w => (int) ($counts[$w] ?? 0)])->all()]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->first();
        abort_if($found === null, 404);
        $found->markAsRead();

        return response()->json(['data' => ['id' => $found->id, 'read' => true]]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace' => ['required', Rule::in(self::WORKSPACES)]]);
        $count = $request->user()->unreadNotifications()->where('data->workspace', $data['workspace'])->update(['read_at' => now()]);

        return response()->json(['data' => ['marked' => $count]]);
    }
}
