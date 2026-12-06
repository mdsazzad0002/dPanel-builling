<?php

namespace App\Enums;

enum ServerStatus: string
{
    /** Not checked yet. */
    case Unknown = 'unknown';
    case Up = 'up';
    /** Answers, but something needs attention. */
    case Degraded = 'degraded';
    case Down = 'down';
}
