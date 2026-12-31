<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\IspLink;
use App\Models\Problem;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlobalViewTest extends TestCase
{
    use DatabaseTransactions;

    public function test_problem_ping_uptime_dan_grafik_isp(): void
    {
        $fg = Device::create(['name' => 'FORTIGATE', 'host' => '10.0.0.1']);
        $wan1 = Device::create(['name' => 'WAN METRO', 'host' => '8.8.8.8']);
        $wan2 = Device::create(['name' => 'WAN STARLINK', 'host' => '1.1.1.1']);
        $fg->forceFill(['status' => 'up', 'uptime_seconds' => 86400 * 9, 'last_snmp_at' => now()->subMinute()])->save();
        $wan1->forceFill(['status' => 'up', 'last_rtt_ms' => 40.87])->save();
        $wan2->forceFill(['status' => 'down'])->save();
        DB::table('interfaces')->insert([['device_id' => $fg->id, 'if_index' => 15, 'name' => 'port15', 'alias' => 'Metro Patria', 'oper_up' => true],
            ['device_id' => $fg->id, 'if_index' => 16, 'name' => 'port16', 'alias' => 'Starlink', 'oper_up' => true]]);
        IspLink::create(['name' => 'METRO PATRIA', 'device_id' => $fg->id, 'if_index' => 15, 'ping_device_id' => $wan1->id, 'bandwidth_mbps' => 50]);
        IspLink::create(['name' => 'STARLINK', 'device_id' => $fg->id, 'if_index' => 16, 'ping_device_id' => $wan2->id]);
        Problem::forceCreate(['device_id' => $wan2->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'WAN STARLINK down', 'started_at' => now()->subMinutes(5)]);

        $u = $this->user('viewer');
        $this->actingAs($u)->get(route('globalview'))->assertOk()->assertSee('Global view')->assertDontSee('Atur isi');
        $d = $this->getJson(route('globalview.data'))->assertOk()->json();
        $this->assertSame('WAN STARLINK down', $d['problems'][0]['title']);
        $this->assertSame('high', $d['problems'][0]['sev']);
        $this->assertSame(['WAN METRO', 'WAN STARLINK'], array_column($d['ping'], 'name')); // otomatis dari link ISP
        $this->assertSame(40.87, $d['ping'][0]['rtt']);
        $this->assertSame('down', $d['ping'][1]['state']);
        $this->assertSame([], $d['uptime']);

        $t = time() - time() % 60;
        Http::fake(['*query_range*' => fn ($req) => Http::response(['status' => 'success', 'data' => ['resultType' => 'matrix', 'result' => str_contains($req['query'], 'ping')
            ? [['metric' => ['device_id' => (string) $wan1->id], 'values' => [[$t - 120, '41.5']]]]
            : [['metric' => ['device_id' => (string) $fg->id, 'if_index' => '15'], 'values' => [[$t - 120, str_contains($req['query'], '_in_') ? '30000000' : '5000000']]],
                ['metric' => ['device_id' => (string) $fg->id, 'if_index' => '16'], 'values' => [[$t - 120, str_contains($req['query'], '_in_') ? '10000000' : '2000000']]],
                ['metric' => ['device_id' => (string) $fg->id, 'if_index' => '9'], 'values' => [[$t - 120, '99']]]]]])]);
        $g = $this->getJson(route('globalview.graphs', ['range' => '1h']))->assertOk()->json();
        $this->assertSame(['ISP METRO PATRIA', 'ISP STARLINK'], array_column($g['panels'], 'title'));
        $this->assertSame('FORTIGATE, port15 (Metro Patria)', $g['panels'][0]['port']);
        $this->assertEquals(50e6, $g['panels'][0]['cap']);
        $this->assertContains(30000000, array_filter($g['panels'][0]['in']));
        $this->assertContains(41.5, array_filter($g['panels'][0]['lat']));
        $this->assertContains(40000000, array_filter($g['total']['in'])); // 30 + 10 Mbps
        $this->assertSame(2, $g['total']['count']);

        // viewer tidak boleh mengatur
        $this->get(route('globalview.edit'))->assertForbidden();
        $this->put(route('globalview.update'), ['isp' => 0])->assertForbidden();
    }

    public function test_atur_isi(): void
    {
        $fg = Device::create(['name' => 'CRS TOWER', 'host' => '10.0.0.2']);
        $fg->forceFill(['status' => 'up', 'uptime_seconds' => 3600, 'last_snmp_at' => now()])->save();
        DB::table('interfaces')->insert(['device_id' => $fg->id, 'if_index' => 3, 'name' => 'sfp-sfpplus1', 'alias' => 'UPLINK BGE', 'oper_up' => true]);
        $this->actingAs($this->user('engineer'))->get(route('globalview.edit'))->assertOk()->assertSee('CRS TOWER, sfp-sfpplus1 (UPLINK BGE)');
        $this->put(route('globalview.update'), ['isp' => 0, 'ping' => [$fg->id], 'uptime' => [$fg->id],
            'ports' => [['port' => $fg->id . ':3', 'label' => 'UPLINK PIK ke BGE'], ['port' => '', 'label' => '']]])->assertRedirect(route('globalview'));
        $c = Setting::get('globalview');
        $this->assertSame([['d' => $fg->id, 'i' => 3, 'label' => 'UPLINK PIK ke BGE']], $c['ports']);
        $d = $this->getJson(route('globalview.data'))->json();
        $this->assertSame('CRS TOWER', $d['uptime'][0]['name']);
        $this->assertGreaterThanOrEqual(3600, $d['uptime'][0]['base']);
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['resultType' => 'matrix', 'result' => []]])]);
        $g = $this->getJson(route('globalview.graphs'))->json();
        $this->assertSame('UPLINK PIK ke BGE', $g['panels'][0]['title']);
        $this->assertNull($g['total']);
        $this->put(route('globalview.update'), ['ping' => [999999]])->assertSessionHasErrors('ping.0');
    }

    public function test_tambah_target_ping_gateway_isp(): void
    {
        $fg = Device::create(['name' => 'FORTIGATE', 'host' => '10.0.0.1', 'category' => 'firewall']);
        $old = Device::create(['name' => 'WAN LAMA', 'host' => '8.8.4.4']);
        IspLink::create(['name' => 'METRO', 'device_id' => $fg->id, 'ping_device_id' => $old->id]);
        $this->actingAs($this->user('engineer'))->get(route('globalview.edit'))->assertOk()
            ->assertSee('Tambah target ping baru')->assertSee('menampilkan otomatis dari link ISP: WAN LAMA')
            ->assertDontSee('<option value="' . $old->id . '" selected', false); // otomatis, tidak ikut tercentang
        $this->put(route('globalview.update'), ['isp' => 1, 'ping' => [$old->id], 'new' => [
            ['name' => 'GW ISP METRO', 'host' => '103.88.153.250', 'parent' => $fg->id],
            ['name' => '', 'host' => '', 'parent' => $fg->id],
        ]])->assertRedirect(route('globalview'));
        $gw = Device::where('host', '103.88.153.250')->firstOrFail();
        $this->assertSame('GW ISP METRO', $gw->name);
        $this->assertSame($fg->id, $gw->parent_id);
        $this->assertFalse((bool) $gw->snmp_enabled);
        $this->assertTrue($gw->ping_target);
        // tidak tampil di daftar Perangkat, kecuali diminta
        $row = 'href="' . route('devices.show', $gw) . '"';
        $this->get(route('devices.index'))->assertOk()->assertDontSee($row, false)->assertSee('Tampilkan juga 1 alamat dari Global view');
        $this->get(route('devices.index', ['target' => 1]))->assertSee($row, false);
        $this->assertSame([$old->id, $gw->id], Setting::get('globalview')['ping']);
        // host yang sudah ada dipakai ulang, tidak dobel
        $this->put(route('globalview.update'), ['isp' => 1, 'new' => [['name' => 'lagi', 'host' => '103.88.153.250']]]);
        $this->assertSame(1, Device::where('host', '103.88.153.250')->count());
        $this->put(route('globalview.update'), ['new' => [['name' => 'x', 'host' => 'bad host;rm']]])->assertSessionHasErrors('new.0.host');
    }

    public function test_ubin_ping_bisa_dikosongkan_dan_panel_disembunyikan(): void
    {
        $fg = \App\Models\Device::create(['name' => 'FG PIK', 'host' => '10.9.9.1']);
        $sw = \App\Models\Device::create(['name' => 'SW CTN PRODUKSI', 'host' => '10.9.9.2']);
        \App\Models\IspLink::create(['name' => 'WAN UJI', 'device_id' => $fg->id, 'if_index' => 1, 'ping_device_id' => $fg->id]);
        $this->actingAs($this->user('admin'));
        $this->put(route('globalview.update'), ['isp' => 1, 'ping_isp' => 1, 'ping' => [$sw->id]])->assertRedirect();
        $this->assertSame(['SW CTN PRODUKSI'], array_column($this->getJson(route('globalview.data'))->json('ping'), 'name'));
        $this->get(route('globalview.edit'))->assertOk()->assertSee('data-chips="ping"', false);

        // dihapus dari daftar: kembali ke ping WAN link ISP
        $this->put(route('globalview.update'), ['isp' => 1, 'ping_isp' => 1])->assertRedirect();
        $this->assertSame(['FG PIK'], array_column($this->getJson(route('globalview.data'))->json('ping'), 'name'));
        $this->get(route('globalview.edit'))->assertOk()->assertSee('menampilkan otomatis dari link ISP: FG PIK');

        // fallback dimatikan: tidak ada ubin ping sama sekali
        $this->put(route('globalview.update'), ['isp' => 1, 'ping_isp' => 0])->assertRedirect();
        $this->assertSame([], $this->getJson(route('globalview.data'))->json('ping'));
    }

    public function test_target_ping_bisa_dihapus_perangkat_biasa_tidak(): void
    {
        $gw = Device::create(['name' => 'GW UJI', 'host' => '103.1.1.1', 'ping_target' => true, 'snmp_enabled' => false, 'notes' => 'Target ping Global view']);
        $sw = Device::create(['name' => 'SW UJI', 'host' => '10.1.1.1']);
        $this->actingAs($this->user('admin'));
        $this->get(route('globalview.edit'))->assertSee('Target ping yang sudah dibuat')->assertSee('GW UJI');
        $this->put(route('globalview.update'), ['isp' => 1, 'ping' => [$gw->id, $sw->id], 'drop' => [$gw->id, $sw->id]])->assertRedirect();
        $this->assertNull(Device::find($gw->id));
        $this->assertNotNull(Device::find($sw->id));
        $this->assertSame([$sw->id], Setting::get('globalview')['ping']);
    }

    public function test_target_ping_dipilih_dari_tabel_target(): void
    {
        $gw = Device::create(['name' => 'GW GOOGLE', 'host' => '8.8.8.8', 'ping_target' => true, 'snmp_enabled' => false, 'notes' => 'Target ping Global view']);
        $sw = Device::create(['name' => 'SW UJI', 'host' => '10.1.1.1']);
        $this->actingAs($this->user('admin'));
        $html = $this->get(route('globalview.edit'))->assertOk()->assertSee('Tampil di ubin')
            ->assertSee('name="ping[]" value="' . $gw->id . '"', false)->getContent();
        preg_match('#<select class="input" id="ping".*?</select>#s', $html, $m);
        $this->assertStringNotContainsString('value="' . $gw->id . '"', $m[0]); // tidak dobel di daftar pilihan ping
        $this->assertStringContainsString('value="' . $sw->id . '"', $m[0]);
        $this->put(route('globalview.update'), ['isp' => 1, 'ping_isp' => 0, 'ping' => [$sw->id, $gw->id]])->assertRedirect();
        $this->assertSame(['SW UJI', 'GW GOOGLE'], array_column($this->getJson(route('globalview.data'))->json('ping'), 'name'));
        $this->get(route('globalview.edit'))->assertSee('name="ping[]" value="' . $gw->id . '" checked', false);
    }
}
