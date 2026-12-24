<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TopologyLinkTest extends TestCase
{
    use DatabaseTransactions;

    public function test_halaman_punya_mode_sambungkan_dan_popup(): void
    {
        $this->actingAs($this->user('engineer'))->get(route('topology.index'))->assertOk()
            ->assertSee('data-topo-connect aria-pressed', false)->assertSee('id="link-modal"', false)->assertSee('Sambungkan perangkat');
    }

    public function test_viewer_tidak_melihat_tombol_sambungkan(): void
    {
        $this->actingAs($this->user('viewer'))->get(route('topology.index'))->assertOk()
            ->assertDontSee('data-topo-connect aria-pressed', false)->assertDontSee('id="link-modal"', false);
    }

    public function test_sambung_dari_peta_tanpa_pindah_halaman(): void
    {
        $a = DB::table('devices')->insertGetId(['name' => 'SW TOPO A', 'host' => '10.88.0.1']);
        $b = DB::table('devices')->insertGetId(['name' => 'RADIO TOPO B', 'host' => '10.88.0.2']);
        $this->actingAs($this->user('engineer'))->postJson(route('topology.links.store'), ['a_device_id' => $a, 'b_device_id' => $b, 'note' => 'FO hauling'])
            ->assertOk()->assertJson(['ok' => true, 'message' => 'Sambungan SW TOPO A ke RADIO TOPO B ditambahkan.']);
        $this->assertTrue(DB::table('device_links')->where(['a_device_id' => $a, 'b_device_id' => $b, 'note' => 'FO hauling'])->exists());

        $this->postJson(route('topology.links.store'), ['a_device_id' => $a, 'b_device_id' => $a])
            ->assertStatus(422)->assertJsonValidationErrors('b_device_id');
    }

    public function test_token_baru_untuk_form_ajax(): void
    {
        $this->get(route('session.token'))->assertRedirect();
        $r = $this->actingAs($this->user('engineer'))->getJson(route('session.token'))->assertOk();
        $this->assertNotEmpty($r->json('token'));
    }

    private function pairOf(array $graph, int $a, int $b): array
    {
        return collect($graph['edges'])->filter(fn ($e) => ($e['from'] === min($a, $b)) && ($e['to'] === max($a, $b)))->values()->all();
    }

    public function test_putus_sambungan_manual_dan_garis_otomatis(): void
    {
        $a = DB::table('devices')->insertGetId(['name' => 'SW PUTUS A', 'host' => '10.89.0.1']);
        $b = DB::table('devices')->insertGetId(['name' => 'SW PUTUS B', 'host' => '10.89.0.2']);
        $c = DB::table('devices')->insertGetId(['name' => 'AP PUTUS C', 'host' => '10.89.0.3', 'parent_id' => $a]);
        $link = DB::table('device_links')->insertGetId(['a_device_id' => $a, 'b_device_id' => $b]);
        $u = $this->user('engineer');
        $this->actingAs($u);

        $g = $this->getJson(route('topology.data'))->assertOk()->json();
        $this->assertCount(1, $this->pairOf($g, $a, $b));
        $this->assertSame(min($a, $c) . '-' . max($a, $c), $this->pairOf($g, $a, $c)[0]['pair']);

        // manual: baris sambungan dihapus
        $this->postJson(route('topology.cut'), ['pair' => "$a-$b", 'link_id' => $link, 'hide' => false])->assertOk()
            ->assertJson(['message' => 'Sambungan SW PUTUS A ke SW PUTUS B diputus dari peta.']);
        $this->assertFalse(DB::table('device_links')->where('id', $link)->exists());

        // otomatis (induk): disembunyikan per pasangan
        $this->postJson(route('topology.cut'), ['pair' => "$c-$a", 'hide' => true])->assertOk();
        $g = $this->getJson(route('topology.data'))->json();
        $this->assertCount(0, $this->pairOf($g, $a, $b));
        $this->assertCount(0, $this->pairOf($g, $a, $c));
        $this->get(route('topology.index'))->assertSee('1 garis otomatis yang diputus');

        // disambungkan lagi secara manual: garis muncul kembali
        $this->postJson(route('topology.links.store'), ['a_device_id' => $c, 'b_device_id' => $a])->assertOk();
        $this->assertNotEmpty($this->pairOf($this->getJson(route('topology.data'))->json(), $a, $c));
    }

    public function test_viewer_tidak_bisa_memutus(): void
    {
        $a = DB::table('devices')->insertGetId(['name' => 'SW V A', 'host' => '10.89.1.1']);
        $b = DB::table('devices')->insertGetId(['name' => 'SW V B', 'host' => '10.89.1.2']);
        $this->actingAs($this->user('viewer'))->postJson(route('topology.cut'), ['pair' => "$a-$b", 'hide' => true])->assertForbidden();
    }
}
