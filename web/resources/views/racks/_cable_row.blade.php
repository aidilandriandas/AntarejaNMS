{{-- Satu baris kabel: $c (cables), $names (Cabling::names), $can --}}
@php([$ea, $eb] = \App\Services\Cabling::ends($c))
@php($na = $names[$ea[0] . ':' . $ea[1]] ?? null)
@php($nb = $names[$eb[0] . ':' . $eb[1]] ?? null)
<tr class="{{ $c->status === 'retired' ? 'is-off' : '' }}">
    <td class="name nowrap">{{ $c->label ?: '#' . $c->id }}<small>{{ \App\Services\Cabling::TYPES[$c->type] ?? $c->type }}{{ $c->color ? ', ' . $c->color : '' }}{{ $c->length_m ? ', ' . rtrim(rtrim(number_format((float) $c->length_m, 1, ',', '.'), '0'), ',') . ' m' : '' }}</small></td>
    <td class="name">@if($na)<a href="{{ $na->url }}">{{ $na->name }}</a>@else<span class="muted">dihapus</span>@endif<small class="mono">port {{ $c->a_port }}</small></td>
    <td class="name">@if($nb)<a href="{{ $nb->url }}">{{ $nb->name }}</a>@else<span class="muted">dihapus</span>@endif<small class="mono">port {{ $c->b_port }}</small></td>
    <td><span class="badge plain {{ ['connected' => 'ok', 'planned' => 'info', 'retired' => 'muted'][$c->status] ?? '' }}">{{ \App\Services\Cabling::STATUS[$c->status] ?? $c->status }}</span>@if($c->note)<small class="muted" style="display:block">{{ $c->note }}</small>@endif</td>
    <td class="right nowrap"><a class="btn sm" href="{{ route('cables.trace', $c->id) }}">Lacak</a>
        @if($can)<a class="btn sm" href="{{ route('cables.index', ['ubah' => $c->id]) }}" aria-label="Ubah kabel {{ $c->label ?: $c->id }}"><x-icon name="edit"/></a>
        <form method="post" action="{{ route('cables.destroy', $c->id) }}" class="inline-form" data-confirm="Hapus catatan kabel {{ $c->label ?: '#' . $c->id }}?">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus kabel {{ $c->label ?: $c->id }}"><x-icon name="trash"/></button></form>@endif</td>
</tr>
