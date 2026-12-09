<?php

namespace App\Exceptions;

use RuntimeException;

/** A signup problem whose message is safe to show to the person signing up. */
class SignupException extends RuntimeException {}
