<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IpamSeenTest extends TestCase
{
    use DatabaseTransactions;

    private function router(): Device
    {
        $r = Device::create(['name' => 'ROUTER 01', 'host' => '10.24.19.1', 'ipmap_enabled' => true, 'ipmap_kind' => 'mikrotik']);
        $r->forceFill(['ipmap_at' => now(), 'ipmap_ok' => true, 'ipmap_count' => 3])->save();
        DB::table('ip_seen')->insert([
            ['reporter_id' => $r->id, 'ip' => '10.24.19.50', 'kind' => 'dhcp', 'mac' => 'AA:BB:CC:00:11:22', 'hostname' => 'LAPTOP-ICT', 'comment' => null, 'iface' => 'dhcp-lan', 'static' => false],
            ['reporter_id' => $r->id, 'ip' => '10.24.19.51', 'kind' => 'dhcp', 'mac' => 'AA:BB:CC:00:11:23', 'hostname' => 'HIK', 'comment' => 'CCTV GERBANG', 'iface' => 'dhcp-lan', 'static' => true],
            ['reporter_id' => $r->id, 'ip' => '10.24.19.52', 'kind' => 'arp', 'mac' => 'AA:BB:CC:00:11:24', 'hostname' => null, 'comment' => null, 'iface' => 'bridge', 'static' => false],
            ['reporter_id' => $r->id, 'ip' => '10.24.19.51', 'kind' => 'arp', 'mac' => 'AA:BB:CC:00:11:23', 'hostname' => null, 'comment' => null, 'iface' => 'bridge', 'static' => false],
        ]);

        return $r;
    }

    public function test_daftar_dari_router_dan_pantau(): void
    {
        $r = $this->router();
        Device::create(['name' => 'LAPTOP SUDAH ADA', 'host' => '10.24.19.50']);
        $res = $this->actingAs($this->user('viewer'))->get(route('ipam.seen'))->assertOk()
            ->assertSee('ROUTER 01')->assertSee('CCTV GERBANG')->assertSee('LAPTOP SUDAH ADA')->assertSee('10.24.19.52')->assertDontSee('Pantau yang dicentang');
        $this->assertSame(['total' => 3, 'new' => 2, 'named' => 2], $res->viewData('stats'));
        $this->get(route('ipam.seen', ['status' => 'baru', 'q' => 'gerbang']))->assertSee('10.24.19.51')->assertDontSee('10.24.19.52');
        $this->post(route('ipam.seen.monitor'), ['ips' => ['10.24.19.51']])->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->user('engineer'))->get(route('ipam.seen'))->assertSee('Pantau yang dicentang');
        $this->post(route('ipam.seen.monitor'), ['ips' => ['10.24.19.51', '10.24.19.50'], 'names' => ['10.24.19.51' => 'CCTV GERBANG UTAMA'], 'category' => 'cctv'])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '1 alamat') && str_contains($s, '1 sudah terdaftar'));
        $d = Device::where('host', '10.24.19.51')->firstOrFail();
        $this->assertSame(['CCTV GERBANG UTAMA', 'cctv', false, true], [$d->name, $d->category, (bool) $d->snmp_enabled, (bool) $d->ping_enabled]);

        $this->post(route('ipam.seen.refresh'))->assertRedirect();
        $this->assertTrue((bool) $r->fresh()->ipmap_requested);
    }

    public function test_form_perangkat_mapping_ip(): void
    {
        $u = $this->user('engineer');
        $base = ['name' => 'FORTIGATE', 'host' => '10.24.0.1', 'category' => 'firewall', 'ping_enabled' => 1, 'snmp_version' => '2c', 'snmp_port' => 161];
        $this->actingAs($u)->post(route('devices.store'), $base + ['ipmap_kind' => 'fortigate'])->assertSessionHasErrors('ipmap_token');
        $this->post(route('devices.store'), $base + ['ipmap_kind' => 'fortigate', 'ipmap_token' => 'tok-rahasia', 'ipmap_port' => 8443])->assertRedirect();
        $d = Device::where('host', '10.24.0.1')->firstOrFail();
        $this->assertTrue($d->ipmap_enabled);
        $this->assertSame(8443, (int) $d->ipmap_port);
        $this->assertSame('tok-rahasia', Crypt::decryptString($d->ipmap_token_enc));
        $this->assertArrayNotHasKey('ipmap_token_enc', $d->toArray());
        $this->get(route('devices.edit', $d))->assertOk()->assertSee('Mapping IP otomatis')->assertDontSee('tok-rahasia');

        $this->post(route('devices.store'), ['name' => 'MT', 'host' => '10.24.19.1', 'category' => 'core', 'ping_enabled' => 1, 'snmp_version' => '2c', 'snmp_port' => 161, 'ipmap_kind' => 'mikrotik'])
            ->assertSessionHasErrors('ssh_user');
        $this->post(route('devices.store'), ['name' => 'MT', 'host' => '10.24.19.1', 'category' => 'core', 'ping_enabled' => 1, 'snmp_version' => '2c', 'snmp_port' => 161,
            'ipmap_kind' => 'mikrotik', 'ssh_user' => 'nms-read', 'ssh_password' => 'pw-baca'])->assertRedirect();
        $m = Device::where('host', '10.24.19.1')->firstOrFail();
        $this->assertSame(['mikrotik', null, true], [$m->ipmap_kind, $m->cfg_type, (bool) $m->ipmap_requested]);
    }
}
