<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ActivityKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that has happened with a customer, written down by a person: a note, call, email, meeting or visit.
 *
 * @property int $id
 * @property int $customer_id
 * @property ActivityKind $kind
 * @property CarbonImmutable $happened_on
 * @property string $body
 * @property int|null $created_by
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 * @property CarbonImmutable $created_at
 */
#[Fillable(['kind', 'happened_on', 'body'])]
class Activity extends Model
{
    public const MAX_LENGTH = 5000;

    protected function casts(): array
    {
        return ['kind' => ActivityKind::class, 'happened_on' => DateOnly::class, 'demo' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Whether the person may change or remove it: their own, or any for an administrator. */
    public function changeableBy(User $user): bool
    {
        return $user->isAdmin() || ($user->canEdit() && $this->created_by === $user->id);
    }
}
