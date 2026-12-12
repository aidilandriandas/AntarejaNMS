<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/** IPAM ala Excel: impor mapping VLAN + sheet perangkat, Daftar IP (catatan vs kenyataan), range peruntukan. */
class IpamExcelTest extends TestCase
{
    use DatabaseTransactions;

    /** Buat .xlsx sederhana: [nama sheet => [[sel, ...], ...]] (string memakai shared strings, angka apa adanya). */
    private function xlsx(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ipx') . '.xlsx';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $strings = [];
        $sid = function (string $s) use (&$strings) {
            $i = array_search($s, $strings, true);
            if ($i === false) {
                $strings[] = $s;
                $i = count($strings) - 1;
            }

            return $i;
        };
        $wbSheets = $rels = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach ($rows as $ri => $row) {
                $r = $ri + 1;
                $xml .= "<row r=\"{$r}\">";
                foreach ($row as $ci => $v) {
                    if ($v === null) {
                        continue;
                    }
                    $ref = chr(65 + $ci) . $r;
                    $xml .= is_string($v) ? "<c r=\"{$ref}\" t=\"s\"><v>{$sid($v)}</v></c>" : "<c r=\"{$ref}\"><v>{$v}</v></c>";
                }
                $xml .= '</row>';
            }
            $z->addFromString("xl/worksheets/sheet{$n}.xml", $xml . '</sheetData></worksheet>');
            $wbSheets .= '<sheet name="' . htmlspecialchars($name) . "\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbSheets . '</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $ss = '';
        foreach ($strings as $s) {
            $ss .= '<si><t>' . htmlspecialchars($s) . '</t></si>';
        }
        $z->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $ss . '</sst>');
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $z->close();

