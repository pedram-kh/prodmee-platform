<?php

namespace App\Console\Legacy;

use RuntimeException;

/** The copy's SHA-256 is not the old object's (or the old object could not be read). */
final class ChecksumDiffers extends RuntimeException {}
