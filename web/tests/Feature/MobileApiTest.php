<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Problem;
use App\Models\Site;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // jangan ikut membaca APK bawaan di repo
        config(['antareja.android_dir' => sys_get_temp_dir() . '/antareja-android-tidak-ada']);
    }

    private function login(string $role = 'engineer', array $attr = []): array
    {
        $u = $this->user($role, $attr);
        $r = $this->postJson('/api/m/v1/login', ['username' => $u->username, 'password' => 'Rahasia12345', 'device' => 'Samsung A55'])->assertOk();

        return [$u, $r->json('token'), $r->json('user')];
    }

    private function problem(string $name, ?int $site = null, array $attr = []): Problem
    {
        $d = Device::create(['name' => $name, 'host' => '10.5.0.' . random_int(2, 250), 'site_id' => $site]);

        return Problem::forceCreate($attr + ['device_id' => $d->id, 'kind' => 'down', 'severity' => 'high', 'title' => "{$name} down", 'started_at' => now()->subMinutes(5)]);
    }

    public function test_login_daftar_problem_dan_ack(): void
    {
        [$u, $token, $me] = $this->login();
        $this->assertSame(48, strlen($token));
        $this->assertTrue($me['can_ack']);
        $p = $this->problem('Radio Pit A');
        $h = ['Authorization' => "Bearer {$token}", 'X-Antareja-App' => '1.0.3'];

        $list = $this->getJson('/api/m/v1/problems', $h)->assertOk()->json('problems');
        $this->assertSame('Radio Pit A down', collect($list)->firstWhere('id', $p->id)['title']);
        $loss = $this->problem('Switch Workshop', null, ['kind' => 'loss', 'title' => 'Switch Workshop packet loss 30%']);
        $onlyDown = collect($this->getJson('/api/m/v1/problems?jenis=down', $h)->assertOk()->json('problems'))->pluck('id');
        $this->assertTrue($onlyDown->contains($p->id));
        $this->assertFalse($onlyDown->contains($loss->id));
        $this->assertSame('1.0.3', DB::table('mobile_sessions')->where('user_id', $u->id)->value('app_version'));

        $this->postJson("/api/m/v1/problems/{$p->id}/ack", [], $h)->assertOk()->assertJsonPath('problem.acked_by', $u->name);
        $this->assertNotNull($p->fresh()->acked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ack']);

        $p->forceFill(['resolved_at' => $p->started_at->copy()->addSeconds(300)])->save();
        $downs = $this->getJson('/api/m/v1/downs?hari=3', $h)->assertOk()->json('downs');
        $this->assertSame(300, collect($downs)->firstWhere('id', $p->id)['duration_s']);

        $this->postJson('/api/m/v1/logout', [], $h)->assertOk();
        $this->getJson('/api/m/v1/problems', $h)->assertStatus(401);
    }

    public function test_viewer_tidak_bisa_ack_dan_token_salah_ditolak(): void
    {
        [, $token, $me] = $this->login('viewer');
        $this->assertFalse($me['can_ack']);
        $p = $this->problem('Switch Jetty');
        $this->postJson("/api/m/v1/problems/{$p->id}/ack", [], ['Authorization' => "Bearer {$token}"])->assertStatus(403);
        $this->getJson('/api/m/v1/problems', ['Authorization' => 'Bearer amb_' . str_repeat('x', 44)])->assertStatus(401);
        $this->postJson('/api/m/v1/login', ['username' => 'tidakada', 'password' => 'salah'])->assertStatus(401);
    }

    public function test_akun_dibatasi_site_hanya_melihat_site_nya(): void
    {
        $a = Site::create(['code' => 'PITA', 'name' => 'Pit A']);
        $b = Site::create(['code' => 'JETTY', 'name' => 'Jetty']);
        $u = $this->user('engineer');
        DB::table('user_sites')->insert(['user_id' => $u->id, 'site_id' => $a->id]);
        $token = $this->postJson('/api/m/v1/login', ['username' => $u->username, 'password' => 'Rahasia12345'])->json('token');
        $pa = $this->problem('AP Pit', $a->id);
        $pb = $this->problem('AP Jetty', $b->id);
        $ids = collect($this->getJson('/api/m/v1/problems', ['Authorization' => "Bearer {$token}"])->json('problems'))->pluck('id');
        $this->assertTrue($ids->contains($pa->id));
        $this->assertFalse($ids->contains($pb->id));
        $this->postJson("/api/m/v1/problems/{$pb->id}/ack", [], ['Authorization' => "Bearer {$token}"])->assertStatus(404);
    }

    public function test_akun_nonaktif_langsung_ditolak(): void
    {
        [$u, $token] = $this->login();
        $u->forceFill(['active' => false])->save();
        $this->getJson('/api/m/v1/me', ['Authorization' => "Bearer {$token}"])->assertStatus(401);
    }

    public function test_halaman_aplikasi_unggah_dan_unduh_apk(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('mobile.index'))->assertOk()->assertSee('Belum ada APK');
        $apk = UploadedFile::fake()->createWithContent('app-release.apk', "PK\x03\x04" . str_repeat('a', 100));
        $this->actingAs($admin)->post(route('mobile.upload'), ['version' => '1.0.1', 'apk' => $apk])->assertSessionHas('ok');
        $bad = UploadedFile::fake()->createWithContent('x.apk', 'bukan zip');
        $this->actingAs($admin)->post(route('mobile.upload'), ['version' => '1.0.2', 'apk' => $bad])->assertSessionHasErrors('apk');


        // pengguna biasa hanya melihat dan mencabut HP-nya sendiri
        [$eng, $token] = $this->login();
        $sid = DB::table('mobile_sessions')->where('user_id', $eng->id)->value('id');
        $other = $this->user('engineer');
        // sesi uji dipakai bersama antarrequest; ganti akun = sesi baru (AuthenticateSession memeriksa hash password)
        $this->flushSession();
        $this->actingAs($other)->delete(route('mobile.revoke', $sid))->assertNotFound();
        $this->flushSession();
        $this->actingAs($eng)->delete(route('mobile.revoke', $sid))->assertSessionHas('ok');
        $this->getJson('/api/m/v1/me', ['Authorization' => "Bearer {$token}"])->assertStatus(401);
        $this->actingAs($eng)->post(route('mobile.upload'), ['version' => '9', 'apk' => $apk])->assertForbidden();
    }

    public function test_apk_bisa_diunduh_tanpa_login(): void
    {
        $this->user('viewer');
        $this->get(route('mobile.download'))->assertNotFound();
        DB::statement("INSERT INTO mobile_apk (id, version, size, sha256, data) VALUES (1, '1.0.1', 4, ?, decode('504b0304', 'hex'))", [str_repeat('c', 64)]);
        $r = $this->get(route('mobile.download'))->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->assertSame("PK\x03\x04", $r->getContent());
    }

    public function test_apk_bawaan_dipakai_kecuali_unggahan_lebih_baru(): void
    {
        $dir = sys_get_temp_dir() . '/antareja-android-' . uniqid();
        mkdir($dir);
        file_put_contents("{$dir}/antareja.apk", "PK\x03\x04bawaan");
        file_put_contents("{$dir}/antareja.json", json_encode(['version' => '1.0.7', 'sha256' => str_repeat('a', 64), 'built_at' => '2026-12-29T05:00:00Z']));
        config(['antareja.android_dir' => $dir]);
        $eng = $this->user('engineer');

        $this->get(route('mobile.download'))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="antareja-1.0.7.apk"');
        $this->actingAs($eng)->get(route('mobile.index'))->assertOk()->assertSee('versi 1.0.7')->assertSee('bawaan server');

        [, $token] = $this->login();
        $this->getJson('/api/m/v1/app', ['Authorization' => "Bearer {$token}"])->assertOk()
            ->assertJsonPath('app.version', '1.0.7')->assertJsonPath('app.path', '/aplikasi/antareja.apk')->assertJsonPath('app.sha256', str_repeat('a', 64));
        $this->getJson('/api/m/v1/app')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        // unggahan versi lama tidak menggeser bawaan
        DB::statement("INSERT INTO mobile_apk (id, version, size, sha256, data) VALUES (1, '1.0.3', 4, ?, decode('504b0304', 'hex'))", [str_repeat('c', 64)]);
        $this->assertSame("PK\x03\x04bawaan", $this->get(route('mobile.download'))->getContent());

        // unggahan lebih baru dipakai
        DB::table('mobile_apk')->update(['version' => '1.0.9']);
        $this->assertSame("PK\x03\x04", $this->get(route('mobile.download'))->getContent());

        unlink("{$dir}/antareja.apk");
        unlink("{$dir}/antareja.json");
        rmdir($dir);
    }
}
