<?php

namespace App\Exceptions\Camp;

use Exception;

/**
 * Thrown when an algorithm name is not on AlgorithmService::getAlgorithmKeyList('timeline')
 * and so must not be dispatched as $algorithmService->{$algorithm}.
 */
class InvalidAlgorithmException extends Exception
{
}
