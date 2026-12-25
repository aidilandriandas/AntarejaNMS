<?php

namespace App\Http\Controllers;

use App\Models\Problem;
use App\Models\Site;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Riwayat down: tiap kali perangkat down, kapan mulai, kapan UP lagi, dan berapa lama.
 * Sumbernya problem jenis "down" (dibuka saat ping gagal, selesai saat perangkat menjawab lagi).
 */
class DownHistoryController extends Controller
{
    private function query(Request $request): array
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'site' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:down,up'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $to = isset($f['sampai']) ? CarbonImmutable::parse($f['sampai'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = isset($f['dari']) ? CarbonImmutable::parse($f['dari'])->startOfDay() : $to->subDays(6)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }
        if ($from->lt($to->subDays(366))) {
            $from = $to->subDays(366)->startOfDay();
        }

        // Down yang terjadi dalam rentang: mulai sebelum akhir rentang dan (masih down atau UP setelah awal rentang)
        $q = Problem::query()->with('device.site')->where('kind', 'down')
            ->where('started_at', '<=', $to)
            ->where(fn (Builder $q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $from))
            ->when($f['site'] ?? null, fn ($q, $s) => $q->whereHas('device', fn ($d) => $d->where('site_id', $s)))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->whereHas('device', fn ($d) => $d->search($t)))
            ->when(($f['status'] ?? null) === 'down', fn ($q) => $q->whereNull('resolved_at'))
            ->when(($f['status'] ?? null) === 'up', fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderByRaw('resolved_at IS NOT NULL')->orderByDesc('started_at');

        return [$q, $f, $from, $to];
    }

    public function index(Request $request)
    {
        [$q, $f, $from, $to] = $this->query($request);
        $all = (clone $q)->reorder()->get(['id', 'device_id', 'started_at', 'resolved_at']);
        $now = now();
        $total = $all->sum(fn ($p) => (int) $p->started_at->diffInSeconds($p->resolved_at ?? $now, true));

        return view('problems.downs', [
            'rows' => $q->paginate(50)->withQueryString(),
            'f' => $f, 'from' => $from, 'to' => $to,
            'sites' => Site::orderBy('code')->get(),
            'openCount' => Problem::open()->count(),
            'stats' => [
                'events' => $all->count(),
                'devices' => $all->pluck('device_id')->unique()->count(),
                'still' => $all->whereNull('resolved_at')->count(),
                'total' => $total ? Fmt::duration($total) : '0',
                'longest' => $all->count() ? Fmt::duration((int) $all->max(fn ($p) => $p->started_at->diffInSeconds($p->resolved_at ?? $now, true))) : '0',
            ],
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$q, , $from, $to] = $this->query($request);
        $rows = $q->limit(20000)->get();
        $name = 'riwayat-down-' . $from->format('Y-m-d') . '-sd-' . $to->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Perangkat', 'Host', 'Site', 'Down', 'UP', 'Lama down', 'Lama down (menit)', 'Keterangan'], ';');
            foreach ($rows as $p) {
                $sec = (int) $p->started_at->diffInSeconds($p->resolved_at ?? now(), true);
                fputcsv($o, [$p->device?->name, $p->device?->host, $p->device?->site?->code, $p->started_at->format('d/m/Y H:i:s'),
                    $p->resolved_at ? $p->resolved_at->format('d/m/Y H:i:s') : 'masih down', Fmt::duration($sec),
                    number_format($sec / 60, 1, ',', ''), $p->suppressed ? $p->suppressed_note : ''], ';');
            }
            fclose($o);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
