<?php

use App\Domain\Admin\Http\Controllers\CompaniesController as AdminCompaniesController;
use App\Domain\Admin\Http\Controllers\FlagsController as AdminFlagsController;
use App\Domain\Admin\Http\Controllers\PlatformActivityController;
use App\Domain\Admin\Http\Controllers\SecondFactorController;
use App\Domain\Admin\Http\Controllers\UsageController as AdminUsageController;
use App\Domain\Admin\Http\Controllers\UsersController as AdminUsersController;
use App\Domain\Content\Http\Controllers\AdminContentListsController;
use App\Domain\Content\Http\Controllers\AdminStoriesController;
use App\Domain\Content\Http\Controllers\ContentListsController;
use App\Domain\Content\Http\Controllers\DiscoverController;
use App\Domain\Content\Http\Controllers\MyMaterialsController;
use App\Domain\Content\Http\Controllers\MyStoriesController;
use App\Domain\Content\Http\Controllers\ProducerDealsController;
use App\Domain\Content\Http\Controllers\WriterController;
use App\Domain\Content\Http\Controllers\WriterDealsController;
use App\Domain\Greenlight\Http\Controllers\CommitteeController;
use App\Domain\Greenlight\Http\Controllers\GreenlightListController;
use App\Domain\Greenlight\Http\Controllers\PipelineController;
use App\Domain\Identity\Http\Controllers\DevicesController;
use App\Domain\Identity\Http\Controllers\LoginController;
use App\Domain\Identity\Http\Controllers\LogoutController;
use App\Domain\Identity\Http\Controllers\MeController;
use App\Domain\Identity\Http\Controllers\ProfileController;
use App\Domain\Identity\Http\Controllers\RequestLoginCodeController;
use App\Domain\Identity\Http\Controllers\SignInOptionsController;
use App\Domain\Identity\Http\Controllers\SignInsController;
use App\Domain\Identity\Http\Controllers\SignupController;
use App\Domain\Platform\Http\Controllers\NotificationsController;
use App\Domain\Platform\Http\Controllers\StorageController;
use App\Domain\Sicala\Http\Controllers\ChatFilesController;
use App\Domain\Sicala\Http\Controllers\CompanyKeyController;
use App\Domain\Sicala\Http\Controllers\ConversationsController;
use App\Domain\Sicala\Http\Controllers\StatusController;
use App\Domain\Sicala\Http\Controllers\UsageController;
use App\Domain\Slate\Http\Controllers\BudgetController;
use App\Domain\Slate\Http\Controllers\BuyersController;
use App\Domain\Slate\Http\Controllers\CalendarFeedController;
use App\Domain\Slate\Http\Controllers\DistributionController;
use App\Domain\Slate\Http\Controllers\EventsController;
use App\Domain\Slate\Http\Controllers\PartnerInvitationsController;
use App\Domain\Slate\Http\Controllers\PartnerPeopleController;
use App\Domain\Slate\Http\Controllers\PitchesController;
use App\Domain\Slate\Http\Controllers\PreproController;
use App\Domain\Slate\Http\Controllers\ProjectAutofillController;
use App\Domain\Slate\Http\Controllers\ProjectCoverController;
use App\Domain\Slate\Http\Controllers\ProjectDocumentsController;
use App\Domain\Slate\Http\Controllers\ProjectGroupsController;
use App\Domain\Slate\Http\Controllers\ProjectMediaController;
use App\Domain\Slate\Http\Controllers\ProjectOptionsController;
use App\Domain\Slate\Http\Controllers\ProjectPartnersController;
use App\Domain\Slate\Http\Controllers\ProjectPeopleController;
use App\Domain\Slate\Http\Controllers\ProjectsController;
use App\Domain\Slate\Http\Controllers\ProjectShareLinkController;
use App\Domain\Slate\Http\Controllers\ProjectTranscriptionController;
use App\Domain\Slate\Http\Controllers\ProjectWorkController;
use App\Domain\Slate\Http\Controllers\PublicShareController;
use App\Domain\Slate\Http\Controllers\ShortlistController;
use App\Domain\Slate\Http\Controllers\ShowcasesController;
use App\Domain\Slate\Http\Controllers\SlateMetaController;
use App\Domain\Slate\Http\Controllers\TasksController;
use App\Domain\Slate\Http\Middleware\PublicPageHeaders;
use App\Domain\Tenancy\Http\Controllers\AcceptInvitationController;
use App\Domain\Tenancy\Http\Controllers\CompanyActivityController;
use App\Domain\Tenancy\Http\Controllers\CompanyController;
use App\Domain\Tenancy\Http\Controllers\CompanyLogoController;
use App\Domain\Tenancy\Http\Controllers\GroupsController;
use App\Domain\Tenancy\Http\Controllers\InvitationsController;
use App\Domain\Tenancy\Http\Controllers\LeaveCompanyController;
use App\Domain\Tenancy\Http\Controllers\MembersController;
use App\Domain\Tenancy\Http\Controllers\MyCompaniesController;
use App\Domain\Tenancy\Http\Controllers\PartnerCodeController;
use App\Http\Controllers\V1\HealthController;
use App\Http\Controllers\V1\LiveController;
use App\Http\Middleware\ThrottleHealth;
use Illuminate\Support\Facades\Route;

// Every route here is served under /api/v1 (bootstrap/app.php, apiPrefix).
// Every route requires a token except the public allowlist in tests/Feature/PublicRoutesTest.php.

// --- Public -----------------------------------------------------------------------------------

// Status. /health is limited per client address (TD-004, after TD-010); /live is the load
// balancer's check and is not limited.
Route::get('/health', HealthController::class)->middleware(ThrottleHealth::class)->name('v1.health');
Route::get('/live', LiveController::class)->name('v1.live');

