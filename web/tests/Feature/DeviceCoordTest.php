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
}
