<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Problem;
use App\Support\Fitur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DownHistoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_riwayat_down_jam_down_jam_up_dan_lama(): void
    {
        $a = Device::create(['name' => 'AP PONDOK GL 08', 'host' => '10.24.29.8']);
        $b = Device::create(['name' => 'EXCA E5514', 'host' => '10.24.30.14']);
        Problem::forceCreate(['device_id' => $a->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'AP PONDOK GL 08 down',
            'started_at' => now()->subDay()->setTime(8, 10, 5), 'resolved_at' => now()->subDay()->setTime(8, 42, 11)]);
        Problem::forceCreate(['device_id' => $b->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'EXCA E5514 down', 'started_at' => now()->subMinutes(75)]);
        Problem::forceCreate(['device_id' => $b->id, 'kind' => 'latency', 'severity' => 'warning', 'title' => 'latensi', 'started_at' => now()->subMinutes(5)]);
        Problem::forceCreate(['device_id' => $a->id, 'kind' => 'down', 'severity' => 'high', 'title' => 'lama sekali', 'started_at' => now()->subDays(40), 'resolved_at' => now()->subDays(39)]);

        $r = $this->actingAs($this->user('viewer'))->get(route('problems.downs'))->assertOk()
            ->assertSee('AP PONDOK GL 08')->assertSee('08:10:05')->assertSee('08:42:11')->assertSee('32 menit')
            ->assertSee('EXCA E5514')->assertSee('Masih down')->assertSee('1 jam 15 menit')
            ->assertDontSee('latensi');
        $this->assertSame(2, $r->viewData('stats')['events']);
        $this->assertSame(1, $r->viewData('stats')['still']);

        $this->get(route('problems.downs', ['status' => 'up']))->assertSee('AP PONDOK GL 08')->assertDontSee('EXCA E5514');
        $this->get(route('problems.downs', ['dari' => now()->subDays(45)->format('Y-m-d')]))->assertOk();
        $this->assertSame(3, $this->get(route('problems.downs', ['dari' => now()->subDays(45)->format('Y-m-d')]))->viewData('stats')['events']);

        $csv = $this->get(route('problems.downs.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"AP PONDOK GL 08";10.24.29.8', $csv);
        $this->assertStringContainsString('masih down', $csv);
    }

    public function test_insiden_bisa_dimatikan(): void
    {
        Fitur::$force = array_merge((array) Fitur::$force, ['insiden' => false]);
        $u = $this->user('engineer');
        $this->actingAs($u)->get(route('problems.index'))->assertOk()->assertSee('Riwayat down')
            ->assertDontSee('Buat insiden')->assertDontSee('Insiden bulanan');
        $this->get(route('incidents.index'))->assertNotFound();
        $this->get(route('reports.incidents'))->assertNotFound();
    }
}
