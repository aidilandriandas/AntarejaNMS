<a class="app-tile c-{{ $link->color }}" href="{{ $link->url }}" @if($link->new_tab) target="_blank" rel="noopener noreferrer" @else rel="noreferrer" @endif>
    <span class="app-ico" aria-hidden="true">{{ $link->initials() }}</span>
    <span class="app-txt"><b>{{ $link->name }}</b>
        @if($link->description)<small>{{ $link->description }}</small>@endif
        <span class="app-host"><x-icon name="external"/>{{ $link->host() }}</span></span>
</a>
