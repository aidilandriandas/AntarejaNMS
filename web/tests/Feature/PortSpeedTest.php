<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Problem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortSpeedTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpProblem(): Problem
    {
        $dev = Device::create(['name' => 'SW CISCO', 'host' => '10.0.0.9']);
        DB::table('interfaces')->insert(['device_id' => $dev->id, 'if_index' => 3, 'name' => 'Te1/0/3', 'speed_bps' => 1000000000, 'speed_max' => 10000000000, 'oper_up' => true, 'admin_up' => true]);

        return Problem::forceCreate(['device_id' => $dev->id, 'kind' => 'port_speed', 'if_index' => 3, 'severity' => 'warning',
            'title' => 'SW CISCO: port Te1/0/3 turun ke 1 Gbps (biasanya 10 Gbps)']);
    }

    public function test_engineer_menerima_kecepatan_baru(): void
    {
        $p = $this->setUpProblem();
        $u = $this->user('engineer');
        $this->actingAs($u)->get(route('problems.index'))->assertOk()->assertSee('Terima kecepatan sekarang');
        $this->actingAs($u)->post(route('problems.port-speed', $p))->assertRedirect();
        $this->assertSame(1000000000, (int) DB::table('interfaces')->where('device_id', $p->device_id)->where('if_index', 3)->value('speed_max'));
    }

    public function test_viewer_tidak_bisa(): void
    {
        $p = $this->setUpProblem();
        $u = $this->user('viewer');
        $this->actingAs($u)->get(route('problems.index'))->assertOk()->assertDontSee('Terima kecepatan sekarang');
        $this->actingAs($u)->post(route('problems.port-speed', $p))->assertForbidden();
    }
}
