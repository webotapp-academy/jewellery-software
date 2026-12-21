<?php

namespace App\Modules\Rates\Support;

use RuntimeException;

/**
 * No live feed returned usable rates, so nothing was published. The message is safe to show to the user.
 */
class LiveRatesUnavailable extends RuntimeException {}
