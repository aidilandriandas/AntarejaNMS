<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IpamRouterSubnetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_subnet_dari_router_bisa_dicatat(): void
    {
        $site = DB::table('sites')->insertGetId(['code' => 'QS', 'name' => 'QA site']);
        $mt = Device::create(['name' => 'ROUTER QA', 'host' => '10.24.0.1', 'site_id' => $site, 'ipmap_enabled' => true, 'ipmap_kind' => 'mikrotik']);
        $vid = DB::table('vlans')->insertGetId(['vid' => 29, 'name' => 'CCTV']);
        DB::table('router_networks')->insert([
            ['reporter_id' => $mt->id, 'cidr' => '10.24.29.0/24', 'gateway' => '10.24.29.1', 'iface' => 'vlan29', 'vlan' => 29, 'comment' => 'CCTV PIT', 'dynamic' => false, 'disabled' => false],
            ['reporter_id' => $mt->id, 'cidr' => '100.64.1.8/30', 'gateway' => '100.64.1.10', 'iface' => 'ether1', 'vlan' => null, 'comment' => null, 'dynamic' => true, 'disabled' => false],
            ['reporter_id' => $mt->id, 'cidr' => '10.24.5.0/24', 'gateway' => '10.24.5.1', 'iface' => 'vlan5', 'vlan' => null, 'comment' => null, 'dynamic' => false, 'disabled' => false],
        ]);
        DB::table('subnets')->insert(['cidr' => '10.24.5.0/24', 'name' => 'Office']);

        $this->actingAs($this->user('viewer'));
        $this->get(route('ipam.index'))->assertOk()->assertSee('Subnet terbaca di router')->assertSee('CCTV PIT')->assertDontSee('Catat yang dicentang')
            ->assertDontSee('vlan5');
        $this->post(route('ipam.fromRouter'), ['cidrs' => ['10.24.29.0/24']])->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->user('engineer'));
        $html = $this->get(route('ipam.index'))->assertSee('Catat yang dicentang')->getContent();
        $this->assertMatchesRegularExpression('/value="10\.24\.29\.0\/24"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="100\.64\.1\.8\/30"[^>]*checked/', $html);

        $this->post(route('ipam.fromRouter'), [])->assertSessionHasErrors('cidrs');
        $this->post(route('ipam.fromRouter'), ['cidrs' => ['10.24.29.0/24', '10.99.0.0/24']])->assertRedirect(route('ipam.index'));
        $s = DB::table('subnets')->where('cidr', '10.24.29.0/24')->first();
        $this->assertSame(['CCTV PIT', 29, $vid, 'CCTV', 'vlan29', $site, 'auto'], [$s->name, $s->vlan, $s->vlan_id, $s->vlan_name, $s->iface, $s->site_id, $s->source]);
        $this->assertSame('10.24.29.1', DB::table('subnets')->where('cidr', '10.24.29.0/24')->value(DB::raw('host(gateway)')));
        $this->assertFalse(DB::table('subnets')->where('cidr', '10.99.0.0/24')->exists());
        $this->get(route('ipam.index'))->assertDontSee('CCTV PIT</td>', false)->assertSee('100.64.1.8/30');
    }
}
