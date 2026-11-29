<?php

namespace Tests;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Api\ApiContext;
use App\Support\Auth\Logins;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The same random people in every run, so no test fails by chance.
        fake()->seed(crc32(static::class.'::'.$this->name()));
        // Tests do not need built frontend assets.
        $this->withoutVite();
        ApiContext::set(null);
        Settings::flush();
        Webhooks::flush();
    }

    /**
     * Gives a person a login address (0.34: the person is the login): an e-mail address with the purpose login, confirmed
     * unless said otherwise. Written without the checks of the admin interface, as a fixture.
     */
    public static function loginAddress(Person|int $person, string $email, bool $confirmed = true): Person
    {
        $person = $person instanceof Person ? $person : Person::query()->findOrFail($person);
        $email = mb_strtolower(trim($email));
        ContactPoint::withoutEvents(function () use ($person, $email, $confirmed): void {
            $point = $person->contactPoints()->where('type', 'email')->where('value', $email)->first();
            if ($point !== null) {
                $point->forceFill(['purposes' => array_values(array_unique([...($point->purposes ?? []), 'login'])), 'verified_at' => $confirmed ? ($point->getAttribute('verified_at') ?? now()) : null])->save();

                return;
            }
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login'], 'is_primary' => ! $person->contactPoints()->where('type', 'email')->exists(), 'verified_at' => $confirmed ? now() : null]);
        });

        return $person->refresh();
    }

    /** The person who logs in with this address (fails the test if there is none). */
    public static function loginOf(string $email): Person
    {
        $person = Logins::find($email);
        self::assertNotNull($person, 'Nobody logs in with '.$email);

        return $person;
    }

    /** Whether somebody may log in with this address now. */
    public static function canLogIn(string $email): bool
    {
        return Logins::find($email)?->mayLogIn() === true;
    }

    /** How many people (not anonymised) have this address as a login address. */
    public static function loginCount(string $email): int
    {
        return Person::query()->whereNull('anonymised_at')->whereHas('contactPoints', fn ($q) => $q->where('type', 'email')->where('value', mb_strtolower($email))->whereJsonContains('purposes', 'login'))->count();
    }

    /** Switches on the sign-up form that every installation has (switched off, B16) and returns it. */
    protected function openSignUp(): PublicForm
    {
        $form = PublicForm::query()->where('kind', 'signup')->firstOrFail();
        $form->forceFill(['active' => true])->save();

        return $form;
    }
}
