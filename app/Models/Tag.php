<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A word that people give to customers. Written on the customer's form; one that no customer has any more is removed.
 *
 * @property int $id
 * @property string $name
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['name'])]
class Tag extends Model
{
    public const MAX_LENGTH = 50;

    /** The most tags on one customer. */
    public const MAX_PER_CUSTOMER = 20;

    protected function casts(): array
    {
        return ['demo' => 'boolean'];
    }

    /** @return BelongsToMany<Customer, $this> */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    /**
     * The tags of a text such as "winter, key customer": separated by commas, each once in any case.
     *
     * @return list<string>
     */
    public static function parse(?string $text): array
    {
        $tags = [];
        foreach (explode(',', (string) $text) as $tag) {
            $tag = trim((string) preg_replace('/\s+/u', ' ', $tag));
            if ($tag !== '') {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }

        return array_values($tags);
    }
}
