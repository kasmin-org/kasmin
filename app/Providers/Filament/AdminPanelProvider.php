<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\NotificationsPage;
use App\Filament\Pages\PrivacyPage;
use App\Filament\Resources\MailAccounts\MailAccountResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Filament\Support\AccountingGuide;
use App\Filament\Support\Areas;
use App\Filament\Support\FinanceMenu;
use App\Filament\Support\FloatingSave;
use App\Filament\Support\FormDraft;
use App\Filament\Support\InitialsAvatar;
use App\Filament\Support\PageExplanation;
use App\Filament\Support\SettingsSearch;
use App\Http\Middleware\RememberPublicAddress;
use App\Http\Middleware\RequireFullLogin;
use App\Http\Middleware\SetLocale;
use App\Livewire\BackfillProgress;
use App\Livewire\NotificationBell;
use App\Livewire\SystemNotificationsPopup;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\ActivePeriod;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Dashboard\Dashboards;
use App\Support\Input\FieldTexts;
use App\Support\Mail\Sender;
use App\Support\Places\Places;
use App\Support\Proxy\ProxyMonitor;
use App\Support\System\Docs;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // The Kasmin palette of resources/css/app.css given shade by shade: a palette generated from
            // one colour puts the green at fixed lightness, so no shade carries white text at WCAG 2.2 AA (4.5:1) and Filament
            // falls back to pale buttons. Buttons are 600 = #187f22 (5.1:1), their hover 700 = #0e5216 (9.4:1, clearly darker:
            // 1.8:1 against 600); 500 is the logo green #1da029, never text or a button.
            ->colors(['primary' => array_map(Color::convertToOklch(...), [
                50 => '#f1f8f2', 100 => '#dcefde', 200 => '#b6deba', 300 => '#86c88c', 400 => '#4fae58', 500 => '#1da029',
                600 => '#187f22', 700 => '#0e5216', 800 => '#0b4211', 900 => '#18241a', 950 => '#06260a',
            ])])
            // The logo is the way to the dashboard (it has no entry among the areas), its text says so.
            ->brandLogo(fn () => view('filament.brand', ['dark' => false]))
            ->darkModeBrandLogo(fn () => view('filament.brand', ['dark' => true]))
            ->homeUrl(fn (): string => Dashboard::getUrl())
            ->brandLogoHeight('2rem')
            ->favicon(asset('favicon.svg'))
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->globalSearchKeyBindings(['mod+k'])
            // Leaving a form with unsaved changes asks first ("Discard changes?"); switches that take effect at once count as saved.
            ->unsavedChangesAlerts()
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Five areas at the top, the navigation on the left only of the open area (Areas).
            ->navigationGroups(array_map(
                fn (string $key) => NavigationGroup::make()->label(fn (): string => (string) __('admin.nav.'.$key)),
                Areas::GROUPS,
            ))
            // 0.45: without JavaScript a notice covers every page of the admin interface (it would not work).
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('components.needs-javascript', ['blocking' => true]))
            // The behaviour of the field "Choose people", registered before Alpine starts.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('filament.person-picker-script'))
            // The behaviour of the date fields, also registered before Alpine starts.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => app(Vite::class)('resources/js/date-admin.js'))
            // Every field is checked when it is left (FieldChecks).
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('components.field-texts', ['texts' => FieldTexts::forAdministration(), 'script' => 'resources/js/field-check-admin.js']))
            // Moving and resizing the blocks of the dashboard, registered before Alpine starts as well.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => app(Vite::class)('resources/js/dashboard.js'), scopes: Dashboard::class)
            // The place of a postal code, and the postal codes of a place, while an address is typed.
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => Places::used() ? app(Vite::class)('resources/js/places.js') : '')
            // Every message of a form at its field, from Kasmin – not the bubble of the browser for the first field only.
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.no-browser-validation'))
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn () => view('filament.areas.top'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.areas.side'))
            // The area Accounting has a menu of ten sections; the pages of a section are tabs at the top of each of them,
            // and the booking period people work in stands at the top of the menu.
            ->navigationItems(FinanceMenu::navigationItems())
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => Areas::current() === 'finance' && Accounting::used() && Permissions::current('finance')
                ? view('filament.finance.period') : '')
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (array $scopes) => ($menu = FinanceMenu::forScopes($scopes)) !== null
                ? view('filament.finance.tabs', ['menu' => $menu]) : '')
            // On screens where the search field would push the areas out of the bar it is a button (theme.css).
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_START, fn () => view('filament.search-toggle'))
            ->userMenuItems([
                Action::make('notifications')->label(fn () => __('mail.notifications'))->icon('heroicon-o-bell')->url(fn () => NotificationsPage::getUrl())
                    ->visible(fn () => NotificationsPage::canAccess()),
            ])
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => Sender::testAddress() !== null ? view('filament.test-mode', ['address' => Sender::testAddress()]) : '')
            // Not on the system status page – it lists every open notification itself, with "Dismiss" / "Show again".
            // On the dashboard in full at the top, or in the block the person has for them.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => request()->routeIs('filament.admin.pages.system') || (request()->routeIs('filament.admin.pages.dashboard') && Permissions::administrator() && app(Dashboards::class)->shows('system')) ? ''
                : Livewire::mount(SystemNotificationsPopup::class, ['dashboard' => request()->routeIs('filament.admin.pages.dashboard')]))
            // A proxy setting that does not fit the requests stays visible for administrators until it is fixed. Not on
            // the dashboard while the same notification stands there as a card.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => Permissions::administrator() && ($warnings = ProxyMonitor::band(request()->routeIs('filament.admin.pages.dashboard')))->isNotEmpty()
                ? view('filament.proxy-warning', ['warnings' => $warnings, 'url' => ProxyMonitor::settingsUrl()]) : '')
            // Whoever is logged in without a mail that arrived may be locked out after the next logout.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => ($person = auth()->user()) instanceof Person && ($address = Logins::unconfirmed($person)) !== null
                ? view('filament.unconfirmed-address', ['address' => $address, 'mailAccounts' => MailAccountResource::canAccess() ? MailAccountResource::getUrl() : null]) : '')
            // While documents are still being booked (Backfill) the pages of the finance area say so at the top, with the progress; on
            // the page of the periods also what the last run could not book.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => Areas::current() === 'finance' && Accounting::used() && Permissions::current('finance')
                ? Livewire::mount(BackfillProgress::class, ['details' => request()->route()?->getControllerClass() === ManagePeriods::class]) : '')
            // 0.46: the bell with the notifications for the person itself (a letters PDF is ready), polling while one is made.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => Livewire::mount(NotificationBell::class))
            // The search field of the settings pages; when the open page has no match, it shows matches on the other ones.
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (array $scopes) => ($page = SettingsSearch::pageOf($scopes)) !== null
                ? view('filament.settings-search', ['entries' => SettingsSearch::forBrowser($page), 'search' => $page !== PrivacyPage::class]) : '', scopes: SettingsSearch::PAGES)
            // 02h: under the heading what the page is for, then the link to its help – not on the pages of the accounting,
            // whose button "Guide" leads to the matching section (December 2026: one way to the documentation there).
            ->renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, fn (array $scopes) => view('filament.page-intro', [
                'explanation' => PageExplanation::forScopes($scopes),
                'url' => AccountingGuide::forScopes($scopes) === null ? Docs::forPage($scopes[0] ?? null) : null,
            ]))
            // The button "Guide" at the top right of every page of the area Accounting.
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (array $scopes) => ($guide = AccountingGuide::forScopes($scopes)) !== null
                ? view('filament.guide-button', ['url' => $guide]) : '')
            // The floating "Save" on every page with a form and the warning about unsaved changes (forms, settings).
            ->renderHook(PanelsRenderHook::PAGE_END, fn (array $scopes) => FloatingSave::on($scopes) ? view('filament.floating-save') : '')
            // Events and mailings keep a draft in the browser and offer it again after a lost session.
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (array $scopes) => FormDraft::render($scopes), scopes: array_keys(FormDraft::PAGES))
            // The page "Bank and cash accounts" is gone – its comparison with the statement is on the page of the bank import.
            ->authenticatedRoutes(function () {
                Route::get('accounting/money', fn () => redirect(PaymentResource::getUrl('index')))->name('accounting.money');
                // Another booking period for the session (ActivePeriod), chosen at the top of the menu.
                Route::post('accounting/active-period/{period}', function (Period $period) {
                    abort_unless(Accounting::used() && Permissions::current('finance'), 403);
                    ActivePeriod::set($period);
                    Notification::make()->title(__('finance_nav.period.switched', ['name' => $period->name]))->success()->send();

                    return back(fallback: FinanceMenu::first() ?? Dashboard::getUrl());
                })->whereNumber('period')->name('accounting.active-period');
            })
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                SetLocale::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RememberPublicAddress::class, // The proposal while no public address is set
            ])
            // Also on later Livewire requests: links in mails never open the admin interface.
            ->authMiddleware([RequireFullLogin::class], isPersistent: true);
    }
}
