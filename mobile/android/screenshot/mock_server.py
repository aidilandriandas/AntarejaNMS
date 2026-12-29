"""Server tiruan /api/m/v1 untuk screenshot aplikasi di emulator (data contoh, bukan data asli)."""
import hashlib, json, os, ssl, sys, threading
from datetime import datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

WITA = timezone(timedelta(hours=8))
now = datetime.now(WITA)

def t(minutes):
    return (now - timedelta(minutes=minutes)).isoformat(timespec="seconds")

def p(i, sev, title, device, host, site, mins, detail="", acked=None, kind="down", resolved=None, dur=0):
    return {"id": i, "severity": sev, "title": title, "detail": detail, "kind": kind, "device": device, "host": host,
            "site": site, "started_at": t(mins), "resolved_at": t(resolved) if resolved is not None else None,
            "acked_at": t(acked) if acked is not None else None, "acked_by": "Rudi Hartono" if acked is not None else None,
            "suppressed": None, "duration_s": dur}

problems = [
    p(101, "high", "Radio PTP Pit Selatan down", "RD-PIT-S-01", "10.20.4.11", "Pit Selatan", 12, "Tidak menjawab ping 12 menit"),
    p(102, "average", "Trafik uplink Workshop di atas 90%", "SW-WS-CORE", "10.20.1.2", "Workshop", 35, "ether1 rata-rata 94% selama 15 menit", kind="trigger"),
    p(103, "warning", "Sinyal AP Hauling Road lemah", "AP-HR-07", "10.20.6.27", "Hauling Road", 80, "Klien rata-rata -78 dBm", acked=60, kind="trigger"),
    p(104, "disaster", "Link fiber ke Port Jetty putus", "RT-JETTY", "10.20.9.1", "Port Jetty", 3, "Port sfp1 down, 14 perangkat di belakangnya tidak terjangkau"),
]
downs = [
    p(104, "disaster", "Link fiber ke Port Jetty putus", "RT-JETTY", "10.20.9.1", "Port Jetty", 3),
    p(101, "high", "Radio PTP Pit Selatan down", "RD-PIT-S-01", "10.20.4.11", "Pit Selatan", 12),
    p(90, "high", "CCTV Crusher 2 down", "CAM-CR2-03", "10.30.2.43", "Crusher", 300, resolved=262, dur=2280),
    p(88, "average", "AP Mess Karyawan B down", "AP-MESS-B", "10.20.7.15", "Mess", 1500, resolved=1430, dur=4200),
    p(85, "high", "Radio PTMP Pit Utara down", "RD-PIT-N-02", "10.20.5.12", "Pit Utara", 2900, resolved=2890, dur=540),
]

APK_DIR = os.environ.get("MOCK_APK_DIR", "")
app = {"version": "1.0.1"}

def apk_file():
    return os.path.join(APK_DIR, "antareja-%s.apk" % app["version"])

class H(BaseHTTPRequestHandler):
    def log_message(self, *a):
        sys.stderr.write("mock: " + (a[0] % a[1:]) + "\n")

    def send(self, code, obj):
        b = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def body(self):
        n = int(self.headers.get("Content-Length") or 0)
        return self.rfile.read(n) if n else b""

    def do_GET(self):
        if self.path.startswith("/api/m/v1/me"):
            return self.send(200, {"user": {"name": "Rudi Hartono", "username": "rudi", "role": "engineer", "can_ack": True}})
        if self.path.startswith("/api/m/v1/problems"):
            rows = [x for x in problems if x["kind"] == "down"] if "jenis=down" in self.path else problems
            return self.send(200, {"at": now.isoformat(), "problems": rows})
        if self.path.startswith("/api/m/v1/app"):
            f = apk_file()
            if not os.path.exists(f):
                return self.send(200, {"app": None})
            data = open(f, "rb").read()
            return self.send(200, {"app": {"version": app["version"], "size": len(data), "sha256": hashlib.sha256(data).hexdigest(), "path": "/aplikasi/antareja.apk"}})
        if self.path == "/aplikasi/antareja.apk":
            data = open(apk_file(), "rb").read()
            self.send_response(200)
            self.send_header("Content-Type", "application/vnd.android.package-archive")
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)
            return
        if self.path.startswith("/api/m/v1/downs"):
            return self.send(200, {"days": 7, "downs": downs})
        self.send(404, {"error": "tidak ada"})

    def do_POST(self):
        self.body()
        if self.path == "/api/m/v1/login":
            return self.send(200, {"token": "amb_" + "x" * 44, "user": {"name": "Rudi Hartono", "username": "rudi", "role": "engineer", "can_ack": True}})
        if self.path.startswith("/control/app/"):
            app["version"] = self.path.rsplit("/", 1)[1]
            return self.send(200, app)
        if self.path == "/control/add":
            problems.insert(0, p(105, "high", "Switch Control Room tidak terjangkau", "SW-CR-02", "10.20.0.12", "Control Room", 0, "Tidak menjawab ping"))
            return self.send(200, {"ok": True})
        if self.path.endswith("/ack"):
            pid = int(self.path.split("/")[-2])
            for x in problems:
                if x["id"] == pid:
                    x["acked_at"] = now.isoformat(); x["acked_by"] = "Rudi Hartono"
                    return self.send(200, {"ok": True, "problem": x})
        if self.path == "/api/m/v1/logout":
            return self.send(200, {"ok": True})
        self.send(404, {"error": "tidak ada"})

srv = ThreadingHTTPServer(("0.0.0.0", 8443), H)
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.load_cert_chain(sys.argv[1], sys.argv[2])
srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
plain = ThreadingHTTPServer(("127.0.0.1", 8080), H)
threading.Thread(target=plain.serve_forever, daemon=True).start()
srv.serve_forever()
