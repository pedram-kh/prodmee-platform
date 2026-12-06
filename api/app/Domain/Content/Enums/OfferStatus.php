<?php

namespace App\Domain\Content\Enums;

/**
 * An offer's state (P6 = A). Open: awaiting the writer or the producer. `frozen`: paused while the
 * story is under an exclusive option elsewhere, unpublished by Prodmee or withdrawn by its writer;
 * its company may still withdraw it (Clearance Q2).
 */
enum OfferStatus: string
{
    case AwaitingWriter = 'awaiting_writer';
    case AwaitingProducer = 'awaiting_producer';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Frozen = 'frozen';

    /** @return list<string> */
    public static function open(): array
    {
        return [self::AwaitingWriter->value, self::AwaitingProducer->value];
    }

    public function isOpen(): bool
    {
        return in_array($this->value, self::open(), true);
    }
}
