<?php

namespace Tests\Feature;

use App\Support\Fitur;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FiturTest extends TestCase
{
    use DatabaseTransactions;

    public function test_bawaan_ack_dampak_runbook_mati(): void
    {
        Fitur::$force = null;
        Fitur::forget();
        $dev = DB::table('devices')->insertGetId(['name' => 'sw-fitur', 'host' => '10.88.0.1', 'category' => 'access']);
        $pid = DB::table('problems')->insertGetId(['device_id' => $dev, 'kind' => 'snmp', 'severity' => 'warning', 'title' => 'sw-fitur: CPU 84 %', 'started_at' => now()]);
        $admin = $this->user('admin');

        $page = $this->actingAs($admin)->get('/problem')->assertOk()->assertSee('sw-fitur: CPU 84 %');
        $page->assertDontSee('belum ACK')->assertDontSee('Hanya belum ACK')->assertDontSee('ACK problem')->assertDontSee('ACK menghentikan eskalasi');
        $this->get('/')->assertOk()->assertDontSee('>Dampak<', false)->assertDontSee('>Runbook<', false);
        $this->get('/dampak')->assertNotFound();
        $this->get('/runbook')->assertNotFound();
        foreach (['/vlan', '/flow', '/versi', '/piket'] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->get('/')->assertDontSee('VLAN &amp; STP', false)->assertDontSee('Flow trafik')->assertDontSee('Versi &amp; jam', false)->assertDontSee('Jadwal piket');
        $this->post("/problem/{$pid}/ack", ['note' => 'x'])->assertNotFound();
        DB::table('system_status')->updateOrInsert(['key' => 'collector'], ['value' => '{}', 'updated_at' => now()]);
        $this->get('/noc/data')->assertOk()->assertJsonPath('alarm.text', '1 problem aktif');

        // admin menyalakan lagi dari halaman Sistem
        $this->put('/sistem/fitur', ['fitur' => ['ack', 'runbook']])->assertSessionHas('ok');
        Fitur::forget();
        $this->get('/problem')->assertSee('belum ACK');
        $this->get('/runbook')->assertOk();
        $this->get('/dampak')->assertNotFound();
        $this->get('/vlan')->assertNotFound();
        $this->put('/sistem/fitur', ['fitur' => ['vlan', 'piket']]);
        Fitur::forget();
        $this->get('/vlan')->assertOk();
        $this->get('/piket')->assertOk();
        $this->actingAs($this->user('viewer'))->put('/sistem/fitur', ['fitur' => ['dampak']]);
        Fitur::forget();
        $this->assertFalse(Fitur::dampak());
    }
}
