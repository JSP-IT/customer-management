<?php

namespace App\Enums;

enum ActivityKind: string
{
    case Note = 'note';
    case Call = 'call';
    case Email = 'email';
    case Meeting = 'meeting';
    case Visit = 'visit';

    public function label(): string
    {
        return __('enums.activity.'.$this->value);
    }
}
