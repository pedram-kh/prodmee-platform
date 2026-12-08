<?php

namespace App\Domain\Identity\Http\Resources;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Content\Services\Writers;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\PersonName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user. `name` is the name shown for them everywhere (CH-007 F5: the profile's display
 * name, else the account name); `accountName` is the account's own.
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /** @return array{id: string, email: string, name: string, accountName: string, locale: string, timeZone: string|null, platformRole: string, writer: array{id: string, penName: string, status: string}|null, contentEnabled: bool} */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        assert($user instanceof User);
        $display = Profile::query()->where('user_id', $user->id)->value('display_name');

        return [
            'id' => $user->id,
            'email' => $user->email,
            'name' => PersonName::pick(is_string($display) ? $display : null, $user->name),
            'accountName' => $user->name,
            'locale' => $user->locale->value,
            'timeZone' => $user->time_zone,
            'platformRole' => $user->platform_role->value,
            'writer' => Writers::summary($user->id),
            // CH-012 (H2b): the writer's side exists (the global value of `content.enabled`). The web
            // shows the Content door, Become a writer and sign-up only when it is true.
            'contentEnabled' => (bool) app(ContentGate::class)->writers(),
        ];
    }
}
