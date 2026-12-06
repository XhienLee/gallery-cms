<?php

declare(strict_types=1);

namespace Gallery\Backup;

use RuntimeException;

/**
 * A backup or restore problem. The message is safe to show to the owner.
 */
final class BackupException extends RuntimeException
{
}
