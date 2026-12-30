<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person at a customer. One of the customer's contacts is the main one.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property string|null $title
 * @property string|null $email
 * @property string|null $phone
 * @property bool $is_primary
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['name', 'title', 'email', 'phone', 'is_primary'])]
class Contact extends Model
{
    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'demo' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
