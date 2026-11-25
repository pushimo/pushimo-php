<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 409: the same request or dedupe_key is still being processed. */
class ConflictException extends PushimoException
{
}
