<?php

declare(strict_types=1);

namespace App\Enums;

enum Status: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Stopping = 'stopping';
    case Stopped = 'stopped';
    case Done = 'done';
    /** The copy is made, but real values are left in it */
    case Left = 'left';
    /** Nothing was copied, because a person has to answer something first */
    case Asked = 'asked';
    case Failed = 'failed';

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Waiting, self::Running, self::Stopping];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }
}
