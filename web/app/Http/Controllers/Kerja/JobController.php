<?php

namespace App\Http\Controllers\Kerja;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Job;
use App\Models\Site;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Daftar job: tambah, ubah, update progres, catatan, hapus. */
class JobController extends Controller
{
    public const TABS = ['aktif' => 'Aktif', 'pending' => 'Pending', 'progress' => 'Dikerjakan', 'waiting' => 'Menunggu', 'done' => 'Selesai', 'semua' => 'Semua'];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'aktif';
        $q = Job::query()->with('assignee:id,name', 'site:id,code', 'device:id,name');
        match ($tab) {
            'aktif' => $q->open(),
            'semua' => null,
            default => $q->where('status', $tab),
        };
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('title', 'ilike', "%{$s}%")->orWhere('description', 'ilike', "%{$s}%"));
        }
        if ($request->query('pic') === 'saya') {
            $q->where('assignee_id', $request->user()->id);
        } elseif ($pic = (int) $request->query('pic')) {
            $q->where('assignee_id', $pic);
        }
        if ($site = (int) $request->query('site')) {
            $q->where('site_id', $site);
        }
        if (array_key_exists((string) $request->query('prioritas'), Job::PRIORITIES)) {
            $q->where('priority', $request->query('prioritas'));
        }
        $tab === 'done' ? $q->orderByDesc('done_at') : $q->triage();

        return view('kerja.index', [
            'tab' => $tab,
            'jobs' => $q->paginate(30)->withQueryString(),
            'users' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
            'sites' => Site::orderBy('code')->get(['id', 'code']),
        ]);
    }

    public function create(Request $request)
    {
        $job = new Job(['status' => 'pending', 'priority' => 'normal', 'progress' => 0, 'assignee_id' => $request->user()->id]);
        if ($d = Device::find((int) $request->query('perangkat'))) {
            $job->device_id = $d->id;
            $job->site_id = $d->site_id;
        }

        return view('kerja.form', $this->formData($job));
    }

    public function store(Request $request)
    {
        $job = new Job($this->validated($request) + ['created_by' => $request->user()->id]);
        $this->stamp($job, null);
        $job->save();
        $job->notes()->create(['user_id' => $request->user()->id, 'kind' => 'status', 'body' => 'Job dibuat dengan status ' . $job->statusLabel() . '.']);
        Audit::log('created', "Job #{$job->id} \"{$job->title}\" dibuat");

        return redirect()->route('kerja.jobs.show', $job)->with('ok', 'Job dicatat.');
    }

    public function show(Job $job)
    {
        $job->load('notes.user:id,name', 'assignee:id,name', 'creator:id,name', 'site:id,code,name', 'device:id,name,host,status');

        return view('kerja.show', ['job' => $job]);
    }

    public function edit(Job $job)
    {
        return view('kerja.form', $this->formData($job));
    }

    public function update(Request $request, Job $job)
    {
        $old = ['status' => $job->status, 'progress' => $job->progress];
        $job->fill($this->validated($request));
        $this->stamp($job, $old['status']);
        $job->save();
        $this->logChange($job, $old, $request->user()->id, null);
        Audit::log('updated', "Job #{$job->id} \"{$job->title}\" diubah");

        return redirect()->route('kerja.jobs.show', $job)->with('ok', 'Perubahan job disimpan.');
    }

    /** Update cepat: status, persen progres, menunggu apa, dan catatan dalam satu kirim. */
    public function progress(Request $request, Job $job)
    {
        $d = $request->validate([
            'status' => ['required', Rule::in(array_keys(Job::STATUSES))],
            'progress' => ['nullable', 'integer', 'between:0,100'],
            'waiting_for' => ['nullable', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:4000'],
        ]);
        $old = ['status' => $job->status, 'progress' => $job->progress];
        $job->status = $d['status'];
        if (array_key_exists('progress', $d) && $d['progress'] !== null) {
            $job->progress = $d['progress'];
        }
        if ($request->has('waiting_for')) {
            $job->waiting_for = $d['waiting_for'] ?: null;
        }
        $this->stamp($job, $old['status']);
        $job->save();
        $changed = $this->logChange($job, $old, $request->user()->id, $d['note'] ?? null);
        if (! $changed) {
            return back()->with('ok', 'Tidak ada yang berubah.');
        }

        return back()->with('ok', $job->status !== $old['status'] ? "Job #{$job->id} sekarang {$job->statusLabel()}." : 'Progres job dicatat.');
    }

    public function destroy(Request $request, Job $job)
    {
        abort_unless($request->user()->can('admin') || $job->created_by === $request->user()->id, 403);
        $job->delete();
        Audit::log('deleted', "Job #{$job->id} \"{$job->title}\" dihapus");

        return redirect()->route('kerja.jobs.index')->with('ok', "Job \"{$job->title}\" dihapus.");
    }

    private function formData(Job $job): array
    {
        return ['job' => $job, 'users' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
            'sites' => Site::orderBy('code')->get(['id', 'code', 'name']),
            'devices' => Device::orderBy('name')->get(['id', 'name', 'host'])];
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(array_keys(Job::STATUSES))],
            'priority' => ['required', Rule::in(array_keys(Job::PRIORITIES))],
            'progress' => ['required', 'integer', 'between:0,100'],
            'waiting_for' => ['nullable', 'string', 'max:160'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'due_date' => ['nullable', 'date'],
        ], ['title.required' => 'Isi nama job.']);
        if ($d['status'] !== 'waiting') {
            $d['waiting_for'] = null;
        }

        return $d;
    }

    /** Waktu mulai dan selesai mengikuti status. */
    private function stamp(Job $job, ?string $oldStatus): void
    {
        if ($job->status === 'progress' && ! $job->started_at) {
            $job->started_at = now();
        }
        if ($job->status === 'done') {
            $job->progress = 100;
            if ($oldStatus !== 'done') {
                $job->done_at = now();
            }
        } else {
            $job->done_at = null;
        }
        if ($job->status !== 'waiting') {
            $job->waiting_for = null;
        }
    }

    /** Catat perubahan status/progres dan catatan ke riwayat. Kembali true bila ada yang dicatat. */
    private function logChange(Job $job, array $old, int $userId, ?string $note): bool
    {
        $parts = [];
        if ($old['status'] !== $job->status) {
            $parts[] = 'Status ' . (Job::STATUSES[$old['status']][0] ?? $old['status']) . ' menjadi ' . $job->statusLabel()
                . ($job->status === 'waiting' && $job->waiting_for ? " ({$job->waiting_for})" : '') . '.';
        }
        if ($old['progress'] !== $job->progress && ! ($job->status === 'done' && $old['status'] !== 'done')) {
            $parts[] = "Progres {$old['progress']}% menjadi {$job->progress}%.";
        }
        if ($parts) {
            $job->notes()->create(['user_id' => $userId, 'kind' => 'status', 'body' => implode(' ', $parts)]);
        }
        if ($note = trim((string) $note)) {
            $job->notes()->create(['user_id' => $userId, 'kind' => 'note', 'body' => $note]);
        }

        return $parts || $note;
    }
}
