<?php

namespace Tests\Feature;

use App\Services\Collector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WirelessRegisterTest extends TestCase
{
    use DatabaseTransactions;

    private int $ap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Collector::class, new class extends Collector {
            public function pollNow(int $deviceId): bool
            {
                return true;
            }
        });
        $site = DB::table('sites')->insertGetId(['code' => 'QA-WR', 'name' => 'Site radio uji']);
        $this->ap = DB::table('devices')->insertGetId(['name' => 'MT 17 AP PTMP', 'host' => '10.17.32.10', 'category' => 'wireless', 'status' => 'up',
            'site_id' => $site, 'snmp_enabled' => true, 'snmp_version' => '1', 'snmp_community_enc' => 'payload-terenkripsi']);
        $row = ['device_id' => $this->ap, 'kind' => 'airmax', 'signal_dbm' => -58, 'connected' => true, 'remote_device_id' => null];
        DB::table('wireless_links')->insert([
            $row + ['mac' => '58:d6:1f:dc:4a:23', 'name' => 'Rocket Prism 5AC', 'ip' => '10.17.32.92'],
            $row + ['mac' => '58:d6:1f:dc:4a:24', 'name' => null, 'ip' => '10.17.32.93'],
            $row + ['mac' => '58:d6:1f:dc:4a:25', 'name' => 'tanpa IP', 'ip' => null],
        ]);
    }

    public function test_tombol_tampil_untuk_engineer_saja(): void
    {
        $this->actingAs($this->user('engineer'))->get('/link-radio')->assertOk()->assertSee('Tambahkan semua (2)')->assertSee('Pakai SNMP yang sama dengan AP');
    }

    public function test_viewer_tidak_melihat_tombol(): void
    {
        $this->actingAs($this->user('viewer'))->get('/link-radio')->assertOk()->assertSee('Rocket Prism 5AC')->assertDontSee('Tambahkan semua');
    }

    public function test_viewer_tidak_boleh_menambahkan(): void
    {
        $this->actingAs($this->user('viewer'))->post(route('wireless.register'), ['link' => 'semua'])->assertForbidden();
        $this->assertFalse(DB::table('devices')->where('host', '10.17.32.92')->exists());
    }

    public function test_tambah_satu_radio_dengan_snmp_ap(): void
    {
        $this->actingAs($this->user('engineer'))->post(route('wireless.register'), ['link' => "{$this->ap}|58:d6:1f:dc:4a:23", 'copy_snmp' => '1'])
            ->assertRedirect(route('wireless.index'))->assertSessionHas('ok');
        $d = DB::table('devices')->where('host', '10.17.32.92')->first();
        $ap = DB::table('devices')->find($this->ap);
        $this->assertSame(['Rocket Prism 5AC', 'ptp', $this->ap, $ap->site_id, true, '1', 'payload-terenkripsi'],
            [$d->name, $d->category, $d->parent_id, $d->site_id, $d->snmp_enabled, $d->snmp_version, $d->snmp_community_enc]);
        $this->assertSame($d->id, DB::table('wireless_links')->where('mac', '58:d6:1f:dc:4a:23')->value('remote_device_id'));
        $this->assertNull(DB::table('wireless_links')->where('mac', '58:d6:1f:dc:4a:24')->value('remote_device_id'));
        $this->assertTrue(DB::table('audit_logs')->where('action', 'created')->where('description', 'like', '%Rocket Prism 5AC%')->exists());
    }

    public function test_tambah_semua_tanpa_snmp_dan_tidak_dobel(): void
    {
        $other = DB::table('devices')->insertGetId(['name' => 'Radio lama', 'host' => '10.17.32.93', 'category' => 'ptp']);
        $u = $this->user('engineer');
        $this->actingAs($u)->post(route('wireless.register'), ['link' => 'semua', 'back' => url("/perangkat/{$this->ap}")])
            ->assertRedirect(url("/perangkat/{$this->ap}"))->assertSessionHas('ok');
        $d = DB::table('devices')->where('host', '10.17.32.92')->first();
        $this->assertFalse((bool) $d->snmp_enabled);
        $this->assertNull($d->snmp_community_enc);
        $this->assertSame(1, DB::table('devices')->where('host', '10.17.32.93')->count(), 'IP yang sudah terdaftar tidak dibuat ulang');
        $this->assertSame($other, DB::table('wireless_links')->where('mac', '58:d6:1f:dc:4a:24')->value('remote_device_id'));
        $this->assertNull(DB::table('wireless_links')->where('mac', '58:d6:1f:dc:4a:25')->value('remote_device_id'));

        // Diulang: tidak ada lagi yang bisa ditambahkan
        $this->actingAs($u)->post(route('wireless.register'), ['link' => 'semua'])->assertSessionHas('error');
        $this->assertSame(1, DB::table('devices')->where('host', '10.17.32.92')->count());
    }

    public function test_alamat_kembali_luar_aplikasi_diabaikan(): void
    {
        $this->actingAs($this->user('engineer'))->post(route('wireless.register'), ['link' => 'semua', 'back' => 'https://contoh.invalid/x'])
            ->assertRedirect(route('wireless.index'));
    }
}
