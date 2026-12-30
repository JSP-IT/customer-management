<?php

namespace App\Import;

use App\Support\Csv;

/**
 * A CSV file with a heading row: separated by semicolons, commas or tabs, in UTF-8 or Windows-1252 (as spreadsheets
 * save it). At most MAX_BYTES, MAX_ROWS customers and MAX_COLUMNS columns; a larger file is refused as a whole.
 */
final readonly class CsvFile
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 60;

    /**
     * Headings that are recognized, in English and Finnish. The CSV export of this application uses the names of the
     * fields, which are recognized as well.
     */
    private const HEADINGS = [
        'name' => ['name', 'customer', 'customer name', 'company', 'company name', 'partner', 'nimi', 'asiakas', 'asiakkaan nimi', 'yritys', 'yrityksen nimi', 'kumppani'],
        'kind' => ['kind', 'type', 'laji', 'tyyppi', 'asiakastyyppi'],
        'business_id' => ['business id', 'vat number', 'vat id', 'company id', 'y tunnus', 'ytunnus', 'alv numero', 'alv tunnus'],
        'customer_number' => ['customer number', 'customer no', 'customer id', 'asiakasnumero', 'asiakasnro', 'asiakas nro'],
        'email' => ['email', 'e mail', 'email address', 'sähköposti', 'sähköpostiosoite'],
        'phone' => ['phone', 'phone number', 'telephone', 'puhelin', 'puhelinnumero', 'puh'],
        'website' => ['website', 'web', 'www', 'url', 'verkkosivusto', 'verkkosivut', 'kotisivu', 'kotisivut'],
        'address' => ['address', 'contact address', 'osoite', 'yhteysosoite', 'postiosoite'],
        'billing_address' => ['billing address', 'invoice address', 'laskutusosoite'],
        'billing_email' => ['billing email', 'invoice email', 'laskutussähköposti', 'laskutuksen sähköposti'],
        'payment_term_days' => ['payment term', 'payment term days', 'payment terms', 'maksuehto', 'maksuaika', 'maksuehto päivää', 'maksuaika päivää'],
        'category' => ['category', 'luokka', 'ryhmä', 'asiakasryhmä'],
        'tags' => ['tags', 'labels', 'tunnisteet', 'avainsanat'],
        'notes' => ['notes', 'comments', 'muistiinpanot', 'huomautukset', 'lisätiedot'],
        'contact_name' => ['contact', 'contact person', 'contact name', 'yhteyshenkilö', 'yhteyshenkilön nimi'],
        'contact_title' => ['contact title', 'contact person s title', 'yhteyshenkilön tehtävä', 'yhteyshenkilön titteli'],
        'contact_email' => ['contact email', 'contact person s email', 'yhteyshenkilön sähköposti'],
        'contact_phone' => ['contact phone', 'contact person s phone', 'yhteyshenkilön puhelin'],
        'source_app' => ['source app', 'source application', 'lähdesovellus'],
        'source_id' => ['source id', 'id in the source', 'tunnus lähteessä'],
        'source_url' => ['source link', 'source url', 'linkki lähteeseen'],
    ];

    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows  The rows with something in them, as wide as the headings.
     */
    private function __construct(public array $headings, public array $rows) {}

    /** @throws InvalidImport */
    public static function read(string $content): self
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new InvalidImport('unreadable');
        }
        $content = self::text($content);
        fwrite($handle, $content);
        rewind($handle);
        $delimiter = self::delimiter($content);
        $headings = null;
        $rows = [];
        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $row = array_map(fn (?string $cell) => trim(Csv::plain((string) $cell)), $row);
            if (implode('', $row) === '') {
                continue;
            }
            if ($headings === null) {
                if (count($row) > self::MAX_COLUMNS) {
                    throw new InvalidImport('columns', ['max' => self::MAX_COLUMNS]);
                }
                $headings = $row;

                continue;
            }
            if (count($rows) === self::MAX_ROWS) {
                throw new InvalidImport('rows', ['max' => self::MAX_ROWS]);
            }
            $rows[] = array_slice(array_pad($row, count($headings), ''), 0, count($headings));
        }
        fclose($handle);
        if ($headings === null || $rows === []) {
            throw new InvalidImport('empty');
        }

        return new self($headings, $rows);
    }

    /**
     * The file's content as UTF-8 without a byte order mark.
     *
     * @throws InvalidImport
     */
    public static function text(string $content): string
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidImport('size', ['max' => intdiv(self::MAX_BYTES, 1024 * 1024)]);
        }
        if (str_contains($content, "\0")) {
            throw new InvalidImport('not_csv');
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        return mb_check_encoding($content, 'UTF-8') ? $content : (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    /** The separator that the heading row has most of. */
    private static function delimiter(string $content): string
    {
        $line = (string) strtok(ltrim($content), "\r\n");
        $best = ';';
        foreach ([',', "\t"] as $candidate) {
            if (substr_count($line, $candidate) > substr_count($line, $best)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * The field that each column seems to have, each field once.
     *
     * @return array<int, string> By column; a column that is not recognized is left out.
     */
    public function guess(): array
    {
        $mapping = [];
        foreach ($this->headings as $column => $heading) {
            $heading = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($heading)));
            foreach (self::HEADINGS as $field => $names) {
                if (in_array($heading, $names, true) && ! in_array($field, $mapping, true)) {
                    $mapping[$column] = $field;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * The rows as details by field.
     *
     * @param  array<int, string>  $mapping
     * @return list<array<string, string>>
     */
    public function mapped(array $mapping): array
    {
        return array_map(fn (array $row) => array_map(fn (int $column) => $row[$column] ?? '', array_flip($mapping)), $this->rows);
    }
}
