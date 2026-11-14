<?php

use App\Domain\Admin\Http\Controllers\PlatformActivityController;
use App\Domain\Admin\Http\Controllers\SecondFactorController;
use App\Domain\Identity\Http\Controllers\LoginController;
use App\Domain\Identity\Http\Controllers\LogoutController;
use App\Domain\Identity\Http\Controllers\MeController;
use App\Domain\Identity\Http\Controllers\ProfileController;
use App\Domain\Identity\Http\Controllers\RequestLoginCodeController;
use App\Domain\Identity\Http\Controllers\SignInsController;
use App\Domain\Platform\Http\Controllers\NotificationsController;
use App\Domain\Sicala\Http\Controllers\CompanyKeyController;
use App\Domain\Sicala\Http\Controllers\ConversationsController;
use App\Domain\Sicala\Http\Controllers\StatusController;
use App\Domain\Sicala\Http\Controllers\UsageController;
use App\Domain\Tenancy\Http\Controllers\AcceptInvitationController;
use App\Domain\Tenancy\Http\Controllers\CompanyActivityController;
use App\Domain\Tenancy\Http\Controllers\CompanyController;
use App\Domain\Tenancy\Http\Controllers\CompanyLogoController;
use App\Domain\Tenancy\Http\Controllers\InvitationsController;
use App\Domain\Tenancy\Http\Controllers\MembersController;
use App\Domain\Tenancy\Http\Controllers\MyCompaniesController;
use App\Http\Controllers\V1\HealthController;
use App\Http\Controllers\V1\LiveController;
use Illuminate\Support\Facades\Route;

// Every route here is served under /api/v1 (bootstrap/app.php, apiPrefix).
// Every route requires a token except the public allowlist in tests/Feature/PublicRoutesTest.php.

// --- Public -----------------------------------------------------------------------------------

// Status (rate limit: Staging chunk, TD-004).
Route::get('/health', HealthController::class)->name('v1.health');
Route::get('/live', LiveController::class)->name('v1.live');

// Sign in by email code (P1-01). Limits: IdentityServiceProvider.
Route::post('/auth/login-code', RequestLoginCodeController::class)
    ->middleware('throttle:login-code')
    ->name('v1.auth.login-code');
Route::post('/auth/login', LoginController::class)
    ->middleware('throttle:login')
    ->name('v1.auth.login');

