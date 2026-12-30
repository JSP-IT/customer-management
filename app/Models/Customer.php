<?php

namespace App\Models;

use App\Customers\Keys;
use App\Enums\CustomerKind;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An organization or a person that the company does business with.
 *
 * @property int $id
 * @property CustomerKind $kind
 * @property string $name
 * @property string|null $business_id
 * @property string|null $customer_number
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $address
 * @property string|null $billing_address Null when it is the same as the address.
 * @property string|null $billing_email
 * @property int|null $payment_term_days
 * @property int|null $category_id
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property int|null $merged_into_id The remaining customer, when this one was merged into it.
 * @property CarbonImmutable|null $merged_at
 * @property int|null $created_by
 * @property string $name_key
 * @property string $business_id_key
 * @property string $number_key
 * @property string $email_key
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['kind', 'name', 'business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'category_id', 'notes'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /** The details a person fills in, with their greatest lengths. */
    public const LENGTHS = [
        'name' => 200, 'business_id' => 50, 'customer_number' => 40, 'email' => 255, 'phone' => 50, 'website' => 255,
        'address' => 500, 'billing_address' => 500, 'billing_email' => 255, 'notes' => 5000,
    ];

    public const MAX_PAYMENT_TERM = 365;

    protected $attributes = ['kind' => 'organization', 'demo' => false];

    protected function casts(): array
    {
        return [
            'kind' => CustomerKind::class,
            'payment_term_days' => 'integer',
            'archived_at' => 'immutable_datetime',
            'merged_at' => 'immutable_datetime',
            'demo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $customer->forceFill(Keys::of($customer->name, $customer->business_id, $customer->customer_number, $customer->email));
        });
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('tags.name');
    }

    /**
     * The contacts, the main one first.
     *
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class)->orderByDesc('is_primary')->orderBy('name')->orderBy('id');
    }

    /**
     * The contact that is given to other applications as the contact person.
     *
     * @return HasOne<Contact, $this>
     */
    public function mainContact(): HasOne
    {
        return $this->hasOne(Contact::class)->where('is_primary', true);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderByDesc('happened_on')->orderByDesc('id');
    }

    /** @return HasMany<CustomerReference, $this> */
    public function references(): HasMany
    {
        return $this->hasMany(CustomerReference::class)->orderBy('id');
    }

    /**
     * The customers that were merged into this one.
     *
     * @return HasMany<Customer, $this>
     */
    public function merged(): HasMany
    {
        return $this->hasMany(self::class, 'merged_into_id')->orderBy('id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isMerged(): bool
    {
        return $this->merged_into_id !== null;
    }

    /** The id that other applications know the customer by. */
    public function reference(): string
    {
        return 'customer:'.$this->id;
    }

    /**
     * The customers in use or archived, without the ones that were merged into another.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('customers.merged_into_id');
    }

    /** @param Builder<Customer> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('customers.merged_into_id')->whereNull('customers.archived_at');
    }

    /**
     * The name, business ID, customer number, email address or phone number, or a contact's name or email address,
     * contains the text in any case.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        if (trim($term) === '') {
            return;
        }
        $query->where(function (Builder $q) use ($term) {
            Search::orWhereContains($q, ['customers.name', 'customers.business_id', 'customers.customer_number', 'customers.email', 'customers.billing_email', 'customers.phone'], $term);
            $q->orWhereHas('contacts', fn (Builder $c) => $c->where(fn (Builder $w) => Search::orWhereContains($w, ['contacts.name', 'contacts.email', 'contacts.phone'], $term)));
        });
    }
}
