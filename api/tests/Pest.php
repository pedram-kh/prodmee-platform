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

pest()->extend(TestCase::class)->in('Feature');
pest()->use(RefreshDatabase::class)->in('Feature/Identity', 'Feature/Platform', 'Feature/Tenancy', 'Feature/Sicala', 'Feature/Admin', 'Feature/Slate', 'Feature/Coproduction', 'Feature/Documents', 'Feature/Sales', 'Feature/Depth', 'Feature/Greenlight', 'Feature/Groups', 'Feature/Tasks', 'Feature/Calendar', 'Feature/Content');
