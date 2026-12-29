<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MapCoverageTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return $this->user('admin');
    }

    public function test_ap_berposisi_dapat_area_coverage_di_peta(): void
    {
        $u = $this->admin();
        $ap = Device::create(['name' => 'AP PIT A', 'host' => '10.9.0.10', 'category' => 'wireless']);
        $ap->forceFill(['lat' => -2.5, 'lng' => 115.5])->save();
        Device::create(['name' => 'SW PIT A', 'host' => '10.9.0.2', 'category' => 'access'])->forceFill(['lat' => -2.5, 'lng' => 115.6])->save();

        $j = $this->actingAs($u)->getJson(route('map.data'))->assertOk()->json();
        $this->assertTrue($j['coverage']);
        $byName = collect($j['devices'])->keyBy('name');
        $this->assertSame(50, $byName['AP PIT A']['cov']['m']);
        $this->assertTrue($byName['AP PIT A']['cov']['est']);
        $this->assertNull($byName['SW PIT A']['cov']);

        $this->actingAs($u)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_m' => 120, 'coverage_azimuth' => 90, 'coverage_beam' => 120])
            ->assertRedirect()->assertSessionHas('ok');
        $c = collect($this->actingAs($u)->getJson(route('map.data'))->json('devices'))->firstWhere('name', 'AP PIT A')['cov'];
        $this->assertSame([120, false, 90, 120], [$c['m'], $c['est'], $c['az'], $c['beam']]);

        // omni: lebar 360 atau kosong menghapus arah
        $this->actingAs($u)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_m' => 80, 'coverage_azimuth' => 10, 'coverage_beam' => 360]);
        $this->assertSame([80, null, null], [$ap->fresh()->coverage_m, $ap->fresh()->coverage_azimuth, $ap->fresh()->coverage_beam]);

        $this->actingAs($u)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_m' => 80, 'coverage_beam' => 90])->assertSessionHasErrors('coverage_azimuth');
        $this->actingAs($u)->get(route('map.index'))->assertOk()->assertSee('Area coverage AP');
    }

    public function test_radius_otomatis_dari_sinyal_klien(): void
    {
        $u = $this->admin();
        $ap = Device::create(['name' => 'AP SINYAL', 'host' => '10.9.0.20', 'category' => 'wireless']);
        $ap->forceFill(['lat' => -2.5, 'lng' => 115.5])->save();
        $ctl = DB::table('unifi_controllers')->insertGetId(['name' => 'Kantor', 'url' => 'https://10.9.0.1:8443', 'username' => 'x', 'password_enc' => 'x']);
        DB::table('unifi_devices')->insert(['controller_id' => $ctl, 'mac' => 'aa:bb:cc:00:00:20', 'device_id' => $ap->id, 'type' => 'uap']);
        $cov = fn () => collect($this->actingAs($u)->getJson(route('map.data'))->json('devices'))->firstWhere('name', 'AP SINYAL')['cov'];

        // data sinyal kurang dari 6 pembacaan: belum dipakai
        foreach (range(1, 5) as $i) {
            DB::table('unifi_ap_signal')->insert(['controller_id' => $ctl, 'ap_mac' => 'aa:bb:cc:00:00:20', 'at' => now()->subMinutes($i * 10), 'clients' => 8, 'weak_dbm' => -80, 'median_dbm' => -60]);
        }
        $this->assertSame('default', $cov()['src']);

        DB::table('unifi_ap_signal')->insert(['controller_id' => $ctl, 'ap_mac' => 'aa:bb:cc:00:00:20', 'at' => now(), 'clients' => 8, 'weak_dbm' => -80, 'median_dbm' => -60]);
        $c = $cov();
        $this->assertSame(['auto', 45, -80], [$c['src'], $c['m'], $c['weak']]); // dalam gedung: 10^(50/30) = 46 m

        $this->actingAs($u)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_env' => 'outdoor'])->assertSessionHas('ok');
        $this->assertSame(185, $cov()['m']); // area terbuka: 10^(50/22) = 187 m

        // isian engineer selalu menang
        $this->actingAs($u)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_env' => 'outdoor', 'coverage_m' => 300]);
        $this->assertSame(['manual', 300], [$cov()['src'], $cov()['m']]);
    }

    public function test_denah_butuh_skala_untuk_coverage(): void
    {
        $u = $this->admin();
        $plan = DB::table('map_plans')->insertGetId(['name' => 'Pit', 'mime' => 'image/png', 'width' => 1000, 'height' => 500, 'sha256' => str_repeat('a', 64), 'data' => DB::raw("'\\x89504e47'::bytea")]);
        $ap = Device::create(['name' => 'AP DENAH', 'host' => '10.9.0.11', 'category' => 'wireless']);
        DB::table('map_plan_points')->insert(['plan_id' => $plan, 'kind' => 'device', 'ref_id' => $ap->id, 'x' => 100, 'y' => 100]);

        $j = $this->actingAs($u)->getJson(route('map.data', ['denah' => $plan]))->json();
        $this->assertFalse($j['coverage']);
        $this->assertNull($j['devices'][0]['cov']);

        $this->actingAs($u)->post(route('map.plan.scale', $plan), ['width_m' => 500])->assertSessionHas('ok');
        $j = $this->actingAs($u)->getJson(route('map.data', ['denah' => $plan]))->json();
        $this->assertTrue($j['coverage']);
        $this->assertEquals(100, $j['devices'][0]['cov']['r']); // 50 m x 2 piksel per meter
    }

    public function test_viewer_tidak_bisa_ubah_coverage(): void
    {
        $v = $this->user('viewer');
        $ap = Device::create(['name' => 'AP X', 'host' => '10.9.0.12', 'category' => 'wireless']);
        $this->actingAs($v)->post(route('map.coverage'), ['device_id' => $ap->id, 'coverage_m' => 10])->assertForbidden();
    }
}
