<?php

namespace Tests\Unit;

use App\Customers\BusinessId;
use App\Customers\Keys;
use App\Models\Tag;
use App\Support\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The check digit of a Finnish business ID, and the forms in which details are compared. */
class KeysTest extends TestCase
{
    /** @return array<string, array{string|null, bool}> */
    public static function businessIds(): array
    {
        return [
            // 7*1 + 9*2 + 10*3 + 5*4 + 8*5 + 4*6 + 2*7 = 153, 153 mod 11 = 10, 11 - 10 = 1.
            'right' => ['1234567-1', false],
            'wrong' => ['1234567-8', true],
            // 2 * 1 = 2, 11 - 2 = 9.
            'small' => ['0000001-9', false],
            // 5 * 1 + 8 * 1 + 4 * 2 + 2 * 6 = 33, the rest is 0.
            'rest of zero' => ['0001126-0', false],
            // 4 * 1 + 2 * 4 = 12, the rest is 1: such numbers are not given.
            'rest of one' => ['0000014-0', true],
            'six digits' => ['000001-9', false],
            'VAT number' => ['FI12345671', false],
            'wrong VAT number' => ['FI12345678', true],
            'spaces' => [' 1234567 - 1 ', false],
            'foreign' => ['DE123456789', false],
            'another number' => ['12345678', false],
            'empty' => ['', false],
            'none' => [null, false],
        ];
    }

    #[DataProvider('businessIds')]
    public function test_the_check_digit_of_a_finnish_business_id(?string $id, bool $wrong): void
    {
        $this->assertSame($wrong, BusinessId::looksWrong($id));
    }

    public function test_the_same_customer_written_in_another_way_has_the_same_key(): void
    {
        $this->assertSame(BusinessId::key('1234567-1'), BusinessId::key('FI 12345671'));
        $this->assertSame(BusinessId::key('DE 123 456 789'), BusinessId::key('de123456789'));
        $this->assertSame('', BusinessId::key(' - '));

        foreach (['Example Oy', 'EXAMPLE  oy', 'Oy Example Ab', 'example', 'Example, Ltd.'] as $name) {
            $this->assertSame('example', Keys::name($name), $name);
        }
        $this->assertSame(Keys::name('As Oy Mäntylä'), Keys::name('Asunto Oy Mäntylä'));
        $this->assertNotSame(Keys::name('Mantyla'), Keys::name('Mäntylä'));
        $this->assertSame('oy ab', Keys::name('Oy Ab'), 'A name of company forms only is not empty.');
        $this->assertSame('ab-12', Keys::number(' AB-12 '));
        $this->assertSame('person@example.com', Keys::email(' Person@Example.com'));
        $this->assertSame(['name_key' => 'x', 'business_id_key' => '', 'number_key' => '', 'email_key' => ''], Keys::of('X', null, null, null));
    }

    public function test_tags_are_separated_by_commas_and_each_is_there_once(): void
    {
        $this->assertSame(['key customer', 'Winter'], Tag::parse(' key   customer,Winter,, KEY customer ,'));
        $this->assertSame([], Tag::parse(null));
    }

    public function test_only_http_and_https_addresses_are_kept(): void
    {
        $this->assertSame('https://a.example/x?y=1', Text::webAddress('https://a.example/x?y=1'));
        foreach (['javascript:alert(1)', 'ftp://a.example', '/x', '', null, 5, 'https://a.example/'.str_repeat('a', 500), "https://a.example/\nx"] as $address) {
            $this->assertNull(Text::webAddress($address));
        }
    }
}
