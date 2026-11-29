<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Controllers turn this into a friendly error. The action throws it even
 * when two admins try to remove the last admin at the same moment.
 */
class LastAdminException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This tenant must keep at least one admin.');
    }
}
