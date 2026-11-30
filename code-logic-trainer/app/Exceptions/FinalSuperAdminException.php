<?php

namespace App\Exceptions;

use DomainException;

class FinalSuperAdminException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The last active super admin cannot be demoted, suspended, deactivated, or deleted.');
    }
}
