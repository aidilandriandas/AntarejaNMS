<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Services\Cabling;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RackCableTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rak_pasang_perangkat_dan_item(): void
    {
        $sw = Device::create(['name' => 'SW CORE', 'host' => '10.24.0.2', 'category' => 'core']);
        $fw = Device::create(['name' => 'FORTIGATE', 'host' => '10.24.0.1', 'category' => 'firewall']);
        $this->actingAs($this->user('engineer'));
        $this->post(route('racks.store'), ['name' => 'RAK SERVER 1', 'u_height' => 12])->assertRedirect();
        $r = DB::table('racks')->value('id');
        $this->post(route('racks.store'), ['name' => 'rak server 1', 'u_height' => 42])->assertSessionHasErrors('name');

        $this->post(route('racks.mount', $r), ['device_id' => $sw->id, 'u' => 10, 'height' => 1, 'face' => 'front'])->assertSessionHasNoErrors();
        $this->post(route('racks.mount', $r), ['device_id' => $fw->id, 'u' => 9, 'height' => 2, 'face' => 'front'])->assertSessionHasErrors('u'); // bentrok U10
        $this->post(route('racks.mount', $r), ['device_id' => $fw->id, 'u' => 12, 'height' => 2, 'face' => 'front'])->assertSessionHasErrors('u'); // lewat atas
        $this->post(route('racks.mount', $r), ['device_id' => $fw->id, 'u' => 7, 'height' => 2, 'face' => 'front'])->assertSessionHasNoErrors();
        $this->post(route('racks.items.store', $r), ['name' => 'PP-01', 'kind' => 'patch', 'u' => 11, 'height' => 1, 'face' => 'front', 'ports' => 24])->assertSessionHasNoErrors();
        $this->post(route('racks.items.store', $r), ['name' => 'PDU', 'kind' => 'pdu', 'u' => 10, 'height' => 1, 'face' => 'rear'])->assertSessionHasNoErrors(); // belakang bebas
        $this->put(route('racks.update', $r), ['name' => 'RAK SERVER 1', 'u_height' => 10])->assertSessionHasErrors('u_height');

        $this->get(route('racks.show', $r))->assertOk()->assertSee('SW CORE')->assertSee('PP-01')->assertSee('rowspan="2"', false);
        $this->get(route('racks.index'))->assertOk()->assertSee('4 dari 12U');
        $this->get(route('devices.show', $fw))->assertOk()->assertSee('U7 sampai U8');

        $this->delete(route('racks.unmount', [$r, $sw->id]))->assertRedirect();
        $this->assertNull($sw->fresh()->rack_id);
        $this->delete(route('racks.destroy', $r))->assertRedirect();
        $this->assertNull($fw->fresh()->rack_id);
        $this->assertSame(0, DB::table('rack_items')->count());

        $this->flushSession();
        $this->actingAs($this->user('viewer'))->get(route('racks.index'))->assertOk()->assertDontSee('rack-modal');
        $this->post(route('racks.store'), ['name' => 'X', 'u_height' => 42])->assertForbidden();
    }

    public function test_kabel_dan_lacak_lewat_patch_panel(): void
    {
        $sw = Device::create(['name' => 'SW CORE', 'host' => '10.24.0.2']);
        $ap = Device::create(['name' => 'AP GUDANG', 'host' => '10.24.9.20']);
        $r1 = DB::table('racks')->insertGetId(['name' => 'RAK 1', 'created_at' => now(), 'updated_at' => now()]);
        $r2 = DB::table('racks')->insertGetId(['name' => 'RAK GUDANG', 'created_at' => now(), 'updated_at' => now()]);
        $pp1 = DB::table('rack_items')->insertGetId(['rack_id' => $r1, 'name' => 'PP-01', 'kind' => 'patch', 'ports' => 24]);
        $pp2 = DB::table('rack_items')->insertGetId(['rack_id' => $r2, 'name' => 'PP-G1', 'kind' => 'patch', 'ports' => 12]);
        $this->actingAs($this->user('engineer'));
        $mk = fn ($a, $ap_, $b, $bp, $label, $x = []) => $this->post(route('cables.store'), ['a' => $a, 'a_port' => $ap_, 'b' => $b, 'b_port' => $bp, 'label' => $label, 'type' => 'cat6', 'status' => 'connected'] + $x);

        $mk("d:{$sw->id}", 'ether5', "i:{$pp1}", '5', 'C-1')->assertSessionHasNoErrors();
        $mk("i:{$pp1}", '5', "i:{$pp2}", '3', 'FO-1', ['type' => 'fo_sm', 'length_m' => 350])->assertSessionHasNoErrors();
        $mk("i:{$pp2}", '3', "d:{$ap->id}", 'eth0', 'C-2')->assertSessionHasNoErrors();
        $mk("d:{$sw->id}", 'ETHER5', "d:{$ap->id}", 'eth1', 'X')->assertSessionHasErrors('a_port'); // port sudah dipakai
        $mk("i:{$pp1}", '5', "d:{$ap->id}", 'eth1', 'X')->assertSessionHasErrors('a_port'); // depan dan belakang sudah ada
        $mk("i:{$pp2}", '13', "d:{$ap->id}", 'eth1', 'X')->assertSessionHasErrors('a_port'); // lewat jumlah port
        $mk("d:{$sw->id}", 'ether6', "d:{$sw->id}", 'ether6', 'X')->assertSessionHasErrors('b_port');

        $mid = DB::table('cables')->where('label', 'FO-1')->first();
        $path = Cabling::trace($mid);
        $this->assertSame(['C-1', 'FO-1', 'C-2'], array_map(fn ($s) => $s['cable']->label, $path));
        $this->assertSame(['d', $sw->id, 'ether5'], $path[0]['from']);
        $this->assertSame(['d', $ap->id, 'eth0'], $path[2]['to']);
        // dari ujung mana pun hasilnya sama
        $this->assertSame(['C-1', 'FO-1', 'C-2'], array_map(fn ($s) => $s['cable']->label, Cabling::trace(DB::table('cables')->where('label', 'C-2')->first())));

        $this->get(route('cables.trace', $mid->id))->assertOk()->assertSee('lewat 2 patch panel')->assertSee('AP GUDANG')->assertSee('350 m');
        $this->get(route('cables.index', ['q' => 'gudang']))->assertOk()->assertSee('C-2')->assertDontSee('FO-1');
        $this->get(route('devices.show', $sw))->assertOk()->assertSee('ether5');

        // kabel dicabut membebaskan port
        $c1 = DB::table('cables')->where('label', 'C-1')->value('id');
        $this->put(route('cables.update', $c1), ['a' => "d:{$sw->id}", 'a_port' => 'ether5', 'b' => "i:{$pp1}", 'b_port' => '5', 'type' => 'cat6', 'status' => 'retired'])->assertSessionHasNoErrors();
        $mk("d:{$sw->id}", 'ether5', "d:{$ap->id}", 'eth1', 'BARU')->assertSessionHasNoErrors();
        $this->assertSame(['FO-1', 'C-2'], array_map(fn ($s) => $s['cable']->label, Cabling::trace($mid)));

        $this->flushSession();
        $this->actingAs($this->user('viewer'))->post(route('cables.store'), [])->assertForbidden();
    }

    public function test_fitur_rak_mati_menyembunyikan_menu(): void
    {
        \App\Support\Fitur::$force['rak'] = false;
        $this->actingAs($this->user('engineer'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Rak &amp; kabel', false);
        $this->get('/rak')->assertNotFound();
        $this->get('/kabel')->assertNotFound();
        $this->post('/rak', ['name' => 'X'])->assertNotFound();
    }
}
