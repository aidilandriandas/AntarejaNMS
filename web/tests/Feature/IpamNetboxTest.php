<?php

namespace Tests\Feature;

use App\Http\Controllers\IpamController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IpamNetboxTest extends TestCase
{
    use DatabaseTransactions;

    private function subnet(string $cidr, array $x = []): int
    {
        return DB::table('subnets')->insertGetId(['cidr' => $cidr, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()] + $x);
    }

    public function test_pohon_dan_blok_kosong(): void
    {
        $root = $this->subnet('10.24.0.0/16', ['status' => 'container', 'name' => 'Site CH 13']);
        $this->subnet('10.24.0.0/24', ['name' => 'Mgmt']);
        $this->subnet('10.24.1.0/24', ['name' => 'CCTV', 'role' => 'CCTV']);
        $this->subnet('10.24.1.128/25', ['name' => 'CCTV Pit']);
        $this->subnet('10.24.3.0/24');
        $tree = collect(IpamController::tree(DB::select('SELECT id, cidr::text AS cidr FROM subnets')))->keyBy('cidr');
        $this->assertSame([0, 1, 1, 2, 1], [$tree['10.24.0.0/16']->depth, $tree['10.24.0.0/24']->depth, $tree['10.24.1.0/24']->depth, $tree['10.24.1.128/25']->depth, $tree['10.24.3.0/24']->depth]);
        $this->assertSame(3, $tree['10.24.0.0/16']->children);
        $this->assertSame(768, $tree['10.24.0.0/16']->child_cover);

        $this->assertSame(['10.24.2.0/24', '10.24.4.0/24'], IpamController::freeBlocks('10.24.0.0/16', 24, 2));
        $this->assertSame(['10.24.4.0/22'], IpamController::freeBlocks('10.24.0.0/16', 22, 1));

        $u = $this->user('engineer');
        $this->actingAs($u)->get(route('ipam.index'))->assertOk()->assertSee('3 subnet anak')->assertSee('terbagi');
        $this->get(route('ipam.index', ['peran' => 'CCTV']))->assertSee('10.24.1.0/24')->assertDontSee('10.24.3.0/24');
        $this->get(route('ipam.show', [$root, 'ukuran' => 24]))->assertOk()->assertSee('Subnet anak')->assertSee('10.24.2.0/24')->assertDontSee('Peta alamat');
        $this->get(route('ipam.show', DB::table('subnets')->where('cidr', '10.24.1.128/25')->value('id')))->assertOk()->assertSee('10.24.1.0/24');
    }

    public function test_ambil_ip_berikutnya(): void
    {
        $id = $this->subnet('10.30.5.0/29', ['gateway' => '10.30.5.1']);
        DB::table('ip_records')->insert(['ip' => '10.30.5.2', 'name' => 'ada', 'kind' => 'lain', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $r = DB::table('devices')->insertGetId(['name' => 'R', 'host' => '10.30.5.9', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('arp_entries')->insert(['reporter_id' => $r, 'if_index' => 1, 'ip' => '10.30.5.3', 'mac' => 'AA:BB:CC:DD:EE:FF']);
        $this->actingAs($this->user('engineer'));
        $this->post(route('ipam.next', $id), ['name' => 'CCTV BARU', 'kind' => 'kamera'])->assertSessionHas('ok', fn ($m) => str_contains($m, '10.30.5.4'));
        $rec = DB::table('ip_records')->where('ip', '10.30.5.4')->first();
        $this->assertSame(['CCTV BARU', 'reserved', 'kamera'], [$rec->name, $rec->status, $rec->kind]);
        $this->post(route('ipam.next', $id), ['name' => 'B', 'kind' => 'lain']);
        $this->post(route('ipam.next', $id), ['name' => 'C', 'kind' => 'lain']);
        $this->post(route('ipam.next', $id), ['name' => 'D', 'kind' => 'lain'])->assertSessionHasErrors('name'); // .5 .6 terpakai, .7 broadcast
        $this->assertSame(['10.30.5.5', '10.30.5.6'], DB::table('ip_records')->whereIn('name', ['B', 'C'])->orderBy('ip')->selectRaw('host(ip) AS h')->pluck('h')->all());

        $c = $this->subnet('10.31.0.0/16', ['status' => 'container']);
        $this->post(route('ipam.next', $c), ['name' => 'X', 'kind' => 'lain'])->assertSessionHasErrors('name');
        $this->flushSession();
        $this->actingAs($this->user('viewer'))->post(route('ipam.next', $id), ['name' => 'X', 'kind' => 'lain'])->assertForbidden();
    }

    public function test_subnet_status_peran_vlan_dan_status_ip(): void
    {
        $this->actingAs($this->user('engineer'));
        $v = DB::table('vlans')->insertGetId(['vid' => 30, 'name' => 'CCTV', 'created_at' => now(), 'updated_at' => now()]);
        $this->post(route('ipam.store'), ['cidr' => '10.40.30.0/24', 'name' => 'CCTV', 'status' => 'reserved', 'role' => 'CCTV', 'vlan_id' => $v])->assertRedirect();
        $s = DB::table('subnets')->where('cidr', '10.40.30.0/24')->first();
        $this->assertSame(['reserved', 'CCTV', $v, 30, 'CCTV'], [$s->status, $s->role, (int) $s->vlan_id, (int) $s->vlan, $s->vlan_name]);
        $this->put(route('ipam.update', $s->id), ['name' => 'CCTV'])->assertRedirect();
        $this->assertSame('active', DB::table('subnets')->where('id', $s->id)->value('status'));

        $this->post(route('ipam.records.store'), ['ip' => '10.40.30.20', 'kind' => 'kamera', 'status' => 'dhcp'])->assertRedirect();
        $this->assertSame('dhcp', DB::table('ip_records')->where('ip', '10.40.30.20')->value('status'));
        $this->get(route('ipam.list'))->assertSee('DHCP');
    }

    public function test_vlan_terdaftar_dibanding_switch(): void
    {
        $site = DB::table('sites')->insertGetId(['code' => 'CH13', 'name' => 'Office CH 13', 'created_at' => now(), 'updated_at' => now()]);
        $sw = DB::table('devices')->insertGetId(['name' => 'SW CORE', 'host' => '10.24.0.2', 'site_id' => $site, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('device_vlans')->insert([['device_id' => $sw, 'vlan_id' => 10, 'name' => 'MGMT'], ['device_id' => $sw, 'vlan_id' => 20, 'name' => 'Cctv-lama'], ['device_id' => $sw, 'vlan_id' => 99, 'name' => 'TAMU']]);
        $this->actingAs($this->user('engineer'));
        $this->post(route('ipam.vlans.groups.store'), ['name' => 'VLAN CH 13', 'site_id' => $site])->assertRedirect();
        $g = DB::table('vlan_groups')->value('id');
        $this->post(route('ipam.vlans.store'), ['vid' => 20, 'name' => 'CCTV', 'group_id' => $g])->assertRedirect();
        $this->post(route('ipam.vlans.store'), ['vid' => 20, 'name' => 'dobel', 'group_id' => $g])->assertSessionHasErrors('vid');
        $this->post(route('ipam.vlans.store'), ['vid' => 50, 'name' => 'VOIP', 'group_id' => $g])->assertRedirect();

        $res = $this->get(route('ipam.vlans'))->assertOk()->assertSee('Cctv-lama')->assertSee('tidak terbaca')->assertSee('TAMU');
        $this->assertSame([10, 99], $res->viewData('unregistered')->pluck('vid')->all());

        $this->post(route('ipam.vlans.import'), ['vids' => [10, 99], 'group_id' => $g])->assertRedirect();
        $this->assertSame(['MGMT', 'CCTV', 'VOIP', 'TAMU'], DB::table('vlans')->orderBy('vid')->pluck('name')->all());
        $this->assertCount(0, $this->get(route('ipam.vlans'))->viewData('unregistered'));

        $v = DB::table('vlans')->where('vid', 20)->value('id');
        $sub = DB::table('subnets')->insertGetId(['cidr' => '10.24.20.0/24', 'vlan_id' => $v, 'vlan' => 20, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $this->put(route('ipam.vlans.update', $v), ['vid' => 21, 'name' => 'CCTV PIT', 'group_id' => $g])->assertRedirect();
        $this->assertSame([21, 'CCTV PIT'], [(int) DB::table('subnets')->where('id', $sub)->value('vlan'), DB::table('subnets')->where('id', $sub)->value('vlan_name')]);

        $this->delete(route('ipam.vlans.groups.destroy', $g))->assertRedirect();
        $this->assertSame(0, DB::table('vlans')->count());
        $this->assertNull(DB::table('subnets')->where('id', $sub)->value('vlan_id'));

        $this->flushSession();
        $this->actingAs($this->user('viewer'))->get(route('ipam.vlans'))->assertOk()->assertDontSee('Daftarkan yang dicentang');
        $this->post(route('ipam.vlans.store'), ['vid' => 5, 'name' => 'x'])->assertForbidden();
    }
}
