<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Sign out: revokes the token used for this request only (other devices stay signed in).
 */
final class LogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $token = $user->currentAccessToken();
        assert($token instanceof PersonalAccessToken);

        $token->delete();
        Log::info('auth.logout', ['user_id' => $user->id, 'token_id' => $token->getKey()]);

        return response()->noContent();
    }
}
