<?php

namespace App\Providers;

use App\Filament\Support\DateField;
use App\Filament\Support\FieldChecks;
use App\Filament\Support\ListDefaults;
use App\Filament\Support\PrimaryButtons;
use App\Filament\Support\RevealablePasswords;
use App\Filament\Support\Switches\TimedNotification;
use App\Filament\Support\Uploads;
use App\Http\Middleware\RequiresAccounting;
use App\Http\Middleware\RequiresLetters;
use App\Http\Middleware\RequiresWebhooks;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Api\Fields\ApiFields;
use App\Support\Api\GoneFields;
use App\Support\Api\Presenter;
use App\Support\Api\ToolDescriptions;
use App\Support\Auth\PersonGuard;
use App\Support\Auth\PersonProvider;
use App\Support\Automations\Triggers;
use App\Support\Database\MariaDbConnection;
use App\Support\Database\MySqlConnection;
use App\Support\Database\SQLiteConnection;
use App\Support\Dns\DnsClient;
use App\Support\Dns\DnsResolver;
use App\Support\Input\RuleTexts;
use App\Support\Input\TrimInput;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Direct\DirectDelivery;
use App\Support\Mail\Direct\DirectTransport;
use App\Support\Mail\MailImages;
use App\Support\People\PersonFields;
use App\Support\People\RuleGroupRefresh;
use App\Support\Proxy\Proxy;
use App\Support\RequestMemo;
use App\Support\RuntimeSettings;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\TableBlueprint;
use App\Support\Webhooks\Webhooks;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\MediaType;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response as ScrambleResponse;
use Dedoc\Scramble\Support\Generator\Schema as OpenApiSchema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type as OpenApiType;
use Dedoc\Scramble\Support\RouteInfo;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\View\Components\ButtonComponent;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /** Commands that would take the schema backwards; Kasmin is upgrade-only. */
    private const array BACKWARD_COMMANDS = ['migrate:rollback', 'migrate:reset', 'migrate:refresh', 'migrate:fresh', 'db:wipe'];

    /** Commands that stay available while the database is newer than the code. */
    private const array ALLOWED_WHEN_DATABASE_NEWER = [
        'list', 'help', 'about', 'env', 'kasmin:status', 'package:discover',
        'config:clear', 'cache:clear', 'optimize:clear', 'view:clear', 'route:clear', 'down', 'up',
    ];

    public function register(): void
    {
        $this->app->singleton(SchemaGuard::class);
        // With a prefix of the tables, generated names of indexes stay within the 64 characters of MariaDB and MySQL.
        $this->app->bind(Blueprint::class, TableBlueprint::class);
        // The compiled proxy settings, read once per request.
        $this->app->singleton(Proxy::class);
        // Direct delivery and its checks ask the DNS through this interface: the tests answer without a network.
        $this->app->bind(DnsResolver::class, fn (): DnsClient => new DnsClient);
        $this->app->afterResolving('mail.manager', fn (MailManager $mail) => $mail->extend('direct', fn (): DirectTransport => DirectDelivery::transport()));
        // What this request or job has asked the database about rights and counters, until something is written (RequestMemo).
        $this->app->scoped(RequestMemo::STORE, fn () => new \ArrayObject);
        // The people whose groups with rules are recalculated at the end of this request or command.
        $this->app->singleton(RuleGroupRefresh::class);
        // "Saved" for about five seconds, errors until they are closed (TimedNotification).
        $this->app->bind(Notification::class, TimedNotification::class);
        // Filled primary buttons dark green with white text, darker on hover (PrimaryButtons).
        $this->app->bind(ButtonComponent::class, PrimaryButtons::class);
        // The pages of the API description are our own (ApiDescription): those of the package work it out anew for every visitor.
        Scramble::ignoreDefaultRoutes();
        // Points in time go to the database in UTC, whatever time zone the Carbon has (BindsTimesInUtc).
        Connection::resolverFor('mysql', fn (\PDO|\Closure $pdo, string $database, string $prefix, array $config) => new MySqlConnection($pdo, $database, $prefix, $config));
        Connection::resolverFor('mariadb', fn (\PDO|\Closure $pdo, string $database, string $prefix, array $config) => new MariaDbConnection($pdo, $database, $prefix, $config));
        Connection::resolverFor('sqlite', fn (\PDO|\Closure $pdo, string $database, string $prefix, array $config) => new SQLiteConnection($pdo, $database, $prefix, $config));
    }

    /** Also called again when the limiter is re-created before installation (EnsureSchemaIsCompatible). */
    public static function defineRateLimiters(): void
    {
        // A call of an MCP tool to the REST API inside the server is not counted a second time: /mcp has counted it already.
        app(RateLimiter::class)->for('api', fn (Request $request) => $request->attributes->get('kasmin_call_counted') === true ? Limit::none()
            : Limit::perMinute(120)->by('api|'.($request->bearerToken() !== null ? hash('sha256', (string) $request->bearerToken()) : $request->ip())));
        foreach (['install' => 10, 'install-step' => 30, 'install-run' => 60, 'places' => 120, 'preferences' => 10, 'public-form' => 5, 'login-send' => 5, 'login-code' => 10, 'login-link' => 10, 'confirm-code' => 10] as $name => $perMinute) {
            app(RateLimiter::class)->for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($name.'|'.$request->ip()));
        }
        // Unsubscribing from the newsletter (signed links): the one-click of mail programs comes from the servers of the mail
        // provider, many people through one address – counted per person, not per address (RFC 8058).
        app(RateLimiter::class)->for('unsubscribe', fn (Request $request) => Limit::perMinute(10)->by('unsubscribe|'.(is_string($person = $request->route('person')) ? $person : $request->ip())));
    }

    /**
     * The person is the login (0.34): the guard "web" keeps its session under a name of its own and finds only people who
     * may log in now (PersonProvider, Logins).
     */
    public static function defineLogin(): void
    {
        Auth::provider('kasmin-people', fn ($app, array $config) => new PersonProvider($app['hash'], Person::class));
        Auth::extend('kasmin-session', function ($app, string $name, array $config) {
            $guard = new PersonGuard($name, Auth::createUserProvider($config['provider'] ?? null) ?? throw new RuntimeException('No provider for the guard '.$name), $app['session.store'],
                rehashOnLogin: false, timeboxDuration: (int) $app['config']->get('auth.timebox_duration', 200000), hashKey: $app['config']->get('app.key'));
            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            return $guard;
        });
    }

    /**
     * Every website may embed the public pages in embed mode. The session cookie must never reach such a frame, so an
     * embedded page always acts as a guest: SameSite is "lax" or "strict", never "none" (or unset) from .env.
     */
    public static function keepTheSessionOutOfFrames(): void
    {
        if (! in_array(strtolower((string) config('session.same_site')), ['lax', 'strict'], true)) {
            config(['session.same_site' => 'lax']);
        }
    }

    public function boot(): void
    {
        self::defineLogin();
        RequestMemo::watch();
        // PDFs carry only the characters they use, not the whole font: an invoice was 880 KB, every mail with one 1.2 MB.
        config(['dompdf.options.enable_font_subsetting' => true]);
        self::keepTheSessionOutOfFrames();
        // Separate rate limits per purpose: anonymous "throttle:x,y" limits share one counter per IP across all
        // routes, so e.g. using login links or approvals would block requesting a login link.
        self::defineRateLimiters();
        RuntimeSettings::apply();

        // Webhook events of participations and people.
        Participation::created(fn (Participation $p) => app(Webhooks::class)->emit('participation.created', fn (): array => Presenter::participation($p->loadMissing('event', 'person'))));
        Participation::created(fn (Participation $p) => Triggers::status($p));
        Participation::updated(function (Participation $p): void {
            if ($p->wasChanged('status')) {
                Triggers::status($p);
                app(Webhooks::class)->emit('participation.status_changed', fn (): array => Presenter::participation($p->loadMissing('event', 'person')) + ['previous_status' => $p->getOriginal('status')]);
            }
        });
        Person::created(fn (Person $p) => Triggers::personCreated($p));
        Person::created(fn (Person $p) => app(Webhooks::class)->emit('person.created', Presenter::person($p)));
        PersonFields::listen(); // own fields of people: values relation, automatic numbers
        // Groups with rules at once – changes mark people; after every action of a page (so the page shows the new
        // groups) and at the end of every request and command their groups are recalculated, after the commit.
        RuleGroupRefresh::listen();
        \Livewire\on('call', fn () => fn () => app(RuleGroupRefresh::class)->flush());
        $this->app->terminating(fn () => app(RuleGroupRefresh::class)->flush());

        // English dates day first ("8 December 2026"), never the ambiguous American order.
        $dates = fn (string $locale) => Date::setLocale($locale === 'en' ? 'en_GB' : $locale);
        $dates(app()->getLocale());
        // The logo in a mail about a login or an address is part of the mail, as in all others (Sender embeds theirs itself).
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            if (is_string($html = $event->message->getHtmlBody())) {
                $event->message->html(MailImages::embed($event->message, $html));
            }
        });
        Event::listen(LocaleUpdated::class, fn (LocaleUpdated $event) => $dates($event->locale));

        // Admin interface: dates in the format of the language, labels as written (no title case).
        Resource::titleCaseModelLabel(false);
        $formats = fn (Table|Schema $c) => $c
            ->defaultDateDisplayFormat(fn (): string => app()->getLocale() === 'de' ? 'd.m.Y' : 'j M Y')
            ->defaultDateTimeDisplayFormat(fn (): string => app()->getLocale() === 'de' ? 'd.m.Y H:i' : 'j M Y H:i');
        Table::configureUsing($formats);
        // An empty list is no error – a neutral symbol instead of Filament's "X".
        Table::configureUsing(fn (Table $table) => $table->emptyStateIcon('heroicon-o-inbox'));
        // The button of a dialog says what happens: the name of the action, never "Submit" or "Confirm" (ui-guidelines.md, section 2).
        // Filament's own actions (create, edit, delete …) bring their names along.
        Action::configureUsing(fn (Action $action): Action => in_array($action::class, [Action::class, BulkAction::class], true)
            ? $action->modalSubmitActionLabel(fn (Action $action): ?string => ($label = $action->getLabel()) instanceof Htmlable ? null : $label) : $action);
        // Every list keeps search, filters and sorting for the session; neutral reset; bulk actions name the count.
        ListDefaults::configure();
        Schema::configureUsing($formats);
        // Dates of the administration are typed or picked, in the format of the language (31.12.2026).
        DateField::configure();
        // Every field that is typed into is checked when it is left, in the browser, by the rules the server has for it.
        FieldChecks::configure();
        // Days and numbers in messages as the pages write them.
        RuleTexts::configure();
        // Times are stored in UTC; date-time fields and columns show and take them in the time zone of the settings.
        FilamentTimezone::set(fn (): string => LocalTime::timezone());
        // Text fields hand over their value without spaces at its beginning and end (Livewire skips TrimStrings).
        TrimInput::configureAdmin();
        // Opening a form with a password field is no change (no "unsaved changes").
        RevealablePasswords::configure();
        // Every upload field takes only a new upload or a file of its record.
        Uploads::configure();
        // An empty cell of a clickable row is a link without text (axe-core link-name, WCAG 2.2 AA): show a dash instead.
        // A time of a model is in the local time zone already and stays in it, also where only its date is shown
        // (a date column would otherwise show the day in UTC); dates (midnight UTC) and other values follow Filament's defaults.
        $ownZone = fn (mixed $state): ?string => LocalTime::zoneOf($state);
        TextColumn::configureUsing(fn (TextColumn $column) => $column->placeholder('–')->timezone($ownZone));
        TextEntry::configureUsing(fn (TextEntry $entry) => $entry->timezone($ownZone));

        // OpenAPI description of the REST API: what it says beyond the code. ApiDescription hands it out.
        Scramble::configure()->withDocumentTransformers(fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer')))
            // The endpoints of the accounting and of its parts (0.33), and those of the letters, answer 409 while they are switched off.
            ->withOperationTransformers(function (Operation $operation, RouteInfo $route): void {
                // The body of creating and changing: described once (ApiFields), the MCP tools read the same description.
                $action = $route->route->getActionName();
                if (str_contains($action, '@') && method_exists(Str::before($action, '@'), Str::after($action, '@'))) {
                    $attribute = (new \ReflectionMethod(Str::before($action, '@'), Str::after($action, '@')))->getAttributes(ApiFields::class)[0] ?? null;
                    if ($attribute !== null) {
                        $fields = $attribute->newInstance();
                        $operation->addRequestBodyObject(RequestBodyObject::make()->setContent('application/json', $fields->fields::openApi($fields->create)));
                    }
                }
                // A field of a body without a description of its own takes the one of the MCP tool for the same endpoint.
                $body = $operation->requestBodyObject;
                $json = $body instanceof RequestBodyObject ? ($body->content['application/json'] ?? null) : null;
                $json = $json instanceof MediaType ? $json->schema : $json;
                if ($json instanceof OpenApiSchema && $json->type instanceof ObjectType) {
                    $described = ToolDescriptions::for($operation->method, Str::after($route->route->uri(), 'api/v1'));
                    foreach ($json->type->properties as $name => $property) {
                        if ($property instanceof OpenApiType && trim($property->description) === '' && isset($described[$name])) {
                            $property->setDescription($described[$name]);
                        }
                    }
                }
                // Fields the admin interface no longer has: refused with 422 (RefuseGoneFields).
                if (($gone = GoneFields::of($route->route->getActionName())) !== []) {
                    $operation->description(trim($operation->description."\n\nNo longer supported (answers 422): ".implode(', ', array_map(fn (string $path): string => '`'.$path.'`', array_keys($gone))).'.'));
                    $operation->addResponse(ScrambleResponse::make(422)->setDescription('Invalid input, or a field that is no longer supported (named in errors, with what to do instead).'));
                }
                foreach ($route->route->gatherMiddleware() as $middleware) {
                    if (is_string($middleware) && in_array(Str::before($middleware, ':'), [RequiresAccounting::class, RequiresLetters::class, RequiresWebhooks::class], true)) {
                        $operation->addResponse(ScrambleResponse::make(409)->setDescription('The function these endpoints belong to is switched off; the message says which, and where it is switched on.'));

                        return;
                    }
                }
            });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $command = (string) $event->command;

            if (in_array($command, self::BACKWARD_COMMANDS, true) && ! $this->app->environment('local', 'testing')) {
                throw new RuntimeException("'{$command}' is disabled: Kasmin migrations are upgrade-only.");
            }

            if ($command === '' || in_array($command, self::ALLOWED_WHEN_DATABASE_NEWER, true)) {
                return;
            }

            $status = $this->app->make(SchemaGuard::class)->status();
            if ($status === SchemaStatus::DatabaseNewer || $status === SchemaStatus::DatabaseTooOld) {
                throw new RuntimeException((string) __('system.schema.text.'.$status->value));
            }
            Language::apply(); // cron and commands write mails and texts in the language of the installation
        });
    }
}
