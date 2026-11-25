<?php

declare(strict_types=1);

namespace Pushimo\Exception;

/** 404 or 405: usually a wrong base URL. */
class NotFoundException extends PushimoException
{
}
