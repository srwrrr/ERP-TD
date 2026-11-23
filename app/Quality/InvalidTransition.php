<?php

namespace App\Quality;

use RuntimeException;

/** An issue action that the lifecycle does not allow; the message is shown to the user. */
class InvalidTransition extends RuntimeException {}
