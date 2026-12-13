<?php

namespace Tests\Feature;

use App\Models\CcNotice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommandCenterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_layar_dan_data(): void
    {
        Http::fake(); // go2rtc
        $site = DB::table('sites')->insertGetId(['code' => 'PIT-CC', 'name' => 'Pit Command']);
        $up = DB::table('devices')->insertGetId(['name' => 'SW Pit CC', 'host' => '10.99.0.1', 'site_id' => $site, 'status' => 'up']);
        $down = DB::table('devices')->insertGetId(['name' => 'Radio Pit CC', 'host' => '10.99.0.2', 'site_id' => $site, 'status' => 'down']);
        DB::table('problems')->insert(['device_id' => $down, 'kind' => 'down', 'severity' => 'high', 'title' => 'Radio Pit CC down', 'started_at' => now()->subMinutes(5)]);
        DB::table('cameras')->insert(['name' => 'CCTV Pit CC', 'host' => '10.99.0.3', 'rtsp_port' => 554, 'channel' => 1, 'site_id' => $site, 'device_id' => $down, 'enabled' => true]);
        CcNotice::create(['kind' => 'blasting', 'level' => 'crit', 'title' => 'Peledakan blok B', 'site_id' => $site, 'starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(60)]);
        CcNotice::create(['kind' => 'cuaca', 'level' => 'warn', 'title' => 'Hujan lebat', 'starts_at' => now()->subHour()]);
        CcNotice::create(['kind' => 'info', 'title' => 'Sudah lewat', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
        CcNotice::create(['kind' => 'info', 'title' => 'Masih lama', 'starts_at' => now()->addDays(3)]);

        $u = $this->user('viewer');
        $this->actingAs($u)->get(route('cc'))->assertOk()->assertSee('MINE COMMAND CENTER')->assertDontSee(route('cc.notices.index'));

        $j = $this->getJson(route('cc.data'))->assertOk()->json();
        $this->assertSame('crit', $j['alarm']['level']);
        $area = collect($j['areas'])->firstWhere('code', 'PIT-CC');
        $this->assertSame('down', $area['state']);
        $this->assertSame(1, $area['down']);
        $this->assertSame(1, $area['cams_bad']);
        $titles = collect($j['notices'])->pluck('title');
        $this->assertSame(['Peledakan blok B', 'Hujan lebat'], $titles->all());
        $this->assertSame('soon', $j['notices'][0]['phase']);
        $this->assertSame('active', $j['notices'][1]['phase']);
        $cam = collect($j['cams'])->firstWhere('name', 'CCTV Pit CC');
        $this->assertSame('Perangkat down', $cam['bad']);
        $this->assertTrue(collect($j['problems'])->contains('title', 'Radio Pit CC down'));
    }

    public function test_kelola_info_dan_akhiri(): void
    {
        $u = $this->user('engineer');
        $this->actingAs($u)->get(route('cc.notices.create', ['jenis' => 'blasting']))->assertOk()->assertSee('value="blasting" selected', false);
        $this->post(route('cc.notices.store'), ['kind' => 'blasting', 'level' => 'crit', 'title' => 'Blasting Pit 2',
            'starts_at' => now()->addMinutes(10)->format('Y-m-d\TH:i'), 'ends_at' => now()->addMinutes(40)->format('Y-m-d\TH:i')])
            ->assertRedirect(route('cc.notices.index'));
        $n = CcNotice::where('title', 'Blasting Pit 2')->firstOrFail();
        $this->get(route('cc.notices.index'))->assertOk()->assertSee('Blasting Pit 2');
        $this->get(route('launcher'))->assertOk()->assertSee(route('cc'))->assertSee('1 info operasional tayang');

        $this->post(route('cc.notices.store'), ['kind' => 'info', 'level' => 'info', 'title' => 'Salah', 'starts_at' => '2026-01-02T10:00', 'ends_at' => '2026-01-02T09:00'])
            ->assertSessionHasErrors('ends_at');

        $this->from(route('cc.notices.index'))->post(route('cc.notices.finish', $n))->assertRedirect(route('cc.notices.index'));
        $n->refresh();
        $this->assertSame('done', $n->phase());
        $this->assertSame(0, CcNotice::onScreen()->whereKey($n->id)->count());
        $this->get(route('cc.notices.index', ['tab' => 'lewat']))->assertOk()->assertSee('Blasting Pit 2');

        $this->delete(route('cc.notices.destroy', $n))->assertRedirect(route('cc.notices.index'));
        $this->assertNull($n->fresh());
    }

    public function test_viewer_tidak_bisa_kelola_info(): void
    {
        $v = $this->user('viewer');
        $this->actingAs($v)->get(route('cc.notices.index'))->assertForbidden();
        $this->post(route('cc.notices.store'), ['kind' => 'info', 'level' => 'info', 'title' => 'x', 'starts_at' => now()->format('Y-m-d\TH:i')])->assertForbidden();
    }
}
