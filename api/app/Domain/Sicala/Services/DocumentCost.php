<?php

namespace App\Domain\Sicala\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\DocumentText;
use App\Domain\Platform\Services\Files;
use App\Domain\Sicala\Conversations\TurnRunner;
use App\Domain\Sicala\Provider\TokenUsage;
use App\Domain\Sicala\Support\Scope;
use App\Domain\Sicala\Usage\CostCalculator;

/**
 * What reading documents will cost, before a large read (P2-06 C-S4, QC10 = A, TD-061): for the
 * documents of a Sícala message or an auto-fill run, about how many pages and characters will be
 * read and what that costs on the first message and on each next one (read from the prompt cache),
 * with the model's own prices (a long prompt's prices over the threshold, as Haiku's). `large` when
 * over `note_pages` pages or `note_chars` characters: the panel and auto-fill show the note then.
 * A scanned or password-protected PDF is not read and is listed in `notRead`.
 */
final class DocumentCost
{
    public function __construct(private readonly Files $files, private readonly CostCalculator $cost) {}

    /**
     * For a person of a company, with the company's main model (auto-fill and the panel).
     *
     * @param  list<array{id: string, title: string, file: DocumentFacts, collection?: string}>  $documents
     * @return array{large: bool, pages: int, chars: int, firstMicros: int, cachedMicros: int, currency: string, notRead: list<array{id: string, name: string, reason: string}>}
     */
    public function forCompany(array $documents, string $userId, string $companyId, string $role): array
    {
        return $this->estimate($documents, app(TurnRunner::class)->model(Scope::company($userId, $companyId, $role)));
    }

    /**
     * @param  list<array{id: string, title: string, file: DocumentFacts, collection?: string}>  $documents
     * @return array{large: bool, pages: int, chars: int, firstMicros: int, cachedMicros: int, currency: string, notRead: list<array{id: string, name: string, reason: string}>}
     */
    public function estimate(array $documents, string $model): array
    {
        $c = (array) config('prodmee.sicala.documents');
        $int = fn (string $k, int $d): int => is_int($c[$k] ?? null) ? $c[$k] : $d;
        $maxChars = $int('text_max_chars', 400_000);
        $pages = 0;
        $chars = 0;
        $tokens = 0;
        $notRead = [];
        foreach ($documents as $doc) {
            $file = $doc['file'];
            if (! $file->ready()) {
                continue;
            }
            if ($file->mimeType === 'application/pdf') {
                $route = DocumentBlocks::pdfRoute($file, $doc['collection'] ?? null);
                if ($route !== 'pages' && $route !== 'text') {
                    $notRead[] = ['id' => $doc['id'], 'name' => $doc['title'], 'reason' => $route];

                    continue;
                }
                $pages += $file->pages ?? 0;
                if ($route === 'pages') {
                    $tokens += ($file->pages ?? $int('unknown_pages', 120)) * $int('tokens_per_page', 2_000);

                    continue;
                }
                $n = min($maxChars, $file->textChars ?? 0);
                $chars += $n;
                $tokens += intdiv($n, max(1, $int('chars_per_token', 4)));

                continue;
            }
            if (str_starts_with($file->mimeType, 'image/')) {
                $tokens += $int('tokens_per_image', 1_600);

                continue;
            }
            $text = $this->files->documentText($file, $maxChars);
            if ($text instanceof DocumentText) {
                $chars += $text->chars();
                $tokens += intdiv($text->chars(), max(1, $int('chars_per_token', 4)));
            }
        }

        return [
            'large' => $pages > $int('note_pages', 30) || $chars > $int('note_chars', 50_000),
            'pages' => $pages,
            'chars' => $chars,
            'firstMicros' => $tokens === 0 ? 0 : $this->cost->micros($model, new TokenUsage($tokens)),
            'cachedMicros' => $tokens === 0 ? 0 : $this->cost->micros($model, new TokenUsage(0, 0, $tokens)),
            'currency' => 'USD',
            'notRead' => $notRead,
        ];
    }
}
