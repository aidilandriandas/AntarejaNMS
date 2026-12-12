<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Halaman Grafik trafik: kartu per perangkat SNMP, data dijumlahkan dari port fisik saja. */
class GraphTest extends TestCase
{
    use DatabaseTransactions;

    public function test_grid_grafik_dan_jumlah_port_fisik(): void
    {
        $dev = DB::table('devices')->insertGetId(['name' => 'Core Grafik', 'host' => '10.4.0.1', 'category' => 'core', 'snmp_enabled' => true]);
        $noSnmp = DB::table('devices')->insertGetId(['name' => 'Ping Saja', 'host' => '10.4.0.2', 'category' => 'ptp']);
        DB::table('interfaces')->insert([
            ['device_id' => $dev, 'if_index' => 1, 'name' => 'ether1', 'if_type' => 6],
            ['device_id' => $dev, 'if_index' => 2, 'name' => 'ether2', 'if_type' => 6],
            ['device_id' => $dev, 'if_index' => 9, 'name' => 'bridge1', 'if_type' => 209],
        ]);
        $t = time() - time() % 90; // langkah 6 jam = 90 detik
        $series = fn ($if, $v) => ['metric' => ['device_id' => (string) $dev, 'if_index' => (string) $if], 'values' => [[$t - 360, (string) $v]]];
        Http::fake(['*query_range*' => Http::response(['status' => 'success', 'data' => ['result' => [$series(1, 1000), $series(2, 500), $series(9, 1500)]]])]);

        $v = $this->user('viewer');
        $this->actingAs($v)->get('/grafik')->assertOk()->assertSee('Grafik trafik')->assertSee('Core Grafik')->assertDontSee('Ping Saja')
            ->assertSee('data-graph="' . $dev . '"', false);
        $this->actingAs($v)->get('/grafik?q=tidakada')->assertOk()->assertSee('Tidak ada perangkat yang cocok');

        $j = $this->actingAs($v)->getJson("/grafik/data?range=6h&ids={$dev},{$noSnmp},999999")->assertOk()->json();
        $this->assertNotEmpty($j['t']);
        $vals = array_values(array_filter($j['devices'][$dev]['in'], fn ($x) => $x !== null));
        $this->assertEquals([1500], $vals); // ether1 + ether2, bridge tidak dihitung
        $this->assertArrayNotHasKey('999999', $j['devices']);
    }
}
