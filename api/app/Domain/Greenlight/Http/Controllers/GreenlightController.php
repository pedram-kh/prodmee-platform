<?php

namespace App\Domain\Greenlight\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** What the greenlight's controllers share. */
abstract class GreenlightController extends Controller
{
    protected static function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();
        assert(is_string($id));

        return $id;
    }
}
