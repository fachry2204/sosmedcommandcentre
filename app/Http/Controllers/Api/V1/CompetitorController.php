<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\Competitor;
use App\Models\InstagramAccountSnapshot;
use App\Services\Analytics\CompetitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CompetitorController
{
    use ResolvesInstagramAccount;

    private const MAX_COMPETITORS = 10;

    public function __construct(private readonly CompetitorService $competitors) {}

    public function index(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        $workspaceId = (int) $request->query('workspace_id');

        $own = null;
        if ($account) {
            $followers = InstagramAccountSnapshot::query()->where('channel_account_id', $account->id)
                ->whereNotNull('followers_count')->orderByDesc('snapshot_date')->value('followers_count');
            $own = $this->competitors->ownBenchmark($account, $followers);
        }

        return response()->json(['data' => [
            'own' => $own,
            'can_lookup' => $account !== null && $account->status === 'connected',
            'limit' => self::MAX_COMPETITORS,
            'competitors' => Competitor::query()->where('workspace_id', $workspaceId)->with('latestSnapshot')->orderBy('username')->get(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if ($unavailable = $this->accountUnavailable($account)) return $unavailable;

        $data = $request->validate(['username' => ['required', 'string', 'max:31']]);
        $username = ltrim(trim(mb_strtolower($data['username'])), '@');
        abort_unless(preg_match('/^[a-z0-9._]{1,30}$/', $username) === 1, 422, 'Username Instagram tidak valid.');
        abort_if($username === mb_strtolower((string) $account->username), 422, 'Ini adalah akun Anda sendiri.');
        abort_if(Competitor::query()->where('workspace_id', $account->workspace_id)->count() >= self::MAX_COMPETITORS, 422, 'Maksimal '.self::MAX_COMPETITORS.' kompetitor per workspace.');

        $competitor = Competitor::firstOrCreate(['workspace_id' => $account->workspace_id, 'provider' => 'instagram', 'username' => $username]);
        $this->competitors->refresh($competitor, $account);

        return response()->json(['data' => $competitor->fresh('latestSnapshot')], 201);
    }

    public function refresh(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if ($unavailable = $this->accountUnavailable($account)) return $unavailable;

        $items = Competitor::query()->where('workspace_id', $account->workspace_id)->get();
        foreach ($items as $competitor) {
            $this->competitors->refresh($competitor, $account);
        }

        return response()->json(['data' => Competitor::query()->where('workspace_id', $account->workspace_id)->with('latestSnapshot')->orderBy('username')->get()]);
    }

    public function destroy(Request $request, Competitor $competitor): JsonResponse
    {
        $this->authorizeWorkspace($request, (int) $competitor->workspace_id);
        $competitor->delete();

        return response()->json(['deleted' => true]);
    }
}
