<?php

namespace Tests\Feature;

use App\Models\WebLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LauncherTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_berisi_tombol_web_dan_tersembunyi_dari_menu(): void
    {
        WebLink::create(['name' => 'Grafana Tambang', 'url' => 'https://grafana.tambang.local:3000/d/abc', 'description' => 'Grafik produksi', 'color' => 'green']);

        $this->actingAs($this->user('viewer'))->get(route('launcher'))->assertOk()
            ->assertSee(route('cc'))->assertDontSee('Catatan pekerjaan tim')
            ->assertSee('Grafana Tambang')->assertSee('https://grafana.tambang.local:3000/d/abc', false)
            ->assertSee('grafana.tambang.local:3000')->assertSee('noopener noreferrer', false)->assertSee('GT')
            ->assertDontSee(route('launcher.links.create'));
    }

    public function test_tambah_ubah_hapus_web(): void
    {
        $u = $this->user('engineer');
        $this->actingAs($u)->get(route('launcher'))->assertOk()->assertSee(route('launcher.links.create'));
        $this->get(route('launcher.links.create'))->assertOk();

        $this->post(route('launcher.links.store'), ['name' => 'Tiket IT', 'url' => 'http://192.168.20.50:8080', 'color' => 'blue', 'sort' => 10, 'new_tab' => '1'])
            ->assertRedirect(route('launcher'));
        $link = WebLink::where('name', 'Tiket IT')->firstOrFail();
        $this->assertTrue($link->new_tab);
        $this->assertSame('192.168.20.50:8080', $link->host());

        $this->put(route('launcher.links.update', $link), ['name' => 'Tiket IT', 'url' => 'https://tiket.local', 'color' => 'red', 'sort' => 5])
            ->assertRedirect(route('launcher.links.index'));
        $link->refresh();
        $this->assertSame('https://tiket.local', $link->url);
        $this->assertFalse($link->new_tab);
        $this->get(route('launcher.links.index'))->assertOk()->assertSee('https://tiket.local');

        $this->delete(route('launcher.links.destroy', $link))->assertRedirect(route('launcher.links.index'));
        $this->assertNull($link->fresh());
    }

    public function test_alamat_selain_http_ditolak(): void
    {
        $u = $this->user('engineer');
        foreach (['javascript:alert(1)', 'ftp://files.local', 'grafana.local'] as $bad) {
            $this->actingAs($u)->post(route('launcher.links.store'), ['name' => 'Jahat', 'url' => $bad, 'color' => 'blue'])->assertSessionHasErrors('url');
        }
        $this->assertFalse(WebLink::where('name', 'Jahat')->exists());
    }

    public function test_viewer_tidak_bisa_mengatur(): void
    {
        $v = $this->user('viewer');
        $this->actingAs($v)->get(route('launcher.links.index'))->assertForbidden();
        $this->post(route('launcher.links.store'), ['name' => 'x', 'url' => 'https://x.local', 'color' => 'blue'])->assertForbidden();
    }

    public function test_job_sudah_dihapus_dan_menu_dashboard_disembunyikan(): void
    {
        $this->actingAs($this->user('engineer'))->get('/job')->assertNotFound();
        $this->get('/job/daftar')->assertNotFound();
        $html = $this->get(route('problems.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('href="' . route('launcher') . '"', $html);
        $this->assertStringContainsString('href="' . route('cc') . '"', $html);
    }
}
