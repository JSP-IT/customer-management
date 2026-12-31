<?php

namespace App\Demo;

use App\Customers\CustomerWriter;
use App\Enums\ActivityKind;
use App\Enums\AuditAction;
use App\Enums\CustomerKind;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerReference;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The content of the suite demo (see SuiteDemo): the customers of "Esimerkki Oy" / "Example Ltd", a small fictitious
 * renovation company. All dates are relative to today in the requested time zone. Everything is made up: the business IDs
 * are numbers such as 0000001-9 with a right check digit, and the addresses end in example.com, .net or .org.
 *
 *  - Asunto Oy Koivurinne / Koivurinne Housing Company, which the examples of the other apps are about too;
 *  - two entries of the same café, for trying out the merge, and one customer that has been merged already;
 *  - a private person, a foreign customer, an archived customer and one without contacts;
 *  - a customer added today by the caller, and notes written today.
 */
final class SuiteDemoContent
{
    public const HOUSING_NUMBER = '1001';

    private readonly CarbonImmutable $today;

    private readonly bool $fi;

    public function __construct(private readonly User $caller, private readonly string $zone, string $locale)
    {
        $this->today = CarbonImmutable::now($zone)->startOfDay();
        $this->fi = $locale === 'fi';
    }

    public function create(): void
    {
        $me = $this->caller;
        $maija = $this->person('Maija Virtanen', 'maija.virtanen', UserRole::Editor);
        $juha = $this->person('Juha Nieminen', 'juha.nieminen', UserRole::Editor);

        $housing = $this->category($this->t('Taloyhtiöt', 'Housing companies'), 'teal', $this->t('Asunto- ja kiinteistöyhtiöt', 'Housing and property companies'));
        $business = $this->category($this->t('Yritykset', 'Businesses'), 'blue');
        $private = $this->category($this->t('Kotitaloudet', 'Households'), 'amber');
        $public = $this->category($this->t('Yhdistykset', 'Associations'), 'violet');

        $key = $this->t('avainasiakas', 'key customer');
        $service = $this->t('huoltosopimus', 'maintenance contract');
        $manager = $this->t('isännöitsijän kautta', 'through a property manager');

        $koivurinne = $this->customer($maija, [
            'name' => $this->t('Asunto Oy Koivurinne', 'Koivurinne Housing Company'), 'business_id' => '0000001-9', 'customer_number' => self::HOUSING_NUMBER,
            'email' => 'koivurinne@example.com', 'phone' => '040 000 0101', 'address' => "Koivurinteentie 4\n02100 Espoo",
            'billing_address' => $this->t("Asunto Oy Koivurinne\nc/o Isännöinti Esimerkki\nPL 12\n02101 Espoo", "Koivurinne Housing Company\nc/o Example Property Managers\nPO Box 12\n02101 Espoo"),
            'billing_email' => 'invoices@example.net', 'payment_term_days' => 14, 'category_id' => $housing->id,
            'notes' => $this->t('Hallitus kokoontuu kuukauden ensimmäisenä tiistaina. Avaimet huoltoyhtiöltä.', 'The board meets on the first Tuesday of the month. Keys from the maintenance company.'),
        ], [$key, $service, $manager], 900);
        $this->contact($koivurinne, 'Anna Laine', $this->t('hallituksen puheenjohtaja', 'chair of the board'), 'anna.laine@example.com', '040 000 0102', true);
        $this->contact($koivurinne, $this->t('Pekka Isännöitsijä', 'Peter Manager'), $this->t('isännöitsijä', 'property manager'), 'pekka@example.net', '040 000 0103');
        $this->reference($koivurinne, 'quotation-calculator', 'customer:demo-1');
        $this->reference($koivurinne, 'contract-reminder', 'partner:demo-1');
        $this->activity($koivurinne, $maija, ActivityKind::Meeting, 40, $this->t('Katselmus kerhohuoneessa. Toiveena uusi lattia ja maalaus ennen kesää.', 'A visit to the club room. They wish for a new floor and painting before the summer.'));
        $this->activity($koivurinne, $maija, ActivityKind::Email, 25, $this->t('Tarjous kerhohuoneen remontista lähetetty Annalle.', 'Sent Anna the quotation for the club room renovation.'));
        $this->activity($koivurinne, $me, ActivityKind::Call, 19, $this->t('Anna soitti: hallitus hyväksyi tarjouksen.', 'Anna called: the board accepted the quotation.'));
        $this->activity($koivurinne, $me, ActivityKind::Call, 2, $this->t('Sovittiin Annan kanssa, että työt kerhohuoneessa alkavat kahden viikon päästä.', 'Agreed with Anna that the work in the club room starts in two weeks.'));
        $this->history($koivurinne, $maija, AuditAction::Updated, 21, ['billing_address', 'billing_email']);

        $accounting = $this->customer($juha, [
            'name' => $this->t('Tilitoimisto Numeropaja Oy', 'Numeropaja Accounting Ltd'), 'business_id' => '0000002-7', 'customer_number' => '1002',
            'email' => 'numeropaja@example.org', 'phone' => '040 000 0201', 'website' => 'https://www.example.org', 'address' => "Kauppakatu 12\n40100 Jyväskylä",
            'payment_term_days' => 21, 'category_id' => $business->id,
        ], [$service], 640);
        $this->contact($accounting, 'Mikko Heikkinen', $this->t('toimitusjohtaja', 'managing director'), 'mikko.heikkinen@example.org', '040 000 0202', true);
        $this->activity($accounting, $juha, ActivityKind::Visit, 12, $this->t('Vuosihuolto tehty. Seuraava käynti sovitaan syksylle.', 'The yearly maintenance is done. The next visit will be agreed for the autumn.'));

        // The same café twice: the dashboard and the list of possible duplicates tell about it.
        $cafe = $this->customer($maija, [
            'name' => $this->t('Kahvila Pikkukuppi', 'Pikkukuppi Café'), 'business_id' => '0000003-5', 'customer_number' => '1003',
            'email' => 'pikkukuppi@example.com', 'address' => "Hämeenkatu 20\n33200 Tampere", 'payment_term_days' => 14, 'category_id' => $business->id,
        ], [], 410);
        $this->contact($cafe, 'Sari Koskinen', $this->t('omistaja', 'owner'), 'sari.koskinen@example.com', '040 000 0301', true);
        $this->activity($cafe, $maija, ActivityKind::Note, 60, $this->t('Remontit vain maanantaisin, kun kahvila on kiinni.', 'Renovation only on Mondays, when the café is closed.'));
        $again = $this->customer($juha, [
            'name' => $this->t('Kahvila Pikkukuppi Oy', 'Pikkukuppi Café Ltd'), 'business_id' => '0000003-5', 'phone' => '040 000 0302',
            'address' => "Hämeenkatu 20\n33200 Tampere", 'billing_email' => 'billing@example.com',
        ], [], 6);
        $this->contact($again, 'Olli Koskinen', null, 'olli.koskinen@example.com', null, true);

        $gym = $this->customer($juha, [
            'name' => $this->t('Kuntosali Voimala Oy', 'Voimala Gym Ltd'), 'business_id' => '0000004-3', 'customer_number' => '1004',
            'email' => 'voimala@example.net', 'phone' => '040 000 0401', 'address' => "Teollisuuskatu 5\n90130 Oulu", 'payment_term_days' => 30, 'category_id' => $business->id,
        ], [$key], 300);
        $this->contact($gym, 'Kaisa Mäkelä', $this->t('salivastaava', 'gym manager'), 'kaisa.makela@example.net', '040 000 0402', true);
        $this->activity($gym, $me, ActivityKind::Email, 0, $this->t('Kysyivät hintaa pukuhuoneen laatoituksesta. Vastaus luvattu perjantaiksi.', 'They asked for a price for tiling the changing room. An answer is promised by Friday.'));

        $school = $this->customer($maija, [
            'name' => $this->t('Musiikkiyhdistys Sointu ry', 'Sointu Music Association'), 'business_id' => '0000005-1', 'customer_number' => '1005',
            'email' => 'sointu@example.org', 'address' => "Puistokatu 3\n70100 Kuopio", 'payment_term_days' => 14, 'category_id' => $public->id,
        ], [], 220);
        $this->contact($school, 'Tuomas Salo', $this->t('sihteeri', 'secretary'), 'tuomas.salo@example.org', null, true);

        $family = $this->customer($maija, [
            'kind' => CustomerKind::Person, 'name' => 'Elina Rantala', 'customer_number' => '1006', 'email' => 'elina.rantala@example.com',
            'phone' => '040 000 0601', 'address' => "Rantapolku 9\n00980 Helsinki", 'payment_term_days' => 7, 'category_id' => $private->id,
        ], [], 95);
        $this->activity($family, $maija, ActivityKind::Visit, 30, $this->t('Keittiön mitat otettu. Kaapistojen toimitusaika kuusi viikkoa.', 'The kitchen has been measured. The cupboards take six weeks to arrive.'));

        $foreign = $this->customer($juha, [
            'name' => 'Nordlicht Beispiel GmbH', 'business_id' => 'DE000000000', 'customer_number' => '1007', 'email' => 'kontakt@example.net',
            'address' => "Beispielstraße 1\n20095 Hamburg\n".$this->t('Saksa', 'Germany'), 'payment_term_days' => 30, 'category_id' => $business->id,
            'notes' => $this->t('Laskut englanniksi.', 'Invoices in English.'),
        ], [], 70);
        $this->contact($foreign, 'Jonas Beispiel', 'Einkauf', 'jonas@example.net', null, true);

        $pine = $this->customer($maija, [
            'name' => $this->t('Asunto Oy Mäntylä', 'Mäntylä Housing Company'), 'business_id' => '0000007-8', 'customer_number' => '1008',
            'address' => "Mäntytie 15\n01300 Vantaa", 'billing_email' => 'invoices@example.net', 'payment_term_days' => 14, 'category_id' => $housing->id,
        ], [$manager], 45);

        // Merged two weeks ago: its id leads to the remaining customer.
        $old = $this->customer($juha, ['name' => $this->t('As Oy Mäntylä, Vantaa', 'Mantyla Housing'), 'phone' => '040 000 0801'], [], 400);
        $old->forceFill(['merged_into_id' => $pine->id, 'merged_at' => $this->at(14)])->save();
        $this->history($pine, $me, AuditAction::Merged, 14, ['phone'], $old->id);
        $pine->update(['phone' => '040 000 0801']);

        $closed = $this->customer($juha, [
            'name' => $this->t('Kukkakauppa Kielo', 'Kielo Flower Shop'), 'customer_number' => '0998', 'email' => 'kielo@example.org', 'category_id' => $business->id,
            'notes' => $this->t('Liike lopetettu.', 'The shop has closed.'),
        ], [], 1200);
        $closed->forceFill(['archived_at' => $this->at(100)])->save();
        $this->history($closed, $juha, AuditAction::Archived, 100);

        $new = $this->customer($me, [
            'name' => $this->t('Päiväkoti Aurinkoinen', 'Aurinkoinen Day Care'), 'customer_number' => '1009', 'email' => 'aurinkoinen@example.com',
            'phone' => '040 000 0901', 'address' => "Leikkitie 2\n04200 Kerava", 'category_id' => $public->id,
        ], [], 0);
        $this->contact($new, 'Hanna Lehto', $this->t('johtaja', 'director'), 'hanna.lehto@example.com', null, true);
        $this->activity($new, $maija, ActivityKind::Call, 0, $this->t('Ensimmäinen yhteydenotto. Haluavat pihavaraston ja katoksen.', 'First contact. They want a garden shed and a canopy.'));
    }

