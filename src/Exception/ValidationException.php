<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** A parameter is invalid: 400, 413, 422, or rejected locally before sending. */
class ValidationException extends PushimoException
{
}
