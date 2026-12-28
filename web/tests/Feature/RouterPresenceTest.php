<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Services\RouterPresence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RouterPresenceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dhcp_digabung_dengan_arp(): void
    {
        $mt = Device::create(['name' => 'ROUTER 01', 'host' => '10.24.0.1', 'ipmap_enabled' => true, 'ipmap_kind' => 'mikrotik']);
        $now = now();
        $seen = fn ($ip, $kind, $status = null, $at = null, $mac = 'AA:BB:CC:00:00:01', $static = false) => DB::table('ip_seen')->insert([
            'reporter_id' => $mt->id, 'ip' => $ip, 'kind' => $kind, 'status' => $status, 'mac' => $mac, 'static' => $static, 'last_seen' => $at ?? $now, 'first_seen' => $at ?? $now]);
        $seen('10.24.10.4', 'dhcp', 'bound', null, '98:B0:8B:99:FF:76', true);
        $seen('10.24.10.4', 'arp');
        $seen('10.24.10.15', 'dhcp', 'waiting', null, 'A0:C1:C5:7A:52:FD', true);
        $seen('10.24.10.99', 'arp', null, null, '3C:3B:77:34:F1:7B');
        $seen('10.24.10.50', 'arp', null, $now->copy()->subHours(3));        // dulu di ARP, sekarang hilang
        $seen('10.24.10.51', 'dhcp', 'waiting', $now->copy()->subHours(3)); // lease sudah dihapus dari router

        $m = RouterPresence::map();
        $this->assertSame('online', $m['10.24.10.4']->state);
        $this->assertFalse($m['10.24.10.4']->nodhcp);
        $this->assertSame('waiting', $m['10.24.10.15']->state);
        $this->assertSame('online', $m['10.24.10.99']->state);
        $this->assertTrue($m['10.24.10.99']->nodhcp);
        $this->assertSame('off', $m['10.24.10.50']->state);
        $this->assertSame('off', $m['10.24.10.51']->state);
        $this->assertArrayNotHasKey('10.24.10.99', RouterPresence::map('10.24.10.0/28'));

        $sub = DB::table('subnets')->insertGetId(['cidr' => '10.24.10.0/24', 'name' => 'HP']);
        DB::table('ip_records')->insert(['ip' => '10.24.10.4', 'name' => 'SUKRON ADMIN HCGA BGE-HP', 'kind' => 'lain', 'mac' => '98:B0:8B:99:FF:76', 'source' => 'auto']);

        $this->actingAs($this->user('viewer'));
        $html = $this->get(route('ipam.show', $sub))->assertOk()->assertSee('Di router')->assertSee('10.24.10.15')->assertSee('Waiting')
            ->assertSee('tanpa lease DHCP')->getContent();
        $this->assertStringNotContainsString('tercatat 98:B0:8B:99:FF:76', $html); // MAC sama, beda huruf besar kecil saja

        $this->get(route('ipam.list', ['router' => 'waiting']))->assertOk()->assertSee('10.24.10.15')->assertDontSee('10.24.10.99');
        $this->get(route('ipam.list', ['router' => 'nodhcp']))->assertSee('10.24.10.99')->assertDontSee('10.24.10.4<');
        $this->get(route('ipam.seen', ['koneksi' => 'waiting']))->assertOk()->assertSee('10.24.10.15')->assertDontSee('10.24.10.99');
        $this->get(route('ipam.seen'))->assertSee('Tanpa lease DHCP')->assertSee('DHCP statis, bound', false);
    }
}
