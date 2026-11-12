<?php

namespace App\Support\Tenancy;

use LogicException;

/**
 * A company-owned model was queried or created with no current company (P1-02, D3). This is a
 * programming error, never a user error: it fails closed instead of returning every company's rows.
 */
final class NoCurrentCompany extends LogicException
{
    public function __construct()
    {
        parent::__construct('No current company: company-owned data cannot be read or written here.');
    }
}
