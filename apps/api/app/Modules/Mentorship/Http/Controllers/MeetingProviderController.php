<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MeetingProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The meeting-provider allow-list (H9, L2, D-161), for staff with `mentorship.settings.manage`. A provider
 * switched off stops new links; links already given stay.
 */
class MeetingProviderController extends Controller
{
    private const HOST = 'regex:/^(?=.{3,100}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => MeetingProvider::orderBy('position')->orderBy('name')->get()->map(fn (MeetingProvider $p) => $this->row($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $provider = MeetingProvider::create($data + ['position' => ((int) MeetingProvider::max('position')) + 10]);
        $this->audit->record('mentorship.meeting_provider.created', $request->user(), $provider, after: $this->row($provider));

        return response()->json(['data' => $this->row($provider)], 201);
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        $found = MeetingProvider::findOrFail($provider);
        $before = $this->row($found);
        $found->forceFill($this->validated($request, $found))->save();
        $this->audit->record('mentorship.meeting_provider.updated', $request->user(), $found, $before, $this->row($found));

        return response()->json(['data' => $this->row($found)]);
    }

    /** @return array{name: string, hosts: list<string>, active: bool} */
    private function validated(Request $request, ?MeetingProvider $existing): array
    {
        $request->merge(['hosts' => array_map(fn ($h) => is_string($h) ? strtolower(trim($h)) : $h, (array) $request->input('hosts', []))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('meeting_providers', 'name')->ignore($existing?->id)],
            'hosts' => ['required', 'array', 'min:1', 'max:10'],
            'hosts.*' => ['required', 'string', 'distinct', self::HOST],
            'active' => ['required', 'boolean'],
        ], ['hosts.*.regex' => 'Give a host name such as meet.example.com, without https:// or a path.']);

        return ['name' => trim($data['name']), 'hosts' => array_values($data['hosts']), 'active' => (bool) $data['active']];
    }

    /** @return array<string, mixed> */
    private function row(MeetingProvider $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'hosts' => $p->hosts, 'active' => $p->active];
    }
}
