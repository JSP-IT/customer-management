<?php

namespace App\Import;

use JsonException;

/**
 * The customers in the export document of another application of the suite, which its administrator downloads (GET
 * /api/suite/export, integration contract 1): the customers of Quotation Calculator and Timesheet and the partners of
 * Contract Reminder. The rest of the document is not read. The document has no addresses of the records' pages.
 */
final class ExportFile
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public const MAX_CUSTOMERS = 5000;

    /** By the format: the application, the list in `data`, the start of the record's id in the directory, and the fields. */
    private const FORMATS = [
        'quotation-calculator-suite-export' => ['app' => 'quotation-calculator', 'list' => 'customers', 'id' => 'customer:', 'fields' => [
            'name' => 'name', 'businessId' => 'business_id', 'contactPerson' => 'contact_name', 'email' => 'email', 'phone' => 'phone', 'address' => 'address', 'notes' => 'notes',
        ]],
        'contract-reminder-suite-export' => ['app' => 'contract-reminder', 'list' => 'partners', 'id' => 'partner:', 'fields' => [
            'name' => 'name', 'businessId' => 'business_id', 'contactPerson' => 'contact_name', 'email' => 'email', 'phone' => 'phone', 'address' => 'address', 'website' => 'website', 'notes' => 'notes',
        ]],
        // Timesheet has a customer's name and business ID only. The id is the one that the contract gives for its own customers.
        'timesheet-suite-export' => ['app' => 'timesheet', 'list' => 'customers', 'id' => 'timesheet-customer:', 'fields' => [
            'name' => 'name', 'businessId' => 'business_id',
        ]],
    ];

    /**
     * @return array{app: string, customers: list<array<string, string>>}
     *
     * @throws InvalidImport
     */
    public static function read(string $content): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidImport('size', ['max' => intdiv(self::MAX_BYTES, 1024 * 1024)]);
        }
        try {
            $document = json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidImport('not_export');
        }
        $format = is_array($document) && is_string($document['format'] ?? null) ? self::FORMATS[$document['format']] ?? null : null;
        if ($format === null) {
            throw new InvalidImport('not_export');
        }
        if (($document['formatVersion'] ?? null) !== 1) {
            throw new InvalidImport('version');
        }
        $records = $document['data'][$format['list']] ?? null;
        if (! is_array($records) || ! array_is_list($records)) {
            throw new InvalidImport('not_export');
        }
        if ($records === []) {
            throw new InvalidImport('empty');
        }
        if (count($records) > self::MAX_CUSTOMERS) {
            throw new InvalidImport('rows', ['max' => self::MAX_CUSTOMERS]);
        }

        $customers = [];
        foreach ($records as $record) {
            $customer = [];
            foreach ($format['fields'] as $key => $field) {
                $customer[$field] = is_array($record) && is_string($record[$key] ?? null) ? $record[$key] : '';
            }
            if (is_array($record) && is_int($record['id'] ?? null) && $record['id'] > 0) {
                $customer['source_app'] = $format['app'];
                $customer['source_id'] = $format['id'].$record['id'];
            }
            $customers[] = $customer;
        }

        return ['app' => $format['app'], 'customers' => $customers];
    }
}
