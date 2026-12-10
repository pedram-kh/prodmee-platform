<?php

use App\Domain\Platform\Models\LegacyId;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| LEGACY-01 and LEGACY-02 test helpers: a made-up export (never real data) and the import's runners.
*/

const LEGACY_SUFFIX = '202612081957';

/** @return array<string, list<array<string, mixed>>> a made-up export, table => rows */
function legacyRows(): array
{
    $t = '2025-03-01 10:00:00';
    $logline = str_repeat('Una historia larga. ', 35); // 700 characters

    return [
        'users' => [
            ['id' => 1, 'email' => 'Ana@Example.test ', 'name' => 'Ana Owner', 'role' => 'admin', 'status' => 'active', 'email_verified_at' => $t, 'last_login_at' => $t, 'created_at' => $t, 'updated_at' => $t, 'password' => 'x', 'remember_token' => null],
            ['id' => 2, 'email' => 'bea@example.test', 'name' => 'Bea Admin', 'role' => 'admin', 'status' => 'active', 'email_verified_at' => null, 'last_login_at' => $t, 'created_at' => $t, 'updated_at' => $t, 'password' => 'x', 'remember_token' => null],
            ['id' => 3, 'email' => 'carl@example.test', 'name' => 'Carl Member', 'role' => 'member', 'status' => 'active', 'email_verified_at' => null, 'last_login_at' => $t, 'created_at' => $t, 'updated_at' => $t, 'password' => 'x', 'remember_token' => null],
            ['id' => 4, 'email' => 'dina@example.test', 'name' => 'Dina Invited', 'role' => 'member', 'status' => 'invited', 'email_verified_at' => null, 'last_login_at' => null, 'created_at' => $t, 'updated_at' => $t, 'password' => null, 'remember_token' => null],
        ],
        'invitations' => [
            ['id' => 1, 'email' => 'carl@example.test', 'role' => 'member', 'invited_by' => 1, 'accepted_at' => null, 'user_id' => null],
            ['id' => 2, 'email' => 'open@example.test', 'role' => 'member', 'invited_by' => 1, 'accepted_at' => null, 'user_id' => null],
        ],
        'buyers' => [
            ['id' => 1, 'platform' => 'Plataforma Uno', 'contact' => 'Eva', 'role' => 'Buyer', 'territory' => 'ES', 'notes' => '', 'created_at' => $t, 'updated_at' => $t],
        ],
        'projects' => [
            ['id' => 10, 'title' => 'Costa', 'format' => 'Serie', 'genre' => 'Terror', 'stage' => 'desarrollo', 'origin' => 'interno', 'tier' => '$1–3M', 'logline' => $logline, 'tagline' => '', 'concept' => 'C', 'why_now' => null, 'notes' => 'Old notes', 'references_text' => null, 'participants' => null, 'packaging' => null, 'language' => 'es', 'episodes' => '8', 'territory' => 'ES', 'share_token' => 'shr_'.str_repeat('a1B2', 6), 'cover_key' => 'projects/10/cover/b.jpg', 'created_at' => $t, 'updated_at' => '2025-04-01 09:00:00'],
            ['id' => 11, 'title' => 'Faro', 'format' => 'Largometraje', 'genre' => 'Cine negro', 'stage' => 'produccion', 'origin' => 'externo', 'tier' => '$20M+', 'logline' => 'Short', 'tagline' => null, 'concept' => null, 'why_now' => null, 'notes' => null, 'references_text' => null, 'participants' => null, 'packaging' => null, 'language' => null, 'episodes' => null, 'territory' => null, 'share_token' => null, 'cover_key' => null, 'created_at' => $t, 'updated_at' => $t],
            ['id' => 12, 'title' => 'Norte', 'format' => 'Telenovela', 'genre' => 'cine NEGRO', 'stage' => 'delivered', 'origin' => null, 'tier' => '', 'logline' => null, 'tagline' => null, 'concept' => null, 'why_now' => null, 'notes' => null, 'references_text' => null, 'participants' => null, 'packaging' => null, 'language' => null, 'episodes' => null, 'territory' => null, 'share_token' => '', 'cover_key' => null, 'created_at' => $t, 'updated_at' => $t],
        ],
        'project_user' => [
            ['id' => 1, 'project_id' => 10, 'user_id' => 1, 'relation' => 'member'],
            ['id' => 2, 'project_id' => 11, 'user_id' => 1, 'relation' => 'member'],
            ['id' => 3, 'project_id' => 12, 'user_id' => 1, 'relation' => 'member'],
            ['id' => 4, 'project_id' => 10, 'user_id' => 2, 'relation' => 'member'],
            ['id' => 5, 'project_id' => 11, 'user_id' => 3, 'relation' => 'member'],
            ['id' => 6, 'project_id' => 12, 'user_id' => 4, 'relation' => 'member'],
        ],
        'project_files' => [
            ['id' => 100, 'project_id' => 10, 'slot' => 'cover', 'name' => 'old.jpg', 'label' => null, 'mime_type' => 'image/jpeg', 'size' => 500, 's3_key' => 'projects/10/cover/a.jpg'],
            ['id' => 101, 'project_id' => 10, 'slot' => 'cover', 'name' => 'new.jpg', 'label' => null, 'mime_type' => 'image/jpeg', 'size' => 600, 's3_key' => 'projects/10/cover/b.jpg'],
            ['id' => 102, 'project_id' => 10, 'slot' => 'script', 'name' => 'Guion.pdf', 'label' => 'Draft 3', 'mime_type' => 'application/pdf', 'size' => 1000, 's3_key' => 'projects/10/script/x.pdf'],
            ['id' => 103, 'project_id' => 11, 'slot' => 'file', 'name' => 'Notes.DOCX', 'label' => null, 'mime_type' => null, 'size' => null, 's3_key' => 'projects/11/file/y.docx'],
            ['id' => 104, 'project_id' => 11, 'slot' => 'file', 'name' => 'Mail.mmbx', 'label' => null, 'mime_type' => '', 'size' => 10, 's3_key' => 'projects/11/file/z.mmbx'],
            ['id' => 105, 'project_id' => 12, 'slot' => 'budget', 'name' => 'Budget.xlsx', 'label' => null, 'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'size' => 2000, 's3_key' => 'projects/12/budget/w.xlsx'],
            ['id' => 106, 'project_id' => 12, 'slot' => 'file', 'name' => 'Teaser.mov', 'label' => null, 'mime_type' => 'video/quicktime', 'size' => 3000, 's3_key' => 'projects/12/file/v.mov'],
        ],
        'project_checklist' => [
            ['id' => 1, 'project_id' => 10, 'item_id' => 'dev_deck', 'done' => true, 'updated_at' => '2025-05-05 12:00:00'],
            ['id' => 2, 'project_id' => 11, 'item_id' => 'fin_budget', 'done' => false, 'updated_at' => $t],
        ],
        'project_links' => [],
        'comments' => [
            ['id' => 1, 'project_id' => 10, 'user_id' => 3, 'author_name' => 'Carl Member', 'body' => 'Good', 'created_at' => $t, 'updated_at' => $t],
            ['id' => 2, 'project_id' => 10, 'user_id' => null, 'author_name' => 'Guest', 'body' => 'Hi', 'created_at' => $t, 'updated_at' => $t],
        ],
        'pitches' => [
            ['id' => 1, 'project_id' => 10, 'buyer_id' => 1, 'status' => 'negociacion', 'last_contact' => '2026-10-01', 'next' => 'Call', 'created_at' => $t, 'updated_at' => '2026-10-02 08:00:00'],
        ],
        'showcases' => [
            ['id' => 1, 'token' => 'sc_'.str_repeat('Zx9', 8), 'title' => 'Q4', 'note' => null, 'share_docs' => true, 'created_by' => 1, 'created_at' => $t, 'updated_at' => $t],
        ],
        'showcase_project' => [
            ['id' => 1, 'showcase_id' => 1, 'project_id' => 10, 'position' => 0],
            ['id' => 2, 'showcase_id' => 1, 'project_id' => 11, 'position' => 1],
        ],
        'usage_events' => [
            ['id' => 1, 'user_id' => 1, 'project_id' => 10, 'feature' => 'chat', 'model' => 'claude-old', 'input_tokens' => 100, 'output_tokens' => 50, 'cost_estimate' => 0.012345, 'created_at' => now()->format('Y-m-d H:i:s')],
            ['id' => 2, 'user_id' => 3, 'project_id' => null, 'feature' => 'chat', 'model' => 'claude-old', 'input_tokens' => 10, 'output_tokens' => 5, 'cost_estimate' => 1.5, 'created_at' => now()->format('Y-m-d H:i:s')],
        ],
    ];
}

/**
 * The export in a new temporary folder (outside the repository), as the old platform wrote it.
 *
 * @param  array<string, list<array<string, mixed>>>  $tables
 * @param  array<string, string>  $extraFiles  file name => body
 */
function legacyExport(?array $tables = null, array $extraFiles = []): string
{
    $dir = sys_get_temp_dir().'/legacy-test-'.bin2hex(random_bytes(6));
    mkdir($dir, 0700);
    foreach ($tables ?? legacyRows() as $table => $rows) {
        $name = $table === 'comments' ? '_comments_' : $table;
        file_put_contents("{$dir}/{$name}_".LEGACY_SUFFIX.'.json', json_encode([$table => $rows]));
    }
    file_put_contents("{$dir}/_cache__".LEGACY_SUFFIX.'.json', '{"cache": []}');
    foreach ($extraFiles as $name => $body) {
        file_put_contents("{$dir}/{$name}", $body);
    }

    return $dir;
}

function asLocal(): void
{
    app()->detectEnvironment(fn () => 'local');
}

/**
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: string}
 */
function legacyImport(string $source, array $options = []): array
{
    $code = Artisan::call('legacy:import', ['--source' => $source] + $options);

    return [$code, Artisan::output()];
}

/**
 * Row counts of every table in the schema except the migrations table.
 *
 * @return array<string, int>
 */
function tableCounts(): array
{
    $counts = [];
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        if ($table !== 'migrations') {
            $counts[$table] = DB::table($table)->count();
        }
    }
    ksort($counts);

    return $counts;
}

function importedCompany(): Company
{
    return Company::query()->sole();
}

function legacyNew(string $table, int|string $old): string
{
    $id = inCompany(importedCompany(), fn () => LegacyId::query()->where('legacy_table', $table)->where('legacy_id', (string) $old)->value('new_id'));

    return is_string($id) ? $id : '';
}
