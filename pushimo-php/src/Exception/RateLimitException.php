<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 429: too many requests. See retryAfter. */
class RateLimitException extends PushimoException
{
}
