<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An import of customers: first its columns are chosen (a CSV file only), then its rows are previewed and chosen, and when
 * it is done the rows stay for the comparison. Imports are removed after KEEP_DAYS days with their copies of the details.
 *
 * @property int $id
 * @property string $kind csv, file or directory.
 * @property string|null $app The application the customers come from.
 * @property string $title The file's name, or what was searched.
 * @property string $status
 * @property string|null $content The CSV file while its columns are being chosen.
 * @property int|null $created_by
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['kind', 'app', 'title', 'status', 'content', 'created_by'])]
class CustomerImport extends Model
{
    public const CSV = 'csv';

    public const FILE = 'file';

    public const DIRECTORY = 'directory';

    public const COLUMNS = 'columns';

    public const PREVIEW = 'preview';

    public const DONE = 'done';

    public const KEEP_DAYS = 30;

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime'];
    }

    /** @return HasMany<CustomerImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(CustomerImportRow::class)->orderBy('number');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<CustomerImport> $query The person's own imports, and everybody's for an administrator. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where('created_by', $user->id);
        }
    }

    /** Removes the imports that are older than KEEP_DAYS days. The customers stay. */
    public static function removeOld(): void
    {
        self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->toBase()->delete();
    }
}
