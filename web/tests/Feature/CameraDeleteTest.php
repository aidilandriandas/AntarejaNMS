<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CameraDeleteTest extends TestCase
{
    use DatabaseTransactions;

    private function cam(string $name, string $host, ?int $dev = null): int
    {
        return DB::table('cameras')->insertGetId(['name' => $name, 'host' => $host, 'device_id' => $dev]);
    }

    public function test_hapus_perangkat_ikut_hapus_kameranya(): void
    {
        $nvr = DB::table('devices')->insertGetId(['name' => 'nvr-hapus', 'host' => '10.77.0.1', 'category' => 'cctv']);
        $ip = DB::table('devices')->insertGetId(['name' => 'cam-hapus', 'host' => '10.77.0.2', 'category' => 'cctv']);
        $keep = DB::table('devices')->insertGetId(['name' => 'cam-tetap', 'host' => '10.77.0.3', 'category' => 'cctv']);
        $ch1 = $this->cam('NVR kanal 1', '10.77.0.1', $nvr);
        $ch2 = $this->cam('NVR kanal 2', '10.77.0.1', $nvr);
        $sameHost = $this->cam('Kamera tanpa tautan', '10.77.0.2');   // host sama, belum ditautkan
        $other = $this->cam('Kamera lain', '10.77.0.3', $keep);

        $admin = $this->user('admin');
        $this->actingAs($admin)->delete("/perangkat/{$nvr}")->assertSessionHas('ok', fn ($m) => str_contains($m, '2 kamera CCTV'));
        $this->assertSame(0, DB::table('cameras')->whereIn('id', [$ch1, $ch2])->count());

        $this->flushSession();
        $this->actingAs($this->user('engineer'))->post('/perangkat/massal', ['ids' => [$ip], 'action' => 'delete', 'confirm' => 'HAPUS'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '1 kamera CCTV'));
        $this->assertFalse(DB::table('cameras')->where('id', $sameHost)->exists());
        $this->assertTrue(DB::table('cameras')->where('id', $other)->exists());
    }

    public function test_kelola_kamera_hapus_banyak(): void
    {
        $a = $this->cam('Yatim A', '10.78.0.1');
        $b = $this->cam('Yatim B', '10.78.0.2');
        $c = $this->cam('Tetap C', '10.78.0.3');
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/cctv/kelola')->assertOk()->assertSee('Tanpa perangkat')->assertSee('kamera tidak terhubung ke perangkat mana pun');
        $this->post('/cctv/kamera-hapus', ['ids' => [$a, $b]])->assertSessionHas('ok', '2 kamera dihapus.');
        $this->assertSame([$c], DB::table('cameras')->whereIn('id', [$a, $b, $c])->pluck('id')->all());
        $this->actingAs($this->user('viewer'))->post('/cctv/kamera-hapus', ['ids' => [$c]]);
        $this->assertTrue(DB::table('cameras')->where('id', $c)->exists());   // viewer tidak boleh menghapus
    }
}
