# Aplikasi Android ANTAREJA

Aplikasi untuk engineer piket: alarm keras di HP saat ada problem baru, ACK dari HP, dan riwayat down. HP terhubung
langsung ke server ANTAREJA lewat HTTPS. Tidak ada Google Firebase, ntfy.sh, atau layanan luar lain, jadi HP harus bisa
menjangkau server (WiFi kantor atau VPN).

## Cara kerja

- Login dengan akun ANTAREJA yang sama dengan web. Akun LDAP dan 2FA didukung. Setiap HP mendapat token sendiri
  (disimpan terenkripsi dengan kunci Android Keystore) yang bisa dicabut di halaman *Aplikasi Android*.
- Aplikasi **hanya memantau perangkat down** (tidak menjawab ping), bukan semua problem seperti di web. Problem lain
  (trafik, sinyal, port, sensor) tetap dilihat di web.
- *Siaga* menyalakan layanan latar depan yang memeriksa `/api/m/v1/problems?jenis=down` tiap 30 detik. Setiap
  perangkat yang baru down langsung membunyikan alarm: nada darurat atau sirine (pilih di Pengaturan) dengan volume alarm HP, berulang, ditambah
  getar dan layar penuh di atas layar kunci. Alarm berhenti saat di-ACK (dari HP ini atau orang lain), didiamkan,
  perangkat up lagi, atau setelah 15 menit.
- Perangkat yang up lagi diberi tahu dengan notifikasi biasa.
- Server tidak terjangkau lebih dari 5 menit memunculkan peringatan, karena selama itu alarm tidak bisa masuk.
- Saat Siaga baru dinyalakan, perangkat yang sudah down tidak membunyikan alarm. Hanya yang down sesudahnya.
- Hak akses tetap sama dengan web: viewer tidak bisa ACK, akun yang dibatasi site hanya melihat site-nya.

## Sertifikat HTTPS

Server ANTAREJA bawaan memakai sertifikat self-signed. Saat login pertama, aplikasi menampilkan sidik jari SHA-256
sertifikat server. Cocokkan dengan yang tertera di ANTAREJA (Profil, Aplikasi Android) atau hasil:

```bash
./antareja.sh cek
```

Tekan *Percaya* hanya bila sama persis. Bila sertifikat server diganti, aplikasi berhenti terhubung dan meminta
konfirmasi ulang lewat login. Sertifikat kantor yang ditandatangani CA yang dipercaya Android diterima tanpa konfirmasi.

## Build APK

APK dibuat otomatis oleh GitHub Actions (workflow *Aplikasi Android*) setiap ada perubahan di `mobile/android`.
Unduh dari tab Actions, bagian Artifacts. Untuk rilis bernomor, buat tag `android-v1.0.N` dan APK ikut terlampir di
GitHub Releases.

Setiap build di branch main, workflow menaruh APK-nya di `web/resources/android` (beserta versi dan sha256). APK itu
ikut masuk image web saat `./antareja.sh update`, jadi halaman Profil, Aplikasi Android langsung menawarkan versi
terbaru tanpa unggah manual. Engineer cukup membuka halaman itu di browser HP, atau langsung
`https://<server>/aplikasi/antareja.apk`.

*Unggah APK manual* tetap ada untuk membagikan versi lain; APK unggahan dipakai hanya bila versinya lebih baru dari
APK bawaan.

## Pembaruan otomatis

Aplikasi memeriksa `/api/m/v1/app` tiap 6 jam (saat Siaga menyala atau aplikasi dibuka). Bila server punya versi
lebih baru, APK diunduh dari server ANTAREJA lewat koneksi HTTPS yang sama, sha256-nya dicocokkan, lalu dipasang.
Tombol *Periksa pembaruan sekarang* ada di Pengaturan.

- Sekali saja, izinkan ANTAREJA memasang aplikasi (*Izinkan dari sumber ini*). Aplikasi memintanya lewat notifikasi.
- Pembaruan pertama meminta satu ketukan *Perbarui*. Di Android 12 ke atas, pembaruan berikutnya terpasang sendiri tanpa
  ditanya. Di Android 8 sampai 11 setiap pembaruan meminta satu ketukan.
- Setelah terpasang, Siaga menyala lagi sendiri.
- Pembaruan hanya bisa terpasang bila APK baru ditandatangani **kunci yang sama**. Karena itu kunci rilis di bawah
  wajib diisi supaya pembaruan otomatis jalan.

### Kunci tanda tangan

Tanpa kunci rilis, APK ditandatangani kunci debug yang berbeda di tiap build, sehingga pembaruan otomatis gagal dan
harus hapus pasang ulang. Untuk pembaruan mulus, buat kunci sekali di komputer sendiri (bukan di server, jangan dibagikan):

```bash
keytool -genkeypair -v -keystore antareja.jks -alias antareja -keyalg RSA -keysize 4096 -validity 10000
```

Lalu isi empat secret di GitHub, Settings, Secrets and variables, Actions:

| Secret | Isi |
|---|---|
| `ANDROID_KEYSTORE_B64` | hasil `base64 -w0 antareja.jks` |
| `ANDROID_KEYSTORE_PASSWORD` | password keystore |
| `ANDROID_KEY_ALIAS` | `antareja` |
| `ANDROID_KEY_PASSWORD` | password kunci (sama dengan keystore bila tidak dibedakan) |

Simpan `antareja.jks` dan passwordnya di tempat aman. Bila hilang, aplikasi di HP harus dihapus lalu dipasang ulang.

## Supaya alarm tidak terlewat

- Izinkan notifikasi dan notifikasi layar penuh.
- Alarm tetap bunyi keras walau HP senyap, volume alarm 0, atau Jangan Ganggu: selama alarm, volume alarm dinaikkan
  ke penuh dan Jangan Ganggu senyap total dilonggarkan ke "hanya alarm", lalu dikembalikan setelah ACK atau Diamkan.
  Untuk Jangan Ganggu, izinkan *Akses Jangan Ganggu* sekali di Pengaturan aplikasi. Bisa dimatikan lewat sakelar
  *Tetap bunyi keras* di Pengaturan.
- Kecualikan ANTAREJA dari penghemat baterai (aplikasi menawarkannya otomatis).
- Di HP Xiaomi, Oppo, Vivo, Realme dan sejenisnya: nyalakan *Mulai otomatis* dan kunci aplikasi di daftar aplikasi
  terbaru.
- Coba *Bunyikan uji alarm* di Pengaturan dengan layar terkunci.

Aplikasi iPhone belum tersedia.

## API

Endpoint khusus aplikasi di bawah `/api/m/v1` (token `amb_`, bukan token API `ant_`):

| Metode | Jalur | Keterangan |
|---|---|---|
| POST | `login` | username, password, code (2FA), device. Jawab `need_code` bila 2FA dibutuhkan |
| GET | `me` | profil dan hak ACK |
| GET | `problems` | problem aktif; `?jenis=down` hanya perangkat down (dipakai aplikasi) |
| GET | `app` | versi APK terbaru di server (untuk pembaruan otomatis) |
| GET | `downs?hari=7` | riwayat down 1 sampai 31 hari |
| POST | `problems/{id}/ack` | ACK (butuh hak ACK dan fitur ACK aktif) |
| POST | `logout` | cabut token HP ini |
