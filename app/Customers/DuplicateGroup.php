<?php

namespace App\Customers;

use App\Models\Customer;
use Illuminate\Support\Collection;

/** Customers that may be the same one, and which details they share. */
final readonly class DuplicateGroup
{
    /**
     * @param  Collection<int, Customer>  $customers
     * @param  list<string>  $reasons  business_id, customer_number, email or name.
     */
    public function __construct(public Collection $customers, public array $reasons) {}
}
