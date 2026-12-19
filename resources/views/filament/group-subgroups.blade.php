{{-- N11 (42): the subgroups of a group on its page (App\Filament\Resources\Groups\Schemas\GroupForm). --}}
<ul class="text-sm" data-subgroups>
    @foreach ($subgroups as $subgroup)
        <li class="kasmin-group" style="--level: {{ $subgroup['level'] }}"><a href="{{ $subgroup['url'] }}" class="underline">{{ $subgroup['name'] }}</a></li>
    @endforeach
</ul>
