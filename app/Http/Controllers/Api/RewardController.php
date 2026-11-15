<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RewardTransaction;
use App\Services\RewardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RewardController extends Controller
{
    public function __construct(private RewardService $rewards) {}

    public function wallet(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        return response()->json([
            'success' => true,
            'data' => $this->rewards->walletPayload($user),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        $rows = RewardTransaction::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(static function (RewardTransaction $tx) {
                return [
                    'id' => $tx->id,
                    'type' => $tx->type,
                    'coins' => (int) $tx->coins,
                    'balance_after' => (int) $tx->balance_after,
                    'description' => $tx->description,
                    'order_id' => $tx->order_id,
                    'created_at' => optional($tx->created_at)?->toIso8601String(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        $validated = $request->validate([
            'order_total' => 'required|numeric|min:0',
            'coins' => 'nullable|integer|min:0',
        ]);

        $preview = $this->rewards->previewRedeem(
            $user,
            (float) $validated['order_total'],
            (int) ($validated['coins'] ?? 0),
        );

        return response()->json([
            'success' => true,
            'data' => array_merge($this->rewards->walletPayload($user), $preview),
        ]);
    }
}
