<?php

use Tests\TestCase;

/*
| Feature tests boot the Laravel application against the local Compose stack
| (Postgres, Redis, MinIO), configured entirely by phpunit.xml.
*/
pest()->extend(TestCase::class)->in('Feature');
