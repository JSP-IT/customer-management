<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Records\CustomerRecords;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * What the other apps of the suite have about the customer. The customer's page gets it with a script after it has
 * appeared (`?part=1`), so that a slow app does not hold up the page; without JavaScript it is a page of its own.
 */
class CustomerRecordsController extends Controller
{
    public function __invoke(Request $request, Customer $customer, CustomerRecords $records): View
    {
        self::notMerged($customer);
        abort_unless(CustomerRecords::enabled(), 404);

        return view($request->boolean('part') ? 'customers.records-list' : 'customers.records', [
            'customer' => $customer,
            'results' => $records->of($request, $customer, app()->getLocale()),
        ]);
    }
}
