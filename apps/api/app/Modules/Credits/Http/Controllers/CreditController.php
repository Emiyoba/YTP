<?php

namespace App\Modules\Credits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Models\CreditEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in person's own credits: balance and history (M4.3, D-119). Read only: no request can
 * set or change a balance. What credits are and are not is stated with the balance (F1).
 */
class CreditController extends Controller
{
    public const ABOUT = 'YTP Credits are used for optional services on YTP. They are not money: they cannot be withdrawn, transferred or exchanged for cash, and they are non-refundable. They do not expire.';

    public function show(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $account = CreditAccount::where('user_id', $request->user()->id)->first();
        $page = CreditEntry::with('journal')
            ->where('account_id', $account?->id ?? '00000000-0000-0000-0000-000000000000')
            ->latest()->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => [
                'balance' => $account?->balance ?? 0,
                'about' => self::ABOUT,
                'history' => collect($page->items())->map(fn (CreditEntry $e) => [
                    'id' => $e->id,
                    'type' => $e->journal->type,
                    'reason' => $e->journal->reason,
                    'amount' => $e->amount,
                    'balance_after' => $e->balance_after,
                    'at' => $e->created_at->toIso8601String(),
                ])->all(),
            ],
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
