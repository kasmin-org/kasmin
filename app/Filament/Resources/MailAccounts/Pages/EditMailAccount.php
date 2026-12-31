<?php

namespace App\Filament\Resources\MailAccounts\Pages;

use App\Filament\Resources\MailAccounts\MailAccountResource;
use App\Filament\Support\ReturnsToView;
use App\Filament\Support\Switches\HasInstantSwitches;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\MailAccount;
use App\Support\Auth\Permissions;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\Sender;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use RuntimeException;
use Throwable;

/**
 * The mail page (account and sender): the mail test mode is a switch that takes effect at once. Direct delivery is checked while it is set up
 * (ChecksDirectDelivery).
 */
class EditMailAccount extends EditRecord
{
    use ChecksDirectDelivery;
    use HasInstantSwitches;
    use ReturnsToView;
    use SavesSender;

    protected static string $resource = MailAccountResource::class;

    /** The DKIM record the mails were signed with before the form was saved. */
    private ?string $signedAs = null;

    public function getTitle(): string
    {
        return __('admin.mail.sending');
    }

    /**
     * The mail test mode – a switch that takes effect at once, with the address as its value (administrators only).
     *
     * @return array<string, InstantSwitch>
     */
    protected function instantSwitches(): array
    {
        return [
            'mail_test_mode' => InstantSwitch::make('mail_test_mode', fn () => Sender::testAddress() !== null, function (bool $on, array $values): void {
                $address = $on ? trim(is_string($values['mail_test_address'] ?? null) ? $values['mail_test_address'] : '') : '';
                if ($on && filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException((string) __('validation.email', ['attribute' => __('admin.mail.test_mode_address')]));
                }
                self::storeTestAddress($address);
            })->values(
                fn () => [TextInput::make('mail_test_address')->label(__('admin.mail.test_mode_address'))->email()->maxLength(254)->required()],
                fn () => ['mail_test_address' => Sender::testAddress() ?? (filled(Settings::get('mail_test_address_last')) ? Settings::get('mail_test_address_last') : null)],
                fn () => ($address = Sender::testAddress()) !== null ? __('switches.mail_test.address', ['address' => $address]) : null,
                __('switches.mail_test.off'),
            ),
        ];
    }

    protected function maySwitch(): bool
    {
        return Permissions::administrator() && static::canAccess(['record' => $this->getRecord()]);
    }

    protected function switchReloadUrl(): string
    {
        return static::getUrl(['record' => $this->getRecord()]);
    }

    /** As Filament's, but knowing the switches saved at once (HasInstantSwitches). */
    protected function rememberData(): void
    {
        $this->rememberSavedData();
    }

    /** The section of the test mode on this page: its switch (MailAccountForm). */
    public function testModeSection(): Section
    {
        return Section::make(__('admin.mail.test_mode'))->description(__('admin.mail.test_mode_hint').' '.__('switches.section_hint'))->visible(fn () => Permissions::administrator())->schema([
            $this->instantToggle(Toggle::make('mail_test_mode')->label(__('admin.mail.test_mode_switch'))),
        ]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->withSender($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->mustDeliver($data);
        $account = $this->account();
        $this->signedAs = $account->signs() ? $account->signingKey()?->recordName() : null;

        return $this->takeDkim($this->takeSender($data));
    }

    protected function afterSave(): void
    {
        $this->storeSender($this->account());
        $this->keepReport($this->account(), $this->signedAs);
    }

    protected function storedAccount(): ?MailAccount
    {
        return $this->account();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label(__('admin.mail.test'))->modalSubmitActionLabel(__('admin.do.test_mail'))->icon('heroicon-o-paper-airplane')
                // With the mail test mode on, the dialog says where the mail really goes.
                ->modalDescription(fn () => ($address = Sender::testAddress()) !== null ? __('admin.mail.test_redirect', ['address' => $address]) : null)
                ->schema([TextInput::make('to')->label(__('admin.mail.test_to'))->email()->required()->default(fn () => auth()->user()?->getAttribute('email'))])
                ->action(function (array $data) {
                    try {
                        $sentTo = app(Sender::class)->test($this->account(), (string) $data['to']);
                        $redirected = Sender::testAddress() !== null;
                        Notification::make()->title(__($redirected ? 'admin.mail.test_ok_redirected' : 'admin.mail.test_ok', ['address' => e($sentTo)]))->success()->send();
                    } catch (SmtpCheckFailed|DirectDeliveryFailed $e) {
                        Notification::make()->title(__('admin.mail.test_failed'))->body(e($e->sentence()).'<br><br>'.e(__('mail.technical_details').': '.$e->getMessage()))->danger()->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title(__('admin.mail.test_failed'))->body(e($e->getMessage()))->danger()->persistent()->send();
                    }
                }),
            // Rarely needed: a key others may have seen. The new one has a name of its own, so the mails signed before stay valid.
            Action::make('dkim')->label(__('admin.mail.dkim_renew'))->icon('heroicon-o-key')->color('gray')->requiresConfirmation()
                ->visible(fn () => $this->account()->isDirect() && $this->account()->dkim_state !== 'off')
                ->modalDescription(__('admin.mail.dkim_renew_hint'))
                ->action(function (): void {
                    $this->account()->generateDkimKey(DkimKey::proposedSelector($this->account()->dkim_selector, $this->account()->dkim_next_selector));
                    app(DirectMonitor::class)->refresh($this->account(), ['dkim']);
                    session()->forget(self::REPORT);
                    $this->data = ['dkim_selector' => $this->account()->dkimKey()?->selector] + ($this->data ?? []);
                    $this->markSaved(['dkim_selector']);
                    Notification::make()->title(__('admin.mail.dkim_renewed'))->success()->send();
                }),
        ];
    }

    private function account(): MailAccount
    {
        /** @var MailAccount $account */
        $account = $this->getRecord();

        return $account;
    }
}
