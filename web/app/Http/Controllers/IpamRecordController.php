<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\IpamImport;
use App\Services\IpamList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** IPAM ala Excel: Daftar IP (catatan vs kenyataan), catatan IP, range peruntukan, dan impor Excel. */
class IpamRecordController extends Controller
{
    private const PER_PAGE = 200;

    public function index(Request $request, IpamList $list)
    {
        $f = $request->only(['q', 'state', 'kind', 'subnet', 'scope', 'router']);
        $rows = $list->rows($f);
        $page = max(1, $request->integer('hal', 1));
        $edit = $request->filled('ubah') ? DB::table('ip_records')->where('ip', (string) $request->query('ubah'))->first() : null;

        return view('ipam.list', [
            'rows' => $rows->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(),
            'total' => $rows->count(),
            'counts' => $rows->countBy('state'),
            'page' => $page, 'pages' => max(1, (int) ceil($rows->count() / self::PER_PAGE)),
            'f' => $f,
            'subnets' => DB::table('subnets')->orderBy('cidr')->get(['id', DB::raw('cidr::text AS cidr'), 'name', 'vlan']),
            'edit' => $edit,
            'prefill' => $edit ? null : $request->query('ip'),
        ]);
    }

    public function csv(Request $request, IpamList $list): StreamedResponse
    {
        $rows = $list->rows($request->only(['q', 'state', 'kind', 'subnet', 'scope', 'router']));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['IP', 'Nama', 'Jenis', 'MAC tercatat', 'MAC terlihat', 'Subnet', 'Peruntukan', 'Lokasi', 'Model', 'Keterangan', 'Status', 'Di router', 'Terakhir aktif', 'Dipantau ANTAREJA']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['ip'], $r['name'], $r['kind'] ? (IpamImport::KINDS[$r['kind']] ?? $r['kind']) : '', $r['mac'], $r['arp_mac'],
                    $r['subnet']?->cidr, $r['purpose'], $r['record']?->location, $r['record']?->model, $r['record']?->note,
                    IpamList::STATES[$r['state']], $r['presence'] ? \App\Services\RouterPresence::LABEL[$r['presence']->state] . ($r['presence']->nodhcp ? ', tanpa lease DHCP' : '') : '', $r['seen'] ? \Illuminate\Support\Carbon::parse($r['seen'])->format('Y-m-d H:i') : '', $r['device'] ? 'ya' : '',
                ]);
            }
            fclose($out);
        }, 'daftar-ip-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'ip' => ['required', 'ip', 'regex:/^\d{1,3}(\.\d{1,3}){3}$/'],
            'name' => ['nullable', 'string', 'max:128'],
            'kind' => ['required', 'in:' . implode(',', array_keys(IpamImport::KINDS))],
            'mac' => ['nullable', 'string', 'max:20'],
            'model' => ['nullable', 'string', 'max:64'],
            'location' => ['nullable', 'string', 'max:128'],
            'note' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:' . implode(',', array_keys(IpamController::IP_STATUS))],
        ], ['ip.regex' => 'Isi alamat IPv4, mis. 10.24.28.30.', 'ip.ip' => 'Isi alamat IPv4, mis. 10.24.28.30.']);
        $d += ['name' => null, 'mac' => null, 'model' => null, 'location' => null, 'note' => null];
        $d['status'] = ($d['status'] ?? null) ?: 'active';
        if ($d['mac'] !== null && $d['mac'] !== '') {
            $d['mac'] = IpamImport::mac($d['mac']) ?? throw ValidationException::withMessages(['mac' => 'Format MAC tidak dikenali, mis. 58:d6:1f:56:d8:9c.']);
        }
        $exists = DB::table('ip_records')->where('ip', $d['ip'])->exists();
        DB::table('ip_records')->upsert([$d + ['source' => 'manual', 'created_at' => now(), 'updated_at' => now()]], ['ip'],
            ['name', 'kind', 'mac', 'model', 'location', 'note', 'status', 'source', 'updated_at']);
        Audit::log($exists ? 'updated' : 'created', "Catatan IP {$d['ip']}" . ($d['name'] ? " ({$d['name']})" : '') . ($exists ? ' diubah' : ' ditambahkan'));

        return redirect()->route('ipam.list', ['q' => $d['ip']])->with('ok', "Catatan {$d['ip']} disimpan.");
    }

    public function destroy(int $record)
    {
        $r = DB::table('ip_records')->where('id', $record)->first();
        abort_unless($r, 404);
        DB::table('ip_records')->where('id', $record)->delete();
        Audit::log('deleted', "Catatan IP {$r->ip} dihapus");

        return back()->with('ok', "Catatan {$r->ip} dihapus.");
    }

    public function storeRange(Request $request, int $subnet)
    {
        $s = DB::selectOne('SELECT id, cidr::text AS cidr FROM subnets WHERE id = ?', [$subnet]);
        abort_unless($s, 404);
        $d = $this->rangeData($request, $s->cidr);
        DB::table('ip_ranges')->insert($d + ['subnet_id' => $subnet]);
        Audit::log('created', "Range {$d['start_ip']} sampai {$d['end_ip']} ({$d['purpose']}) di subnet {$s->cidr}");

        return back()->with('ok', "Range {$d['purpose']} ditambahkan.");
    }

    public function updateRange(Request $request, int $range)
    {
        $r = DB::table('ip_ranges')->where('id', $range)->first();
        abort_unless($r, 404);
        $cidr = DB::table('subnets')->where('id', $r->subnet_id)->value(DB::raw('cidr::text'));
        $d = $this->rangeData($request, $cidr);
        DB::table('ip_ranges')->where('id', $range)->update($d);
        Audit::log('updated', "Range {$r->purpose} di subnet {$cidr} diubah jadi {$d['start_ip']} sampai {$d['end_ip']} ({$d['purpose']})");

        return redirect()->route('ipam.show', $r->subnet_id)->with('ok', "Range {$d['purpose']} disimpan.");
    }

    private function rangeData(Request $request, string $cidr): array
    {
        $d = $request->validate([
            'start_ip' => ['required', 'ip'], 'end_ip' => ['required', 'ip'],
            'purpose' => ['required', 'string', 'max:64'], 'note' => ['nullable', 'string', 'max:255'],
        ], [], ['start_ip' => 'IP awal', 'end_ip' => 'IP akhir', 'purpose' => 'peruntukan']);
        foreach (['start_ip', 'end_ip'] as $k) {
            if (! IpamImport::ip($d[$k]) || ! IpamImport::inCidr($d[$k], $cidr)) {
                throw ValidationException::withMessages([$k => "Harus di dalam {$cidr}."]);
            }
        }
        if (ip2long($d['start_ip']) > ip2long($d['end_ip'])) {
            throw ValidationException::withMessages(['end_ip' => 'IP akhir harus sesudah IP awal.']);
        }
        $d += ['note' => null];

        return $d;
    }

    public function destroyRange(int $range)
    {
        $r = DB::table('ip_ranges')->where('id', $range)->first();
        abort_unless($r, 404);
        DB::table('ip_ranges')->where('id', $range)->delete();
        Audit::log('deleted', "Range {$r->start_ip} sampai {$r->end_ip} ({$r->purpose}) dihapus");

        return back()->with('ok', "Range {$r->purpose} dihapus.");
    }

    // ---------------------------------------------------------------- impor Excel

    public function importForm(Request $request, IpamImport $imp)
    {
        $data = $request->session()->get('ipam_import');
        $sync = (bool) $request->session()->get('ipam_import_sync', true);

        return view('ipam.import', [
            'plan' => $data ? $imp->plan($data, $sync) : null,
            'fileName' => $request->session()->get('ipam_import_name'),
            'sync' => $sync,
            'records' => DB::table('ip_records')->selectRaw('source, count(*) AS n')->groupBy('source')->pluck('n', 'source'),
        ]);
    }

    public function preview(Request $request, IpamImport $imp)
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:xlsx']],
            ['file.max' => 'Berkas maksimal 10 MB.', 'file.extensions' => 'Pilih berkas Excel .xlsx. File .xls lama: buka di Excel lalu Simpan sebagai .xlsx.'], ['file' => 'berkas']);
        try {
            $data = $imp->parse($request->file('file')->getRealPath());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        // Hanya hasil baca (tanpa kolom user/password) yang disimpan di sesi, bukan berkasnya
        $request->session()->put('ipam_import', $data);
        $request->session()->put('ipam_import_name', mb_substr($request->file('file')->getClientOriginalName(), 0, 120));
        $request->session()->put('ipam_import_sync', $request->boolean('sync'));

        return redirect()->route('ipam.import');
    }

    public function apply(Request $request, IpamImport $imp)
    {
        $data = $request->session()->get('ipam_import');
        if (! $data) {
            return redirect()->route('ipam.import')->withErrors(['file' => 'Pratinjau kedaluwarsa, unggah ulang berkasnya.']);
        }
        $sync = (bool) $request->session()->get('ipam_import_sync', true);
        $n = $imp->apply($data, $sync);
        $name = $request->session()->get('ipam_import_name');
        $request->session()->forget(['ipam_import', 'ipam_import_name', 'ipam_import_sync']);
        Audit::log('updated', "Impor IPAM dari Excel {$name}: {$n['subnets']} subnet, {$n['ranges']} range, {$n['records']} catatan IP" . ($n['deleted'] ? ", {$n['deleted']} catatan lama dihapus" : ''));

        return redirect()->route('ipam.list')->with('ok', "Impor selesai: {$n['subnets']} subnet, {$n['ranges']} range peruntukan, {$n['records']} catatan IP"
            . ($n['deleted'] ? ", {$n['deleted']} catatan impor lama yang tidak ada di berkas dihapus" : '') . '.');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(['ipam_import', 'ipam_import_name', 'ipam_import_sync']);

        return redirect()->route('ipam.import');
    }
}
