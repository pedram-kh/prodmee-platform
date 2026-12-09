<?php

namespace App\Console\Legacy;

use RuntimeException;

/** `legacy:import` will not run (LEGACY-01): the message says why; nothing was written. */
final class LegacyRefused extends RuntimeException {}