// Sign in by email code (P1-01). Limits: IdentityServiceProvider.
Route::post('/auth/login-code', RequestLoginCodeController::class)
    ->middleware('throttle:login-code')
    ->name('v1.auth.login-code');
Route::post('/auth/login', LoginController::class)
    ->middleware('throttle:login')
    ->name('v1.auth.login');
// Writer self sign-up (P4, Clearance Q3): 404 while `signup.open` is off. Limits: IdentityServiceProvider.
// CH-012: and while `content.enabled` is off.
Route::post('/auth/signup', [SignupController::class, 'request'])
    ->middleware(['content:writers', 'throttle:signup-code'])
    ->name('v1.auth.signup');
Route::post('/auth/signup/verify', [SignupController::class, 'verify'])
    ->middleware(['content:writers', 'throttle:signup'])
    ->name('v1.auth.signup.verify');
// What the sign-in page shows (CH-005: the staging marker).
Route::get('/auth/options', SignInOptionsController::class)
    ->middleware('throttle:auth-options')
    ->name('v1.auth.options');

// A client's pages for a shared project or a showcase (P2-04, DA-T5): no token of a person, no company header.
// Headers no-store and noindex (DA-T8); limits: SlateServiceProvider and PublicShareController (DA-T7).
Route::middleware([PublicPageHeaders::class, 'throttle:public-share'])->prefix('public')->name('v1.public.')->group(function () {
    Route::get('/share/{token}', [PublicShareController::class, 'show'])->name('share.show');
    Route::get('/showcase/{token}', [PublicShareController::class, 'showcase'])->name('showcase.show');
    Route::get('/showcase/{token}/projects/{projectId}', [PublicShareController::class, 'showcaseProject'])->name('showcase.project');
    Route::post('/{kind}/{token}/documents/{document}/url', [PublicShareController::class, 'documentUrl'])->whereIn('kind', ['share', 'showcase'])->name('documents.url');
    // CH-010 T6: a person's calendar subscribe link (X12, S9); the same limits as the pages above,
    // and at most 60 fetches an hour per link (CalendarFeeds).
    Route::get('/calendar/{token}.ics', [CalendarFeedController::class, 'feed'])->name('calendar.feed');
});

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

    // Your signed-in devices (P1-07, D6).
    Route::get('/me/devices', [DevicesController::class, 'index'])->name('v1.me.devices.index');
    Route::delete('/me/devices/{device}', [DevicesController::class, 'destroy'])->whereUuid('device')->name('v1.me.devices.destroy');
    Route::post('/me/devices/sign-out-others', [DevicesController::class, 'signOutOthers'])->name('v1.me.devices.sign_out_others');

    // P4 (content, run 1): the writer persona and the writer's own stories and materials. No
    // company: X-Company is ignored (tenancy.md P4). Becoming a writer needs only an account.
    Route::post('/me/writer', [WriterController::class, 'store'])->middleware('content:writers')->name('v1.me.writer.store');
    // P4 run 3 (V4): the formats and genres, platform vocabulary, for any signed-in person.
    Route::get('/content-lists', ContentListsController::class)->name('v1.content_lists.index');
    // CH-012: the writer's side exists only while `content.enabled` is on (404 otherwise).
    Route::middleware(['content:writers', 'writer'])->prefix('me')->name('v1.me.')->group(function () {
        Route::get('/writer', [WriterController::class, 'show'])->name('writer.show');
        Route::patch('/writer', [WriterController::class, 'update'])->name('writer.update');
        Route::get('/stories', [MyStoriesController::class, 'index'])->name('stories.index');
        Route::post('/stories', [MyStoriesController::class, 'store'])->name('stories.store');
        Route::get('/stories/{story}', [MyStoriesController::class, 'show'])->whereUuid('story')->name('stories.show');
        Route::patch('/stories/{story}', [MyStoriesController::class, 'update'])->whereUuid('story')->name('stories.update');
        Route::post('/stories/{story}/publish', [MyStoriesController::class, 'publish'])->whereUuid('story')->name('stories.publish');
        Route::post('/stories/{story}/withdraw', [MyStoriesController::class, 'withdraw'])->whereUuid('story')->name('stories.withdraw');
        Route::get('/stories/{story}/documents', [MyMaterialsController::class, 'index'])->whereUuid('story')->name('stories.documents.index');
        Route::post('/stories/{story}/documents/uploads', [MyMaterialsController::class, 'upload'])->whereUuid('story')->name('stories.documents.upload');
        Route::post('/stories/{story}/documents/uploads/{upload}/confirm', [MyMaterialsController::class, 'confirm'])->whereUuid(['story', 'upload'])->name('stories.documents.confirm');
        Route::get('/stories/{story}/documents/uploads/{upload}', [MyMaterialsController::class, 'uploadState'])->whereUuid(['story', 'upload'])->name('stories.documents.upload-state');
        Route::post('/stories/{story}/videos/uploads', [MyMaterialsController::class, 'startVideo'])->whereUuid('story')->name('stories.videos.start');
        Route::post('/stories/{story}/videos/uploads/{upload}/parts', [MyMaterialsController::class, 'partUrls'])->whereUuid(['story', 'upload'])->name('stories.videos.part-urls');
        Route::get('/stories/{story}/videos/uploads/{upload}/parts', [MyMaterialsController::class, 'parts'])->whereUuid(['story', 'upload'])->name('stories.videos.parts');
        Route::post('/stories/{story}/videos/uploads/{upload}/complete', [MyMaterialsController::class, 'completeVideo'])->whereUuid(['story', 'upload'])->name('stories.videos.complete');
        Route::patch('/stories/{story}/documents/{document}', [MyMaterialsController::class, 'update'])->whereUuid(['story', 'document'])->name('stories.documents.update');
        Route::delete('/stories/{story}/documents/{document}', [MyMaterialsController::class, 'destroy'])->whereUuid(['story', 'document'])->name('stories.documents.destroy');
        Route::get('/stories/{story}/documents/{document}/link', [MyMaterialsController::class, 'link'])->whereUuid(['story', 'document'])->name('stories.documents.link');
        // P4 run 2: the offers and access requests on the writer's stories (X1, X2) and the answers (S10).
        Route::get('/stories/{story}/requests', [WriterDealsController::class, 'requests'])->whereUuid('story')->name('stories.requests');
        Route::post('/requests/{accessRequest}/{answer}', [WriterDealsController::class, 'answerRequest'])->whereUuid('accessRequest')->whereIn('answer', ['grant', 'decline', 'revoke'])->name('requests.answer');
        Route::get('/offers', [WriterDealsController::class, 'index'])->name('offers.index');
        Route::get('/offers/{offer}', [WriterDealsController::class, 'show'])->whereUuid('offer')->name('offers.show');
        Route::post('/offers/{offer}/counter', [WriterDealsController::class, 'counter'])->whereUuid('offer')->name('offers.counter');
        Route::post('/offers/{offer}/accept', [WriterDealsController::class, 'accept'])->whereUuid('offer')->name('offers.accept');
        Route::post('/offers/{offer}/decline', [WriterDealsController::class, 'decline'])->whereUuid('offer')->name('offers.decline');
        Route::get('/content/counts', [WriterDealsController::class, 'counts'])->name('content.counts');
        // P4 run 3 (P12, Q6): Sícala in the Content door, the writer's own; no company. The route
        // names set the door (ScopeResolver::CONTENT_ROUTES).
        Route::get('/content/sicala', StatusController::class)->name('content.sicala.status');
        Route::get('/content/sicala/conversations', [ConversationsController::class, 'index'])->name('content.sicala.conversations.index');
        Route::post('/content/sicala/conversations', [ConversationsController::class, 'store'])->name('content.sicala.conversations.store');
        Route::get('/content/sicala/conversations/{conversation}', [ConversationsController::class, 'show'])->name('content.sicala.conversations.show');
        Route::patch('/content/sicala/conversations/{conversation}', [ConversationsController::class, 'update'])->name('content.sicala.conversations.update');
        Route::delete('/content/sicala/conversations/{conversation}', [ConversationsController::class, 'destroy'])->name('content.sicala.conversations.destroy');
        Route::post('/content/sicala/conversations/{conversation}/messages', [ConversationsController::class, 'send'])->middleware('throttle:sicala')->name('content.sicala.conversations.messages');
        Route::post('/content/sicala/tool-runs/{run}/confirm', [ConversationsController::class, 'confirm'])->middleware('throttle:sicala')->name('content.sicala.tool_runs.confirm');
        Route::post('/content/sicala/tool-runs/{run}/reject', [ConversationsController::class, 'reject'])->middleware('throttle:sicala')->name('content.sicala.tool_runs.reject');
        Route::get('/content/sicala/usage', UsageController::class)->name('content.sicala.usage');
    });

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
        // Leave this company yourself (P1-07, D6; TD-022).
        Route::post('/leave', LeaveCompanyController::class)->name('leave');
        // P2-05 (D-B6, C5): storage used against the quota, and what deleted files will free.
        Route::get('/storage', StorageController::class)->name('storage');
        // P2-02 half 2 (D7): the company's partner code; co-production invitations received; leaving one.
        Route::get('/partner-code', [PartnerCodeController::class, 'show'])->name('partner-code.show');
        Route::post('/partner-code', [PartnerCodeController::class, 'rotate'])->name('partner-code.rotate');
        Route::get('/partner-invitations', [PartnerInvitationsController::class, 'index'])->name('partner-invitations.index');
        Route::post('/partner-invitations/{invitation}/accept', [PartnerInvitationsController::class, 'accept'])->whereUuid('invitation')->name('partner-invitations.accept');
        Route::post('/partner-invitations/{invitation}/decline', [PartnerInvitationsController::class, 'decline'])->whereUuid('invitation')->name('partner-invitations.decline');
        Route::post('/partnerships/{partnership}/leave', [PartnerInvitationsController::class, 'leave'])->whereUuid('partnership')->name('partnerships.leave');

        // Sícala, company conversations (P1-06, D7): inside the current company.
        Route::get('/sicala', StatusController::class)->name('sicala.status');
        // P2-06 C-S4 (QC10 = A): the cost of reading documents, before a large read.
        Route::post('/sicala/documents/estimate', [ConversationsController::class, 'estimate'])->name('sicala.documents.estimate');
        // P2-06 C-S5 (D-C3): files dropped into a company conversation, private to its owner.
        Route::get('/sicala/conversations/{conversation}/files', [ChatFilesController::class, 'index'])->name('sicala.files.index');
        Route::post('/sicala/conversations/{conversation}/files', [ChatFilesController::class, 'upload'])->name('sicala.files.upload');
        Route::post('/sicala/conversations/{conversation}/files/{upload}/confirm', [ChatFilesController::class, 'confirm'])->whereUuid('upload')->name('sicala.files.confirm');
        Route::get('/sicala/conversations/{conversation}/files/{upload}', [ChatFilesController::class, 'state'])->whereUuid('upload')->name('sicala.files.state');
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
        // CH-008: groups of the company's people (owners and admins manage; a member reads their own).
        Route::get('/groups', [GroupsController::class, 'index'])->name('groups.index');
        Route::post('/groups', [GroupsController::class, 'store'])->name('groups.store');
        Route::patch('/groups/{group}', [GroupsController::class, 'update'])->whereUuid('group')->name('groups.update');
        Route::delete('/groups/{group}', [GroupsController::class, 'destroy'])->whereUuid('group')->name('groups.destroy');
        Route::post('/groups/{group}/members', [GroupsController::class, 'addMember'])->whereUuid('group')->name('groups.members.store');
        Route::delete('/groups/{group}/members/{user}', [GroupsController::class, 'removeMember'])->whereUuid(['group', 'user'])->name('groups.members.destroy');

        Route::get('/invitations', [InvitationsController::class, 'index'])->name('invitations.index');
        Route::post('/invitations', [InvitationsController::class, 'store'])->name('invitations.store');
        Route::post('/invitations/{invitation}/resend', [InvitationsController::class, 'resend'])->whereUuid('invitation')->name('invitations.resend');
        Route::post('/invitations/{invitation}/revoke', [InvitationsController::class, 'revoke'])->whereUuid('invitation')->name('invitations.revoke');
    });

    // The Slate (P2-01): projects of the company named in X-Company, the board's lists, and the
    // company's own formats and genres. {project} resolves through ProjectAccess (404 otherwise).
    Route::middleware('company')->name('v1.')->group(function () {
        Route::get('/slate/meta', SlateMetaController::class)->name('slate.meta');
        Route::get('/slate/options', [ProjectOptionsController::class, 'index'])->name('slate.options.index');
        Route::post('/slate/options/{kind}', [ProjectOptionsController::class, 'store'])->whereIn('kind', ['formats', 'genres'])->name('slate.options.store');
        Route::patch('/slate/options/{kind}/{option}', [ProjectOptionsController::class, 'update'])->whereIn('kind', ['formats', 'genres'])->whereUuid('option')->name('slate.options.update');
        Route::delete('/slate/options/{kind}/{option}', [ProjectOptionsController::class, 'destroy'])->whereIn('kind', ['formats', 'genres'])->whereUuid('option')->name('slate.options.destroy');

        // P2-04: sales (QA2, QA3): the company's own people; externals and partners 403.
        Route::get('/buyers', [BuyersController::class, 'index'])->name('buyers.index');
        Route::post('/buyers', [BuyersController::class, 'store'])->name('buyers.store');
        Route::patch('/buyers/{buyer}', [BuyersController::class, 'update'])->whereUuid('buyer')->name('buyers.update');
        Route::delete('/buyers/{buyer}', [BuyersController::class, 'destroy'])->whereUuid('buyer')->name('buyers.destroy');
        Route::get('/showcases', [ShowcasesController::class, 'index'])->name('showcases.index');
        Route::post('/showcases', [ShowcasesController::class, 'store'])->name('showcases.store');
        Route::patch('/showcases/{showcase}', [ShowcasesController::class, 'update'])->whereUuid('showcase')->name('showcases.update');
        Route::post('/showcases/{showcase}/regenerate', [ShowcasesController::class, 'regenerate'])->whereUuid('showcase')->name('showcases.regenerate');
        Route::delete('/showcases/{showcase}', [ShowcasesController::class, 'destroy'])->whereUuid('showcase')->name('showcases.destroy');
        Route::get('/pitches', [PitchesController::class, 'index'])->name('pitches.index');
        Route::post('/pitches', [PitchesController::class, 'store'])->name('pitches.store');
        Route::patch('/pitches/{pitch}', [PitchesController::class, 'update'])->whereUuid('pitch')->name('pitches.update');
        Route::delete('/pitches/{pitch}', [PitchesController::class, 'destroy'])->whereUuid('pitch')->name('pitches.destroy');

        // CH-012: the company's Content exists only while `content.enabled` is on for it (404 otherwise).
        Route::middleware('content:company')->group(function () {
            // P4 (content, run 1): Discover and a story's page; owners, admins and members only (Q5).
            Route::get('/content/stories', [DiscoverController::class, 'index'])->name('content.stories.index');
            Route::get('/content/stories/{story}', [DiscoverController::class, 'show'])->whereUuid('story')->name('content.stories.show');
            Route::get('/content/stories/{story}/documents/{document}/link', [DiscoverController::class, 'link'])->whereUuid(['story', 'document'])->name('content.stories.documents.link');
            // P4 run 2: access requests (internal people) and offers (owners and admins make, revise, withdraw).
            Route::post('/content/stories/{story}/requests', [ProducerDealsController::class, 'requestAccess'])->whereUuid('story')->name('content.stories.requests');
            Route::post('/content/stories/{story}/offers', [ProducerDealsController::class, 'store'])->whereUuid('story')->name('content.stories.offers');
            Route::get('/content/offers', [ProducerDealsController::class, 'index'])->name('content.offers.index');
            Route::get('/content/offers/{offer}', [ProducerDealsController::class, 'show'])->whereUuid('offer')->name('content.offers.show');
            Route::post('/content/offers/{offer}/revise', [ProducerDealsController::class, 'revise'])->whereUuid('offer')->name('content.offers.revise');
            Route::post('/content/offers/{offer}/withdraw', [ProducerDealsController::class, 'withdraw'])->whereUuid('offer')->name('content.offers.withdraw');
            Route::get('/content/counts', [ProducerDealsController::class, 'counts'])->name('content.counts');
        });

        Route::get('/projects', [ProjectsController::class, 'index'])->name('projects.index');
        Route::get('/projects/people', [ProjectsController::class, 'people'])->name('projects.people');
        Route::post('/projects', [ProjectsController::class, 'store'])->name('projects.store');
        // CH-010 part A: tasks (the company's owners, admins and members; TaskAccess).
        Route::get('/tasks', [TasksController::class, 'index'])->name('tasks.index');
        Route::get('/tasks/counts', [TasksController::class, 'counts'])->name('tasks.counts');
        Route::post('/tasks', [TasksController::class, 'store'])->name('tasks.store');
        Route::get('/tasks/{task}', [TasksController::class, 'show'])->whereUuid('task')->name('tasks.show');
        Route::patch('/tasks/{task}', [TasksController::class, 'update'])->whereUuid('task')->name('tasks.update');
        Route::post('/tasks/{task}/status', [TasksController::class, 'status'])->whereUuid('task')->name('tasks.status');
        Route::delete('/tasks/{task}', [TasksController::class, 'destroy'])->whereUuid('task')->name('tasks.destroy');
        Route::get('/tasks/{task}/comments', [TasksController::class, 'comments'])->whereUuid('task')->name('tasks.comments.index');
        Route::post('/tasks/{task}/comments', [TasksController::class, 'comment'])->whereUuid('task')->name('tasks.comments.store');
        Route::delete('/tasks/{task}/comments/{comment}', [TasksController::class, 'deleteComment'])->whereUuid(['task', 'comment'])->name('tasks.comments.destroy');
        // CH-010 part B: the calendar (the company's owners, admins and members; EventAccess, K1).
        Route::get('/events', [EventsController::class, 'index'])->name('events.index');
        Route::post('/events', [EventsController::class, 'store'])->name('events.store');
        Route::get('/events/{event}', [EventsController::class, 'show'])->whereUuid('event')->name('events.show');
        Route::patch('/events/{event}', [EventsController::class, 'update'])->whereUuid('event')->name('events.update');
        Route::delete('/events/{event}', [EventsController::class, 'destroy'])->whereUuid('event')->name('events.destroy');
        Route::put('/events/{event}/invitees', [EventsController::class, 'invitees'])->whereUuid('event')->name('events.invitees.update');
        // CH-010 part C: the person's calendar subscribe link in this company (T6; one per person).
        Route::get('/me/calendar-feed', [CalendarFeedController::class, 'show'])->name('me.calendar_feed.show');
        Route::post('/me/calendar-feed', [CalendarFeedController::class, 'store'])->name('me.calendar_feed.store');
        Route::patch('/me/calendar-feed', [CalendarFeedController::class, 'update'])->name('me.calendar_feed.update');
        Route::delete('/me/calendar-feed', [CalendarFeedController::class, 'destroy'])->name('me.calendar_feed.destroy');
        Route::get('/projects/{project}', [ProjectsController::class, 'show'])->whereUuid('project')->name('projects.show');
        Route::patch('/projects/{project}', [ProjectsController::class, 'update'])->whereUuid('project')->name('projects.update');
        Route::post('/projects/{project}/stage', [ProjectsController::class, 'move'])->whereUuid('project')->name('projects.stage');
        Route::post('/projects/{project}/archive', [ProjectsController::class, 'archive'])->whereUuid('project')->name('projects.archive');
        Route::post('/projects/{project}/restore', [ProjectsController::class, 'restore'])->whereUuid('project')->name('projects.restore');
        Route::put('/projects/{project}/checklist/{itemKey}', [ProjectWorkController::class, 'checklist'])->whereUuid('project')->where('itemKey', '[a-z_]{3,30}')->name('projects.checklist');
        Route::get('/projects/{project}/comments', [ProjectWorkController::class, 'comments'])->whereUuid('project')->name('projects.comments.index');
        Route::post('/projects/{project}/comments', [ProjectWorkController::class, 'comment'])->whereUuid('project')->name('projects.comments.store');
        Route::delete('/projects/{project}/comments/{comment}', [ProjectWorkController::class, 'deleteComment'])->whereUuid(['project', 'comment'])->name('projects.comments.destroy');
        Route::post('/projects/{project}/links', [ProjectWorkController::class, 'link'])->whereUuid('project')->name('projects.links.store');
        Route::delete('/projects/{project}/links/{link}', [ProjectWorkController::class, 'unlink'])->whereUuid(['project', 'link'])->name('projects.links.destroy');
        // P2-03: a project's documents (D2–D7).
        Route::get('/projects/{project}/documents', [ProjectDocumentsController::class, 'index'])->whereUuid('project')->name('projects.documents.index');
        Route::post('/projects/{project}/documents/uploads', [ProjectDocumentsController::class, 'upload'])->whereUuid('project')->name('projects.documents.upload');
        Route::post('/projects/{project}/documents/uploads/{upload}/confirm', [ProjectDocumentsController::class, 'confirm'])->whereUuid(['project', 'upload'])->name('projects.documents.confirm');
        Route::get('/projects/{project}/documents/uploads/{upload}', [ProjectDocumentsController::class, 'uploadState'])->whereUuid(['project', 'upload'])->name('projects.documents.upload-state');
        Route::patch('/projects/{project}/documents/{document}', [ProjectDocumentsController::class, 'update'])->whereUuid(['project', 'document'])->name('projects.documents.update');
        Route::delete('/projects/{project}/documents/{document}', [ProjectDocumentsController::class, 'destroy'])->whereUuid(['project', 'document'])->name('projects.documents.destroy');
        Route::post('/projects/{project}/autofill', [ProjectAutofillController::class, 'start'])->whereUuid('project')->name('projects.autofill.start');
        Route::get('/projects/{project}/autofill/estimate', [ProjectAutofillController::class, 'estimate'])->whereUuid('project')->name('projects.autofill.estimate');
        Route::get('/projects/{project}/autofill/{run}', [ProjectAutofillController::class, 'show'])->whereUuid(['project', 'run'])->name('projects.autofill.show');
        Route::post('/projects/{project}/cover/uploads', [ProjectCoverController::class, 'upload'])->whereUuid('project')->name('projects.cover.upload');
        Route::post('/projects/{project}/cover/uploads/{upload}/confirm', [ProjectCoverController::class, 'confirm'])->whereUuid(['project', 'upload'])->name('projects.cover.confirm');
        Route::get('/projects/{project}/cover/uploads/{upload}', [ProjectCoverController::class, 'uploadState'])->whereUuid(['project', 'upload'])->name('projects.cover.upload-state');
        Route::delete('/projects/{project}/cover', [ProjectCoverController::class, 'destroy'])->whereUuid('project')->name('projects.cover.destroy');
        // P2-06 C-S6 (QC6 = C): a cover from a PDF page: the page thumbnails, then the page chosen.
        Route::get('/projects/{project}/documents/{document}/pages', [ProjectCoverController::class, 'pages'])->whereUuid(['project', 'document'])->name('projects.documents.pages');
        Route::post('/projects/{project}/cover/from-page', [ProjectCoverController::class, 'fromPage'])->whereUuid('project')->name('projects.cover.from-page');
        Route::get('/projects/{project}/share-link', [ProjectShareLinkController::class, 'show'])->whereUuid('project')->name('projects.share_link.show');
        Route::post('/projects/{project}/share-link', [ProjectShareLinkController::class, 'store'])->whereUuid('project')->name('projects.share_link.store');
        Route::patch('/projects/{project}/share-link', [ProjectShareLinkController::class, 'update'])->whereUuid('project')->name('projects.share_link.update');
        Route::post('/projects/{project}/share-link/regenerate', [ProjectShareLinkController::class, 'regenerate'])->whereUuid('project')->name('projects.share_link.regenerate');
        Route::delete('/projects/{project}/share-link', [ProjectShareLinkController::class, 'destroy'])->whereUuid('project')->name('projects.share_link.destroy');
        Route::get('/projects/{project}/documents/{document}/url', [ProjectDocumentsController::class, 'url'])->whereUuid(['project', 'document'])->name('projects.documents.url');
        // P2-06 C-S4 (QC9 = A): a scanned PDF's transcription by Sícala: the estimate, then start.
        Route::get('/projects/{project}/documents/{document}/transcription', [ProjectTranscriptionController::class, 'show'])->whereUuid(['project', 'document'])->name('projects.documents.transcription');
        Route::post('/projects/{project}/documents/{document}/transcription', [ProjectTranscriptionController::class, 'start'])->whereUuid(['project', 'document'])->name('projects.documents.transcribe');
        // P2-02 (D4): who is on a project; owners and admins add and remove.
        // P2-05: the budget plan (DB-11 = B).
        Route::get('/projects/{project}/budget', [BudgetController::class, 'show'])->whereUuid('project')->name('projects.budget.show');
        Route::patch('/projects/{project}/budget', [BudgetController::class, 'currency'])->whereUuid('project')->name('projects.budget.currency');
        Route::post('/projects/{project}/budget/standard', [BudgetController::class, 'standard'])->whereUuid('project')->name('projects.budget.standard');
        Route::post('/projects/{project}/budget/categories', [BudgetController::class, 'storeCategory'])->whereUuid('project')->name('projects.budget.categories.store');
        Route::patch('/projects/{project}/budget/categories/{category}', [BudgetController::class, 'updateCategory'])->whereUuid(['project', 'category'])->name('projects.budget.categories.update');
        Route::delete('/projects/{project}/budget/categories/{category}', [BudgetController::class, 'destroyCategory'])->whereUuid(['project', 'category'])->name('projects.budget.categories.destroy');
        Route::post('/projects/{project}/budget/categories/{category}/items', [BudgetController::class, 'storeItem'])->whereUuid(['project', 'category'])->name('projects.budget.items.store');
        Route::patch('/projects/{project}/budget/items/{item}', [BudgetController::class, 'updateItem'])->whereUuid(['project', 'item'])->name('projects.budget.items.update');
        Route::delete('/projects/{project}/budget/items/{item}', [BudgetController::class, 'destroyItem'])->whereUuid(['project', 'item'])->name('projects.budget.items.destroy');

        // P2-05: post-production and delivery media (D-B6): videos in parts, playback, viewing links.
        Route::post('/projects/{project}/videos/uploads', [ProjectMediaController::class, 'startVideo'])->whereUuid('project')->name('projects.videos.start');
        Route::post('/projects/{project}/videos/uploads/{upload}/parts', [ProjectMediaController::class, 'partUrls'])->whereUuid(['project', 'upload'])->name('projects.videos.part-urls');
        Route::get('/projects/{project}/videos/uploads/{upload}/parts', [ProjectMediaController::class, 'parts'])->whereUuid(['project', 'upload'])->name('projects.videos.parts');
        Route::post('/projects/{project}/videos/uploads/{upload}/complete', [ProjectMediaController::class, 'completeVideo'])->whereUuid(['project', 'upload'])->name('projects.videos.complete');
        Route::get('/projects/{project}/documents/{document}/playback', [ProjectMediaController::class, 'playback'])->whereUuid(['project', 'document'])->name('projects.documents.playback');
        Route::get('/projects/{project}/media-links', [ProjectMediaController::class, 'links'])->whereUuid('project')->name('projects.media-links.index');
        Route::post('/projects/{project}/media-links', [ProjectMediaController::class, 'addLink'])->whereUuid('project')->name('projects.media-links.store');
        Route::delete('/projects/{project}/media-links/{link}', [ProjectMediaController::class, 'removeLink'])->whereUuid(['project', 'link'])->name('projects.media-links.destroy');
        // P2-05: the distribution list and notify (DB-5, DB-7 = A).
        Route::get('/projects/{project}/distribution', [DistributionController::class, 'index'])->whereUuid('project')->name('projects.distribution.index');
        Route::post('/projects/{project}/distribution', [DistributionController::class, 'store'])->whereUuid('project')->name('projects.distribution.store');
        Route::get('/projects/{project}/distribution/addresses', [DistributionController::class, 'addresses'])->whereUuid('project')->name('projects.distribution.addresses');
        Route::patch('/projects/{project}/distribution/{contact}', [DistributionController::class, 'update'])->whereUuid(['project', 'contact'])->name('projects.distribution.update');
        Route::delete('/projects/{project}/distribution/{contact}', [DistributionController::class, 'destroy'])->whereUuid(['project', 'contact'])->name('projects.distribution.destroy');
        // P2-05: pre-production lists.
        Route::get('/projects/{project}/prepro', [PreproController::class, 'index'])->whereUuid('project')->name('projects.prepro.index');
        Route::post('/projects/{project}/prepro', [PreproController::class, 'store'])->whereUuid('project')->name('projects.prepro.store');
        Route::patch('/projects/{project}/prepro/{item}', [PreproController::class, 'update'])->whereUuid(['project', 'item'])->name('projects.prepro.update');
        Route::delete('/projects/{project}/prepro/{item}', [PreproController::class, 'destroy'])->whereUuid(['project', 'item'])->name('projects.prepro.destroy');
        // P2-05: the talent shortlist.
        Route::get('/projects/{project}/shortlist', [ShortlistController::class, 'index'])->whereUuid('project')->name('projects.shortlist.index');
        Route::post('/projects/{project}/shortlist', [ShortlistController::class, 'store'])->whereUuid('project')->name('projects.shortlist.store');
        Route::patch('/projects/{project}/shortlist/{candidate}', [ShortlistController::class, 'update'])->whereUuid(['project', 'candidate'])->name('projects.shortlist.update');
        Route::delete('/projects/{project}/shortlist/{candidate}', [ShortlistController::class, 'destroy'])->whereUuid(['project', 'candidate'])->name('projects.shortlist.destroy');

        Route::get('/projects/{project}/people', [ProjectPeopleController::class, 'index'])->whereUuid('project')->name('projects.people.index');
        Route::post('/projects/{project}/people', [ProjectPeopleController::class, 'store'])->whereUuid('project')->name('projects.people.store');
        Route::delete('/projects/{project}/people/{user}', [ProjectPeopleController::class, 'destroy'])->whereUuid(['project', 'user'])->name('projects.people.destroy');
        // CH-008: groups on a project (the project's own company only).
        Route::get('/projects/{project}/groups', [ProjectGroupsController::class, 'index'])->whereUuid('project')->name('projects.groups.index');
        Route::post('/projects/{project}/groups', [ProjectGroupsController::class, 'store'])->whereUuid('project')->name('projects.groups.store');
        Route::delete('/projects/{project}/groups/{group}', [ProjectGroupsController::class, 'destroy'])->whereUuid(['project', 'group'])->name('projects.groups.destroy');
        // P2-02 half 2 (D7, D8): the companies co-producing a project (its owner's owners and admins).
        Route::get('/projects/{project}/partners', [ProjectPartnersController::class, 'index'])->whereUuid('project')->name('projects.partners.index');
        Route::post('/projects/{project}/partners', [ProjectPartnersController::class, 'store'])->whereUuid('project')->name('projects.partners.store');
        Route::patch('/projects/{project}/partners/{partnership}', [ProjectPartnersController::class, 'update'])->whereUuid(['project', 'partnership'])->name('projects.partners.update');
        Route::delete('/projects/{project}/partners/{partnership}', [ProjectPartnersController::class, 'destroy'])->whereUuid(['project', 'partnership'])->name('projects.partners.destroy');
        // The partner's own people on a shared project (D9, P16 = B): its owners and admins.
        Route::get('/projects/{project}/partner-people', [PartnerPeopleController::class, 'index'])->whereUuid('project')->name('projects.partner-people.index');
        Route::post('/projects/{project}/partner-people', [PartnerPeopleController::class, 'store'])->whereUuid('project')->name('projects.partner-people.store');
        Route::delete('/projects/{project}/partner-people/{user}', [PartnerPeopleController::class, 'destroy'])->whereUuid(['project', 'user'])->name('projects.partner-people.destroy');
    });

    // P3: the greenlight committee. A pipeline is reached through {glProject} (GreenlightAccess: insiders
    // and participants; 404 otherwise), never through the Slate's {project} binding.
    Route::middleware('company')->name('v1.greenlight.')->prefix('greenlight')->group(function () {
        Route::get('/committee', [CommitteeController::class, 'index'])->name('committee.index');
        Route::post('/committee', [CommitteeController::class, 'store'])->name('committee.store');
        Route::delete('/committee/{user}', [CommitteeController::class, 'destroy'])->whereUuid('user')->name('committee.destroy');
        Route::get('', GreenlightListController::class)->name('index');
    });
    Route::middleware('company')->name('v1.greenlight.')->group(function () {
        Route::get('/projects/{glProject}/greenlight', [PipelineController::class, 'show'])->whereUuid('glProject')->name('show');
        Route::post('/projects/{glProject}/greenlight', [PipelineController::class, 'start'])->whereUuid('glProject')->name('start');
        Route::delete('/projects/{glProject}/greenlight', [PipelineController::class, 'cancel'])->whereUuid('glProject')->name('cancel');
        Route::patch('/projects/{glProject}/greenlight/intake', [PipelineController::class, 'intake'])->whereUuid('glProject')->name('intake');
        Route::put('/projects/{glProject}/greenlight/manager', [PipelineController::class, 'manager'])->whereUuid('glProject')->name('manager');
        Route::post('/projects/{glProject}/greenlight/approvers/{stage}', [PipelineController::class, 'addApprover'])->whereIn('stage', ['initial', 'gutcheck'])->whereUuid('glProject')->name('approvers.store');
        Route::delete('/projects/{glProject}/greenlight/approvers/{stage}/{user}', [PipelineController::class, 'removeApprover'])->whereIn('stage', ['initial', 'gutcheck'])->whereUuid(['glProject', 'user'])->name('approvers.destroy');
        Route::post('/projects/{glProject}/greenlight/submit', [PipelineController::class, 'submit'])->whereUuid('glProject')->name('submit');
        Route::put('/projects/{glProject}/greenlight/votes/{stage}', [PipelineController::class, 'vote'])->whereIn('stage', ['initial', 'gutcheck', 'quadrant', 'committee'])->whereUuid('glProject')->name('vote');
        Route::post('/projects/{glProject}/greenlight/close', [PipelineController::class, 'close'])->whereUuid('glProject')->name('close');
        Route::put('/projects/{glProject}/greenlight/quadrants/{quadrant}', [PipelineController::class, 'quadrant'])->whereIn('quadrant', ['creative', 'finance', 'production', 'business'])->whereUuid('glProject')->name('quadrants.update');
        Route::post('/projects/{glProject}/greenlight/quadrants/{quadrant}/documents', [PipelineController::class, 'attach'])->whereIn('quadrant', ['creative', 'finance', 'production', 'business'])->whereUuid('glProject')->name('quadrants.documents.store');
        Route::delete('/projects/{glProject}/greenlight/quadrants/{quadrant}/documents/{document}', [PipelineController::class, 'detach'])->whereIn('quadrant', ['creative', 'finance', 'production', 'business'])->whereUuid(['glProject', 'document'])->name('quadrants.documents.destroy');
        Route::get('/projects/{glProject}/greenlight/documents/{document}/url', [PipelineController::class, 'documentUrl'])->whereUuid(['glProject', 'document'])->name('documents.url');
        Route::put('/projects/{glProject}/greenlight/checklist/{itemNo}', [PipelineController::class, 'checklist'])->whereNumber('itemNo')->whereUuid('glProject')->name('checklist');
        Route::post('/projects/{glProject}/greenlight/send', [PipelineController::class, 'send'])->whereUuid('glProject')->name('send');
        Route::post('/projects/{glProject}/greenlight/needs-development', [PipelineController::class, 'needsDevelopment'])->whereUuid('glProject')->name('needs-development');
        Route::post('/projects/{glProject}/greenlight/reopen', [PipelineController::class, 'reopen'])->whereUuid('glProject')->name('reopen');
        Route::post('/projects/{glProject}/greenlight/reconsider', [PipelineController::class, 'reconsider'])->whereUuid('glProject')->name('reconsider');
        Route::post('/projects/{glProject}/greenlight/notes', [PipelineController::class, 'addNote'])->whereUuid('glProject')->name('notes.store');
        Route::patch('/projects/{glProject}/greenlight/notes/{note}', [PipelineController::class, 'editNote'])->whereUuid(['glProject', 'note'])->name('notes.update');
        Route::delete('/projects/{glProject}/greenlight/notes/{note}', [PipelineController::class, 'removeNote'])->whereUuid(['glProject', 'note'])->name('notes.destroy');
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
        Route::get('/companies', [AdminCompaniesController::class, 'index'])->name('v1.admin.companies.index');
        Route::get('/companies/{company}', [AdminCompaniesController::class, 'show'])->whereUuid('company')->name('v1.admin.companies.show');
        Route::get('/users', [AdminUsersController::class, 'index'])->name('v1.admin.users.index');
        Route::get('/users/{user}', [AdminUsersController::class, 'show'])->whereUuid('user')->name('v1.admin.users.show');
        Route::get('/usage', AdminUsageController::class)->name('v1.admin.usage');
        Route::get('/flags', [AdminFlagsController::class, 'index'])->name('v1.admin.flags.index');
        // P4 (P10): stories, for moderation.
        Route::get('/stories', [AdminStoriesController::class, 'index'])->name('v1.admin.stories.index');
        // P4 run 3 (V4): the formats and genres writers choose from.
        Route::get('/content-lists', [AdminContentListsController::class, 'index'])->name('v1.admin.content_lists.index');

        // Sensitive: a code entered in the last 15 minutes (P3 = A).
        Route::middleware('second.factor:fresh')->group(function () {
            Route::post('/companies', [AdminCompaniesController::class, 'store'])->name('v1.admin.companies.store');
            Route::post('/companies/{company}/suspend', [AdminCompaniesController::class, 'suspend'])->whereUuid('company')->name('v1.admin.companies.suspend');
            Route::post('/companies/{company}/reactivate', [AdminCompaniesController::class, 'reactivate'])->whereUuid('company')->name('v1.admin.companies.reactivate');
            Route::put('/companies/{company}/storage-quota', [AdminCompaniesController::class, 'storageQuota'])->whereUuid('company')->name('v1.admin.companies.storage-quota');
            Route::post('/users/{user}/disable', [AdminUsersController::class, 'disable'])->whereUuid('user')->name('v1.admin.users.disable');
            Route::post('/users/{user}/enable', [AdminUsersController::class, 'enable'])->whereUuid('user')->name('v1.admin.users.enable');
            Route::put('/flags/{flag}', [AdminFlagsController::class, 'update'])->where('flag', '[a-z0-9_.]+')->name('v1.admin.flags.update');
            Route::post('/stories/{story}/unpublish', [AdminStoriesController::class, 'unpublish'])->whereUuid('story')->name('v1.admin.stories.unpublish');
            Route::post('/stories/{story}/republish', [AdminStoriesController::class, 'republish'])->whereUuid('story')->name('v1.admin.stories.republish');
            Route::post('/content-lists', [AdminContentListsController::class, 'store'])->name('v1.admin.content_lists.store');
            Route::patch('/content-lists/{kind}/{code}', [AdminContentListsController::class, 'update'])->whereIn('kind', ['format', 'genre'])->where('code', '[a-z0-9_]{1,24}')->name('v1.admin.content_lists.update');
            Route::put('/content-lists/{kind}/order', [AdminContentListsController::class, 'order'])->whereIn('kind', ['format', 'genre'])->name('v1.admin.content_lists.order');
        });
    });
});
