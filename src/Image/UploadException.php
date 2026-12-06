<?php

declare(strict_types=1);

namespace Gallery\Image;

use RuntimeException;

/**
 * A rejected upload. The message is safe to show to the owner.
 */
final class UploadException extends RuntimeException
{
}
