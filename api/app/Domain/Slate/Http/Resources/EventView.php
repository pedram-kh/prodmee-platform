<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Event;

/**
 * An event as one person sees it (CH-010): its invitees and creator (shown names and photos, never
 * an email) and what the person may do.
 */
final readonly class EventView
{
    /**
     * @param  list<array{id: string, name: string, photo: array{sm: string, lg: string}|null}>  $invitees
     * @param  array{id: string, name: string, photo: array{sm: string, lg: string}|null}|null  $createdBy
     * @param  array{update: bool, delete: bool, invite: bool}  $can
     */
    public function __construct(
        public Event $event,
        public array $invitees,
        public ?array $createdBy,
        public array $can,
    ) {}
}
