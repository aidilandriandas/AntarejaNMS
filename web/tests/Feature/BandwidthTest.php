<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Services\Bandwidth;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BandwidthTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rate_dan_cakupan(): void
    {
        $this->assertSame(['0', '2M', '512k', '1500k'], [Bandwidth::rate(0), Bandwidth::rate(2000), Bandwidth::rate(512), Bandwidth::rate(1500)]);
        $r = Bandwidth::ranges('10.24.50.0/24, 10.24.5.31');
        $this->assertTrue(Bandwidth::covers($r, '10.24.50.77'));
        $this->assertTrue(Bandwidth::covers($r, '10.24.50.128/25'));
        $this->assertTrue(Bandwidth::covers($r, '10.24.5.31'));
        $this->assertFalse(Bandwidth::covers($r, '10.24.5.32'));
        $this->assertFalse(Bandwidth::covers($r, '10.24.0.0/16'));
    }

    public function test_tombol_isi_login_router(): void
    {
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => []]])]);
        $r = Device::create(['name' => 'ROUTER BARU', 'host' => '10.24.0.9', 'category' => 'core']);
        $this->actingAs($this->user('engineer'));
        $this->get(route('bandwidth.index'))->assertSee('Isi login ROUTER BARU')->assertSee(route('devices.edit', ['device' => $r->id, 'buka' => 'ipmap']), false);
        $this->get(route('devices.edit', ['device' => $r->id, 'buka' => 'ipmap']))->assertOk()->assertSee('id="ipmap"  open', false);
    }

    public function test_halaman_saran_paket_dan_skrip(): void
    {
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => []]])]);
        $mt = Device::create(['name' => 'ROUTER CH13', 'host' => '10.24.0.1', 'category' => 'core', 'ipmap_enabled' => true, 'ipmap_kind' => 'mikrotik']);
        $wifi = DB::table('subnets')->insertGetId(['cidr' => '10.24.50.0/24', 'name' => 'WiFi tamu', 'role' => 'WiFi tamu', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('subnets')->insert(['cidr' => '10.24.60.0/24', 'name' => 'WiFi karyawan', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('router_queues')->insert(['reporter_id' => $mt->id, 'pos' => 0, 'name' => 'karyawan', 'target' => '10.24.60.0/24', 'max_down' => 50e6, 'max_up' => 20e6]);
        DB::table('router_queues')->insert(['reporter_id' => $mt->id, 'pos' => 1, 'name' => 'lama', 'target' => '10.24.70.0/24', 'disabled' => true]);
        DB::table('router_queues')->insert(['reporter_id' => $mt->id, 'pos' => 2, 'name' => 'BYPASS LOCAL', 'target' => '10.24.5.0/24', 'max_down' => 0, 'max_up' => 0]);
        DB::table('ip_records')->insert(['ip' => '10.24.5.31', 'name' => 'PC ADMIN', 'kind' => 'lain', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['10.24.5.31', 9e9], ['10.24.5.40', 1e9]] as [$ip, $b]) {
            DB::table('flow_stats')->insert(['bucket' => now()->subHour(), 'device_id' => $mt->id, 'if_index' => 1, 'dir' => 'i', 'src' => '8.8.8.8', 'dst' => $ip, 'proto' => 6, 'port' => 443, 'bytes' => $b, 'packets' => 1]);
        }

        $this->actingAs($this->user('engineer'));
        $res = $this->get(route('bandwidth.index'))->assertOk()->assertSee('PC ADMIN')->assertSee('karyawan')->assertSee('Buat paket');
        $titles = collect($res->viewData('advice'))->pluck(1)->implode(' | ');
        $this->assertStringContainsString('WiFi 10.24.50.0/24 (WiFi tamu) belum dibatasi', $titles);
        $this->assertStringNotContainsString('10.24.60.0/24', $titles); // sudah ada queue
        $this->assertStringContainsString('10.24.5.31 memakai 90% trafik', $titles);
        $this->assertStringContainsString('1 queue di router dalam keadaan nonaktif', $titles);
        $this->assertStringContainsString('kena ROUTER CH13: BYPASS LOCAL, tanpa batas', $res->getContent());

        $this->get(route('bandwidth.index', ['preset' => 'tamu', 'subnet' => $wifi]))->assertSee('value="WiFi tamu 10.24.50.0/24"', false);

        $this->post(route('bandwidth.store'), ['name' => 'X', 'mode' => 'shared', 'target' => 'bukan ip'])->assertSessionHasErrors('target');
        $this->post(route('bandwidth.store'), ['name' => 'X', 'mode' => 'shared', 'target' => '10.24.5.31'])->assertSessionHasErrors('total_down');
        $this->post(route('bandwidth.store'), ['name' => 'WiFi tamu', 'mode' => 'pcq', 'router_id' => $mt->id, 'subnet_id' => $wifi, 'total_down' => 40, 'total_up' => 20, 'user_down' => 2, 'user_up' => 1])->assertSessionHasNoErrors();
        $this->post(route('bandwidth.store'), ['name' => 'PC "admin"', 'mode' => 'shared', 'router_id' => $mt->id, 'target' => '10.24.5.31', 'total_down' => 10, 'total_up' => 2.5])->assertSessionHasNoErrors();
        $p = DB::table('bw_policies')->where('name', 'WiFi tamu')->first();
        $this->assertSame(['10.24.50.0/24', 40000, 2000], [$p->target, (int) $p->total_down, (int) $p->user_down]);

        $titles = collect($this->get(route('bandwidth.index'))->viewData('advice'))->pluck(1)->implode(' | ');
        $this->assertStringNotContainsString('belum dibatasi', $titles);
        $this->assertStringNotContainsString('10.24.5.31 memakai', $titles);

        $script = $this->get(route('bandwidth.script', $mt->id))->assertOk()->assertHeader('content-type', 'text/plain; charset=UTF-8')->getContent();
        $this->assertStringContainsString('add name=ant-wifi-tamu-down kind=pcq pcq-classifier=dst-address pcq-rate=2M', $script);
        $this->assertStringContainsString('add name=ant-wifi-tamu-up kind=pcq pcq-classifier=src-address pcq-rate=1M', $script);
        $this->assertStringContainsString('add name="ANT WiFi tamu" target=10.24.50.0/24 queue=ant-wifi-tamu-up/ant-wifi-tamu-down max-limit=20M/40M comment="ANTAREJA: WiFi tamu"', $script);
        $this->assertStringContainsString('add name="ANT PC admin" target=10.24.5.31 max-limit=2500k/10M comment="ANTAREJA: PC admin"', $script);
        $this->get(route('bandwidth.script', 0))->assertNotFound();

        $this->flushSession();
        $this->actingAs($this->user('viewer'))->get(route('bandwidth.index'))->assertOk()->assertDontSee('Buat paket batas')->assertDontSee('pcq-classifier');
        $this->get(route('bandwidth.script', $mt->id))->assertForbidden();
        $this->post(route('bandwidth.store'), [])->assertForbidden();
    }
}
