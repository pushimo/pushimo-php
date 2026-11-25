<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 401: the API key is missing, malformed or unknown. */
class AuthenticationException extends PushimoException
{
}
