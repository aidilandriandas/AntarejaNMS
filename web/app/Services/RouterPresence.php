<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Status tiap IP menurut pembacaan router terakhir: lease DHCP (bound / waiting) digabung dengan tabel ARP
 * (Mapping IP otomatis dan ARP lewat SNMP). Entri dianggap "sekarang" bila ikut di pembacaan terakhir router itu.
 *
 * online   ada lease bound atau ada di ARP sekarang
 * waiting  ada lease DHCP (biasanya statis) tapi klien tidak sedang terhubung
 * off      pernah terlihat, sekarang tidak ada di DHCP maupun ARP
 * Flag nodhcp: online tapi tidak punya lease DHCP di router mana pun (IP statis di klien, atau dari DHCP lain).
 */
class RouterPresence
{
    public const LABEL = ['online' => 'Online', 'waiting' => 'Waiting', 'off' => 'Tidak terhubung'];

    public const TONE = ['online' => 'ok', 'waiting' => 'muted', 'off' => 'muted'];

    /** @return array<string, object{state:string, nodhcp:bool, lease:?string, static:bool, active_at:?string, reporter:?string}> */
    public static function map(?string $cidr = null): array
    {
        $where = $cidr ? 'AND s.ip << ?::cidr' : '';
        $args = $cidr ? [$cidr] : [];
        $rows = DB::select(<<<SQL
            SELECT host(s.ip) AS ip, s.kind, s.status, s.static, s.last_seen, r.name AS reporter,
                s.last_seen >= max(s.last_seen) OVER (PARTITION BY s.reporter_id) - interval '5 minutes' AS current
            FROM ip_seen s JOIN devices r ON r.id = s.reporter_id
            WHERE family(s.ip) = 4 {$where}
        SQL, $args);
        $snmp = DB::select("SELECT DISTINCT host(a.ip) AS ip FROM arp_entries a WHERE family(a.ip) = 4 AND a.last_seen > now() - interval '20 minutes'"
            . ($cidr ? ' AND a.ip << ?::cidr' : ''), $args);
        $hasDhcp = DB::table('ip_seen')->where('kind', 'dhcp')->exists();

        $out = [];
        $get = function (string $ip) use (&$out) {
            return $out[$ip] ??= (object) ['dhcp' => false, 'bound' => false, 'arp' => false, 'lease' => null, 'static' => false, 'active_at' => null, 'reporter' => null, 'seen' => true];
        };
        foreach ($rows as $r) {
            $e = $get($r->ip);
            if ($r->kind === 'dhcp' && $r->current) {
                $e->dhcp = true;
                $e->lease = $r->status;
                $e->static = $e->static || $r->static;
                $e->bound = $e->bound || strtolower((string) $r->status) === 'bound';
                $e->reporter ??= $r->reporter;
            }
            if ($r->kind === 'arp' && $r->current) {
                $e->arp = true;
                $e->reporter ??= $r->reporter;
            }
            if (($r->kind === 'arp' || strtolower((string) $r->status) === 'bound') && (! $e->active_at || $r->last_seen > $e->active_at)) {
                $e->active_at = $r->last_seen;
            }
        }
        foreach ($snmp as $a) {
            $get($a->ip)->arp = true;
        }
        foreach ($out as $e) {
            $e->state = $e->bound || $e->arp ? 'online' : ($e->dhcp ? 'waiting' : 'off');
            $e->nodhcp = $hasDhcp && $e->state === 'online' && ! $e->dhcp;
        }

        return $out;
    }
}
