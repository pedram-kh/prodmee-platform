<?php

namespace App\Support\Tenancy;

use LogicException;

/**
 * A company-owned row would be written into a company other than the current one, or its
 * company_id would change (P1-02, D3). A programming error.
 */
final class CompanyMismatch extends LogicException {}
