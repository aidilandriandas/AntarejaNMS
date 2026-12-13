<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tombol ke web lain di halaman Dashboard. */
class WebLink extends Model
{
    protected $table = 'web_links';

    /** Warna tombol: kunci => label. Kelas CSS: app-tile.c-<kunci>. */
    public const COLORS = ['blue' => 'Biru', 'green' => 'Hijau', 'amber' => 'Kuning', 'red' => 'Merah', 'purple' => 'Ungu', 'slate' => 'Abu'];

    protected $fillable = ['name', 'url', 'description', 'color', 'sort', 'new_tab', 'created_by'];

    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'sort' => 'integer'];
    }

    public function host(): string
    {
        $h = parse_url($this->url, PHP_URL_HOST) ?: $this->url;
        $port = parse_url($this->url, PHP_URL_PORT);

        return preg_replace('/^www\./', '', $h) . ($port ? ":{$port}" : '');
    }

    /** Dua huruf untuk ikon tombol, mis. "Grafana Tambang" jadi "GT". */
    public function initials(): string
    {
        $words = preg_split('/[\s\-_.]+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $a = mb_substr($words[0], 0, 1);
        $b = isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1);

        return mb_strtoupper($a . $b);
    }
}
