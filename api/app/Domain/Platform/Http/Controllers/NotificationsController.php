<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Http\Requests\ListRequest;
use App\Domain\Platform\Http\Requests\UpdateNotificationPreferencesRequest;
use App\Domain\Platform\Http\Resources\NotificationPreferenceResource;
use App\Domain\Platform\Http\Resources\NotificationPreferenceView;
use App\Domain\Platform\Http\Resources\NotificationResource;
use App\Domain\Platform\Http\Resources\NotificationView;
use App\Domain\Platform\Models\Notification;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Tenancy\Services\Companies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Your notifications and your notification preferences (P1-05, D5, D6). Only ever your own: a
 * notification of anyone else answers 404.
 */
final class NotificationsController extends Controller
{
    public function __construct(private readonly Accounts $accounts, private readonly Companies $companies, private readonly ContentGate $content) {}

    /**
     * Your notifications, newest first.
     */
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        // CH-012: content notices whose side is off are left out (hidden, not deleted).
        $page = $this->content->visibleNotices(Notification::query()->where('user_id', self::me($request)), self::me($request))
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate($request->limit());
        /** @var list<Notification> $items */
        $items = array_values($page->items());
        $names = $this->accounts->summaries(array_values(array_filter(array_map(fn (Notification $n) => $n->actor_id, $items))));
        $companies = $this->companies->names(array_values(array_filter(array_map(fn (Notification $n) => $n->about_company_id, $items))));
        $views = array_map(fn (Notification $n) => new NotificationView(
            $n,
            $n->actor_id === null ? null : ($names[$n->actor_id]->name ?? null),
            $n->about_company_id === null ? null : ($companies[$n->about_company_id] ?? null),
        ), $items);

        return NotificationResource::collection($views)->additional(['meta' => ['nextCursor' => $page->nextCursor()?->encode()]]);
    }

    /**
     * How many of your notifications are unread.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $count = $this->content->visibleNotices(Notification::query()->where('user_id', self::me($request)), self::me($request))->whereNull('read_at')->count();

        return response()->json(['data' => ['unread' => $count]]);
    }

    /**
     * Mark one of your notifications as read.
     */
    public function read(Request $request, string $notification): Response
    {
        $updated = Notification::query()->whereKey($notification)->where('user_id', self::me($request))->first();
        abort_if($updated === null, 404);
        if ($updated->read_at === null) {
            $updated->forceFill(['read_at' => now()])->save();
        }

        return response()->noContent();
    }

    /**
     * Mark all your notifications as read.
     */
    public function readAll(Request $request): Response
    {
        // CH-012: the hidden ones stay unread, so they come back as they were.
        $this->content->visibleNotices(Notification::query()->where('user_id', self::me($request)), self::me($request))->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Your preferences for every notification type: in the app and by email.
     */
    public function preferences(Request $request, Notifications $notifications): AnonymousResourceCollection
    {
        return NotificationPreferenceResource::collection($this->preferenceList(self::me($request), $notifications->preferencesFor(self::me($request))));
    }

    /**
     * Change your preferences for one or more types.
     */
    public function updatePreferences(UpdateNotificationPreferencesRequest $request, Notifications $notifications): AnonymousResourceCollection
    {
        $me = self::me($request);
        $notifications->savePreferences($me, $request->preferences());

        return NotificationPreferenceResource::collection($this->preferenceList($me, $notifications->preferencesFor($me)));
    }

    /**
     * CH-012: the content types only while content exists for the person somewhere.
     *
     * @param  array<string, array{in_app: bool, email: bool}>  $preferences
     * @return list<NotificationPreferenceView>
     */
    private function preferenceList(string $me, array $preferences): array
    {
        $content = $this->content->anywhere(array_map(fn (array $c): string => $c['id'], $this->companies->membershipsOf($me)));
        $out = [];
        foreach ($preferences as $type => $choice) {
            if (! $content && ContentGate::isContentNotice($type)) {
                continue;
            }
            $out[] = new NotificationPreferenceView($type, $choice['in_app'], $choice['email']);
        }

        return $out;
    }

    private static function me(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
