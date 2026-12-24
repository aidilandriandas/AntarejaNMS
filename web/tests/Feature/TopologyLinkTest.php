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
}
