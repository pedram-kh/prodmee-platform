<?php

namespace App\Domain\Sicala\Enums;

enum ConversationStatus: string
{
    case Idle = 'idle';
    case Responding = 'responding';
    case AwaitingConfirmation = 'awaiting_confirmation';
}
