<?php

namespace App\Support\Tenancy;

/**
 * A job that works in one company declares it explicitly (P1-02, D3). WithCompany runs the job in
 * that company. Any other job runs in no company at all.
 */
interface RunsInCompany
{
    public function companyId(): string;
}
