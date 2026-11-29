<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The central impersonation action refused to create a token.
 * The controller turns the message into a flash error.
 */
class ImpersonationException extends RuntimeException {}
