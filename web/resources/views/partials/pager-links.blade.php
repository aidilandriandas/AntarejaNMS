{{-- Tampilan bawaan $paginator->links() di seluruh aplikasi: pakai pager ANTAREJA, bukan tampilan Tailwind bawaan Laravel. --}}
@include('partials.pager', ['p' => $paginator])
