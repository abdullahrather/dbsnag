<?php

declare(strict_types=1);

namespace Dbsnag;

use RuntimeException;

/** Something the user can put right. The message is shown as it is, so it never contains a password or a value from the database. */
final class Problem extends RuntimeException {}
