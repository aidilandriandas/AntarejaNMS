@php($P = \App\Services\RouterPresence::class)
@if($p)<span class="badge plain {{ $P::TONE[$p->state] }}" title="{{ $p->lease ? 'Lease DHCP ' . $p->lease : 'Tidak ada lease DHCP' }}{{ $p->arp ? ', ada di ARP' : '' }}">{{ $P::LABEL[$p->state] }}</span>@if($p->nodhcp)<small class="txt-warn" style="display:block" title="Klien memakai IP ini tanpa lease DHCP: IP diatur statis di perangkatnya, atau dari DHCP lain">tanpa lease DHCP</small>@elseif($p->dhcp && $p->static)<small class="muted" style="display:block">lease statis</small>@endif
@else<span class="muted">tidak terbaca</span>@endif
