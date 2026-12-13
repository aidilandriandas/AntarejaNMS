<?php

namespace Tests\Feature;

use App\Models\CameraProfile;
use App\Models\Device;
use App\Models\NvrSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NvrTest extends TestCase
{
    use DatabaseTransactions;

    private function nvr(): Device
    {
        return Device::create(['name' => 'NVR 2 - OFFICE', 'host' => '10.24.26.2', 'category' => 'nvr']);
    }

    private function profile(): CameraProfile
    {
        $p = new CameraProfile(['name' => 'NVR Hik', 'username' => 'admin', 'rtsp_port' => 554]);
        $p->password_enc = \Illuminate\Support\Facades\Crypt::encryptString('Rahasia-1');
        $p->save();

        return $p;
    }

    public function test_simpan_setelan_lalu_baca(): void
    {
        $nvr = $this->nvr();
        $p = $this->profile();
        Http::fake(['*/v1/nvr/*' => Http::response(['ok' => true, 'channels' => 16, 'offline' => 1, 'added' => 14, 'cctv' => 16])]);

        $this->actingAs($this->user('engineer'))->from(route('devices.show', $nvr))
            ->put(route('devices.nvr.save', $nvr), ['profile_id' => $p->id, 'http_port' => 80, 'auto_add' => '1', 'add_cctv' => '1', 'enabled' => '1'])
            ->assertRedirect(route('devices.show', $nvr))
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '16 kamera') && str_contains($m, '14 perangkat kamera ditambahkan'));
        $src = NvrSource::findOrFail($nvr->id);
        $this->assertSame($p->id, $src->profile_id);
        $this->assertTrue($src->auto_add);
        $this->assertFalse($src->https);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), "/v1/nvr/{$nvr->id}/run"));
    }

    public function test_gagal_baca_ditampilkan(): void
    {
        $nvr = $this->nvr();
        $p = $this->profile();
        Http::fake(['*/v1/nvr/*' => Http::response(['ok' => false, 'error' => 'login NVR ditolak. Cek user dan password di profil login yang dipilih.'])]);
        $this->actingAs($this->user('engineer'))->from(route('devices.show', $nvr))
            ->put(route('devices.nvr.save', $nvr), ['profile_id' => $p->id, 'http_port' => 80])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'login NVR ditolak'));
    }

    public function test_validasi_dan_hak_akses(): void
    {
        $nvr = $this->nvr();
        $this->actingAs($this->user('engineer'))->from(route('devices.show', $nvr))
            ->put(route('devices.nvr.save', $nvr), ['http_port' => 99999])->assertSessionHasErrors(['profile_id', 'http_port']);
        $this->assertNull(NvrSource::find($nvr->id));
    }

    public function test_viewer_tidak_boleh_ubah(): void
    {
        $nvr = $this->nvr();
        $p = $this->profile();
        $v = $this->user('viewer');
        $this->actingAs($v)->put(route('devices.nvr.save', $nvr), ['profile_id' => $p->id, 'http_port' => 80])->assertForbidden();
        $this->actingAs($v)->get(route('devices.show', $nvr))->assertOk()->assertSee('Kamera di NVR')->assertDontSee('Aktifkan baca kamera dari NVR');
    }

    public function test_halaman_nvr_dan_kamera(): void
    {
        $nvr = $this->nvr();
        $p = $this->profile();
        $cam = Device::create(['name' => 'TOS HAULING - INDOOR', 'host' => '10.24.26.11', 'category' => 'cctv']);
        NvrSource::create(['device_id' => $nvr->id, 'profile_id' => $p->id, 'http_port' => 80]);
        DB::table('nvr_sources')->where('device_id', $nvr->id)->update(['status' => 'ok', 'last_at' => now(), 'channel_count' => 2]);
        DB::table('nvr_channels')->insert([
            ['nvr_device_id' => $nvr->id, 'channel' => 1, 'name' => 'TOS HAULING - INDOOR', 'ip' => '10.24.26.11', 'online' => false, 'device_id' => $cam->id],
            ['nvr_device_id' => $nvr->id, 'channel' => 2, 'name' => 'GUDANG', 'ip' => '192.168.254.3', 'online' => true, 'device_id' => null],
        ]);
        $e = $this->user('engineer');
        $this->actingAs($e)->get(route('devices.show', $nvr))->assertOk()
            ->assertSee('Kamera di NVR')->assertSee('terbaca')->assertSee('192.168.254.3')->assertSee('belum terdaftar')->assertSee('TOS HAULING - INDOOR')
            ->assertSee('terputus')->assertSee('Setelan baca NVR')->assertDontSee('Rahasia-1');
        $this->actingAs($e)->get(route('devices.show', $cam))->assertOk()
            ->assertSee('Di NVR')->assertSee('NVR 2 - OFFICE')->assertDontSee('Aktifkan baca kamera dari NVR');
    }

    public function test_matikan_menghapus_channel_tapi_perangkat_tetap(): void
    {
        $nvr = $this->nvr();
        $p = $this->profile();
        $cam = Device::create(['name' => 'CAM', 'host' => '10.24.26.11', 'category' => 'cctv']);
        NvrSource::create(['device_id' => $nvr->id, 'profile_id' => $p->id, 'http_port' => 80]);
        DB::table('nvr_channels')->insert(['nvr_device_id' => $nvr->id, 'channel' => 1, 'name' => 'CAM', 'device_id' => $cam->id]);
        $this->actingAs($this->user('engineer'))->from(route('devices.show', $nvr))->delete(route('devices.nvr.destroy', $nvr))->assertSessionHas('ok');
        $this->assertNull(NvrSource::find($nvr->id));
        $this->assertSame(0, DB::table('nvr_channels')->count());
        $this->assertNotNull(Device::find($cam->id));
    }
}
