<?php

namespace App\Http\Requests;

use App\Customers\Keys;
use App\Enums\CustomerKind;
use App\Models\Customer;
use App\Models\Tag;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEdit() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $max = Customer::LENGTHS;
        $text = fn (string $field) => ['nullable', 'string', 'max:'.$max[$field]];

        return [
            'kind' => ['required', Rule::enum(CustomerKind::class)],
            'name' => ['required', 'string', 'max:'.$max['name']],
            'business_id' => $text('business_id'),
            'customer_number' => [...$text('customer_number'), function (string $attribute, mixed $value, Closure $fail) {
                $customer = $this->route('customer');
                $taken = Customer::query()->current()->where('number_key', Keys::number((string) $value))
                    ->when($customer instanceof Customer, fn ($q) => $q->where('id', '<>', $customer->id))->exists();
                if ($taken) {
                    $fail(__('validation.custom.customer_number'));
                }
            }],
            'email' => [...$text('email'), 'email'],
            'phone' => $text('phone'),
            'website' => [...$text('website'), 'url:http,https'],
            'address' => $text('address'),
            'billing_address' => $text('billing_address'),
            'billing_email' => [...$text('billing_email'), 'email'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:'.Customer::MAX_PAYMENT_TERM],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'notes' => $text('notes'),
            'tags' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail) {
                $tags = Tag::parse((string) $value);
                if (count($tags) > Tag::MAX_PER_CUSTOMER || array_filter($tags, fn (string $t) => mb_strlen($t) > Tag::MAX_LENGTH) !== []) {
                    $fail(__('validation.custom.tags', ['count' => Tag::MAX_PER_CUSTOMER, 'max' => Tag::MAX_LENGTH]));
                }
            }],
        ];
    }

    /** @return array<string, mixed> The columns of the customer. */
    public function customer(): array
    {
        $data = $this->safe()->except('tags');
        // Browsers send line breaks as two characters.
        foreach (['address', 'billing_address', 'notes'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = str_replace("\r\n", "\n", $data[$field]);
            }
        }
        if (($data['billing_address'] ?? null) === ($data['address'] ?? null)) {
            $data['billing_address'] = null;
        }
        if (isset($data['payment_term_days'])) {
            $data['payment_term_days'] = (int) $data['payment_term_days'];
        }
        if (isset($data['category_id'])) {
            $data['category_id'] = (int) $data['category_id'];
        }

        return $data;
    }

    /** @return list<string> */
    public function tags(): array
    {
        return Tag::parse($this->validated('tags'));
    }
}
