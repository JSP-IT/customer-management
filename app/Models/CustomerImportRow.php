<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer of an import (see App\Import\Details for its details).
 *
 * @property int $id
 * @property int $customer_import_id
 * @property int $number
 * @property array<string, string> $details
 * @property string $errors Codes separated by commas.
 * @property string $warnings Codes separated by commas.
 * @property int|null $match_id
 * @property string|null $match_reason
 * @property int|null $same_as_row
 * @property string $action
 * @property string|null $outcome
 * @property int|null $customer_id
 */
#[Fillable(['number', 'details', 'errors', 'warnings', 'match_id', 'match_reason', 'same_as_row', 'action'])]
class CustomerImportRow extends Model
{
    /** Add as a new customer. */
    public const CREATE = 'create';

    /** Fill in what is missing from the customer that is already here, and keep the reference to the source. */
    public const COMPLETE = 'complete';

    public const SKIP = 'skip';

    public const CREATED = 'created';

    public const COMPLETED = 'completed';

    public const SKIPPED = 'skipped';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'match_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function name(): string
    {
        return $this->details['name'] ?? '';
    }

    /** @return list<string> */
    public function errorCodes(): array
    {
        return array_values(array_filter(explode(',', $this->errors)));
    }

    /** @return list<string> */
    public function warningCodes(): array
    {
        return array_values(array_filter(explode(',', $this->warnings)));
    }

    /** @return list<string> What can be chosen for the row. */
    public function choices(): array
    {
        return match (true) {
            $this->errors !== '' => [self::SKIP],
            $this->match_id === null => [self::CREATE, self::SKIP],
            // The same record of the other application is here already: a second customer cannot have it.
            $this->match_reason === 'reference' => [self::COMPLETE, self::SKIP],
            default => [self::CREATE, self::COMPLETE, self::SKIP],
        };
    }
}
