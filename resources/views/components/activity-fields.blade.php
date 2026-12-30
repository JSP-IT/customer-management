@props(['activity' => null])
@use('App\Enums\ActivityKind')
<div class="grid gap-4 sm:grid-cols-2">
    <x-select name="activity_kind" :label="__('customers.activities.kind')" :value="$activity?->kind ?? ActivityKind::Note" :options="collect(ActivityKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" />
    <x-field name="happened_on" type="date" :label="__('customers.activities.date')" :value="($activity?->happened_on ?? today())->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
    <x-field name="body" type="textarea" rows="3" :label="__('customers.activities.body')" :value="$activity?->body" required :maxlength="\App\Models\Activity::MAX_LENGTH" class="sm:col-span-2" />
</div>
