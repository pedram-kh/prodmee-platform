<?php

namespace App\Domain\Slate\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/** What the Slate's controllers share. */
abstract class SlateController extends Controller
{
    protected static function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }

    protected static function user(Request $request): Authenticatable
    {
        $user = $request->user();
        assert($user instanceof Authenticatable);

        return $user;
    }
}
