<?php

namespace App\Console\Commands;

use App\Domain\Greenlight\Actions\ManageCommittee;
use App\Domain\Greenlight\Actions\RunPipeline;
use App\Domain\Greenlight\Actions\Voting;
use App\Domain\Greenlight\Models\CommitteeMember;
use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Identity\Models\User;
use App\Domain\Slate\Actions\CreateProject;
use App\Domain\Slate\Actions\ManagePartnerships;
use App\Domain\Slate\Actions\ManageProjectPeople;
use App\Domain\Slate\Actions\ManageShowcases;
use App\Domain\Slate\Actions\MoveProjectStage;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectCompany;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Services\AdminCompanies;
use App\Domain\Tenancy\Services\PartnerCodes;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Staging S-02: fictional data for staging, and nowhere else.
 *
 * Two companies, eight people across the roles, ten projects over the eight stages with covers, one
 * co-production, one project midway through Greenlight (at Quadrant analysis), one showcase. Every
 * write goes through the domains' own commands and actions (no row is written directly); reads use
 * the models. Every address is `@example.test`; no real person, script or domain.
 *
 * - Refuses unless APP_ENV=staging.
 * - `--dry-run` prints what would be created and writes nothing.
 * - Running it again creates nothing new: each item is looked up first, never by a name a person can
 *   change in the app (CH-007 deploy, ruling B: "Lumen Pictures" was renamed on staging). A seed
 *   company is the one its seed owner actively owns (allowlist row X7b: any company status, so a
 *   suspended one counts), whatever it is called now;
 *   projects are created only into a company that has none yet, and the showcase only when the company
 *   has none; a seed project no longer found by its title (renamed) is left alone and reported. People
 *   are found by email, which the app does not let anyone change.
 * - It creates no platform admin and opens no second-factor enrolment (R6d).
 *
 * Covers take the real upload path (a presigned POST, then confirm); the worker makes them ready.
 */
final class StagingSeedCommand extends Command
{
    protected $signature = 'staging:seed {--dry-run : Show what would be created; write nothing}';

    protected $description = 'Staging only: fictional companies, people and projects (idempotent)';

    /** @var array<string, int> */
    private array $created = [];

    private bool $dry = false;

    /** @var list<string> What the seed found changed in the app and left as it is. */
    private array $skipped = [];

    private const PEOPLE = [
        // email => [name, locale]
        'olivia@example.test' => ['Olivia Reyes', 'en'],
        'adam@example.test' => ['Adam Cole', 'en'],
        'maria@example.test' => ['María Soto', 'es'],
        'leo@example.test' => ['Leo Park', 'en'],
        'ines@example.test' => ['Inés Romero', 'es'],
        'eva@example.test' => ['Eva Lind', 'en'],
        'nora@example.test' => ['Nora Vidal', 'es'],
        'sam@example.test' => ['Sam Ortiz', 'en'],
    ];

    /** company => [owner email, [email => role]] */
    private const COMPANIES = [
        'Lumen Pictures' => ['olivia@example.test', [
            'adam@example.test' => 'admin',
            'maria@example.test' => 'member',
            'leo@example.test' => 'member',
            'ines@example.test' => 'member',
            'eva@example.test' => 'external',
        ]],
        'Northlight Studio' => ['nora@example.test', [
            'sam@example.test' => 'member',
        ]],
    ];

    /** The committee of Lumen Pictures (Greenlight). */
    private const COMMITTEE = ['olivia@example.test', 'adam@example.test', 'leo@example.test'];

    /** title => [stage, format, genre (config prodmee.slate keys), logline, people on the project] */
    private const PROJECTS = [
        'The Lighthouse Keeper' => ['idea', 'film', 'drama', 'A keeper refuses to leave the last manned lighthouse on the coast.', []],
        'Salt and Iron' => ['development', 'series', 'thriller', 'A dock strike turns a port town against itself.', ['maria@example.test']],
        'Paper Moons' => ['development', 'film', 'comedy', 'Two rival origami artists share a market stall.', ['leo@example.test']],
        'The Long Field' => ['packaging', 'film', 'drama', 'A farmer bets her land on one last harvest.', ['maria@example.test', 'eva@example.test']],
        'Night Ferry' => ['financing', 'series', 'mystery', 'Every passenger on the night ferry has a reason to lie.', ['ines@example.test']],
        'Winter Garden' => ['preproduction', 'film', 'romance', 'A gardener and a botanist fight over a frozen greenhouse.', ['leo@example.test']],
        'Glass Harbour' => ['production', 'series', 'drama', 'A glassworks family hides a fortune in its furnace.', ['maria@example.test']],
        'The Quiet Room' => ['postproduction', 'film', 'horror', 'A recording studio keeps a sound no one made.', ['ines@example.test', 'eva@example.test']],
        'Echoes of Tide' => ['delivered', 'documentary', 'documentary', 'A year with the tides of one small bay.', []],
        'Copper Sky' => ['development', 'film', 'adventure', 'Two pilots chase a storm across a copper desert.', ['adam@example.test']],
    ];

