<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use RuntimeException;

/** A tutor request that could not be completed. The message is safe to show to the user. */
final class TutorException extends RuntimeException
{
}
