<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\EmployerNoticePreference;
use App\Modules\Opportunities\Services\ApplicationNotices;
use App\Modules\Opportunities\Services\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M3.10.1 (D-134 T1): how the signed-in member hears about new applications to this organisation:
 * straight away (the default) or one summary a day at 07:00 Lusaka. Owners hear about every posting;
 * recruiters about the postings they created.
 */
class EmployerNoticeController extends Controller
{
    public function __construct(private readonly Organisations $organisations, private readonly ApplicationNotices $notices) {}

    public function show(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);

        return response()->json(['data' => self::present($member->role, EmployerNoticePreference::modeFor($request->user()->id, $organisation))]);
    }

    public function update(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);
        $data = $request->validate(['mode' => ['required', Rule::in(EmployerNoticePreference::MODES)]]);
        $mode = $this->notices->setMode($request->user(), $member->organisation, $data['mode']);

        return response()->json(['data' => self::present($member->role, $mode)]);
    }

    /** @return array<string, string> */
    private static function present(string $role, string $mode): array
    {
        return [
            'mode' => $mode,
            'covers' => $role === 'owner' ? 'all_postings' : 'my_postings',
        ];
    }
}
