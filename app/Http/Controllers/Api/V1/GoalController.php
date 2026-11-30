<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\AnalyticsGoal;
use App\Services\Analytics\GoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class GoalController
{
    use ResolvesInstagramAccount;

    public function __construct(private readonly GoalService $goals) {}

    public function index(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if (!$account) return response()->json(['data' => [], 'metrics' => AnalyticsGoal::METRICS]);

        return response()->json([
            'data' => AnalyticsGoal::query()->where('channel_account_id', $account->id)->orderBy('deadline')->get()
                ->map(fn (AnalyticsGoal $goal) => $this->goals->evaluate($goal, $account))->values(),
            'metrics' => AnalyticsGoal::METRICS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        abort_unless($account, 422, 'Hubungkan akun Instagram terlebih dahulu.');
        $data = $request->validate([
            'metric' => ['required', Rule::in(array_keys(AnalyticsGoal::METRICS))],
            'target_value' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'deadline' => ['required', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        abort_if(AnalyticsGoal::query()->where('channel_account_id', $account->id)->count() >= 10, 422, 'Maksimal 10 target per akun.');

        $goal = AnalyticsGoal::create([
            'workspace_id' => $account->workspace_id,
            'channel_account_id' => $account->id,
            'created_by' => $request->user()->id,
            'metric' => $data['metric'],
            'target_value' => $data['target_value'],
            // Baseline for progress; null when no data is stored yet.
            'start_value' => $this->goals->currentValue($account, $data['metric']),
            'start_date' => now()->toDateString(),
            'deadline' => $data['deadline'],
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['data' => $this->goals->evaluate($goal, $account)], 201);
    }

    public function destroy(Request $request, AnalyticsGoal $goal): JsonResponse
    {
        $this->authorizeWorkspace($request, (int) $goal->workspace_id);
        $goal->delete();

        return response()->json(['deleted' => true]);
    }
}
