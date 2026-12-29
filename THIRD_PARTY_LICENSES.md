# Komponen pihak ketiga

Hanya komponen berlisensi **permisif** (MIT, BSD, Apache-2.0, ISC, PostgreSQL License) yang boleh
digabung ke kode ANTAREJA NMS. Komponen GPL/AGPL/LGPL/SSPL **dilarang** di dalam kode; server terpisah
yang hanya diakses lewat jaringan dicatat di tabel kedua.

Setiap dependensi baru wajib dicatat di sini **sebelum** di-commit (lihat `docs/CLEAN-ROOM.md`).

## Digabung ke dalam program

| Komponen | Versi | Lisensi | Dipakai untuk |
|---|---|---|---|
| github.com/gosnmp/gosnmp | 1.47.0 | BSD-2-Clause | Klien SNMP v1/v2c/v3 (collector) |
| github.com/prometheus-community/pro-bing | 0.9.1 | MIT | Ping ICMP (collector) |
| github.com/jackc/pgx/v5 | 5.13.0 | MIT | Driver PostgreSQL (collector) |
| github.com/jackc/puddle/v2, pgpassfile, pgservicefile | — | MIT | Bagian dari pgx |
| golang.org/x/crypto (ssh) | 0.53.0 | BSD-3-Clause | Klien SSH backup konfigurasi (collector) |
| github.com/pkg/sftp | 1.13.9 | BSD-2-Clause | Salinan backup NMS ke server SFTP (collector) |
| github.com/kr/fs | 0.1.0 | BSD-3-Clause | Dependensi pkg/sftp |
| golang.org/x/net, x/sync, x/sys, x/text, github.com/google/uuid | — | BSD-3-Clause | Dependensi gosnmp / pro-bing |
| Go standard library | 1.25 | BSD-3-Clause | — |

| Laravel Framework + dependensinya (Symfony, Guzzle, Carbon, dll.) | 12.x | MIT / BSD-3-Clause / Apache-2.0 | Aplikasi web (`web/composer.lock`) |
| nette/utils, nette/schema | — | Lisensi ganda BSD-3-Clause **atau** GPL — dipakai di bawah **BSD-3-Clause** | Dependensi Laravel |
| uPlot | 1.6 | MIT | Grafik |
| Hallmark (skill desain, Nutlope) | 2.0.0 | MIT | Sebagian aturan dasar `web/resources/css/base.css` diadaptasi dari output scaffold-nya; kode skill tidak disertakan |
| vis-network, vis-data | 9.1 / 7.1 | Lisensi ganda Apache-2.0 **atau** MIT — dipakai di bawah **MIT** | Peta topologi |
| leaflet | 1.9.4 | BSD-2-Clause | Peta lokasi (gambar peta dari server tile yang diatur admin; bawaan OpenStreetMap — data © kontributor OpenStreetMap, ODbL; lapisan topografi OpenTopoMap, CC-BY-SA — atribusi ditampilkan di peta) |
| qrcode-generator (Kazuhiko Arase) | 1.4.4 | MIT | Kode QR aktivasi verifikasi dua langkah, dibuat di browser |
| Plus Jakarta Sans (@fontsource) | 5.x | SIL Open Font License 1.1 | Huruf antarmuka |
| IBM Plex Mono (@fontsource) | 5.x | SIL Open Font License 1.1 | Huruf IP dan kode |
| Vite, laravel-vite-plugin | 7.x / 2.x | MIT | Alat build aset (tidak ikut terpasang di server) |
| Kotlin standard library | 1.9.24 | Apache-2.0 | Aplikasi Android (`mobile/android`) |
| Android Gradle Plugin, Android SDK framework | 8.5 / API 34 | Apache-2.0 | Build aplikasi Android (framework Android disediakan HP, tidak ada pustaka pihak ketiga lain) |
| Nada alarm "Urgent simple tone loop" (Mixkit, 2976) dan "Residential burglar siren" (Mixkit, 1657) | — | Mixkit Sound Effects Free License (boleh dipakai di aplikasi, termasuk komersial, tanpa atribusi; tidak boleh dibagikan ulang sebagai berkas suara tersendiri) | Bunyi alarm aplikasi Android (`mobile/android/app/src/main/res/raw/alarm.wav` dan `siren.wav`, diubah ke mono) |
| Gradle | 8.9 | Apache-2.0 | Alat build aplikasi Android (hanya di GitHub Actions) |

Dependensi turunan tercantum di `collector/go.sum` dan `web/composer.lock`. Periksa sebelum rilis:
`go-licenses report ./...` (collector) dan `composer licenses --no-dev` (web).

## Server terpisah (dijalankan sebagai container, tidak digabung ke kode)

| Komponen | Versi | Lisensi |
|---|---|---|
| PostgreSQL | 17 | PostgreSQL License (permisif) |
| VictoriaMetrics (single-node) | 1.123 | Apache-2.0 |
| webdevops/php-nginx (image dasar web: PHP-FPM 8.4 + nginx) | 8.4-alpine | MIT (image); PHP License, BSD (nginx) |
| go2rtc (server media CCTV: RTSP → MSE/WebSocket) | 1.9.9 | MIT; image resminya memuat ffmpeg (LGPL/GPL) sebagai program terpisah, tidak digabung ke kode ANTAREJA |
| net-snmp `snmpd` | — | BSD-like — **hanya** untuk pengujian (`deploy/test`) |
