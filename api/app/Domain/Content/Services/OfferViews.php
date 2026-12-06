<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Http\Resources\OfferView;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\OfferMessage;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Tenancy\Services\Companies;

/**
 * Builds what each side sees of an offer (P4 run 2). Names only: the offering company's name
 * (Tenancy), a producer author's name (Identity), and the writer always by pen name (never their
 * account name or email, as in run 1). The offers and messages are given by the caller, already
 * read in the producer's company (scope C) or through X1 for the writer.
 */
final class OfferViews
{
    public function __construct(private readonly Companies $companies, private readonly Accounts $accounts) {}

    /**
     * @param  iterable<Offer>  $offers  each with `story.writer` loaded
     * @return list<OfferView>
     */
    public function list(iterable $offers, string $side): array
    {
        $list = [];
        $all = [];
        foreach ($offers as $o) {
            $all[] = $o;
        }
        $names = $this->companies->names(array_values(array_unique(array_map(fn (Offer $o) => $o->company_id, $all))));
        foreach ($all as $o) {
            $list[] = $this->view($o, $side, $names[$o->company_id] ?? '', null);
        }

        return $list;
    }

    /** @param  iterable<OfferMessage>  $messages */
    public function room(Offer $offer, string $side, iterable $messages): OfferView
    {
        $msgs = [];
        foreach ($messages as $m) {
            $msgs[] = $m;
        }
        $producerIds = [];
        foreach ($msgs as $m) {
            if ($m->side === 'producer' && $m->author_id !== null) {
                $producerIds[] = $m->author_id;
            }
        }
        $people = $this->accounts->summaries(array_values(array_unique($producerIds)));
        $thread = [];
        foreach ($msgs as $m) {
            $author = match ($m->side) {
                'producer' => $m->author_id === null ? null : ($people[$m->author_id]->name ?? null),
                'writer' => $offer->story->writer->pen_name,
                default => null,
            };
            $thread[] = ['message' => $m, 'author' => $author];
        }
        $name = $this->companies->names([$offer->company_id])[$offer->company_id] ?? '';

        return $this->view($offer, $side, $name, $thread);
    }

    /** @param  list<array{message: OfferMessage, author: string|null}>|null  $thread */
    private function view(Offer $o, string $side, string $companyName, ?array $thread): OfferView
    {
        $s = $o->story;

        return new OfferView($o, $side === 'writer' ? 'writer' : 'producer', $s->title, $s->format, $s->genre, $s->status->value, $s->writer->pen_name, $companyName, $thread);
    }
}
