<?php

namespace App\Domain\Greenlight\Services;

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Slate\Services\GreenlightProjectFacts;

/**
 * A project's pipeline as the current person reaches it (P3): the project's allowlisted fields (C1),
 * the pipeline if it has started, and how the person stands to it. Built only by GreenlightAccess.
 *
 * - `insider`: an owner or admin of the company, or a member on the project: they run the pipeline.
 * - `participant`: named an approver of this pipeline, or on the company's committee: they read it
 *   (and vote in their pool) even when they are not on the project (P4 = A, C1).
 */
final readonly class Pipeline
{
    public function __construct(
        public GreenlightProjectFacts $project,
        public ?Greenlight $greenlight,
        public string $userId,
        public bool $insider,
        public bool $participant,
        public bool $manager,
        /** P3 walk D2: on the company's committee (they score quadrants too). */
        public bool $committee = false,
    ) {}

    public function started(): Greenlight
    {
        return $this->greenlight ?? throw new \LogicException('The pipeline has not started.');
    }
}
