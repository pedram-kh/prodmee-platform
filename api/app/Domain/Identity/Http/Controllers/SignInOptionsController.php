<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Identity\Services\FixedCode;
use App\Domain\Platform\Services\Flags;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * What the sign-in page shows before anyone is signed in (CH-005).
 *
 * `fixedCode`: whether this environment accepts the staging fixed code (R4g: the page shows a
 * "Staging" marker). Never the code itself. `signup` (P4): whether writer sign-up is open
 * (`signup.open`), so the sign-in page links to it.
 */
final class SignInOptionsController extends Controller
{
    public function __invoke(FixedCode $fixedCode, Flags $flags, ContentGate $content): JsonResponse
    {
        // CH-012: sign-up is open only while `signup.open` and `content.enabled` are both on.
        return response()->json(['data' => ['fixedCode' => $fixedCode->enabled(), 'signup' => $flags->signupOpen() && $content->writers()]]);
    }
}
