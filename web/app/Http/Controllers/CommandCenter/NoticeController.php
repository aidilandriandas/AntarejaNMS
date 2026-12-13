<?php

namespace App\Http\Controllers\CommandCenter;

use App\Http\Controllers\Controller;
use App\Models\CcNotice;
use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Info operasional untuk Command Center: tambah, ubah, akhiri, hapus. */
class NoticeController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'lewat' ? 'lewat' : 'tayang';
        $q = CcNotice::with(['site', 'creator']);
        $q = $tab === 'tayang'
            ? $q->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->orderBy('starts_at')
            : $q->whereNotNull('ends_at')->where('ends_at', '<=', now())->orderByDesc('ends_at');

        return view('command-center.notices', ['notices' => $q->paginate(30)->withQueryString(), 'tab' => $tab]);
    }

    public function create(Request $request)
    {
        $kind = array_key_exists((string) $request->query('jenis'), CcNotice::KINDS) ? $request->query('jenis') : 'info';
        $n = new CcNotice(['kind' => $kind, 'level' => $kind === 'blasting' ? 'crit' : 'info', 'starts_at' => now()->startOfMinute()]);
        if ($kind === 'blasting') {
            $n->ends_at = now()->startOfMinute()->addMinutes(30);
        }

        return view('command-center.notice-form', ['n' => $n, 'sites' => Site::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $n = CcNotice::create($this->validated($request) + ['created_by' => $request->user()->id]);
        Audit::log('created', "Info Command Center \"{$n->kindLabel()}: {$n->title}\" ditambahkan");

        return redirect()->route('cc.notices.index')->with('ok', 'Info tampil di Command Center.');
    }

    public function edit(CcNotice $notice)
    {
        return view('command-center.notice-form', ['n' => $notice, 'sites' => Site::orderBy('code')->get()]);
    }

    public function update(Request $request, CcNotice $notice)
    {
        $notice->update($this->validated($request));
        Audit::log('updated', "Info Command Center \"{$notice->kindLabel()}: {$notice->title}\" diubah");

        return redirect()->route('cc.notices.index')->with('ok', 'Info disimpan.');
    }

    /** Selesaikan sekarang, mis. blasting sudah aman. Info tetap tersimpan di tab Sudah lewat. */
    public function finish(CcNotice $notice)
    {
        if ($notice->starts_at->gt(now())) {
            $notice->starts_at = now()->subMinute();
        }
        $notice->ends_at = now();
        $notice->save();
        Audit::log('updated', "Info Command Center \"{$notice->kindLabel()}: {$notice->title}\" diakhiri");

        return back()->with('ok', "{$notice->kindLabel()} \"{$notice->title}\" diakhiri dan hilang dari layar.");
    }

    public function destroy(CcNotice $notice)
    {
        $notice->delete();
        Audit::log('deleted', "Info Command Center \"{$notice->kindLabel()}: {$notice->title}\" dihapus");

        return redirect()->route('cc.notices.index')->with('ok', 'Info dihapus.');
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(CcNotice::KINDS))],
            'level' => ['required', Rule::in(array_keys(CcNotice::LEVELS))],
            'title' => ['required', 'string', 'max:160'],
            'detail' => ['nullable', 'string', 'max:2000'],
            'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ], ['ends_at.after' => 'Waktu selesai harus setelah waktu mulai.']);
        $d['starts_at'] = Carbon::parse($d['starts_at']);
        $d['ends_at'] = ! empty($d['ends_at']) ? Carbon::parse($d['ends_at']) : null;

        return $d;
    }
}
