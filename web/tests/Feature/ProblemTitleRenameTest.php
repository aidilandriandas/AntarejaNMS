<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Problem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProblemTitleRenameTest extends TestCase
{
    use DatabaseTransactions;

    public function test_judul_problem_ikut_nama_perangkat(): void
    {
        $d = Device::create(['name' => 'Radio Pit A', 'host' => '10.9.0.7']);
        $other = Device::create(['name' => 'Radio Pit AB', 'host' => '10.9.0.8']);
        $open = Problem::forceCreate(['device_id' => $d->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'Radio Pit A down', 'started_at' => now()]);
        $old = Problem::forceCreate(['device_id' => $d->id, 'kind' => 'port_down', 'severity' => 'high', 'title' => 'Radio Pit A: port ether2 putus',
            'started_at' => now()->subDay(), 'resolved_at' => now()->subHours(20)]);
        $custom = Problem::forceCreate(['device_id' => $d->id, 'kind' => 'custom', 'severity' => 'warning', 'title' => 'Suhu panel tinggi', 'started_at' => now()]);
        $foreign = Problem::forceCreate(['device_id' => $other->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'Radio Pit AB down', 'started_at' => now()]);

        $d->update(['name' => 'RD-PIT-A-01']);

        $this->assertSame('RD-PIT-A-01 down', $open->fresh()->title);
        $this->assertSame('RD-PIT-A-01: port ether2 putus', $old->fresh()->title);
        $this->assertSame('Suhu panel tinggi', $custom->fresh()->title);
        $this->assertSame('Radio Pit AB down', $foreign->fresh()->title);

        // ganti host saja tidak menyentuh judul
        $d->update(['host' => '10.9.0.9']);
        $this->assertSame('RD-PIT-A-01 down', $open->fresh()->title);
    }
}
