{{-- The open notices with "Remind me later", as they stand at the top of the page for who has no block for them. --}}
@livewire(\App\Livewire\SystemNotificationsPopup::class, ['dashboard' => true, 'inBlock' => true], key('system-notices'))
