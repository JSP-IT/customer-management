<?php

namespace App\Http\Controllers;

use App\Models\Customer;

abstract class Controller
{
    /** Refuses a customer that was merged into another: it is only a pointer to the remaining one. */
    protected static function notMerged(Customer $customer): void
    {
        abort_if($customer->isMerged(), 404);
    }
}
