<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Complete = 'complete';
    case Stopped = 'stopped';
    case Failed = 'failed';
    case Refused = 'refused';
}
