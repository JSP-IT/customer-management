<?php

namespace App\Directory;

/**
 * A customer or partner in another suite app's directory (integration contract 1), checked and cleaned: plain text,
 * missing details as empty strings, and an http or https address.
 */
final readonly class DirectoryEntry
{
    public function __construct(
        public string $id,
        public string $name,
        public string $businessId,
        public string $contactPerson,
        public string $email,
        public string $phone,
        public string $address,
        public string $url,
        public string $kind = 'organization',
        public string $customerNumber = '',
        public string $billingAddress = '',
        public string $billingEmail = '',
        public ?int $paymentTermDays = null,
    ) {}

    /** The business ID, contact person, email address and phone number that there are, joined for a list. */
    public function meta(): string
    {
        return implode(' · ', array_filter([$this->businessId, $this->contactPerson, $this->email, $this->phone], fn (string $v) => $v !== ''));
    }

    /**
     * The details as an import has them (see App\Import\Details).
     *
     * @return array<string, string>
     */
    public function details(string $app): array
    {
        return [
            'kind' => $this->kind,
            'name' => $this->name,
            'business_id' => $this->businessId,
            'customer_number' => $this->customerNumber,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'billing_address' => $this->billingAddress,
            'billing_email' => $this->billingEmail,
            'payment_term_days' => (string) $this->paymentTermDays,
            'contact_name' => $this->contactPerson,
            'source_app' => $app,
            'source_id' => $this->id,
            'source_url' => $this->url,
        ];
    }
}
