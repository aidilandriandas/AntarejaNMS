<div class="page-head">
    <div><h1>IPAM</h1><p>Catatan IP per subnet dan peruntukan, dibandingkan dengan yang benar-benar terlihat di jaringan. Isi otomatis dari DHCP dan ARP router, dari web, atau impor Excel mapping IP.</p></div>
    <form action="{{ route('ipam.search') }}" class="actions" role="search">
        <input class="input" name="q" value="{{ $q ?? '' }}" placeholder="Cari IP atau MAC, di port mana" style="width:280px" aria-label="Cari IP atau MAC">
        <button class="btn"><x-icon name="search"/>Cari</button>
    </form>
</div>
<nav class="tabs" aria-label="Bagian IPAM">
    <a href="{{ route('ipam.index') }}" class="{{ request()->routeIs('ipam.index', 'ipam.show') ? 'on' : '' }}">Subnet</a>
    <a href="{{ route('ipam.list') }}" class="{{ request()->routeIs('ipam.list') ? 'on' : '' }}">Daftar IP</a>
    <a href="{{ route('ipam.vlans') }}" class="{{ request()->routeIs('ipam.vlans') ? 'on' : '' }}">VLAN</a>
    <a href="{{ route('ipam.seen') }}" class="{{ request()->routeIs('ipam.seen') ? 'on' : '' }}">Dari router</a>
    <a href="{{ route('ipam.search') }}" class="{{ request()->routeIs('ipam.search') ? 'on' : '' }}">Lacak IP / MAC</a>
    @can('manage-devices')<a href="{{ route('ipam.import') }}" class="{{ request()->routeIs('ipam.import') ? 'on' : '' }}">Impor Excel</a>@endcan
</nav>
