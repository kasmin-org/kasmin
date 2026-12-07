{{-- N2: the ready commands of the cron job of this installation, each with a copy button (system status, end of the installer). --}}
@php $web = \App\Support\System\CronCommands::webUrl(); $docs = \App\Support\System\SystemStatus::docsUrl('admin/hosting').'#cron'; @endphp
<div class="space-y-3 text-sm" data-cron-commands>
    <p>{{ __('system.cron_commands.intro') }}</p>
    <div>
        <p class="font-medium">{{ __('system.cron_commands.cli') }}</p>
        <div style="display:flex;gap:.5rem;align-items:flex-start;flex-wrap:wrap">
            <code data-cron-cli style="flex:1 1 20rem;display:block;padding:.5rem .75rem;border-radius:.5rem;background:rgba(128,128,128,.12);word-break:break-all">{{ \App\Support\System\CronCommands::commandLine() }}</code>
            <button type="button" data-copy="{{ \App\Support\System\CronCommands::commandLine() }}" onclick="navigator.clipboard && navigator.clipboard.writeText(this.dataset.copy).then(() => { this.textContent = @js(__('system.cron_commands.copied')); })" style="padding:.4rem .8rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.45)">{{ __('system.cron_commands.copy') }}</button>
        </div>
        <p class="text-gray-600 dark:text-gray-300">{{ __('system.cron_commands.cli_hint') }}</p>
    </div>
    <div>
        <p class="font-medium">{{ __('system.cron_commands.web') }}</p>
        @if ($web !== null)
            <div style="display:flex;gap:.5rem;align-items:flex-start;flex-wrap:wrap">
                <code data-cron-web style="flex:1 1 20rem;display:block;padding:.5rem .75rem;border-radius:.5rem;background:rgba(128,128,128,.12);word-break:break-all">{{ $web }}</code>
                <button type="button" data-copy="{{ $web }}" onclick="navigator.clipboard && navigator.clipboard.writeText(this.dataset.copy).then(() => { this.textContent = @js(__('system.cron_commands.copied')); })" style="padding:.4rem .8rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.45)">{{ __('system.cron_commands.copy') }}</button>
            </div>
            <p class="text-gray-600 dark:text-gray-300">{{ __('system.cron_commands.web_hint') }}</p>
        @else
            <p class="text-gray-600 dark:text-gray-300">{{ __('system.cron_commands.web_no_token') }}</p>
        @endif
    </div>
    <p><a class="underline" href="{{ $docs }}" target="_blank" rel="noopener">{{ __('system.cron_commands.where') }}</a></p>
</div>
