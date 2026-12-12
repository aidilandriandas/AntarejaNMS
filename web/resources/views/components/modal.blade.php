@props(['id', 'title', 'open' => false, 'close' => null, 'width' => '600px'])
{{-- Popup form. Dibuka tombol [data-modal-open="id"] lewat app.js; tanpa JS, tombolnya tautan yang membuka halaman dengan popup terbuka. --}}
<div class="modal" id="{{ $id }}" data-modal role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-t" @unless($open) hidden @endunless>
    <div class="modal-box modal-form" style="width:min({{ $width }}, 96vw)">
        <div class="modal-hd"><h2 id="{{ $id }}-t">{{ $title }}</h2>
            <a class="btn sm" href="{{ $open && $close ? $close : '#' }}" data-modal-close aria-label="Tutup"><x-icon name="x"/></a></div>
        <div class="modal-bd">{{ $slot }}</div>
    </div>
</div>
