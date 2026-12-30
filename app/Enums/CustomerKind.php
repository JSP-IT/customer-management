<?php

namespace App\Enums;

/** The values are also those of the suite's directory (integration contract 1). */
enum CustomerKind: string
{
    case Organization = 'organization';
    case Person = 'person';

    public function label(): string
    {
        return __('enums.kind.'.$this->value);
    }
}
