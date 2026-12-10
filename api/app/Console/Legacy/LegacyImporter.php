<?php

namespace App\Console\Legacy;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\ActivityLog;
use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Sicala\Models\CompanyUsageEvent;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Slate\Models\ProjectMember;
use App\Domain\Slate\Models\ProjectOption;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Models\ShowcaseProject;
use App\Domain\Slate\Services\ShareTokens;
use App\Domain\Tenancy\Actions\CreateCompany;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The import itself (LEGACY-01; MIGRATION-PLAN §3, 03-DATA-MODEL §14). Everything goes into one
 * company, created by the import and named by the command (ruling Q2). Every company-owned row is
 * written through its model inside that company (setter S3, `runAs`; tenancy.md X8), so the company
 * scope and its checks apply as in the app. `users` are platform rows: an account with the same email
 * is matched, never changed.
 *
 * Every old row is recorded in legacy_id_map; a mapped row is skipped, so a re-run writes nothing
 * new and a failed run resumes. Each row is written in its own transaction (a savepoint inside a dry
 * run's): a row that fails leaves nothing behind and is listed with its old id and a reason.
 *
 * Sends no mail, queues no job, records no notification: rows are written through the models, never
 * through the actions that notify (CreateCompany, invitations).
 */
final class LegacyImporter
{
    /** The order of the entities; --only takes these names. */
    public const ENTITIES = ['users', 'invitations', 'buyers', 'projects', 'project_members', 'checklist', 'comments', 'links', 'pitches', 'showcases', 'showcase_projects', 'usage_events', 'files'];

    private const LOGLINE_MAX = 600;

    private LegacyReport $report;

    private LegacyExport $export;

    private string $companyId = '';

    private ?int $limit = null;

    /** @var array<string, array<string, string>> old table => old id => new id */
    private array $maps = [];

    /** @var array<string, array{kind: string, name: string, created: bool, projects: int}> company options used, by kind and name */
    private array $options = [];

    public function __construct(
        private readonly CurrentCompany $current,
        private readonly LegacyIds $ids,
        private readonly Files $files,
    ) {}

    /**
     * @param  list<string>|null  $only  entity names, or null for all
     *
     * @throws LegacyRefused
     */
    public function run(LegacyExport $export, string $companyName, bool $dryRun, ?array $only, ?int $limit, ?string $manifest): LegacyReport
    {
        $this->export = $export;
        $this->report = new LegacyReport;
        $this->limit = $limit;
        $companyId = $this->importCompany();
        if ($companyId === null && $only !== null && ! in_array('users', $only, true)) {
            throw new LegacyRefused('The import company is created with the users: run --only=users first (or no --only).');
        }

        if ($dryRun) {
            DB::beginTransaction();
        }
        try {
            $this->companyId = $companyId ?? DB::transaction(fn (): string => $this->createCompany($companyName));
            $this->current->runAs($this->companyId, function () use ($only): void {
                foreach (self::ENTITIES as $entity) {
                    if ($only === null || in_array($entity, $only, true)) {
                        $this->import($entity);
                    }
                }
                $this->listOptions();
            });
            if (! $dryRun && $manifest !== null) {
                $this->current->runAs($this->companyId, fn () => $this->writeManifest($manifest));
            }
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        return $this->report;
    }

    private function import(string $entity): void
    {
        match ($entity) {
            'users' => $this->importUsers(),
            'invitations' => $this->importInvitations(),
            'buyers' => $this->importBuyers(),
            'projects' => $this->importProjects(),
            'project_members' => $this->importProjectMembers(),
            'checklist' => $this->importChecklist(),
            'comments' => $this->importComments(),
            'links' => $this->importLinks(),
            'pitches' => $this->importPitches(),
            'showcases' => $this->importShowcases(),
            'showcase_projects' => $this->importShowcaseProjects(),
            'usage_events' => $this->importUsageEvents(),
            'files' => $this->importFiles(),
            default => throw new LegacyRefused("Unknown entity {$entity}."),
        };
    }

    public function companyId(): string
    {
        return $this->companyId;
    }

    /**
     * The company the import made before, or null when the database holds no company. Any other
     * company refuses the run (the import never writes into a database it did not start).
     *
     * @throws LegacyRefused
     */
    private function importCompany(): ?string
    {
        $ids = Company::query()->orderBy('created_at')->pluck('id')->all();
        if ($ids === []) {
            return null;
        }
        if (count($ids) === 1 && is_string($ids[0]) && $this->current->runAs($ids[0], fn (): bool => $this->ids->isImportCompany())) {
            $this->current->runAs($ids[0], fn () => $this->refuseChanged());

            return $ids[0];
        }

        throw new LegacyRefused('The database already holds a company this import did not create. It runs only on an empty database (or to resume its own import).');
    }

    /**
     * LEGACY-02 A3: a re-run resumes only the same export on a database nobody has used since. A
     * fresh export (another date suffix) or any sign of use refuses: the cutover starts from the empty
     * snapshot instead (runbook deploy-cutover.md, "Clean start"). Signs of use: company activity
     * (the import writes none), a project the import did not write, or a sign-in by a member
     * (a token). Counts only in the message.
     *
     * @throws LegacyRefused
     */
    private function refuseChanged(): void
    {
        $made = $this->ids->companyExport();
        if ($made !== $this->export->suffix) {
            throw new LegacyRefused('This database holds the import of export '.($made ?? '?').', not '.$this->export->suffix.'. A fresh export needs a clean start (the empty snapshot; runbook deploy-cutover.md), never an import on top.');
        }
        $activity = count(app(ActivityLog::class)->company(null, null, null, 1)['entries']) > 0 ? 'yes' : 'none';
        $projects = Project::query()->withTrashed()->count() - count($this->ids->all('projects'));
        $members = Membership::query()->pluck('user_id')->all();
        $tokens = DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $members)->count();
        if ($activity === 'yes' || $projects !== 0 || $tokens > 0) {
            throw new LegacyRefused("This database has been used since the import (activity {$activity}, projects not imported {$projects}, member sign-ins {$tokens}). It is never imported into again: a clean start first (runbook deploy-cutover.md).");
        }
    }

    /**
     * The import company, its settings and its `company` map row. The owner (ruling Q7) is the
     * active old admin on the most projects; the account is matched or created now, its membership
     * written with the other users.
     *
     * @throws LegacyRefused
     */
    private function createCompany(string $name): string
    {
        $owner = $this->ownerRow();
        $user = $this->account($owner);
        $company = Company::query()->create(['name' => $name, 'slug' => CreateCompany::uniqueSlug($name), 'created_by' => $user->id]);
        $this->current->runAs($company->id, function () use ($company): void {
            CompanySettings::query()->create([]);
            $this->ids->record('company', 'import', 'companies', $company->id, $this->export->suffix);
        });

        return $company->id;
    }

    /**
     * Ruling Q7: the active old admin with the most project rows; a tie refuses the run.
     *
     * @return array<string, mixed>
     *
     * @throws LegacyRefused
     */
    private function ownerRow(): array
    {
        $counts = [];
        foreach ($this->export->rows('project_user') as $row) {
            $id = self::str($row['user_id'] ?? null);
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        $admins = array_values(array_filter($this->export->rows('users'), fn (array $u) => ($u['role'] ?? null) === 'admin' && ($u['status'] ?? null) === 'active'));
        usort($admins, fn (array $a, array $b) => ($counts[self::str($b['id'])] ?? 0) <=> ($counts[self::str($a['id'])] ?? 0));
        if ($admins === []) {
            throw new LegacyRefused('The export has no active admin to own the company.');
        }
        if (count($admins) > 1 && ($counts[self::str($admins[0]['id'])] ?? 0) === ($counts[self::str($admins[1]['id'])] ?? 0)) {
            throw new LegacyRefused('Two active admins are on the same number of projects: the owner cannot be chosen (ruling Q7).');
        }

        return $admins[0];
    }

    // ------------------------------------------------------------------------------------------
    // Entities, in order
    // ------------------------------------------------------------------------------------------

    private function importUsers(): void
    {
        $owner = self::str($this->ownerRow()['id']);
        $this->each('users', 'users', $this->export->rows('users'), function (array $row) use ($owner): string {
            $user = $this->account($row);
            $role = LegacyValues::ROLES[self::str($row['role'] ?? null)] ?? throw new RowFailed('unknown role');
            $existing = Membership::query()->where('user_id', $user->id)->first();
            if ($existing === null) {
                // Ruling Q9: a person who never signed in keeps an `invited` account (it becomes
                // active at the first sign-in, as user:create's do); the membership is active, so
                // that sign-in opens their projects. The app has no invited membership.
                $membership = Membership::query()->create([
                    'user_id' => $user->id,
                    'role' => self::str($row['id']) === $owner ? CompanyRole::Owner->value : $role,
                    'status' => MembershipStatus::Active->value,
                ]);
                $membership->forceFill(['created_at' => self::time($row['created_at'] ?? null)])->save();
            }
            $this->ids->record('users', self::str($row['id']), 'users', $user->id, $this->export->suffix);

            return 'imported';
        });
        $this->report->add('Owner (ruling Q7)', 'old user #'.$owner.' becomes owner; other old admins become admin');
    }

    /**
     * The account for an old user: the existing one with this email (matched, never changed), or
     * a new one. `invited` stays invited (never signed in), `active` stays active.
     *
     * @param  array<string, mixed>  $row
     *
     * @throws RowFailed
     */
    private function account(array $row): User
    {
        $email = User::normaliseEmail(self::str($row['email'] ?? null));
        if ($email === '' || mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RowFailed('the email is not valid');
        }
        $found = User::query()->where('email', $email)->first();
        if ($found instanceof User) {
            if (! $found->wasRecentlyCreated && ! isset($this->maps['created_accounts'][$found->id])) {
                $this->report->add('Accounts matched by email', 'old user #'.self::str($row['id']).': an account with this email already existed; it was matched, not changed');
            }

            return $found;
        }
        $name = trim(self::str($row['name'] ?? null));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new RowFailed('the name is empty or over 120 characters');
        }
        $status = match ($row['status'] ?? null) {
            'active' => UserStatus::Active,
            'invited' => UserStatus::Invited,
            default => throw new RowFailed('unknown status'),
        };
        $user = User::query()->create(['email' => $email, 'name' => $name, 'status' => $status, 'locale' => 'en']);
        $user->forceFill([
            'email_verified_at' => self::time($row['email_verified_at'] ?? null, false),
            'last_login_at' => self::time($row['last_login_at'] ?? null, false),
            'created_at' => self::time($row['created_at'] ?? null),
        ])->save();
        $this->maps['created_accounts'][$user->id] = $user->id;

        return $user;
    }

    /** Ruling Q8: no invitation is imported; they are counted. */
    private function importInvitations(): void
    {
        $rows = $this->export->rows('invitations');
        $this->report->entity('invitations', count($rows));
        $active = [];
        foreach ($this->export->rows('users') as $u) {
            if (($u['status'] ?? null) === 'active') {
                $active[User::normaliseEmail(self::str($u['email'] ?? null))] = true;
            }
        }
        $ofActive = 0;
        foreach ($rows as $row) {
            $ofActive += isset($active[User::normaliseEmail(self::str($row['email'] ?? null))]) ? 1 : 0;
        }
        $this->report->count('invitations', 'left_out', count($rows));
        $this->report->note('invitations', 'not imported (ruling Q8): '.$ofActive.' of active users, '.(count($rows) - $ofActive).' open');
    }

    private function importBuyers(): void
    {
        $this->each('buyers', 'buyers', $this->export->rows('buyers'), function (array $row): string {
            $buyer = Buyer::query()->create([
                'platform' => self::text($row, 'platform', 120, true),
                'contact' => self::text($row, 'contact', 120),
                'contact_role' => self::text($row, 'role', 120),
                'territory' => self::text($row, 'territory', 120),
                'notes' => self::text($row, 'notes', 2000),
            ]);
            self::stamp($buyer, $row);
            $this->ids->record('buyers', self::str($row['id']), 'buyers', $buyer->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importProjects(): void
    {
        $this->each('projects', 'projects', $this->export->rows('projects'), function (array $row): string {
            $id = self::str($row['id']);
            $project = new Project([
                'title' => self::text($row, 'title', 200, true),
                'origin' => self::origin($row),
                // Ruling R5 (LEGACY-02): the old screen showed "CO-PRODUCTION" for an external origin.
                'production_type' => self::origin($row) === 'external' ? 'coproduction' : 'proprietary',
                'budget_tier' => $this->tier($row),
                'language' => self::text($row, 'language', 120),
                'episodes' => self::text($row, 'episodes', 120),
                'territory' => self::text($row, 'territory', 120),
                'tagline' => self::text($row, 'tagline', 300),
                'concept' => self::text($row, 'concept', 10_000),
                'why_now' => self::text($row, 'why_now', 10_000),
                'references_text' => self::text($row, 'references_text', 10_000),
                'participants' => self::text($row, 'participants', 10_000),
                'packaging' => self::text($row, 'packaging', 10_000),
            ]);
            // Ruling Q4: a logline over 600 is cut at 600; the whole text is added to the notes.
            $logline = self::text($row, 'logline', PHP_INT_MAX);
            $notes = self::text($row, 'notes', 10_000);
            if ($logline !== null && mb_strlen($logline) > self::LOGLINE_MAX) {
                $notes = trim(($notes ?? '')."\n\n— Logline completa del Prodmee anterior (más de 600 caracteres; la logline se cortó a 600) / Full logline from the old Prodmee (over 600 characters; the logline was cut at 600) —\n".$logline);
                if (mb_strlen($notes) > 10_000) {
                    throw new RowFailed('the notes with the full logline would pass 10,000 characters');
                }
                $logline = mb_substr($logline, 0, self::LOGLINE_MAX);
                $this->report->add('Loglines cut at 600 (ruling Q4)', 'old project #'.$id.': cut at 600; the whole logline is in the notes');
            }
            $project->logline = $logline;
            $project->notes = $notes;
            $this->formatAndGenre($project, $row);
            $stage = LegacyValues::STAGES[self::str($row['stage'] ?? 'idea')] ?? throw new RowFailed('unknown stage');
            $project->forceFill(['stage' => $stage, 'stage_changed_at' => self::time($row['updated_at'] ?? null)]);
            self::stamp($project, $row);
            $project->save();

            $token = $row['share_token'] ?? null;
            if (is_string($token) && $token !== '') {
                if (! ShareTokens::valid(ShareTokens::SHARE, $token)) {
                    throw new RowFailed('the share token has a shape the new platform does not accept');
                }
                ProjectShareLink::query()->create(['project_id' => $project->id, 'token_hash' => ShareTokens::hash($token), 'token_encrypted' => Crypt::encryptString($token), 'share_documents' => false]);
            }
            $this->ids->record('projects', $id, 'projects', $project->id, $this->export->suffix);

            return 'imported';
        });
        $ids = array_values($this->map('projects'));
        $links = ProjectShareLink::query()->whereIn('project_id', $ids)->count();
        $parts = [];
        // Through the scoped builder (no toBase: tenancy.md "Write paths"); raw attributes, not the casts.
        foreach (Project::query()->whereIn('id', $ids)->selectRaw('origin, production_type, count(*) as n')->groupBy('origin', 'production_type')->orderBy('origin')->orderBy('production_type')->get() as $r) {
            $a = $r->getAttributes();
            $parts[] = self::str($a['production_type'] ?? null).' '.self::str($a['n'] ?? null).' (origin '.self::str($a['origin'] ?? null).')';
        }
        $types = implode(', ', $parts);
        $this->report->note('projects', $links.' share links (tokens kept)');
        $this->report->add('Production type from origin (ruling R5)', $types === '' ? 'no projects' : $types);
    }

    /** @param  array<string, mixed>  $row */
    private static function origin(array $row): string
    {
        $origin = $row['origin'] ?? null;
        if ($origin === null || $origin === '') {
            return 'internal';
        }

        return LegacyValues::ORIGINS[self::str($origin)] ?? throw new RowFailed('unknown origin');
    }

    /** @param  array<string, mixed>  $row */
    private function tier(array $row): ?string
    {
        $tier = $row['tier'] ?? null;
        if ($tier === null || $tier === '') {
            return null;
        }
        $code = LegacyValues::BUDGET_TIERS[trim(self::str($tier))] ?? null;
        if ($code === null) {
            $this->report->add('Budget tiers not matched (left empty)', 'old project #'.self::str($row['id']));
        }

        return $code;
    }

    /**
     * Format (required) and genre: a built-in code, else the company's own option of that name,
     * created once per distinct value (ruling Q3).
     *
     * @param  array<string, mixed>  $row
     */
    private function formatAndGenre(Project $project, array $row): void
    {
        $format = trim(self::str($row['format'] ?? null));
        if ($format === '') {
            $project->format = 'other';
            $this->report->add('Projects with no format (set to Other)', 'old project #'.self::str($row['id']));
        } elseif (($code = LegacyValues::format($format)) !== null) {
            $project->format = $code;
        } else {
            $project->format_option_id = $this->option(CompanyProjectFormat::class, $format);
        }
        $genre = trim(self::str($row['genre'] ?? null));
        if ($genre === '') {
            return;
        }
        if (($code = LegacyValues::genre($genre)) !== null) {
            $project->genre = $code;
        } else {
            $project->genre_option_id = $this->option(CompanyProjectGenre::class, $genre);
        }
    }

    /**
     * @param  class-string<ProjectOption>  $class
     *
     * @throws RowFailed
     */
    private function option(string $class, string $name): string
    {
        if (mb_strlen($name) > 60) {
            throw new RowFailed('a '.$class::kind().' that matches no built-in one is over 60 characters');
        }
        $found = $class::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        $created = $found === null;
        $option = $found ?? $class::query()->create(['name' => $name]);
        $key = $class::kind().':'.mb_strtolower($name);
        $this->options[$key] ??= ['kind' => $class::kind(), 'name' => $option->name, 'created' => $created, 'projects' => 0];
        $this->options[$key]['projects']++;

        return $option->id;
    }

    private function listOptions(): void
    {
        foreach ($this->options as $o) {
            $this->report->add('Company '.$o['kind'].'s from old values (ruling Q3)', '"'.$o['name'].'": '.$o['projects'].' project(s)'.($o['created'] ? '' : ' (existed)'));
        }
    }

    private function importProjectMembers(): void
    {
        $projects = $this->map('projects');
        $users = $this->map('users');
        $this->each('project_members', 'project_user', $this->export->rows('project_user'), function (array $row) use ($projects, $users): string {
            $project = $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported');
            $user = $users[self::str($row['user_id'] ?? null)] ?? throw new RowFailed('its user was not imported');
            $member = ProjectMember::query()->where('project_id', $project)->where('user_id', $user)->first()
                ?? ProjectMember::query()->create(['project_id' => $project, 'user_id' => $user]);
            self::stamp($member, $row);
            $this->ids->record('project_user', self::str($row['id']), 'project_members', $member->id, $this->export->suffix);

            return 'imported';
        });
        $this->report->note('project_members', 'the old relation is not imported (P2-02): the company role decides');
    }

    private function importChecklist(): void
    {
        $projects = $this->map('projects');
        $keys = [];
        foreach ((array) config('prodmee.slate.checklist') as $stageKeys) {
            foreach ((array) $stageKeys as $key) {
                $keys[] = self::str($key);
            }
        }
        $this->each('checklist', 'project_checklist', $this->export->rows('project_checklist'), function (array $row) use ($projects, $keys): string {
            $project = $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported');
            $key = self::str($row['item_id'] ?? null);
            if (! in_array($key, $keys, true)) {
                throw new RowFailed('unknown checklist item');
            }
            $done = (bool) ($row['done'] ?? false);
            $item = ProjectChecklistItem::query()->create(['project_id' => $project, 'item_key' => $key, 'done' => $done, 'done_at' => $done ? self::time($row['updated_at'] ?? null) : null]);
            self::stamp($item, $row);
            $this->ids->record('project_checklist', self::str($row['id']), 'project_checklist_items', $item->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importComments(): void
    {
        $projects = $this->map('projects');
        $users = $this->map('users');
        $this->each('comments', 'comments', $this->export->rows('comments'), function (array $row) use ($projects, $users): string {
            $project = $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported');
            $author = $users[self::str($row['user_id'] ?? null)] ?? null;
            $comment = new ProjectComment(['project_id' => $project, 'author_id' => $author, 'body' => self::text($row, 'body', 5000, true)]);
            // P2-01 P8 = A: the name is kept only when the author is not an imported account.
            $comment->forceFill(['author_name' => $author === null ? self::text($row, 'author_name', 200) : null]);
            self::stamp($comment, $row);
            $comment->save();
            $this->ids->record('comments', self::str($row['id']), 'project_comments', $comment->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importLinks(): void
    {
        $projects = $this->map('projects');
        $this->each('links', 'project_links', $this->export->rows('project_links'), function (array $row) use ($projects): string {
            $project = $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported');
            $url = self::text($row, 'url', 2048, true);
            if (preg_match('#^https?://#i', (string) $url) !== 1) {
                throw new RowFailed('the link is not http(s)');
            }
            $position = ProjectLink::query()->where('project_id', $project)->whereNull('collection')->max('position');
            $link = new ProjectLink(['project_id' => $project, 'label' => self::text($row, 'label', 120), 'url' => $url]);
            $link->forceFill(['position' => (is_numeric($position) ? (int) $position : 0) + 1]);
            self::stamp($link, $row);
            $link->save();
            $this->ids->record('project_links', self::str($row['id']), 'project_links', $link->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importPitches(): void
    {
        $projects = $this->map('projects');
        $buyers = $this->map('buyers');
        $this->each('pitches', 'pitches', $this->export->rows('pitches'), function (array $row) use ($projects, $buyers): string {
            $last = $row['last_contact'] ?? null;
            if ($last !== null && $last !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', self::str($last)) !== 1) {
                throw new RowFailed('the last contact is not a date');
            }
            $pitch = Pitch::query()->create([
                'project_id' => $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported'),
                'buyer_id' => $buyers[self::str($row['buyer_id'] ?? null)] ?? throw new RowFailed('its buyer was not imported'),
                'status' => LegacyValues::PITCH_STATUSES[self::str($row['status'] ?? null)] ?? throw new RowFailed('unknown status'),
                'last_contact_on' => $last === null || $last === '' ? null : substr(self::str($last), 0, 10),
                'next_step' => self::text($row, 'next', 2000),
                'status_changed_at' => self::time($row['updated_at'] ?? null),
            ]);
            self::stamp($pitch, $row);
            $this->ids->record('pitches', self::str($row['id']), 'pitches', $pitch->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importShowcases(): void
    {
        $users = $this->map('users');
        $this->each('showcases', 'showcases', $this->export->rows('showcases'), function (array $row) use ($users): string {
            $token = self::str($row['token'] ?? null);
            if (! ShareTokens::valid(ShareTokens::SHOWCASE, $token)) {
                throw new RowFailed('the token has a shape the new platform does not accept');
            }
            $showcase = Showcase::query()->create([
                'token_hash' => ShareTokens::hash($token),
                'token_encrypted' => Crypt::encryptString($token),
                'title' => self::text($row, 'title', 120, true),
                'note' => self::text($row, 'note', 500),
                // P2-04: the old share_docs is the new share_documents (ruling f: kept as it was).
                'share_documents' => (bool) ($row['share_docs'] ?? false),
                'created_by' => $users[self::str($row['created_by'] ?? null)] ?? null,
            ]);
            self::stamp($showcase, $row);
            $this->ids->record('showcases', self::str($row['id']), 'showcases', $showcase->id, $this->export->suffix);

            return 'imported';
        });
    }

    private function importShowcaseProjects(): void
    {
        $showcases = $this->map('showcases');
        $projects = $this->map('projects');
        $this->each('showcase_projects', 'showcase_project', $this->export->rows('showcase_project'), function (array $row) use ($showcases, $projects): string {
            $item = ShowcaseProject::query()->create([
                'showcase_id' => $showcases[self::str($row['showcase_id'] ?? null)] ?? throw new RowFailed('its showcase was not imported'),
                'project_id' => $projects[self::str($row['project_id'] ?? null)] ?? throw new RowFailed('its project was not imported'),
                'position' => is_int($row['position'] ?? null) ? $row['position'] : 0,
            ]);
            self::stamp($item, $row);
            $this->ids->record('showcase_project', self::str($row['id']), 'showcase_projects', $item->id, $this->export->suffix);

            return 'imported';
        });
    }

    /**
     * Ruling Q10, Q11: the events are kept as history; the project link is dropped. They are written
     * with key_source `legacy`, which the monthly cap never counts (Budget counts `platform` only),
     * into the company's table only: they were company calls, not personal ones.
     */
    private function importUsageEvents(): void
    {
        $users = $this->map('users');
        $dropped = 0;
        $this->each('usage_events', 'usage_events', $this->export->rows('usage_events'), function (array $row) use ($users, &$dropped): string {
            $cost = $row['cost_estimate'] ?? 0;
            if (! is_numeric($cost) || (float) $cost < 0) {
                throw new RowFailed('the cost is not a number');
            }
            $event = new CompanyUsageEvent([
                'user_id' => $users[self::str($row['user_id'] ?? null)] ?? null,
                'feature' => self::text($row, 'feature', 32, true),
                'model' => self::text($row, 'model', 64, true),
                'key_source' => 'legacy',
                'input_tokens' => self::count($row['input_tokens'] ?? 0),
                'output_tokens' => self::count($row['output_tokens'] ?? 0),
                'cost_micros' => self::micros($cost),
                'currency' => 'USD',
            ]);
            $event->forceFill(['created_at' => self::time($row['created_at'] ?? null)])->save();
            $dropped += ($row['project_id'] ?? null) !== null ? 1 : 0;
            $this->ids->record('usage_events', self::str($row['id']), 'company_usage_events', $event->id, $this->export->suffix);

            return 'imported';
        });
        $this->report->note('usage_events', 'key_source legacy (never counted toward a cap); company table only; project link dropped on '.$dropped.' imported this run (ruling Q10)');
    }

    /**
     * Files (MIGRATION-PLAN §3, TD-030; rulings Q5, Q6): metadata only in this run. Each becomes a
     * `company_files` row with status `pending` and a key the server builds; its object is copied
     * later (run 2, from the manifest). A pending file is listed nowhere and never opens: documents
     * show only ready or processing files, covers only ready ones.
     */
    private function importFiles(): void
    {
        $projects = $this->map('projects');
        $covers = [];
        foreach ($this->export->rows('projects') as $p) {
            if (is_string($p['cover_key'] ?? null) && $p['cover_key'] !== '') {
                $covers[self::str($p['id'])] = $p['cover_key'];
            }
        }
        /** @var array<string, list<string>> $collections */
        $collections = (array) config('prodmee.slate.documents.collections');
        $perCollection = config('prodmee.slate.documents.per_collection');
        $this->each('files', 'project_files', $this->export->rows('project_files'), function (array $row) use ($projects, $covers, $collections, $perCollection): string {
            $oldProject = self::str($row['project_id'] ?? null);
            $project = $projects[$oldProject] ?? throw new RowFailed('its project was not imported');
            $slot = self::str($row['slot'] ?? null);
            $key = self::str($row['s3_key'] ?? null);
            // TD-030: the old browser chose the key; it must be under its own project's slot.
            if (! str_starts_with($key, "projects/{$oldProject}/{$slot}/") || str_contains($key, '..') || strlen($key) > 1024) {
                throw new RowFailed('its storage key is not under its own project and slot (TD-030)');
            }
            $type = LegacyValues::fileType(is_string($row['mime_type'] ?? null) ? $row['mime_type'] : null, is_string($row['name'] ?? null) ? $row['name'] : null);
            $size = is_numeric($row['size'] ?? null) ? (int) $row['size'] : null;
            $id = self::str($row['id']);
            $extension = LegacyValues::extension(is_string($row['name'] ?? null) ? $row['name'] : null);

            if ($slot === 'cover') {
                if (($covers[$oldProject] ?? null) !== $key) {
                    $this->report->add('Files left out', "old file #{$id} ({$extension}): an earlier cover, not the project's current one");

                    return 'left_out';
                }
                if ($type === null || ! str_starts_with($type, 'image/')) {
                    throw new RowFailed('the cover is not an image the platform takes');
                }
                // The cover is set when the copied file is processed (run 2): ProjectCover::ready reads
                // the project from the file's context, as for any cover upload. Until then the
                // project has no cover: no picture and no broken image.
                $file = $this->file('project_cover', $type, $size, $row, ['project' => $project]);
                $this->ids->record('project_files', $id, 'company_files', $file->id, $this->export->suffix);

                return 'imported';
            }

            $collection = LegacyValues::SLOTS[$slot] ?? throw new RowFailed('unknown slot');
            if ($type === null || ! in_array($type, $collections[$collection] ?? [], true)) {
                // Ruling Q5: a type the platform does not take is left out and listed.
                $this->report->add('Files left out', "old file #{$id} ({$extension}, old type ".(is_string($row['mime_type'] ?? null) ? $row['mime_type'] : 'none').'): a type the platform does not take (ruling Q5)');

                return 'left_out';
            }
            $max = $this->files->collection('project_document')->maxBytesFor($type);
            if ($size !== null && $size > $max) {
                throw new RowFailed("the file is over its type's limit ({$extension})");
            }
            $count = ProjectDocument::query()->where('project_id', $project)->where('collection', $collection)->count();
            if ($count >= (is_int($perCollection) ? $perCollection : 20)) {
                throw new RowFailed('the collection is full ('.$collection.')');
            }
            $file = $this->file('project_document', $type, $size, $row);
            $position = ProjectDocument::query()->withTrashed()->where('project_id', $project)->where('collection', $collection)->max('position');
            $document = ProjectDocument::query()->create([
                'project_id' => $project,
                'file_id' => $file->id,
                'collection' => $collection,
                'label' => self::text($row, 'label', 120),
                'position' => (is_numeric($position) ? (int) $position : 0) + 1,
            ]);
            self::stamp($document, $row);
            $this->ids->record('project_files', $id, 'company_files', $file->id, $this->export->suffix);
            if ($size === null) {
                $this->report->add('Files with no size in the export (read at the copy)', "old file #{$id} ({$extension})");
            }

            return 'imported';
        });
        $pending = CompanyFile::query()->where('status', FileStatus::Pending->value)->whereNotNull('meta->legacy_key')->count();
        $this->report->note('files', $pending.' pending: metadata only, the objects are copied in run 2; a pending file is not listed and does not open; a cover is set when its copy is processed');
    }

    /**
     * A pending file row for an old file: its key is built by the server; its time is now (the old
     * table has none), so `files:prune` keeps a pending one for `pending_hours` (run 2 copies sooner).
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $context  what processing needs when it is ready (a cover's project)
     */
    private function file(string $collection, string $type, ?int $size, array $row, array $context = []): CompanyFile
    {
        $id = (string) Str::uuid7();
        $file = new CompanyFile([
            'collection' => $collection,
            'declared_type' => $type,
            'declared_bytes' => $size ?? 0,
            's3_key' => CompanyFile::baseKey('company', $this->companyId, $id),
            'uploaded_by' => null,
        ]);
        $file->id = $id;
        $file->status = FileStatus::Pending;
        $name = trim(self::str($row['name'] ?? null));
        $file->original_name = $name === '' ? null : mb_substr($name, 0, 200);
        $file->meta = ['legacy_key' => self::str($row['s3_key'] ?? null), 'legacy_size' => $size] + ($context === [] ? [] : ['context' => $context]);
        $file->save();

        return $file;
    }

    /**
     * The copy's input for run 2: every imported file of the company, with its old key and the
     * key its object must be copied to (`incoming/<key>`, then processed as an upload is).
     */
    private function writeManifest(string $path): void
    {
        $files = [];
        foreach (CompanyFile::query()->whereNotNull('meta->legacy_key')->orderBy('id')->get() as $file) {
            $files[] = [
                'file_id' => $file->id,
                'collection' => $file->collection,
                'status' => $file->status->value,
                'declared_type' => $file->declared_type,
                'legacy_size' => $file->meta['legacy_size'] ?? null,
                'legacy_key' => $file->meta['legacy_key'] ?? null,
                'target_key' => $file->incomingKey(),
            ];
        }
        $body = json_encode(['source_export' => $this->export->suffix, 'company_id' => $this->companyId, 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $body) === false) {
            throw new LegacyRefused('The manifest could not be written.');
        }
        chmod($path, 0600);
        $this->report->add('Manifest', count($files).' files written to the manifest');
    }

    // ------------------------------------------------------------------------------------------
    // The loop and helpers
    // ------------------------------------------------------------------------------------------

    /**
     * One entity: each old row skipped when mapped, else written in its own transaction.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Closure(array<string, mixed>): string  $write  returns 'imported' or 'left_out'
     */
    private function each(string $entity, string $legacyTable, array $rows, Closure $write): void
    {
        $this->report->entity($entity, count($rows));
        $mapped = $this->ids->all($legacyTable);
        $done = 0;
        foreach ($rows as $row) {
            $id = self::str($row['id']);
            if (isset($mapped[$id])) {
                $this->report->count($entity, 'skipped');

                continue;
            }
            if ($this->limit !== null && $done >= $this->limit) {
                $this->report->count($entity, 'not_reached');

                continue;
            }
            try {
                $result = DB::transaction(fn (): string => $write($row));
                $this->report->count($entity, $result === 'left_out' ? 'left_out' : 'imported');
                $done++;
            } catch (RowFailed $e) {
                $this->report->failed($entity, $id, $e->getMessage());
            } catch (QueryException $e) {
                // Never the message: it carries the row's values. The SQLSTATE says what kind.
                $this->report->failed($entity, $id, 'database refused the row (SQLSTATE '.self::str($e->errorInfo[0] ?? '?').')');
            } catch (Throwable $e) {
                $this->report->failed($entity, $id, 'unexpected error ('.class_basename($e).')');
            }
        }
        unset($this->maps[$legacyTable]);
    }

    /** @return array<string, string> old id => new id, of what is mapped now */
    private function map(string $legacyTable): array
    {
        return $this->maps[$legacyTable] ??= $this->ids->all($legacyTable);
    }

    /**
     * A text value: trimmed, empty is null; over $max refuses the row (the report says which field).
     *
     * @param  array<string, mixed>  $row
     */
    private static function text(array $row, string $field, int $max, bool $required = false): ?string
    {
        $value = $row[$field] ?? null;
        $text = $value === null ? '' : trim(self::str($value));
        if ($text === '') {
            if ($required) {
                throw new RowFailed("{$field} is empty");
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new RowFailed("{$field} is over {$max} characters");
        }

        return $text;
    }

    /**
     * The old row's created and updated times on the new row (saved again when it exists already).
     *
     * @param  array<string, mixed>  $row
     */
    private static function stamp(Model $model, array $row): void
    {
        $model->forceFill(['created_at' => self::time($row['created_at'] ?? null), 'updated_at' => self::time($row['updated_at'] ?? $row['created_at'] ?? null)]);
        if ($model->exists) {
            $model->save();
        }
    }

    private static function time(mixed $value, bool $orNow = true): ?Carbon
    {
        if (is_string($value) && $value !== '') {
            try {
                return Carbon::parse($value)->utc();
            } catch (Throwable) {
                throw new RowFailed('a date cannot be read');
            }
        }

        return $orNow ? now() : null;
    }

    /** USD with at most 6 decimals to micro-dollars, exactly (decimal(12,6) in the old table). */
    private static function micros(int|float|string $cost): int
    {
        $text = is_string($cost) ? trim($cost) : sprintf('%.6F', $cost);
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');

        return (int) $whole * 1_000_000 + (int) str_pad(substr($fraction, 0, 6), 6, '0');
    }

    /** A token count: a whole number 0 or more. */
    private static function count(mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[0-9]{1,12}$/', $value) === 1) {
            return (int) $value;
        }

        throw new RowFailed('a token count is not a whole number');
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) || is_float($value) ? (string) $value : '');
    }
}
