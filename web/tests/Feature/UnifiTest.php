<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\UnifiController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UnifiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_tambah_controller_password_terenkripsi(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('unifi.store'), [
            'name' => 'UniFi Kantor', 'url' => 'https://10.17.0.20:8443/', 'site' => 'default',
            'username' => 'antareja', 'password' => 'Rahasia-123', 'auto_add' => '1', 'enabled' => '1',
        ])->assertRedirect(route('unifi.index'));
        $c = UnifiController::firstOrFail();
        $this->assertSame('https://10.17.0.20:8443', $c->url);
        $this->assertNotSame('Rahasia-123', $c->password_enc);
        $this->assertSame('Rahasia-123', Crypt::decryptString($c->password_enc));
        $this->assertFalse($c->verify_tls);
        $this->assertTrue($c->auto_add);

        // Password tidak pernah dikirim balik ke browser
        $this->actingAs($admin)->get(route('unifi.edit', $c))->assertOk()->assertDontSee('Rahasia-123')->assertSee('tersimpan');
        $this->assertArrayNotHasKey('password_enc', $c->toArray());

        // Ubah tanpa isi password: password lama tetap
        $this->actingAs($admin)->put(route('unifi.update', $c), ['name' => 'UniFi Pit', 'url' => 'https://10.17.0.20:8443', 'site' => 'default', 'username' => 'antareja', 'password' => ''])
            ->assertRedirect(route('unifi.index'));
        $c->refresh();
        $this->assertSame('UniFi Pit', $c->name);
        $this->assertSame('Rahasia-123', Crypt::decryptString($c->password_enc));
        $this->assertFalse($c->enabled);
    }

    public function test_community_snmp_terenkripsi_dan_diterapkan(): void
    {
        $admin = $this->user('admin');
        $linked = Device::create(['name' => 'SW Workshop', 'host' => '10.9.0.12']);
        $done = Device::create(['name' => 'SW Lama', 'host' => '10.9.0.13', 'snmp_enabled' => true, 'snmp_version' => '2c']);
        $done->setSecret('snmp_community_enc', 'lama');
        $done->save();
        $other = Device::create(['name' => 'Lain', 'host' => '10.9.0.99']);
        $c = new UnifiController(['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro']);
        $c->setPassword('x');
        $c->save();
        DB::table('unifi_devices')->insert([
            ['controller_id' => $c->id, 'mac' => 'aa:00:00:00:00:01', 'device_id' => $linked->id, 'name' => 'SW Workshop', 'state' => 1],
            ['controller_id' => $c->id, 'mac' => 'aa:00:00:00:00:02', 'device_id' => $done->id, 'name' => 'SW Lama', 'state' => 1],
        ]);
        $this->actingAs($admin)->put(route('unifi.update', $c), ['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro',
            'snmp_community' => 'antareja-ro', 'snmp_apply' => '1', 'enabled' => '1'])
            ->assertSessionHas('ok', 'Controller Kantor disimpan. SNMP v2c dinyalakan di 1 perangkat UniFi.');
        $c->refresh();
        $this->assertSame('antareja-ro', Crypt::decryptString($c->snmp_community_enc));
        $this->assertArrayNotHasKey('snmp_community_enc', $c->toArray());
        $linked->refresh();
        $this->assertTrue($linked->snmp_enabled);
        $this->assertSame('antareja-ro', $linked->secret('snmp_community_enc'));
        $this->assertSame('lama', $done->refresh()->secret('snmp_community_enc'));
        $this->assertFalse((bool) $other->refresh()->snmp_enabled);
        $this->actingAs($admin)->get(route('unifi.edit', $c))->assertOk()->assertDontSee('antareja-ro');

        // Kosong = tetap; hapus = null
        $this->actingAs($admin)->put(route('unifi.update', $c), ['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro', 'snmp_community' => '']);
        $this->assertNotNull($c->refresh()->snmp_community_enc);
        $this->actingAs($admin)->put(route('unifi.update', $c), ['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro', 'snmp_clear' => '1']);
        $this->assertNull($c->refresh()->snmp_community_enc);
    }

    public function test_validasi_alamat_dan_hak_akses(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('unifi.store'), ['name' => 'X', 'url' => 'https://10.0.0.1:8443/manage/site/default', 'site' => 'default', 'username' => 'a', 'password' => 'b'])
            ->assertSessionHasErrors('url');
        $this->actingAs($admin)->post(route('unifi.store'), ['name' => 'X', 'url' => 'https://10.0.0.1:8443', 'site' => 'default', 'username' => 'a'])
            ->assertSessionHasErrors('password');
    }

    public function test_engineer_tidak_bisa_kelola_controller(): void
    {
        $eng = $this->user('engineer');
        $this->actingAs($eng)->get(route('unifi.create'))->assertForbidden();
        $this->actingAs($eng)->post(route('unifi.store'), [])->assertForbidden();
        $this->actingAs($eng)->get(route('unifi.index'))->assertOk()->assertDontSee('Tambah controller');
    }

    public function test_daftar_perangkat_dan_problem_kind(): void
    {
        $dev = Device::create(['name' => 'AP Workshop', 'host' => '10.9.0.11']);
        $c = new UnifiController(['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro']);
        $c->setPassword('x');
        $c->save();
        DB::table('unifi_controllers')->where('id', $c->id)->update(['status' => 'error', 'last_error' => 'login ditolak (HTTP 400, api.err.Invalid)', 'unifi_os' => false, 'device_count' => 2]);
        DB::table('unifi_devices')->insert([
            ['controller_id' => $c->id, 'mac' => 'aa:bb:cc:00:00:01', 'device_id' => $dev->id, 'name' => 'AP Workshop', 'model' => 'U6LR', 'type' => 'uap', 'ip' => '10.9.0.11', 'state' => 1, 'clients' => 14, 'uptime_s' => 90000, 'version' => '6.6.77'],
            ['controller_id' => $c->id, 'mac' => 'aa:bb:cc:00:00:02', 'device_id' => null, 'name' => 'SW Gudang', 'model' => 'US8P60', 'type' => 'usw', 'ip' => null, 'state' => 0, 'clients' => null, 'uptime_s' => null, 'version' => '7.1.26'],
        ]);
        $viewer = $this->user('viewer');
        $this->actingAs($viewer)->get(route('unifi.index'))->assertOk()
            ->assertSee('AP Workshop')->assertSee('SW Gudang')->assertSee('Terputus')->assertSee('Tersambung')
            ->assertSee('Gagal dibaca')->assertSee('api.err.Invalid')->assertSee('UniFi Network (software)')
            ->assertSee(route('devices.show', $dev), false);
        $this->actingAs($viewer)->get(route('unifi.index', ['kondisi' => 'putus']))->assertOk()->assertSee('SW Gudang')->assertDontSee('aa:bb:cc:00:00:01');
        $this->actingAs($viewer)->get(route('unifi.index', ['jenis' => 'uap']))->assertOk()->assertSee('aa:bb:cc:00:00:01')->assertDontSee('SW Gudang');

        $this->actingAs($viewer)->get(route('devices.show', $dev))->assertOk()->assertSee('Status di controller')->assertSee('Klien tersambung')->assertSee('6.6.77');

        $this->assertSame('UniFi Controller', \App\Models\Problem::KINDS['unifi']);
    }

    public function test_baca_sekarang_lewat_collector(): void
    {
        config(['antareja.collector_url' => 'http://collector:8090']);
        Http::fake(['collector:8090/v1/unifi/*' => Http::sequence()
            ->push(['ok' => true, 'devices' => 12, 'offline' => 1, 'added' => 3, 'unifi_os' => false])
            ->push(['ok' => false, 'error' => 'login ditolak'])]);
        $c = new UnifiController(['name' => 'Kantor', 'url' => 'https://10.0.0.5:8443', 'site' => 'default', 'username' => 'ro']);
        $c->setPassword('x');
        $c->save();
        $admin = $this->user('admin');
        $this->actingAs($admin)->from(route('unifi.index'))->post(route('unifi.run', $c))
            ->assertRedirect(route('unifi.index'))->assertSessionHas('ok', 'Controller Kantor terbaca: 12 perangkat, 1 terputus, 3 ditambahkan ke ANTAREJA.');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), "/v1/unifi/{$c->id}/run"));

        $this->actingAs($admin)->from(route('unifi.index'))->post(route('unifi.run', $c))->assertSessionHas('error', 'Controller Kantor gagal dibaca: login ditolak');
    }

    public function test_kesehatan_site_dan_update_firmware_tampil(): void
    {
        $dev = Device::create(['name' => 'Unifi Server', 'host' => '10.24.19.5']);
        $c = UnifiController::create(['name' => 'Kantor', 'url' => 'https://10.24.19.5:8443', 'site' => 'default', 'username' => 'ro', 'device_id' => $dev->id]);
        DB::table('unifi_controllers')->where('id', $c->id)->update(['status' => 'ok',
            'health' => json_encode([['subsystem' => 'wan', 'status' => 'unknown'], ['subsystem' => 'lan', 'status' => 'error'], ['subsystem' => 'wlan', 'status' => 'ok']])]);
        DB::table('unifi_devices')->insert(['controller_id' => $c->id, 'mac' => 'aa:00:00:00:00:01', 'name' => 'AP Workshop', 'type' => 'uap',
            'state' => 1, 'version' => '6.6.77', 'upgradable' => true, 'upgrade_to' => '6.7.10']);

        $this->actingAs($this->user('admin'))->get(route('unifi.index'))->assertOk()
            ->assertSee('WAN: tidak diketahui')->assertSee('LAN: bermasalah')->assertSee('WLAN: baik')
            ->assertSee('Bisa di-update')->assertSee('update ke 6.7.10');
    }

    public function test_perangkat_untuk_problem_site_bisa_dipilih(): void
    {
        $dev = Device::create(['name' => 'Unifi Server', 'host' => '10.24.19.5']);
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('unifi.create'))->assertOk()->assertSee('Perangkat untuk problem site');
        $this->actingAs($admin)->post(route('unifi.store'), ['name' => 'Kantor', 'url' => 'https://10.24.19.5:8443', 'site' => 'default',
            'username' => 'ro', 'password' => 'x', 'device_id' => $dev->id])->assertRedirect(route('unifi.index'));
        $this->assertSame($dev->id, UnifiController::firstOrFail()->device_id);
    }
}
