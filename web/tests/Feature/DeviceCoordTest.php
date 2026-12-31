<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DeviceCoordTest extends TestCase
{
    use DatabaseTransactions;

    public function test_titik_koordinat_dari_form_perangkat(): void
    {
        $e = $this->user('engineer');
        $d = Device::create(['name' => 'PTP MT02', 'host' => '10.17.32.135']);
        $base = ['name' => 'PTP MT02', 'host' => '10.17.32.135', 'category' => 'wireless', 'snmp_version' => '2c', 'snmp_port' => 161, 'ping_enabled' => '1'];
        $this->actingAs($e)->get(route('devices.edit', $d))->assertOk()->assertSee('Titik koordinat');

        // format salinan Google Maps
        $this->actingAs($e)->put(route('devices.update', $d), $base + ['coord' => '-2.0123456, 115.4567891'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertEqualsWithDelta(-2.012346, $d->lat, 1e-6);
        $this->assertEqualsWithDelta(115.456789, $d->lng, 1e-6);
        $this->actingAs($e)->get(route('devices.edit', $d))->assertSee('value="-2.012346, 115.456789"', false);

        // salah format dan di luar jangkauan ditolak, titik lama tetap
        $this->actingAs($e)->put(route('devices.update', $d), $base + ['coord' => '2°00\'S 115°E'])->assertSessionHasErrors('coord');
        $this->actingAs($e)->put(route('devices.update', $d), $base + ['coord' => '95, 115'])->assertSessionHasErrors('coord');
        $this->assertNotNull($d->fresh()->lat);

        // tanpa isian coord (mis. ubah massal/API lama): titik tidak disentuh
        $this->actingAs($e)->put(route('devices.update', $d), $base)->assertSessionHasNoErrors();
        $this->assertNotNull($d->fresh()->lat);

        // dikosongkan: titik dihapus dari peta
        $this->actingAs($e)->put(route('devices.update', $d), $base + ['coord' => ''])->assertSessionHasNoErrors();
        $this->assertNull($d->fresh()->lat);
        $this->assertNull($d->fresh()->lng);
    }

    public function test_titik_otomatis_dari_syslocation_snmp(): void
    {
        $a = Device::create(['name' => 'PTP A', 'host' => '10.9.1.1']);
        $b = Device::create(['name' => 'PTP B', 'host' => '10.9.1.2']);
        $c = Device::create(['name' => 'PTP C', 'host' => '10.9.1.3']);
        $c->forceFill(['lat' => -3.5, 'lng' => 114.5])->save();
        $set = fn ($d, $v) => \Illuminate\Support\Facades\DB::table('devices')->where('id', $d->id)->update(['sys_location' => $v]);
        $set($a, 'Pit A -2.0123456, 115.4567891');      // koordinat di dalam teks
        $set($b, 'Tower IPD 39, 10.17.32.1');           // tanpa koordinat (alamat IP bukan koordinat)
        $set($c, '-2.1111, 115.2222');                  // sudah punya titik: tidak ditimpa
        $this->assertEqualsWithDelta(-2.012346, $a->fresh()->lat, 1e-6);
        $this->assertEqualsWithDelta(115.456789, $a->fresh()->lng, 1e-6);
        $this->assertNull($b->fresh()->lat);
        $this->assertSame(-3.5, $c->fresh()->lat);
        $this->actingAs($this->user('engineer'))->get(route('devices.edit', $a))->assertSee('Location SNMP perangkat ini');
    }
}
