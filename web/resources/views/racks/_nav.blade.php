<div class="page-head">
    <div><h1>Rak dan kabel</h1><p>Posisi perangkat di rak, patch panel, dan kabel port ke port. Jalur kabel bisa dilacak dari ujung ke ujung lewat patch panel.</p></div>
</div>
<nav class="tabs" aria-label="Bagian rak dan kabel">
    <a href="{{ route('racks.index') }}" class="{{ request()->routeIs('racks.*') ? 'on' : '' }}">Rak</a>
    <a href="{{ route('cables.index') }}" class="{{ request()->routeIs('cables.*') ? 'on' : '' }}">Kabel</a>
</nav>
