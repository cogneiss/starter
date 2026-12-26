<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The address belongs to a throwaway inbox, so no account is created for it.
 */
final class DisposableEmailException extends RuntimeException {}
