<?php

namespace App\Domain\Identity\Http\Resources;

use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /** @return array{id: string, email: string, name: string, locale: string, platformRole: string} */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        assert($user instanceof User);

        return [
            'id' => $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'locale' => $user->locale->value,
            'platformRole' => $user->platform_role->value,
        ];
    }
}
