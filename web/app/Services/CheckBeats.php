<?php

namespace App\Services;

use App\Models\ServiceCheck;
use Illuminate\Support\Collection;

/**
 * Riwayat cek layanan dari VictoriaMetrics (antareja_check_up 0/1 dan antareja_check_ms per putaran):
 * bar detak per cek, persen uptime, dan rata-rata waktu respons.
 */
class CheckBeats
{
    public function __construct(private Metrics $metrics) {}

    /**
     * N detak terakhir per cek, satu detak = satu interval cek.
     *
     * @param  Collection<int, ServiceCheck>  $checks
     * @return array<int, list<array{t:int, s:?string, ms:?float}>> s: up, slow, down, atau null (tidak ada data)
     */
    public function beats(Collection $checks, int $n): array
    {
        $out = [];
        $end = time();
        foreach ($checks->groupBy('interval_s') as $interval => $group) {
            $interval = max(30, (int) $interval);
            $end0 = $end - $end % $interval;
            $start = $end0 - ($n - 1) * $interval;
            $sel = 'check_id=~"' . $group->pluck('id')->implode('|') . '"';
            $win = $interval . 's';
            $up = $this->byCheck($this->metrics->matrix("min_over_time(antareja_check_up{{$sel}}[{$win}])", $start, $end0, $interval));
            $ms = $this->byCheck($this->metrics->matrix("max_over_time(antareja_check_ms{{$sel}}[{$win}])", $start, $end0, $interval));
            foreach ($group as $c) {
                $row = [];
                for ($t = $start; $t <= $end0; $t += $interval) {
                    $u = $up[$c->id][$t] ?? null;
                    $m = $ms[$c->id][$t] ?? null;
                    $s = $u === null ? null : ($u < 1 ? 'down' : ($c->slow_ms && $m !== null && $m > $c->slow_ms ? 'slow' : 'up'));
                    $row[] = ['t' => $t, 's' => $s, 'ms' => $m === null ? null : round($m, 1)];
                }
                $out[$c->id] = $row;
            }
        }

        return $out;
    }

    /** Persen uptime per cek dalam jendela waktu, mis. "24h" atau "30d". @return array<int, float> */
    public function uptime(Collection $ids, string $window): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $v = $this->metrics->instant('avg_over_time(antareja_check_up{check_id=~"' . $ids->implode('|') . "\"}[{$window}]) * 100", 'check_id');

        return collect($v)->mapWithKeys(fn ($x, $k) => [(int) $k => round($x, 2)])->all();
    }

    /** Rata-rata waktu respons (ms) per cek dalam jendela waktu. @return array<int, float> */
    public function avgMs(Collection $ids, string $window): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $v = $this->metrics->instant('avg_over_time(antareja_check_ms{check_id=~"' . $ids->implode('|') . "\"}[{$window}])", 'check_id');

        return collect($v)->mapWithKeys(fn ($x, $k) => [(int) $k => round($x, 1)])->all();
    }

    private function byCheck(array $matrix): array
    {
        $out = [];
        foreach ($matrix as [$labels, $vals]) {
            $out[(int) ($labels['check_id'] ?? 0)] = $vals;
        }

        return $out;
    }
}
