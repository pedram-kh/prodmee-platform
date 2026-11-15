<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Identity\Services\ProfileCard;
use App\Domain\Slate\Models\ProjectComment;

/** A comment with its author read through Identity's services when shown (P8 = A). */
final readonly class CommentView
{
    public function __construct(public ProjectComment $comment, public ?AccountRef $author, public ?ProfileCard $card, public bool $canDelete) {}
}
