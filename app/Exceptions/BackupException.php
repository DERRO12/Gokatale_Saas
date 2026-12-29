<?php

namespace App\Exceptions;

/** A backup, import or reset that could not be done; the message is shown to the super admin as it is. */
class BackupException extends \RuntimeException {}
