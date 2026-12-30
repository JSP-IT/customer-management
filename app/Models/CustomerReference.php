<?php

namespace App\Models;

use App\Support\SuiteApps;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The record of the same customer in another application, such as `customer:4` in Quotation Calculator (integration
 * contract 1, "A reference to a record of another app"). A record belongs to one customer only.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $app
 * @property string $record_id
 * @property string $title The name of the record at the time it was brought here.
 * @property string|null $url
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['app', 'record_id', 'title', 'url'])]
class CustomerReference extends Model
{
    public const APP = '/^[a-z0-9-]{1,40}$/';

    public const RECORD_ID = '/^[A-Za-z0-9_.:-]{1,80}$/';

    protected function casts(): array
    {
        return ['demo' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function appName(): string
    {
        return SuiteApps::name($this->app);
    }
}
