<?php

namespace App\Console\Legacy;

use RuntimeException;

/**
 * One old row could not be imported (LEGACY-01). The message is a reason in plain words with no
 * value from the row (no names, titles or emails): it is printed in the report and the deploy log.
 */
final class RowFailed extends RuntimeException {}
