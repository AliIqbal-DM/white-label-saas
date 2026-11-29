<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Deleting the user would put two of the acting admin's contacts on one email.
 * The transaction rolls back, so the user and the contacts stay as they were.
 */
class ContactReassignmentException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('These contacts use an email you already have. Change one of the emails, then delete the user.');
    }
}
