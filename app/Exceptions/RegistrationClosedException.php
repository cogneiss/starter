<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The signup mode does not let this address create an account. The message a
 * person sees never says whether the address is invited or on the waitlist.
 */
final class RegistrationClosedException extends RuntimeException {}
