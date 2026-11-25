<?php

declare(strict_types=1);

namespace Pushimo;

/** Notification priority. `high` uses a heads-up alert and its own sound; `low` is delivered quietly. */
enum Priority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
