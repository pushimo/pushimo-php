<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 403: key revoked, account suspended, or credential not allowed here. */
class PermissionDeniedException extends PushimoException
{
}