        return $path;
    }

    private function workbook(): string
    {
        return $this->xlsx([
            'Dashboard' => [['Inventaris'], ['IP tersedia', 7672]],
            'Mapping VLAN' => [
                ['Mapping VLAN'], ['Satu baris per range'],
                ['No', 'Interface', 'VLAN ID', 'Nama VLAN', 'Network', 'Gateway', 'Range IP', 'Peruntukan', 'IP Awal', 'IP Akhir', 'Keterangan'],
                [1, 'Vlan', 20, 'OFFICE', '10.66.4.0/22', '10.66.4.1', '10.66.4.2 - 10.66.4.254', 'Printer', '10.66.4.2', '10.66.4.254', null],
                [null, null, null, null, null, null, '10.66.5.2 - 10.66.5.254', 'PC SH', '10.66.5.2', '10.66.5.254', null],
                [2, 'Bridge Trunk', '-', 'SWITCH', '10.66.28.0/24', '10.66.28.1', null, 'SWITCH', '10.66.28.2', '10.66.28.254', null],
                [null, null, null, null, '10.66.29.0/24', '10.66.29.1', null, 'SPARE', '10.66.29.2', '10.66.29.254', 'SPARE'],
            ],
            'Switch' => [
                ['Switch'], ['Nomor dan VLAN terisi otomatis'], [],
                ['No', 'Nama Switch', 'IP Manajemen', 'VLAN', 'MAC Address', 'Merk / Model', 'Lokasi', 'User', 'Password', 'Keterangan'],
                [1, 'SW - KOPPA', '10.66.28.11', 1, '58-D6-1F-56-D8-9C', 'USW Ultra', 'Koppa', 'admin', 'rahasia123', null],
                [2, 'SW - IPD', '10.66.28.12', 1, '1c:6a:1b:67:a8:17', 'USW Ultra', 'IPD 39', 'admin', 'rahasia123', 'lantai 2'],
                [3, null, '10.66.28.13', 1, null, null, null, null, null, null],
            ],
            'Kamera CCTV' => [
                ['Daftar Kamera'],
                ['Nama Kamera', 'IP Kamera', 'Status', 'Titik Pemasangan', 'Area Kamera', 'Merek / Model', 'MAC Address', 'User', 'Password'],
                ['GERBANG', '192.168.70.10', 'Aktif', null, 'Mess', 'DS-2CD1027', '08:3b:c1:49:0b:77', 'admin', 'Ipcam$rahasia'],
            ],
            'Daftar IP' => [['No', 'IP Address', 'Perangkat'], [1, '10.66.28.99', 'turunan']],
        ]);
    }

    public function test_impor_excel_pratinjau_lalu_simpan(): void
    {
        $admin = $this->user('admin');
        $viewer = $this->user('viewer');
        $file = new UploadedFile($this->workbook(), 'MAPPING_IP.xlsx', null, null, true);

        $this->actingAs($admin)->post('/ipam/impor', ['file' => $file, 'sync' => '1'])->assertRedirect('/ipam/impor');
        $this->assertStringNotContainsString('rahasia', json_encode(session('ipam_import')));
        $this->assertSame(0, DB::table('ip_records')->where('ip', '10.66.28.11')->count()); // belum disimpan

        $page = $this->get('/ipam/impor')->assertOk()->assertSee('Pratinjau MAPPING_IP.xlsx');
        $page->assertSee('3 baru')->assertSee('nama dan MAC kosong')->assertSee('192.168.70.0/24 (1 IP)');

        $this->post('/ipam/impor/terapkan')->assertRedirect('/ipam/daftar-ip')->assertSessionHas('ok');

        $s = DB::table('subnets')->where('cidr', '10.66.4.0/22')->first();
        $this->assertSame(20, $s->vlan);
        $this->assertSame('OFFICE', $s->vlan_name);
        $this->assertSame('10.66.4.1', (string) $s->gateway);
        $this->assertSame(['Printer', 'PC SH'], DB::table('ip_ranges')->where('subnet_id', $s->id)->orderBy('start_ip')->pluck('purpose')->all());
        $this->assertSame('SPARE', DB::table('subnets')->where('cidr', '10.66.29.0/24')->value('note'));
        $this->assertNull(DB::table('subnets')->where('cidr', '10.66.28.0/24')->value('vlan'));

        $sw = DB::table('ip_records')->where('ip', '10.66.28.11')->first();
        $this->assertSame(['SW - KOPPA', 'switch', '58:d6:1f:56:d8:9c', 'USW Ultra', 'Koppa', 'excel'], [$sw->name, $sw->kind, $sw->mac, $sw->model, $sw->location, $sw->source]);
        $cam = DB::table('ip_records')->where('ip', '192.168.70.10')->first();
        $this->assertSame(['kamera', 'Mess'], [$cam->kind, $cam->location]);
        $this->assertSame(0, DB::table('ip_records')->whereIn('ip', ['10.66.28.13', '10.66.28.99'])->count());
        $this->assertSame(0, DB::table('ip_records')->where(fn ($q) => $q->where('note', 'like', '%rahasia%')->orWhere('name', 'like', '%rahasia%')->orWhere('model', 'like', '%rahasia%'))->count());

        // impor ulang dengan "samakan": catatan impor yang hilang dari berkas dihapus, catatan manual tetap
        DB::table('ip_records')->insert(['ip' => '10.66.28.50', 'name' => 'manual', 'kind' => 'lain', 'source' => 'manual']);
        DB::table('ip_records')->insert(['ip' => '10.66.28.51', 'name' => 'lama', 'kind' => 'lain', 'source' => 'excel']);
        $this->post('/ipam/impor', ['file' => new UploadedFile($this->workbook(), 'MAPPING_IP.xlsx', null, null, true), 'sync' => '1']);
        $this->get('/ipam/impor')->assertSee('catatan impor lama yang tidak ada di berkas');
        $this->post('/ipam/impor/terapkan');
        $this->assertSame(1, DB::table('ip_records')->where('ip', '10.66.28.50')->count());
        $this->assertSame(0, DB::table('ip_records')->where('ip', '10.66.28.51')->count());

        $this->flushSession();
        $this->actingAs($viewer)->get('/ipam/impor')->assertForbidden();
        $this->post('/ipam/impor/terapkan')->assertForbidden();
    }

    public function test_berkas_bukan_excel_ditolak(): void
    {
        $this->actingAs($this->user('admin'));
        $p = tempnam(sys_get_temp_dir(), 'ipx') . '.xlsx';
        file_put_contents($p, 'bukan zip');
        $this->post('/ipam/impor', ['file' => new UploadedFile($p, 'x.xlsx', null, null, true)])->assertSessionHasErrors('file');
        $this->post('/ipam/impor', ['file' => UploadedFile::fake()->create('x.csv', 1)])->assertSessionHasErrors('file');
        $empty = $this->xlsx(['Lain' => [['Halo']]]);
        $this->post('/ipam/impor', ['file' => new UploadedFile($empty, 'x.xlsx', null, null, true)])->assertSessionHasErrors('file');
    }

    public function test_daftar_ip_catatan_dan_kenyataan(): void
    {
        $admin = $this->user('admin');
        $sid = DB::table('subnets')->insertGetId(['cidr' => '10.67.1.0/24', 'name' => 'Kantor', 'vlan' => 20, 'gateway' => '10.67.1.1']);
        DB::table('ip_ranges')->insert(['subnet_id' => $sid, 'start_ip' => '10.67.1.2', 'end_ip' => '10.67.1.20', 'purpose' => 'Printer']);
        $r = DB::table('devices')->insertGetId(['name' => 'rtr-kantor', 'host' => '10.67.0.1', 'category' => 'router']);
        DB::table('ip_records')->insert([
            ['ip' => '10.67.1.2', 'name' => 'PRN-COCOK', 'kind' => 'printer', 'mac' => 'aa:aa:aa:aa:aa:01', 'source' => 'manual'],
            ['ip' => '10.67.1.3', 'name' => 'PRN-BEDA', 'kind' => 'printer', 'mac' => 'aa:aa:aa:aa:aa:02', 'source' => 'manual'],
            ['ip' => '10.67.1.4', 'name' => 'PRN-MATI', 'kind' => 'printer', 'mac' => null, 'source' => 'manual'],
        ]);
        foreach ([['10.67.1.2', 'aa:aa:aa:aa:aa:01'], ['10.67.1.3', 'bb:bb:bb:bb:bb:02'], ['10.67.1.9', 'cc:cc:cc:cc:cc:09']] as $i => [$ip, $mac]) {
            DB::table('arp_entries')->insert(['reporter_id' => $r, 'if_index' => 1, 'ip' => $ip, 'mac' => $mac, 'last_seen' => now()]);
        }

        $page = $this->actingAs($this->user('viewer'))->get('/ipam/daftar-ip?subnet=' . $sid)->assertOk();
        $page->assertSee('PRN-COCOK')->assertSee('terlihat bb:bb:bb:bb:bb:02')->assertSee('PRN-MATI')->assertSee('10.67.1.9')->assertSee('Printer');
        $rows = app(\App\Services\IpamList::class)->rows(['subnet' => $sid])->keyBy('ip');
        $this->assertSame(['ok', 'mac', 'quiet', 'new'], [$rows['10.67.1.2']['state'], $rows['10.67.1.3']['state'], $rows['10.67.1.4']['state'], $rows['10.67.1.9']['state']]);
        $this->get('/ipam/daftar-ip?state=mac')->assertSee('PRN-BEDA')->assertDontSee('PRN-MATI');
        $csv = $this->get('/ipam/daftar-ip.csv?subnet=' . $sid)->assertOk()->streamedContent();
        $this->assertStringContainsString('10.67.1.4,PRN-MATI,Printer', $csv);

        // catat IP baru dari daftar, lalu ubah, lalu hapus
        $this->actingAs($this->user('viewer'))->post('/ipam/catatan', ['ip' => '10.67.1.9', 'kind' => 'lain']);
        $this->assertSame(0, DB::table('ip_records')->where('ip', '10.67.1.9')->count());
        $this->actingAs($admin)->post('/ipam/catatan', ['ip' => '10.67.1.9', 'name' => 'PC-BARU', 'kind' => 'lain', 'mac' => 'CC-CC-CC-CC-CC-09'])->assertSessionHas('ok');
        $this->assertSame('cc:cc:cc:cc:cc:09', DB::table('ip_records')->where('ip', '10.67.1.9')->value('mac'));
        $this->post('/ipam/catatan', ['ip' => '10.67.1.9', 'name' => 'PC-GANTI', 'kind' => 'lain', 'mac' => 'zz'])->assertSessionHasErrors('mac');
        $this->post('/ipam/catatan', ['ip' => '10.67.1.9', 'name' => 'PC-GANTI', 'kind' => 'lain']);
        $this->assertSame('PC-GANTI', DB::table('ip_records')->where('ip', '10.67.1.9')->value('name'));
        $this->get('/ipam/daftar-ip?ubah=10.67.1.9')->assertSee('Ubah catatan 10.67.1.9');
        $id = DB::table('ip_records')->where('ip', '10.67.1.9')->value('id');
        $this->delete("/ipam/catatan/{$id}")->assertSessionHas('ok');
        $this->assertSame(0, DB::table('ip_records')->where('ip', '10.67.1.9')->count());

        // halaman subnet: range, IP kosong berikutnya, gateway tidak dianggap kosong
        $show = $this->get("/ipam/subnet/{$sid}")->assertOk()->assertSee('10.67.1.2 sampai 10.67.1.20')->assertSee('gateway 10.67.1.1');
        $this->assertStringContainsString('ip=10.67.1.5', $show->getContent()); // .2-.4 terpakai/tercatat
        $this->post("/ipam/subnet/{$sid}/range", ['start_ip' => '10.67.2.1', 'end_ip' => '10.67.2.9', 'purpose' => 'x'])->assertSessionHasErrors('start_ip');
        $this->post("/ipam/subnet/{$sid}/range", ['start_ip' => '10.67.1.30', 'end_ip' => '10.67.1.40', 'purpose' => 'CCTV'])->assertSessionHas('ok');
        $rid = DB::table('ip_ranges')->where('purpose', 'CCTV')->value('id');
        $this->get("/ipam/subnet/{$sid}?range={$rid}")->assertOk()->assertSee('Ubah range CCTV')->assertSee('Ubah range Printer')->assertSee('Simpan range');
        $this->put("/ipam/range/{$rid}", ['start_ip' => '10.67.1.30', 'end_ip' => '10.67.2.40', 'purpose' => 'CCTV'])->assertSessionHasErrors('end_ip');
        $this->put("/ipam/range/{$rid}", ['start_ip' => '10.67.1.31', 'end_ip' => '10.67.1.50', 'purpose' => 'CCTV Pit'])->assertRedirect("/ipam/subnet/{$sid}");
        $this->assertSame(['10.67.1.31', '10.67.1.50', 'CCTV Pit'], array_values((array) DB::table('ip_ranges')->where('id', $rid)->first(['start_ip', 'end_ip', 'purpose'])));
        $this->delete("/ipam/range/{$rid}")->assertSessionHas('ok');
        $this->put("/ipam/subnet/{$sid}", ['gateway' => '10.99.0.1'])->assertSessionHasErrors('gateway');
    }
}
