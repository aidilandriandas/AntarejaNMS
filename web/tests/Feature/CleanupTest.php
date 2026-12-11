<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Hapus backup dari web dan sembunyikan tetangga LLDP luar di topologi. */
class CleanupTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hapus_backup(): void
    {
        $ok = DB::table('backups')->insertGetId(['kind' => 'scheduled', 'status' => 'ok', 'file' => 'antareja-20261201-013000.dump', 'size_bytes' => 1000]);
        $bad = DB::table('backups')->insertGetId(['kind' => 'manual', 'status' => 'failed', 'error' => 'x']);
        $run = DB::table('backups')->insertGetId(['kind' => 'manual', 'status' => 'running']);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/backup')->assertOk()->assertSee('Hapus <span data-check-n>0</span> backup', false);
        $this->actingAs($this->user('viewer'))->post('/backup/hapus', ['ids' => [$ok]]);
        $this->assertSame('ok', DB::table('backups')->where('id', $ok)->value('status'));

        $this->actingAs($admin)->post('/backup/hapus', ['ids' => [$ok, $bad, $run]])->assertSessionHas('ok');
        $this->assertSame('delete', DB::table('backups')->where('id', $ok)->value('status'));
        $this->assertSame('deleted', DB::table('backups')->where('id', $bad)->value('status'));
        $this->assertSame('running', DB::table('backups')->where('id', $run)->value('status'));
        $this->get('/backup')->assertSee('sedang dihapus');
    }

    public function test_sembunyikan_tetangga_luar(): void
    {
        $sw = DB::table('devices')->insertGetId(['name' => 'sw-core-x', 'host' => '10.77.0.1', 'category' => 'access', 'snmp_enabled' => true]);
        foreach (['AP-TETANGGA', 'PC-ORANG'] as $i => $n) {
            DB::table('neighbors')->insert(['device_id' => $sw, 'local_if_index' => $i + 1, 'protocol' => 'lldp', 'remote_name' => $n, 'remote_ip' => "10.99.0.{$i}"]);
        }
        Setting::put('topology.hidden', []);
        $admin = $this->user('admin');

        $g = $this->actingAs($admin)->getJson('/topologi/data')->assertOk()->json();
        $this->assertCount(0, collect($g['nodes'])->where('state', 'external'));
        $this->assertSame(2, $g['stats']['unknown_neighbors']);

        $g = $this->getJson('/topologi/data?ext=1')->json();
        $this->assertCount(2, collect($g['nodes'])->where('state', 'external'));

        $this->postJson('/topologi/sembunyikan', ['label' => 'PC-ORANG'])->assertOk();
        $g = $this->getJson('/topologi/data?ext=1')->json();
        $this->assertSame(['AP-TETANGGA'], collect($g['nodes'])->where('state', 'external')->pluck('label')->values()->all());
        $this->get('/topologi')->assertSee('1 tetangga luar disembunyikan');

        $this->actingAs($this->user('viewer'))->postJson('/topologi/sembunyikan', ['label' => 'AP-TETANGGA']);
        $this->assertSame(['PC-ORANG'], Setting::get('topology.hidden'));
        $this->actingAs($admin)->delete('/topologi/sembunyikan')->assertSessionHas('ok');
        $this->assertSame([], Setting::get('topology.hidden'));
    }
}
