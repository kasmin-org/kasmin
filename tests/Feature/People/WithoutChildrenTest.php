<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Events\EventResource;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\MailTemplate;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Events\Divisions;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Resource as AdminResource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * A club without children reads nothing about children, legal guardians, siblings and families – on every page of the
 * administration, in the portal, on the public pages and in the mails of the standard content. What has to name them is listed
 * here, with the reason.
 */
class WithoutChildrenTest extends TestCase
{
    use RefreshDatabase;

    private const string WORDS = '/erziehungsberechtig|\bkind(er|es|s|ern)?\b|geschwister|\bfamilien?\b|nachwuchs|\beltern/iu';

    private Person $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(12, 0));
        Settings::set('default_locale', 'de');
        app(Defaults::class)->install('de', 'club');
        app()->setLocale('de');
        foreach (['use_accounting', 'use_budgets', 'use_cost_centers', 'use_funds', 'use_expenses', 'use_balance_sheet', Letters::SETTING, Newsletter::ENABLED] as $function) {
            Settings::set($function, '1');
        }
        $this->assertFalse(Children::used());
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');

        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
        Memberships::add($this->admin, MembershipType::query()->where('key', 'regular')->firstOrFail(), '2027-01-01');
        $this->event = Event::query()->create(['title' => 'Chorwochenende', 'status' => 'open', 'public_page' => true, 'starts_at' => '2027-06-01 09:00', 'ends_at' => '2027-06-03 16:00']);
        $this->event->roles()->create(['role_key' => 'participant', 'name' => 'Teilnahme', 'kind' => 'participant', 'registered_by' => 'self', 'capacity' => 20, 'price_cents' => 5000]);
        $this->event->installments()->create(['key' => 'price', 'label' => 'Teilnahmebeitrag', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        app(Registrations::class)->register($this->event, $this->admin, 'participant', $this->admin);
        app(Invoices::class)->issue(app(Invoices::class)->single($this->admin, [['description' => 'Noten', 'amount_cents' => 1500]]));
        Group::query()->create(['name' => 'Alt', 'kind' => 'manual'])->people()->attach($this->admin->id, ['starts_on' => '2027-01-01', 'source' => 'manual']);
        Form::query()->create(['key' => 'travel', 'name' => 'Anreise'])->fields()->create(['key' => 'how', 'type' => 'text', 'label' => 'Wie reisen Sie an?', 'confidential' => false, 'sort' => 10]);
        PublicForm::query()->create(['slug' => 'mitsingen', 'kind' => 'application', 'title' => 'Mitsingen', 'active' => true, 'needs_approval' => true]);
    }

    /** @return list<string> the sentences of a page that name children, legal guardians, siblings or families */
    private static function traces(string $html): array
    {
        $html = (string) preg_replace('#<(script|style|svg|template)\b.*?</\1>#is', ' ', $html);
        $text = html_entity_decode((string) preg_replace('/<[^>]+>/', "\n", $html), ENT_QUOTES | ENT_HTML5);
        preg_match_all('/(?:title|placeholder|aria-label|data-tooltip|content)="([^"]*)"/i', $html, $attributes);

        return array_values(array_unique(array_filter(array_map(fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)), [...explode("\n", $text), ...$attributes[1]]), fn (string $line): bool => preg_match(self::WORDS, $line) === 1)));
    }

    /**
     * Where the words stay, page => what may contain them: the switch itself, which has to say what it switches.
     *
     * @var array<string, string>
     */
    private const array ALLOWED = ['/admin/settings/global' => '/^(Kinder und Erziehungsberechtigte verwenden|Aus ist Kasmin eine normale Vereinsverwaltung: .*)$/u'];

    public function test_every_page_of_the_administration(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $panel = Filament::getPanel('admin') ?? throw new RuntimeException('No panel');
        Filament::setCurrentPanel($panel);
        /** @var list<string> $urls */
        $urls = [];
        /** @var class-string<Page> $page */
        foreach ($panel->getPages() as $page) {
            $urls[] = $page::getUrl(panel: 'admin');
        }
        /** @var class-string<AdminResource> $resource */
        foreach ($panel->getResources() as $resource) {
            $record = $resource::getEloquentQuery()->first();
            foreach (array_keys($resource::getPages()) as $name) {
                $without = in_array($name, ['index', 'create'], true);
                if ($without || $record !== null) {
                    $urls[] = $resource::getUrl($name, $without ? [] : ['record' => $record], panel: 'admin');
                }
            }
        }
        $found = [];
        $seen = 0;
        foreach (array_unique($urls) as $url) {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $response = $this->get($url);
            if ($response->isRedirect()) {
                continue; // e.g. the list of the only mail account leads to it
            }
            $response->assertOk();
            $seen++;
            $traces = array_filter(self::traces((string) $response->getContent()), fn (string $line): bool => ! isset(self::ALLOWED[$path]) || preg_match(self::ALLOWED[$path], $line) !== 1);
            if ($traces !== []) {
                $found[$path] = array_values($traces);
            }
        }
        $this->assertSame([], $found);
        $this->assertGreaterThan(75, $seen);
    }

    /** Every list of an event, with a basis for each: its columns, what stands in them, what an empty one says, and the choices beside it. */
    public function test_the_lists_of_an_event(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->event->update(['bus_seats' => 20]);
        $type = MembershipType::query()->create(['name' => 'Gast', 'pays_fee' => false]);
        $this->event->roles()->update(['event_membership_type_id' => $type->id]);
        app(Divisions::class)->create($this->event, 'Zimmer', 'rooms', 2);
        Form::query()->update(['track_missing' => true]);
        Form::query()->create(['name' => 'Gesundheit', 'health_data' => true, 'family_emergency_contacts' => true])->fields()->create(['label' => 'Allergien', 'type' => 'text', 'confidential' => true, 'sort' => 1]);
        $earlier = Event::query()->create(['title' => 'Voriges Jahr', 'starts_at' => '2026-06-01 09:00', 'ends_at' => '2026-06-03 16:00', 'status' => 'finished']);
        Participation::query()->create(['event_id' => $earlier->id, 'person_id' => $this->admin->id, 'role_key' => 'participant', 'status' => 'attended', 'registered_at' => now()]);
        $found = [];
        foreach (array_keys(EventLists::LISTS) as $key) {
            $this->assertTrue(EventLists::applies($key, $this->event->refresh()), $key);
            $url = EventResource::getUrl('lists', ['record' => $this->event, 'list' => $key], panel: 'admin');
            $found[$key] = self::traces((string) $this->get($url)->assertOk()->assertSee('Admin')->getContent());
        }
        $this->event->participations()->delete();
        foreach (array_keys(EventLists::LISTS) as $key) {
            $found['empty '.$key] = self::traces(EventLists::whyNot($key, $this->event).' '.app(EventLists::class)->build($this->event, $key)->emptyText());
        }
        $this->assertSame([], array_filter($found, fn (array $traces): bool => $traces !== []));
    }

    public function test_the_portal_and_the_public_pages(): void
    {
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);
        $signUp = PublicForm::query()->where('kind', 'signup')->value('slug');
        $found = $this->look(['/', '/login', '/f/mitsingen', '/f/'.(is_string($signUp) ? $signUp : ''), '/events/'.$this->event->public_id, '/calendar']);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $found += $this->look(['/portal', '/portal/profile', '/portal/children/'.$this->admin->public_id, '/portal/emergency-contacts', '/portal/expenses',
            '/portal/children/'.$this->admin->public_id.'/forms/'.Form::query()->sole()->id]);
        $this->assertSame([], $found);
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, list<string>>
     */
    private function look(array $urls): array
    {
        $found = [];
        foreach ($urls as $url) {
            $found[$url] = self::traces((string) $this->get($url)->assertOk()->getContent());
        }

        return array_filter($found, fn (array $traces): bool => $traces !== []);
    }

    /** Dialogs are not opened above: whoever shows a text that has a version without children asks for it with Children::text() or choice(). */
    public function test_texts_with_a_version_without_children_are_never_used_directly(): void
    {
        $keys = $used = [];
        foreach (File::files(lang_path('de')) as $file) {
            /** @var array<string, mixed> $texts */
            $texts = Arr::dot((array) require $file->getPathname());
            foreach ($texts as $key => $text) {
                if (str_ends_with($key, '_without_children')) {
                    $this->assertSame([], self::traces(is_string($text) ? $text : ''), $key);
                    $keys[] = $file->getBasename('.php').'.'.Str::beforeLast($key, '_without_children');
                }
            }
        }
        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
            preg_match_all("/(?:__|trans|trans_choice)\(\s*'([a-z0-9_.]+)'/", $file->getContents(), $found);
            foreach (array_intersect($found[1], $keys) as $key) {
                $used[] = $file->getRelativePathname().': '.$key;
            }
        }
        $this->assertGreaterThan(15, count($keys));
        $this->assertSame([], $used);
    }

    public function test_the_mails_and_automations_of_the_standard_content(): void
    {
        $found = [];
        foreach (MailTemplate::query()->get() as $template) {
            // The conditions of a text ({% … %}) and its placeholders are not read by anybody.
            $found['mail '.$template->key] = self::traces((string) preg_replace('/\{[%{].*?[%}]\}/s', ' ', $template->name."\n".$template->subject."\n".$template->html));
        }
        foreach (Automation::query()->get() as $automation) {
            $description = $automation->getAttribute('description');
            $found['automation '.$automation->key] = self::traces($automation->name."\n".(is_string($description) ? $description : ''));
        }
        $this->assertGreaterThan(20, count($found)); // more than a few: it reads what is installed
        $this->assertSame([], array_filter($found, fn (array $traces): bool => $traces !== []));
    }
}
