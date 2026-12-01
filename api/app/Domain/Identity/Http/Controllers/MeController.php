<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Http\Requests\UpdateMeRequest;
use App\Domain\Identity\Http\Resources\UserResource;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

final class MeController extends Controller
{
    /**
     * The signed-in user.
     */
    public function show(Request $request): UserResource
    {
        $user = $request->user();
        assert($user instanceof User);

        return new UserResource($user);
    }

    /**
     * Update the signed-in user's name, language or time zone (CH-010 P3).
     */
    public function update(UpdateMeRequest $request): UserResource
    {
        $user = $request->user();
        assert($user instanceof User);

        $attributes = [];
        foreach (['name', 'locale'] as $field) {
            if ($request->has($field)) {
                $attributes[$field] = $request->validated($field);
            }
        }
        if ($request->has('timeZone')) {
            $zone = $request->validated('timeZone');
            $attributes['time_zone'] = is_string($zone) && $zone !== '' ? $zone : null;
        }
        $user->fill($attributes)->save();

        return new UserResource($user);
    }
}
