<?php

namespace App\Customers;

use App\Models\Customer;
use App\Support\Search;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The search and filters of the customer list, which the CSV export uses too. */
final readonly class CustomerFilter
{
    public const STATES = ['active', 'archived', 'all'];

    private function __construct(public string $q, public string $state, public string $kind, public int $category, public int $tag) {}

    public static function of(Request $request): self
    {
        $state = $request->query('state');
        $kind = $request->query('kind');

        return new self(
            Text::line($request->query('q'), 100),
            in_array($state, self::STATES, true) ? $state : 'active',
            in_array($kind, ['organization', 'person'], true) ? $kind : '',
            max(0, (int) (is_string($request->query('category')) ? $request->query('category') : 0)),
            max(0, (int) (is_string($request->query('tag')) ? $request->query('tag') : 0)),
        );
    }

    /** @return Builder<Customer> By name. */
    public function query(): Builder
    {
        return Customer::query()->current()
            ->when($this->state === 'active', fn (Builder $q) => $q->whereNull('archived_at'))
            ->when($this->state === 'archived', fn (Builder $q) => $q->whereNotNull('archived_at'))
            ->when($this->kind !== '', fn (Builder $q) => $q->where('kind', $this->kind))
            ->when($this->category > 0, fn (Builder $q) => $q->where('category_id', $this->category))
            ->when($this->tag > 0, fn (Builder $q) => $q->whereHas('tags', fn (Builder $t) => $t->where('tags.id', $this->tag)))
            ->search($this->q)
            ->orderByRaw(Search::lower('customers.name'))->orderBy('customers.id');
    }

    public function used(): bool
    {
        return $this->q !== '' || $this->state !== 'active' || $this->kind !== '' || $this->category > 0 || $this->tag > 0;
    }
}
