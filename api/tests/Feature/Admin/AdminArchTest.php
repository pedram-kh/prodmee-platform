<?php

/*
| P1-07 D3: the console reads ABOUT companies, never INTO them. No file of the Admin domain, and no
| X7 file, names a model or service that holds a company's contents: conversations, messages, tool
| runs, files, profiles, invitations, API keys, notifications, company activity, or company
| settings. tenancy.md lists the X7 files; this test reads them from there.
*/

const INTO_A_COMPANY = [
    'Sicala\\Models\\Conversation', 'Sicala\\Models\\CompanyConversation', 'Sicala\\Models\\UserConversation',
    'Sicala\\Models\\Message', 'Sicala\\Models\\CompanyMessage', 'Sicala\\Models\\UserMessage',
    'Sicala\\Models\\ToolRun', 'Sicala\\Models\\CompanyToolRun', 'Sicala\\Models\\UserToolRun',
    'Sicala\\Models\\CompanyApiKey', 'Sicala\\Conversations\\',
    'Platform\\Models\\CompanyFile', 'Platform\\Models\\UserFile', 'Platform\\Services\\Files',
    'Platform\\Models\\Notification', 'Platform\\Models\\CompanyActivity',
    'Identity\\Models\\Profile', 'Identity\\Services\\Profiles',
    'Tenancy\\Models\\Invitation', 'Tenancy\\Models\\CompanySettings',
];

/** @return array<string, string> path => source, for the Admin domain and the X7 files */
function consoleSources(): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Domain/Admin')));
    foreach ($it as $file) {
        if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
            $files[str_replace(base_path().'/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
        }
    }
    $tenancy = (string) file_get_contents(base_path('../docs/security/tenancy.md'));
    foreach (explode("\n", $tenancy) as $line) {
        if (preg_match('/^\| X7[a-e] /', $line) === 1 && preg_match_all('/`api\/(app\/[^`]+\.php)`/', $line, $m) > 0) {
            foreach ($m[1] as $path) {
                $files[$path] = (string) file_get_contents(base_path($path));
            }
        }
    }

    return $files;
}

test('the X7 files are listed in tenancy.md and exist', function () {
    $files = array_keys(consoleSources());

    expect($files)->toContain('app/Domain/Tenancy/Services/AdminCompanies.php')
        ->toContain('app/Domain/Sicala/Services/PlatformUsage.php');
});

test('the console reads about companies, never into them (D3)', function () {
    $offences = [];
    foreach (consoleSources() as $path => $source) {
        foreach (INTO_A_COMPANY as $class) {
            if (str_contains($source, 'App\\Domain\\'.$class)) {
                $offences[] = "{$path} names {$class}";
            }
        }
        // Raw table names of company contents.
        foreach (['company_ai_conversations', 'company_ai_messages', 'company_ai_tool_runs', 'company_files', 'company_api_keys', 'invitations', 'company_activity', 'company_settings', 'profiles', 'notifications'] as $table) {
            if (preg_match("/['\"]{$table}['\"]/", $source) === 1) {
                $offences[] = "{$path} reads {$table}";
            }
        }
    }

    expect($offences)->toBe([]);
});

test('no console response carries content keys: no token, text, content, secret or key fields', function () {
    [$admin] = enrolledAdmin();
    $company = makeCompany();
    memberOf($company, 'owner');
    [$headers] = adminHeaders($admin);
    $bodies = '';
    foreach (['/api/v1/admin/companies', "/api/v1/admin/companies/{$company->id}", '/api/v1/admin/users', '/api/v1/admin/usage', '/api/v1/admin/flags', '/api/v1/admin/activity'] as $url) {
        app('auth')->forgetGuards();
        $bodies .= (string) Pest\Laravel\getJson($url, $headers)->assertOk()->getContent();
    }

    foreach (['"token"', '"text"', '"content"', '"secret"', '"key"', '"title"', '"bio"', '"headline"', '"conversationId"', '"userId"'] as $key) {
        expect(str_contains($bodies, $key))->toBeFalse($key);
    }
});