// --- Signed in --------------------------------------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', LogoutController::class)->name('v1.auth.logout');
    Route::get('/me', [MeController::class, 'show'])->name('v1.me.show');
    Route::patch('/me', [MeController::class, 'update'])->name('v1.me.update');

    // Profiles (P1-04): yours, your photo (uploaded straight to storage), and others' if visible.
    Route::get('/me/profile', [ProfileController::class, 'show'])->name('v1.me.profile.show');
    Route::put('/me/profile', [ProfileController::class, 'update'])->name('v1.me.profile.update');
    Route::post('/me/profile/photo/uploads', [ProfileController::class, 'requestPhotoUpload'])->name('v1.me.profile.photo.uploads.store');
    Route::post('/me/profile/photo/uploads/{upload}/confirm', [ProfileController::class, 'confirmPhotoUpload'])->whereUuid('upload')->name('v1.me.profile.photo.uploads.confirm');
    Route::get('/me/profile/photo/uploads/{upload}', [ProfileController::class, 'photoUpload'])->whereUuid('upload')->name('v1.me.profile.photo.uploads.show');
    Route::delete('/me/profile/photo', [ProfileController::class, 'removePhoto'])->name('v1.me.profile.photo.destroy');
    Route::get('/profiles/{user}', [ProfileController::class, 'showUser'])->whereUuid('user')->name('v1.profiles.show');

    // Your sign-in history (P1-05, D4).
    Route::get('/me/sign-ins', SignInsController::class)->name('v1.me.sign_ins');

    // Sícala, personal conversations (P1-06, D7): no company.
    Route::prefix('me')->name('v1.me.')->group(function () {
        Route::get('/sicala', StatusController::class)->name('sicala.status');
        Route::get('/sicala/conversations', [ConversationsController::class, 'index'])->name('sicala.conversations.index');
        Route::post('/sicala/conversations', [ConversationsController::class, 'store'])->name('sicala.conversations.store');
        Route::get('/sicala/conversations/{conversation}', [ConversationsController::class, 'show'])->name('sicala.conversations.show');
        Route::patch('/sicala/conversations/{conversation}', [ConversationsController::class, 'update'])->name('sicala.conversations.update');
        Route::delete('/sicala/conversations/{conversation}', [ConversationsController::class, 'destroy'])->name('sicala.conversations.destroy');
        Route::post('/sicala/conversations/{conversation}/messages', [ConversationsController::class, 'send'])->middleware('throttle:sicala')->name('sicala.conversations.messages');
        Route::post('/sicala/tool-runs/{run}/confirm', [ConversationsController::class, 'confirm'])->middleware('throttle:sicala')->name('sicala.tool_runs.confirm');
        Route::post('/sicala/tool-runs/{run}/reject', [ConversationsController::class, 'reject'])->middleware('throttle:sicala')->name('sicala.tool_runs.reject');
        Route::get('/sicala/usage', UsageController::class)->name('sicala.usage');
        Route::get('/sicala/usage/calls', [UsageController::class, 'calls'])->name('sicala.usage.calls');
    });

    // Notifications (P1-05, D5, D6): always your own.
    Route::get('/me/notifications', [NotificationsController::class, 'index'])->name('v1.me.notifications.index');
    Route::get('/me/notifications/unread-count', [NotificationsController::class, 'unreadCount'])->name('v1.me.notifications.unread');
    Route::post('/me/notifications/read-all', [NotificationsController::class, 'readAll'])->name('v1.me.notifications.read_all');
    Route::post('/me/notifications/{notification}/read', [NotificationsController::class, 'read'])->whereUuid('notification')->name('v1.me.notifications.read');
    Route::get('/me/notification-preferences', [NotificationsController::class, 'preferences'])->name('v1.me.notification_preferences.show');
    Route::put('/me/notification-preferences', [NotificationsController::class, 'updatePreferences'])->name('v1.me.notification_preferences.update');

    // Companies (P1-02). The switcher reads across companies (tenancy.md X10).
    Route::get('/me/companies', MyCompaniesController::class)->name('v1.me.companies');

    // The company named in X-Company; `company` checks the membership on every request (D3, D8).
    Route::middleware('company')->prefix('company')->name('v1.company.')->group(function () {
        Route::get('/', [CompanyController::class, 'show'])->name('show');
        Route::patch('/', [CompanyController::class, 'update'])->name('update');

        // Sícala, company conversations (P1-06, D7): inside the current company.
        Route::get('/sicala', StatusController::class)->name('sicala.status');
        Route::get('/sicala/conversations', [ConversationsController::class, 'index'])->name('sicala.conversations.index');
        Route::post('/sicala/conversations', [ConversationsController::class, 'store'])->name('sicala.conversations.store');
        Route::get('/sicala/conversations/{conversation}', [ConversationsController::class, 'show'])->name('sicala.conversations.show');
        Route::patch('/sicala/conversations/{conversation}', [ConversationsController::class, 'update'])->name('sicala.conversations.update');
        Route::delete('/sicala/conversations/{conversation}', [ConversationsController::class, 'destroy'])->name('sicala.conversations.destroy');
        Route::post('/sicala/conversations/{conversation}/messages', [ConversationsController::class, 'send'])->middleware('throttle:sicala')->name('sicala.conversations.messages');
        Route::post('/sicala/tool-runs/{run}/confirm', [ConversationsController::class, 'confirm'])->middleware('throttle:sicala')->name('sicala.tool_runs.confirm');
        Route::post('/sicala/tool-runs/{run}/reject', [ConversationsController::class, 'reject'])->middleware('throttle:sicala')->name('sicala.tool_runs.reject');
        Route::get('/sicala/usage', UsageController::class)->name('sicala.usage');
        Route::get('/sicala/usage/calls', [UsageController::class, 'calls'])->name('sicala.usage.calls');
        Route::get('/sicala/key', [CompanyKeyController::class, 'show'])->name('sicala.key.show');
        Route::put('/sicala/key', [CompanyKeyController::class, 'update'])->name('sicala.key.update');
        Route::delete('/sicala/key', [CompanyKeyController::class, 'destroy'])->name('sicala.key.destroy');

        // Company activity (P1-05, D4): owners and admins.
        Route::get('/activity', CompanyActivityController::class)->name('activity');

        // The company logo (P1-04): owners and admins; uploaded straight to storage.
        Route::post('/logo/uploads', [CompanyLogoController::class, 'store'])->name('logo.uploads.store');
        Route::post('/logo/uploads/{upload}/confirm', [CompanyLogoController::class, 'confirm'])->whereUuid('upload')->name('logo.uploads.confirm');
        Route::get('/logo/uploads/{upload}', [CompanyLogoController::class, 'show'])->whereUuid('upload')->name('logo.uploads.show');
        Route::delete('/logo', [CompanyLogoController::class, 'destroy'])->name('logo.destroy');

        Route::get('/members', [MembersController::class, 'index'])->name('members.index');
        Route::patch('/members/{member}', [MembersController::class, 'update'])->whereUuid('member')->name('members.update');
        Route::post('/members/{member}/disable', [MembersController::class, 'disable'])->whereUuid('member')->name('members.disable');
        Route::get('/members/{member}/profile', [MembersController::class, 'profile'])->whereUuid('member')->name('members.profile');
        Route::post('/members/{member}/enable', [MembersController::class, 'enable'])->whereUuid('member')->name('members.enable');

        Route::get('/invitations', [InvitationsController::class, 'index'])->name('invitations.index');
        Route::post('/invitations', [InvitationsController::class, 'store'])->name('invitations.store');
        Route::post('/invitations/{invitation}/resend', [InvitationsController::class, 'resend'])->whereUuid('invitation')->name('invitations.resend');
        Route::post('/invitations/{invitation}/revoke', [InvitationsController::class, 'revoke'])->whereUuid('invitation')->name('invitations.revoke');
    });

    // Accepting an invitation, by its link token: no X-Company yet (tenancy.md X11).
    Route::post('/invitations/lookup', [AcceptInvitationController::class, 'lookup'])->name('v1.invitations.lookup');
    Route::post('/invitations/accept', [AcceptInvitationController::class, 'accept'])->name('v1.invitations.accept');
});

// --- Platform admin console (P1-07, D2) ---------------------------------------------------------
// Invisible (404) to anyone but a platform admin. Everything but the four second-factor routes
// needs this device to have passed the second factor (12 hours); sensitive actions, within the last
// 15 minutes (`second.factor:fresh`).

Route::middleware(['auth:sanctum', 'platform.admin'])->prefix('admin')->group(function () {
    Route::get('/second-factor', [SecondFactorController::class, 'show'])->name('v1.admin.second_factor.show');
    Route::post('/second-factor/enrol', [SecondFactorController::class, 'enrol'])->name('v1.admin.second_factor.enrol');
    Route::post('/second-factor/confirm', [SecondFactorController::class, 'confirm'])->middleware('throttle:second-factor')->name('v1.admin.second_factor.confirm');
    Route::post('/second-factor/verify', [SecondFactorController::class, 'verify'])->middleware('throttle:second-factor')->name('v1.admin.second_factor.verify');

    Route::middleware('second.factor')->group(function () {
        Route::get('/activity', PlatformActivityController::class)->name('v1.admin.activity');
    });
});
