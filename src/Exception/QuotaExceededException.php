<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 402: the monthly notification quota is used up. Not retried. */
class QuotaExceededException extends PushimoException
{
}
