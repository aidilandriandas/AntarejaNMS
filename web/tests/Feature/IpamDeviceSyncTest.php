<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IpamDeviceSyncTest extends TestCase
{
    use DatabaseTransactions;

    private function rec(string $ip): ?object
    {
        return DB::table('ip_records')->where('ip', $ip)->first();
    }

    public function test_tambah_ubah_hapus_perangkat_tercatat_di_ipam(): void
    {
        $d = Device::create(['name' => 'CAM Gerbang', 'host' => '10.24.26.50', 'category' => 'cctv']);
        $r = $this->rec('10.24.26.50');
        $this->assertSame('device', $r->source);
        $this->assertSame('CAM Gerbang', $r->name);
        $this->assertSame('kamera', $r->kind);

        $d->update(['name' => 'CAM Gerbang Utama']);
        $this->assertSame('CAM Gerbang Utama', $this->rec('10.24.26.50')->name);

        // IP diganti: catatan pindah
        $d->update(['host' => '10.24.26.51']);
        $this->assertNull($this->rec('10.24.26.50'));
        $this->assertSame('CAM Gerbang Utama', $this->rec('10.24.26.51')->name);

        $d->delete();
        $this->assertNull($this->rec('10.24.26.51'));

        // Host nama DNS: tidak dicatat
        Device::create(['name' => 'fms', 'host' => 'fms.tambang.local']);
        $this->assertSame(0, DB::table('ip_records')->where('name', 'fms')->count());
    }

    public function test_catatan_excel_dan_manual_tidak_ditimpa(): void
    {
        DB::table('ip_records')->insert(['ip' => '10.24.28.30', 'name' => 'SW Gudang (Excel)', 'kind' => 'switch', 'mac' => 'aa:bb:cc:dd:ee:ff', 'source' => 'excel']);
        $d = Device::create(['name' => 'SW-GDG', 'host' => '10.24.28.30', 'category' => 'access']);
        $r = $this->rec('10.24.28.30');
        $this->assertSame('excel', $r->source);
        $this->assertSame('SW Gudang (Excel)', $r->name);
        $d->delete();
        $this->assertNotNull($this->rec('10.24.28.30'), 'catatan Excel tetap ada walau perangkat dihapus');
    }

    public function test_dua_perangkat_satu_ip(): void
    {
        $a = Device::create(['name' => 'A', 'host' => '10.24.29.9']);
        Device::create(['name' => 'B', 'host' => '10.24.29.9']);
        $a->delete();
        $this->assertNotNull($this->rec('10.24.29.9'), 'masih dipakai perangkat B');
    }
}