    /** The co-production: this project, with Northlight Studio, edit access. */
    private const COPRODUCTION = 'Night Ferry';

    /** Midway through Greenlight (Quadrant analysis): this project. */
    private const GREENLIGHT = 'Copper Sky';

    private const SHOWCASE = 'Lumen slate 2026';

    private const SHOWCASE_PROJECTS = ['The Long Field', 'Winter Garden', 'Echoes of Tide'];

    public function handle(CurrentCompany $current): int
    {
        if (! $this->laravel->environment('staging')) {
            $this->error('staging:seed runs only when APP_ENV=staging. Nothing was changed.');

            return self::FAILURE;
        }
        $this->dry = (bool) $this->option('dry-run');
        $this->created = [];
        $this->skipped = [];

        $this->people();
        $lumen = $this->company('Lumen Pictures', $current);
        $northlight = $this->company('Northlight Studio', $current);

        if ($lumen !== null) {
            $current->runAs($lumen->id, fn () => $this->lumen($lumen, $northlight, $current));
        } elseif ($this->dry) {
            // Nothing exists yet: everything below would be created.
            $this->count('committee seats', count(self::COMMITTEE));
            $this->count('projects', count(self::PROJECTS));
            $this->count('stage moves', count(array_filter(self::PROJECTS, fn (array $p) => $p[0] !== 'idea')));
            $this->count('people on projects', array_sum(array_map(fn (array $p) => count($p[4]), self::PROJECTS)));
            $this->count('covers', count(self::PROJECTS));
            $this->count('co-productions', 1);
            $this->count('greenlight pipelines', 1);
            $this->count('showcases', 1);
        }

        $this->line($this->dry ? 'Dry run: nothing written. Would create:' : 'Created:');
        $rows = [];
        foreach (['accounts', 'companies', 'memberships', 'committee seats', 'projects', 'stage moves', 'people on projects', 'covers', 'co-productions', 'greenlight pipelines', 'showcases'] as $kind) {
            $rows[] = [$kind, $this->created[$kind] ?? 0];
        }
        $this->table(['item', $this->dry ? 'would create' : 'created'], $rows);
        foreach ($this->skipped as $note) {
            $this->line('Left alone: '.$note);
        }

        return self::SUCCESS;
    }

    private function people(): void
    {
        foreach (self::PEOPLE as $email => [$name, $locale]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            $this->count('accounts');
            if (! $this->dry) {
                $this->artisan('user:create', ['--email' => $email, '--name' => $name, '--locale' => $locale]);
            }
        }
    }

    private function company(string $name, CurrentCompany $current): ?Company
    {
        [$owner, $members] = self::COMPANIES[$name];
        $company = $this->ownedBy($owner);
        if ($company === null) {
            $this->count('companies');
            if ($this->dry) {
                $this->count('memberships', 1 + count($members));

                return null;
            }
            // The owner's membership comes with the company; the others are counted as they are added.
            $this->count('memberships');
            $this->artisan('company:create', ['--name' => $name, '--owner-email' => $owner]);
            $company = $this->ownedBy($owner) ?? throw new RuntimeException("company:create made no company owned by {$owner}.");
        }
        foreach ($members as $email => $role) {
            $user = User::query()->where('email', $email)->first();
            if ($user === null && $this->dry) {
                $this->count('memberships');

                continue;
            }
            $already = $user !== null && (bool) $current->runAs($company->id, fn () => Membership::query()->where('user_id', $user->id)->exists());
            if ($already) {
                continue;
            }
            $this->count('memberships');
            if ($this->dry) {
                continue;
            }
            $this->artisan('company:add-member', ['--company' => $company->slug, '--email' => $email, '--role' => $role]);
        }

        return $company;
    }

