<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests boot the Laravel application against the local Compose stack
| (Postgres, Redis, the S3 stand-in), configured entirely by phpunit.xml.
|
| Identity and Platform tests use the schema, so they run on a freshly migrated database
| (RefreshDatabase: migrate once per run, each test inside a rolled-back transaction).
*/
require_once __DIR__.'/Helpers.php';
require_once __DIR__.'/MessagesApi.php';
require_once __DIR__.'/Documents.php';
require_once __DIR__.'/Sales.php';
require_once __DIR__.'/Depth.php';
require_once __DIR__.'/Greenlight.php';
require_once __DIR__.'/Content.php';
require_once __DIR__.'/Legacy.php';

pest()->extend(TestCase::class)->in('Feature');
pest()->use(RefreshDatabase::class)->in('Feature/Identity', 'Feature/Platform', 'Feature/Tenancy', 'Feature/Sicala', 'Feature/Admin', 'Feature/Slate', 'Feature/Coproduction', 'Feature/Documents', 'Feature/Sales', 'Feature/Depth', 'Feature/Greenlight', 'Feature/Groups', 'Feature/Tasks', 'Feature/Calendar', 'Feature/Content');
// CH-012: the marketplace is behind `content.enabled` (off by default everywhere). The suites that use
// the database turn it on before each test, inside the test's rolled-back transaction, so they test
// the marketplace as built; ContentFlagTest and its siblings turn it off (contentOff()).
pest()->beforeEach(fn () => contentOn())->in('Feature/Identity', 'Feature/Platform', 'Feature/Tenancy', 'Feature/Sicala', 'Feature/Admin', 'Feature/Slate', 'Feature/Coproduction', 'Feature/Documents', 'Feature/Sales', 'Feature/Depth', 'Feature/Greenlight', 'Feature/Groups', 'Feature/Tasks', 'Feature/Calendar', 'Feature/Content');
