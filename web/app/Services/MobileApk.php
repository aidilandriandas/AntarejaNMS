<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * APK aplikasi Android yang dibagikan dari web. Ada dua sumber: APK bawaan (hasil build GitHub Actions yang ikut
 * masuk image web) dan APK yang diunggah admin. Yang dipakai adalah yang versinya lebih baru.
 */
class MobileApk
{
    /** @return object{version:string,size:int,sha256:string,at:?string,source:string}|null */
    public static function current(): ?object
    {
        $bundled = self::bundled();
        $up = DB::table('mobile_apk')->first(['version', 'size', 'sha256', 'uploaded_at']);
        $uploaded = $up ? (object) ['version' => $up->version, 'size' => (int) $up->size, 'sha256' => $up->sha256, 'at' => $up->uploaded_at, 'source' => 'unggahan'] : null;
        if ($bundled && $uploaded) {
            return version_compare($uploaded->version, $bundled->version, '>') ? $uploaded : $bundled;
        }

        return $bundled ?? $uploaded;
    }

    public static function bytes(object $apk): string
    {
        if ($apk->source === 'bawaan') {
            return (string) file_get_contents(self::dir() . '/antareja.apk');
        }
        $b = DB::selectOne("SELECT encode(data, 'base64') AS b FROM mobile_apk WHERE id = 1")->b;

        return base64_decode(str_replace(["\n", "\r"], '', $b));
    }

    private static function bundled(): ?object
    {
        $dir = self::dir();
        $meta = @json_decode((string) @file_get_contents($dir . '/antareja.json'), true);
        if (! is_array($meta) || ! is_file($dir . '/antareja.apk') || ! preg_match('/^\d+(\.\d+){1,3}$/', (string) ($meta['version'] ?? ''))) {
            return null;
        }

        return (object) [
            'version' => $meta['version'], 'size' => (int) filesize($dir . '/antareja.apk'),
            'sha256' => (string) ($meta['sha256'] ?? hash_file('sha256', $dir . '/antareja.apk')),
            'at' => $meta['built_at'] ?? null, 'source' => 'bawaan',
        ];
    }

    private static function dir(): string
    {
        return rtrim((string) config('antareja.android_dir'), '/');
    }
}