    /**
     * The one company this seed owner actively owns (allowlist row X7b, the console's read of a person's
     * memberships), or null when they own none. Any company status: a seed company a platform admin
     * suspended is still the seed company, never a reason to create a second one. More than one:
     * refused, as no single seed company can be told apart.
     */
    private function ownedBy(string $email): ?Company
    {
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return null;
        }
        $owned = array_values(array_filter(
            app(AdminCompanies::class)->membershipsOf($user->id),
            fn (array $m): bool => $m['role'] === 'owner' && $m['status'] === 'active',
        ));
        if (count($owned) > 1) {
            throw new RuntimeException("{$email} owns ".count($owned).' companies; the seed needs one per seed owner. Nothing more was changed.');
        }

        return $owned === [] ? null : Company::query()->findOrFail($owned[0]['companyId']);
    }

    private function lumen(Company $lumen, ?Company $northlight, CurrentCompany $current): void
    {
        $owner = $this->userId('olivia@example.test');
        // Projects are created only into a company that has none yet (a fresh seed): a title is a
        // name a person can change, so a missing title in a seeded company is a rename, not a gap.
        $fresh = ! Project::query()->withTrashed()->exists(); // archived ones count

        foreach (self::COMMITTEE as $email) {
            $id = $this->userId($email);
            if (CommitteeMember::query()->where('user_id', $id)->exists()) {
                continue;
            }
            $this->count('committee seats');
            if (! $this->dry) {
                app(ManageCommittee::class)->add($id, $owner);
            }
        }

        $projects = [];
        foreach (self::PROJECTS as $title => [$stage, $format, $genre, $logline, $people]) {
            $project = Project::query()->where('title', $title)->first();
            if ($project === null && ! $fresh) {
                $this->skipped[] = "the project \"{$title}\" (not found by its title: renamed or removed in the app)";

                continue;
            }
            if ($project === null) {
                $this->count('projects');
                if ($this->dry) {
                    // Everything this project carries would be created with it.
                    $this->count('stage moves', $stage !== 'idea' ? 1 : 0);
                    $this->count('people on projects', count($people));
                    $this->count('covers');

                    continue;
                }
                $project = app(CreateProject::class)(['title' => $title, 'format' => $format, 'genre' => $genre, 'logline' => $logline], $owner);
            }
            if ($project->stage !== $stage) {
                $this->count('stage moves');
                if (! $this->dry) {
                    app(MoveProjectStage::class)($project, $project->stage, $stage, $owner);
                    $project->refresh();
                }
            }
            foreach ($people as $email) {
                $userId = $this->userId($email);
                if (ProjectMember::query()->where('project_id', $project->id)->where('user_id', $userId)->exists()) {
                    continue;
                }
                $this->count('people on projects');
                if ($this->dry) {
                    continue;
                }
                $membership = Membership::query()->where('user_id', $userId)->value('id');
                if (! is_string($membership)) {
                    throw new RuntimeException("{$email} is not a member of Lumen Pictures.");
                }
                app(ManageProjectPeople::class)->add($project, $membership, $owner);
            }
            if ($project->cover_file_id === null) {
                if ($this->dry) {
                    $this->count('covers');
                } else {
                    $this->cover($project, $owner);
                }
            }
            $projects[$title] = $project;
        }
        if ($this->dry && $fresh) {
            // Projects still to be created: their co-production, pipeline and showcase come with them.
            $this->count('co-productions', ProjectCompany::query()->exists() ? 0 : 1);
            $this->count('greenlight pipelines', Greenlight::query()->exists() ? 0 : 1);
            $this->count('showcases', Showcase::query()->withTrashed()->exists() ? 0 : 1);

            return;
        }

        $coproduction = $projects[self::COPRODUCTION] ?? null;
        $pipeline = $projects[self::GREENLIGHT] ?? null;
        if ($coproduction !== null) {
            $this->coproduction($coproduction, $northlight, $owner, $current);
        }
        if ($pipeline !== null) {
            $this->greenlight($pipeline, $owner);
        }

        // The showcase only when the company has none: its title is a name a person can change.
        if (! Showcase::query()->withTrashed()->exists()) {
            $this->count('showcases');
            if (! $this->dry) {
                app(ManageShowcases::class)->create(
                    self::SHOWCASE,
                    'A first look at what Lumen is making this year (fictional, staging).',
                    array_values(array_filter(array_map(fn (string $t) => $projects[$t] ?? null, self::SHOWCASE_PROJECTS))),
                    false,
                    null,
                    $owner,
                );
            }
        }
    }

    private function coproduction(Project $project, ?Company $northlight, string $owner, CurrentCompany $current): void
    {
        if ($northlight === null) {
            return;
        }
        $row = ProjectCompany::query()->where('project_id', $project->id)->where('partner_company_id', $northlight->id)->first();
        if ($row !== null && $row->status !== 'invited') {
            return;
        }
        if ($row === null) {
            $this->count('co-productions');
        }
        if ($this->dry) {
            return;
        }
        $nora = $this->userId('nora@example.test');
        if ($row === null) {
            $code = $current->runAs($northlight->id, fn (): string => app(PartnerCodes::class)->current() ?? app(PartnerCodes::class)->rotate($nora));
            $row = app(ManagePartnerships::class)->invite($project, $code, 'edit', $owner);
        }
        $current->runAs($northlight->id, fn () => app(ManagePartnerships::class)->accept($row->id, $nora));
    }

    private function greenlight(Project $project, string $owner): void
    {
        if (Greenlight::query()->where('project_id', $project->id)->exists()) {
            return;
        }
        $this->count('greenlight pipelines');
        if ($this->dry) {
            return;
        }
        $maria = $this->userId('maria@example.test');
        $adam = $this->userId('adam@example.test');
        $pipeline = app(RunPipeline::class);
        $greenlight = $pipeline->start($project->id, $owner);
        $pipeline->intake($greenlight, [
            'producers' => 'Olivia Reyes, Adam Cole',
            'director' => 'Leo Park',
            'writers' => 'María Soto',
            'prodco' => 'Lumen Pictures',
            'genre' => 'Adventure',
            'budget' => '2,400,000 EUR',
            'logline' => 'Two pilots chase a storm across a copper desert.',
        ], null, $owner);
        $pipeline->addApprover($greenlight->refresh(), 'initial', $maria, $owner);
        $pipeline->addApprover($greenlight->refresh(), 'gutcheck', $adam, $owner);
        $pipeline->submit($greenlight->refresh(), $owner);
        $voting = app(Voting::class);
        $voting->vote($greenlight->refresh(), 'initial', 1, 'yes', $maria);
        $voting->vote($greenlight->refresh(), 'gutcheck', 1, 'yes', $adam);
    }

    /** A plain 1600×900 JPEG in the project's colour, through the real upload path. */
    private function cover(Project $project, string $owner): void
    {
        $this->count('covers');
        $image = imagecreatetruecolor(1600, 900);
        if ($image === false) {
            throw new RuntimeException('GD could not create the cover.');
        }
        $hash = crc32($project->title);
        for ($y = 0; $y < 900; $y++) {
            $shade = intdiv(120 * $y, 900);
            $colour = imagecolorallocate($image, min(255, max(0, ($hash >> 16 & 0x7F) + intdiv($shade, 2))), min(255, max(0, ($hash >> 8 & 0x7F) + intdiv($shade, 3))), min(255, max(0, ($hash & 0x7F) + $shade)));
            imageline($image, 0, $y, 1599, $y, (int) $colour);
        }
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $covers = app(ProjectCover::class);
        $ticket = $covers->requestUpload($project, 'image/jpeg', strlen($bytes), $owner);
        $response = Http::asMultipart()->attach('file', $bytes, 'cover.jpg', ['Content-Type' => 'image/jpeg'])->post($ticket->url, $ticket->fields);
        if (! $response->successful()) {
            throw new RuntimeException("The cover upload for {$project->title} was refused ({$response->status()}).");
        }
        $covers->confirm($project, $ticket->id, $owner);
    }

    private function userId(string $email): string
    {
        $id = User::query()->where('email', $email)->value('id');
        if (! is_string($id)) {
            throw new RuntimeException("No account {$email}.");
        }

        return $id;
    }

    /**
     * The domain's own command, silently, so this command's output stays its own.
     *
     * @param  array<string, string>  $options
     */
    private function artisan(string $command, array $options): void
    {
        $code = $this->callSilently($command, $options);
        if ($code !== 0) {
            throw new RuntimeException("{$command} failed (exit {$code}); run it by hand to see why.");
        }
    }

    private function count(string $kind, int $n = 1): void
    {
        $this->created[$kind] = ($this->created[$kind] ?? 0) + $n;
    }
}
