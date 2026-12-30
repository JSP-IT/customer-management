<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Two customers that look alike and that a person has found to be different ones. The smaller id is in customer_id.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $other_id
 * @property bool $demo
 */
#[Fillable(['customer_id', 'other_id'])]
class CustomerDistinction extends Model
{
    protected function casts(): array
    {
        return ['demo' => 'boolean'];
    }
}