    private function t(string $fi, string $en): string
    {
        return $this->fi ? $fi : $en;
    }

    /** A time $days days ago in the office hours, or a little while ago for today. */
    private function at(int $days): CarbonImmutable
    {
        $time = $days === 0
            ? CarbonImmutable::now($this->zone)->subMinutes(20)->max($this->today)
            : $this->today->subDays($days)->setTime(9 + $days % 7, ($days * 13) % 60);

        return $time->setTimezone((string) config('app.timezone'));
    }

    private function person(string $name, string $local, UserRole $role): User
    {
        $email = $local.'@demo.invalid';
        for ($n = 2; User::query()->whereRaw('lower(email) = ?', [$email])->exists(); $n++) {
            $email = $local.$n.'@demo.invalid';
        }
        $user = new User;
        $user->forceFill([
            'name' => $name, 'email' => $email, 'password' => null, 'oidc_subject' => null, 'role' => $role,
            'locale' => $this->fi ? 'fi' : 'en', 'is_active' => true, 'demo' => true,
        ])->save();

        return $user;
    }

    /** A category of the demo, or the real category of the same name: category names are unique. */
    private function category(string $name, string $color, ?string $description = null): Category
    {
        $category = Category::query()->where('name', $name)->first();
        if ($category === null) {
            $category = new Category(['name' => $name, 'color' => $color, 'description' => $description]);
            $category->forceFill(['demo' => true])->save();
        }

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $tags
     */
    private function customer(User $by, array $data, array $tags, int $days): Customer
    {
        $customer = new Customer($data);
        $customer->forceFill(['demo' => true, 'created_by' => $by->id, 'created_at' => $this->at($days), 'updated_at' => $this->at($days)])->save();
        app(CustomerWriter::class)->tags($customer, $tags);
        $this->history($customer, $by, AuditAction::Created, $days);

        return $customer;
    }

    private function contact(Customer $customer, string $name, ?string $title, ?string $email, ?string $phone, bool $primary = false): Contact
    {
        $contact = new Contact(['name' => $name, 'title' => $title, 'email' => $email, 'phone' => $phone, 'is_primary' => $primary]);
        $contact->forceFill(['customer_id' => $customer->id, 'demo' => true])->save();

        return $contact;
    }

    private function activity(Customer $customer, User $by, ActivityKind $kind, int $days, string $body): void
    {
        $activity = new Activity(['kind' => $kind, 'happened_on' => $this->today->subDays($days), 'body' => $body]);
        $activity->forceFill(['customer_id' => $customer->id, 'created_by' => $by->id, 'demo' => true, 'created_at' => $this->at($days), 'updated_at' => $this->at($days)])->save();
    }

    private function reference(Customer $customer, string $app, string $id): void
    {
        $reference = new CustomerReference(['app' => $app, 'record_id' => $id, 'title' => $customer->name]);
        $reference->forceFill(['customer_id' => $customer->id, 'demo' => true])->save();
    }

    /** @param list<string> $fields */
    private function history(Customer $customer, User $by, AuditAction $event, int $days, array $fields = [], ?int $other = null): void
    {
        AuditEvent::query()->create([
            'event' => $event, 'customer_id' => $customer->id, 'other_id' => $other, 'user_id' => $by->id,
            'fields' => $fields === [] ? null : implode(',', $fields), 'demo' => true, 'happened_at' => $this->at($days),
        ]);
    }
}
