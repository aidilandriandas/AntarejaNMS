<?php

namespace App\Http\Controllers\Launcher;

use App\Http\Controllers\Controller;
use App\Models\WebLink;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kelola tombol web di Dashboard. Hanya alamat http dan https yang diterima. */
class WebLinkController extends Controller
{
    public function index()
    {
        return view('launcher.links', ['links' => WebLink::orderBy('sort')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('launcher.form', ['link' => new WebLink(['color' => 'blue', 'new_tab' => true, 'sort' => (int) WebLink::max('sort') + 10])]);
    }

    public function store(Request $request)
    {
        $link = WebLink::create($this->validated($request) + ['created_by' => $request->user()->id]);
        Audit::log('created', "Tombol web \"{$link->name}\" ({$link->url}) ditambahkan ke Dashboard");

        return redirect()->route('launcher')->with('ok', "Tombol {$link->name} ditambahkan.");
    }

    public function edit(WebLink $link)
    {
        return view('launcher.form', ['link' => $link]);
    }

    public function update(Request $request, WebLink $link)
    {
        $link->update($this->validated($request));
        Audit::log('updated', "Tombol web \"{$link->name}\" ({$link->url}) diubah");

        return redirect()->route('launcher.links.index')->with('ok', "Tombol {$link->name} disimpan.");
    }

    public function destroy(WebLink $link)
    {
        $link->delete();
        Audit::log('deleted', "Tombol web \"{$link->name}\" dihapus dari Dashboard");

        return redirect()->route('launcher.links.index')->with('ok', "Tombol {$link->name} dihapus.");
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:500', 'url:http,https'],
            'description' => ['nullable', 'string', 'max:200'],
            'color' => ['required', Rule::in(array_keys(WebLink::COLORS))],
            'sort' => ['nullable', 'integer', 'between:0,100000'],
        ], ['url.url' => 'Alamat harus diawali http:// atau https://, mis. https://grafana.tambang.local']);
        $d['sort'] = (int) ($d['sort'] ?? 0);
        $d['new_tab'] = $r->boolean('new_tab');

        return $d;
    }
}
