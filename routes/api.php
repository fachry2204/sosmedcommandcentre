<?php

use App\Http\Controllers\Api\V1\AiAssistController;
use App\Http\Controllers\Api\V1\AiSettingsController;
use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\GoalController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CompetitorController;
use App\Http\Controllers\Api\V1\ChannelAccountController;
use App\Http\Controllers\Api\V1\DigestController;
use App\Http\Controllers\Api\V1\DraftController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\InboxSyncController;
use App\Http\Controllers\Api\V1\ConversationManagementController;
use App\Http\Controllers\Api\V1\InstagramOAuthController;
use App\Http\Controllers\Api\V1\InstagramInsightsController;
use App\Http\Controllers\Api\V1\InstagramAudienceController;
use App\Http\Controllers\Api\V1\InstagramMediaController;
use App\Http\Controllers\Api\V1\InstagramReplyController;
use App\Http\Controllers\Api\V1\InstagramWebhookController;
use App\Http\Controllers\Api\V1\ReplyTemplateController;
use App\Http\Controllers\Api\V1\SharedReportController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\TrendController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceMemberController;
use App\Http\Controllers\Api\V1\WorkspaceSettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    });

    Route::get('/public/reports/{token}', [SharedReportController::class, 'show'])->middleware('throttle:60,1');

    Route::get('/integrations/instagram/callback', [InstagramOAuthController::class, 'callback'])->name('api.v1.instagram.callback');
    Route::get('/webhooks/instagram', [InstagramWebhookController::class, 'verify'])->name('api.v1.instagram.webhook.verify');
    Route::post('/webhooks/instagram', [InstagramWebhookController::class, 'receive'])->name('api.v1.instagram.webhook.receive');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::delete('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('api.v1.workspaces.index');
        Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('api.v1.workspaces.store');
        Route::patch('/workspaces/{workspace}', [WorkspaceController::class, 'update']);
        Route::delete('/workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->middleware('throttle:5,1');
        Route::get('/workspaces/{workspace}/members', [WorkspaceMemberController::class, 'index']);
        Route::post('/workspaces/{workspace}/members', [WorkspaceMemberController::class, 'store'])->middleware('throttle:20,1');
        Route::patch('/workspaces/{workspace}/members/{user}', [WorkspaceMemberController::class, 'updateRole']);
        Route::delete('/workspaces/{workspace}/members/{user}', [WorkspaceMemberController::class, 'destroy']);
        Route::get('/channels', [ChannelAccountController::class, 'index']);
        Route::get('/insights/instagram', [InstagramInsightsController::class, 'show']);
        Route::get('/instagram/audience', [InstagramAudienceController::class, 'audience']);
        Route::get('/instagram/growth', [InstagramAudienceController::class, 'growth']);
        Route::get('/instagram/media', [InstagramMediaController::class, 'index']);
        Route::get('/instagram/media/{mediaId}/insights', [InstagramMediaController::class, 'insights']);
        Route::delete('/channels/{account}', [ChannelAccountController::class, 'disconnect']);

        Route::get('/analytics/instagram/overview', [AnalyticsController::class, 'overview']);
        Route::get('/analytics/instagram/compare', [AnalyticsController::class, 'compare']);
        Route::get('/analytics/instagram/calendar', [AnalyticsController::class, 'calendar']);
        Route::post('/analytics/instagram/sync', [AnalyticsController::class, 'sync'])->middleware('throttle:6,1');
        Route::get('/analytics/instagram/export', [AnalyticsController::class, 'export']);
        Route::get('/analytics/instagram/ai-reports', [AnalyticsController::class, 'aiReports']);
        Route::post('/analytics/instagram/ai-summary', [AnalyticsController::class, 'aiSummary'])->middleware('throttle:5,1');
        Route::post('/analytics/instagram/audience-voice', [AnalyticsController::class, 'audienceVoice'])->middleware('throttle:5,1');
        Route::get('/ai-settings', [AiSettingsController::class, 'show']);
        Route::put('/ai-settings', [AiSettingsController::class, 'update'])->middleware('throttle:10,1');
        Route::post('/ai-settings/test', [AiSettingsController::class, 'test'])->middleware('throttle:5,1');
        Route::post('/ai-settings/models', [AiSettingsController::class, 'models'])->middleware('throttle:10,1');
        Route::post('/ai/captions', [AiAssistController::class, 'captions'])->middleware('throttle:10,1');
        Route::post('/inbox/{item}/suggest-reply', [AiAssistController::class, 'suggestReply'])->middleware('throttle:20,1');
        Route::get('/digest', [DigestController::class, 'show']);
        Route::put('/digest', [DigestController::class, 'update']);
        Route::post('/digest/test', [DigestController::class, 'sendTest'])->middleware('throttle:3,1');
        Route::get('/shared-reports', [SharedReportController::class, 'index']);
        Route::post('/shared-reports', [SharedReportController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('/shared-reports/{report}', [SharedReportController::class, 'revoke']);
        Route::get('/goals', [GoalController::class, 'index']);
        Route::post('/goals', [GoalController::class, 'store']);
        Route::delete('/goals/{goal}', [GoalController::class, 'destroy']);
        Route::get('/alerts', [AlertController::class, 'index']);
        Route::post('/alerts/read', [AlertController::class, 'markRead']);
        Route::get('/competitors', [CompetitorController::class, 'index']);
        Route::post('/competitors', [CompetitorController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/competitors/refresh', [CompetitorController::class, 'refresh'])->middleware('throttle:4,1');
        Route::delete('/competitors/{competitor}', [CompetitorController::class, 'destroy']);

        Route::post('/integrations/instagram/redirect', [InstagramOAuthController::class, 'redirect']);
        Route::get('/inbox', [InboxController::class, 'index']);
        Route::post('/inbox/backfill', [InboxSyncController::class, 'backfill'])->middleware('throttle:4,1');
        Route::get('/inbox/diagnostics', [InboxSyncController::class, 'diagnostics']);
        Route::get('/inbox/action-center', [InboxController::class, 'actionCenter']);
        Route::get('/news', [NewsController::class, 'index']);
        Route::get('/trends/competitors', [TrendController::class, 'competitors']);
        Route::get('/trends/hashtags', [TrendController::class, 'hashtags']);
        Route::post('/trends/hashtags', [TrendController::class, 'addHashtag'])->middleware('throttle:20,1');
        Route::delete('/trends/hashtags', [TrendController::class, 'removeHashtag']);
        Route::get('/inbox/members', [ConversationManagementController::class, 'members']);
        Route::get('/inbox/stats', [ConversationManagementController::class, 'stats']);
        Route::patch('/inbox/{item}/manage', [ConversationManagementController::class, 'update']);
        Route::get('/inbox/{item}/notes', [ConversationManagementController::class, 'notes']);
        Route::post('/inbox/{item}/notes', [ConversationManagementController::class, 'storeNote']);
        Route::get('/inbox/threads', [InboxController::class, 'threads']);
        Route::get('/inbox/threads/{channelAccount}/{senderId}', [InboxController::class, 'threadMessages']);
        Route::patch('/inbox/{item}/read', [InboxController::class, 'markRead']);
        Route::post('/inbox/{item}/reply', [InstagramReplyController::class, 'send']);
        Route::get('/drafts', [DraftController::class, 'index']);
        Route::post('/drafts', [DraftController::class, 'store']);
        Route::patch('/drafts/{draft}', [DraftController::class, 'update']);
        Route::delete('/drafts/{draft}', [DraftController::class, 'destroy']);
        Route::get('/reply-templates', [ReplyTemplateController::class, 'index']);
        Route::post('/reply-templates', [ReplyTemplateController::class, 'store']);
        Route::patch('/reply-templates/{template}', [ReplyTemplateController::class, 'update']);
        Route::delete('/reply-templates/{template}', [ReplyTemplateController::class, 'destroy']);
        Route::get('/settings', [WorkspaceSettingController::class, 'index']);
        Route::put('/settings', [WorkspaceSettingController::class, 'update']);
    });
});
