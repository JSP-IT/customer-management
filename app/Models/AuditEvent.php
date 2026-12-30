<?php

namespace App\Models;

use App\Enums\AuditAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A row of the audit log: who did what, when, and to which customer. It has the names of the changed fields and never
 * what they contained, so it holds no personal data of the customers. Rows are only added.
 *
 * @property int $id
 * @property AuditAction $event
 * @property int|null $customer_id
 * @property int|null $other_id The customer that was merged into customer_id, or found to be a different one.
 * @property int|null $user_id
 * @property string|null $fields Names of fields, separated by commas.
 * @property int|null $count
 * @property bool $demo
 * @property CarbonImmutable $happened_at
 */
#[Fillable(['event', 'customer_id', 'other_id', 'user_id', 'fields', 'count', 'demo', 'happened_at'])]
class AuditEvent extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['event' => AuditAction::class, 'happened_at' => 'immutable_datetime', 'demo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The audit log is only added to.'));
        static::deleting(fn () => throw new LogicException('The audit log is only added to.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The changed fields by their names on the forms. */
    public function fieldNames(): string
    {
        $fields = array_filter(explode(',', (string) $this->fields));

        return implode(', ', array_map(fn (string $f) => __('customers.fields.'.$f), $fields));
    }

    /** @param list<string> $fields */
    public static function record(AuditAction $event, User $user, ?Customer $customer = null, array $fields = [], ?int $other = null, ?int $count = null): void
    {
        self::query()->create([
            'event' => $event,
            'customer_id' => $customer?->id,
            'other_id' => $other,
            'user_id' => $user->id,
            'fields' => $fields === [] ? null : implode(',', $fields),
            'count' => $count,
            'demo' => (bool) $customer?->demo,
            'happened_at' => now(),
        ]);
    }
}
