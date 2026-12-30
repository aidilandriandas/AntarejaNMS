# Catatan perubahan ANTAREJA NMS

## 0.5.0

Pembaruan dari 0.4.0: ganti image lalu jalankan ulang; migrasi 0030 sampai 0032 otomatis. Tidak ada port baru di
server pusat. Collector site memakai image collector yang sama (lihat `deploy/site`).

- **UniFi Controller**: perangkat UniFi yang tidak memakai SNMP tetap terpantau. ANTAREJA login ke UniFi Controller
  dengan akun View Only lalu membaca daftar perangkat tiap menit (hanya GET, tidak ada perintah ke controller). Jenis
  controller (software biasa atau UniFi OS) dikenali otomatis. Menu *UniFi* menampilkan kartu per controller dan
  daftar perangkat dengan status, klien, uptime, dan firmware; detail perangkat punya kartu UniFi. Perangkat yang
  IP-nya belum terdaftar ditambahkan otomatis sebagai perangkat ping saja. Perangkat terputus, heartbeat terlewat,
  galat inform, atau terisolasi menjadi problem Average dan kejadian. Kelola controller hanya untuk admin, tombol
  *Baca sekarang* untuk uji langsung. Migrasi 0060.
- **UniFi, community SNMP**: form controller punya kolom community SNMP (terenkripsi). Perangkat yang ditambahkan
  otomatis langsung memakai SNMP v2c, dan perangkat UniFi yang sudah ada bisa dinyalakan SNMP-nya sekaligus. Perangkat
  yang SNMP-nya sudah diatur tidak diubah. Migrasi 0061.
- **IPAM ikut daftar perangkat**: setiap perangkat yang ditambahkan (form, impor CSV, discovery, UniFi, Cek layanan)
  otomatis tercatat di IPAM dengan IP-nya. Nama dan IP ikut berubah bila perangkat diubah, dan catatannya hilang saat
  perangkat dihapus. Catatan dari Excel atau yang dicatat manual tidak pernah ditimpa. Perangkat yang sudah ada ikut
  dicatat saat pembaruan. Migrasi 0062.
- **Judul problem ikut nama perangkat**: saat nama perangkat diganti (dari form, ubah massal, impor, atau
  collector), judul problem perangkat itu langsung ikut berubah, termasuk riwayat yang sudah selesai. Hanya awalan
  judul yang sama dengan nama lama yang diganti; judul trigger custom tidak disentuh. Migrasi 0078.
- **Aplikasi Android ANTAREJA**: aplikasi sendiri untuk engineer piket. Login dengan akun ANTAREJA (lokal atau LDAP,
  dengan 2FA), lalu nyalakan *Siaga*: HP memantau perangkat down (ping) saja, memeriksa server tiap 30 detik langsung lewat HTTPS (tanpa Google atau
  layanan luar) dan membunyikan alarm keras dengan volume alarm, berulang sampai di-ACK atau didiamkan, termasuk saat
  HP terkunci, mode senyap, volume alarm 0, atau Jangan Ganggu (volume dinaikkan sementara lalu dikembalikan). ACK langsung dari notifikasi atau layar alarm, daftar problem aktif, riwayat down 7 hari,
  pemberitahuan pulih, dan peringatan bila server tidak terjangkau 5 menit. Sertifikat self-signed diterima lewat sidik
  jari yang dicocokkan dengan yang tampil di ANTAREJA. Halaman *Aplikasi Android* (dari Profil) untuk unduh APK,
  daftar HP yang login dan cabut sesi. APK terbaru hasil build GitHub Actions ikut terpasang setiap `./antareja.sh update`, tanpa unggah manual, dan aplikasi memperbarui dirinya sendiri dari server (cek tiap 6 jam, sha256 dicocokkan;
  butuh kunci tanda tangan rilis). Hak akses per site tetap
  berlaku. `./antareja.sh cek` menampilkan sidik jari HTTPS. Migrasi 0077. Panduan: `docs/ANDROID.md`.
- **Kanal notifikasi ntfy**: alarm ke aplikasi ntfy di HP (server ntfy.sh atau server sendiri, token akses opsional).
  Problem mulai severity yang dipilih (bawaan High) dikirim prioritas urgent sehingga muncul di atas layar dengan getar
  panjang; pesan pulih dikirim biasa. Notifikasi membuka halaman Problem saat diklik (migrasi 0076).
- **Radius coverage otomatis dari sinyal klien**: collector membaca daftar klien UniFi (stat/sta) tiap pembacaan dan
  menyimpan sinyal klien yang lemah per AP selama 7 hari. Peta menghitung radius dari data 3 hari terakhir dengan rumus
  redaman sesuai lingkungan AP (dalam gedung atau area terbuka). Radius isian engineer tetap didahulukan. Garis
  titik-titik untuk radius dari sinyal, putus-putus untuk perkiraan bawaan (migrasi 0075).
- **Area coverage AP di Peta lokasi**: tiap AP (kategori Access Point / Wireless) yang punya posisi digambar dengan
  lingkaran (omni) atau kipas (antena sektor), berwarna sesuai status. Radius, arah, dan lebar sudut diisi di panel
  Atur posisi, bagian Area coverage AP; bila kosong dipakai perkiraan 50 m (garis putus). Tooltip menampilkan jumlah
  klien dan kepuasan dari UniFi bila tersedia. Di denah, isi lebar denah sebenarnya (Skala denah) agar area tampil.
  Bisa disembunyikan lewat centang di peta (migrasi 0074).
- **Bandwidth, kolom Dibatasi**: mengikuti urutan simple queue seperti router (queue pertama yang cocok yang
  menentukan). Queue tanpa max-limit, mis. bypass trafik lokal, tidak lagi dianggap membatasi; namanya tampil sebagai
  keterangan "tanpa batas". Batas yang berlaku ditampilkan (naik/turun). Halaman memuat ulang sendiri tiap 5 menit,
  ditunda saat form sedang diisi.
- **Rak & kabel jadi fitur opsional**: menu Rak & kabel dan info rak/kabel di halaman perangkat sekarang bawaan mati.
  Nyalakan di Sistem, Fitur bila diperlukan. Data yang sudah dicatat tetap tersimpan.
- **Peta alamat ikut status koneksi**: kotak di peta alamat subnet sekarang berwarna menurut pembacaan router
  terakhir: hijau penuh Online, oranye Online tanpa lease DHCP, garis hijau Waiting, merah perangkat down, abu-abu tidak
  terhubung. Keterangan warna menampilkan jumlah masing-masing; perangkat yang dipantau ANTAREJA bergaris biru tebal.
- **Status koneksi dari router**: tiap IP sekarang punya kolom *Di router* di halaman subnet, Daftar IP, dan Dari router:
  Online (lease bound atau ada di ARP), Waiting (ada lease DHCP tapi klien tidak terhubung), atau Tidak terhubung. IP
  yang online di ARP tapi tidak punya lease DHCP ditandai *tanpa lease DHCP* (IP statis di klien atau DHCP lain), dan
  bisa difilter. Lease DHCP yang belum tercatat ikut tampil di halaman subnet.
- **Perbaikan nama dari MikroTik**: komentar dan nama host yang berisi spasi (mis. `HP - HCGA`) sebelumnya terpotong
  di kata pertama karena RouterOS tidak memberi tanda kutip. Sekarang terbaca utuh; catatan otomatis diperbaiki
  sendiri pada pembacaan berikutnya. Beda huruf besar kecil MAC tidak lagi dianggap MAC berbeda.
- **Subnet dari router**: Mapping IP otomatis juga membaca alamat interface router (MikroTik `/ip address print` dan
  `/interface vlan print`, FortiGate `system/interface`). Subnet yang belum dicatat tampil di IPAM dengan nama dari
  komentar, gateway, VLAN, dan jumlah IP terlihat, lalu dicatat sekali klik. Alamat dinamis (biasanya WAN) tidak
  dicentang otomatis. Migrasi 0073.
- **IPAM bertingkat**: subnet punya status (Aktif, Container, Dicadangkan, Tidak dipakai lagi) dan peran. Daftar subnet
  tampil sebagai pohon menurut CIDR, container menunjukkan persen yang sudah dibagi ke subnet anak, dan halaman
  container punya pencari blok kosong per ukuran yang langsung bisa dibuat jadi subnet. Tombol *Ambil IP berikutnya*
  mencatat IP kosong pertama sebagai Dicadangkan. Catatan IP punya status (Aktif, Dicadangkan, DHCP, Tidak dipakai
  lagi). Migrasi 0070.
- **VLAN terdaftar**: tab *IPAM, VLAN* untuk mencatat VLAN resmi per grup (biasanya per site), dikaitkan ke subnet,
  dan dibandingkan dengan VLAN yang terbaca dari switch: belum terdaftar, tidak terbaca, dan nama berbeda. VLAN dari
  switch bisa didaftarkan sekaligus. Migrasi 0070.
- **Rak dan kabel**: rak per site dengan gambar U depan dan belakang, posisi perangkat, item pasif (patch panel, PDU,
  tray), catatan kabel port ke port (jenis, warna, panjang, status), dan lacak jalur ujung ke ujung lewat patch
  panel. Halaman perangkat menampilkan posisi rak dan kabelnya. Migrasi 0071.
- **Bandwidth**: menu baru berisi pemakai terbesar 24 jam dari NetFlow, simple queue yang terbaca dari MikroTik
  (perintah `/queue simple print`, ikut Mapping IP otomatis), kapasitas dan puncak link ISP, saran (WiFi belum
  dibatasi, link ISP penuh, pemakai besar, queue nonaktif), dan paket batas yang menghasilkan skrip RouterOS siap
  salin (PCQ bagi rata per pengguna atau batas bersama). Skrip tidak dikirim ke router. Migrasi 0072.
- **Mapping IP otomatis dari router**: lease DHCP dan tabel ARP beserta nama host dan komentarnya dibaca langsung dari
  router tiap 15 menit, hanya baca. MikroTik memakai login SSH di form perangkat (perintah `/ip dhcp-server lease print`
  dan `/ip arp print`), FortiGate memakai token REST API (`monitor/system/dhcp` dan `monitor/network/arp`) dengan sidik
  sertifikat HTTPS yang dicatat saat pertama terhubung. Nama dari router mengisi Daftar IP secara otomatis tanpa
  menimpa catatan manual atau Excel. Tab baru *IPAM, Dari router* menampilkan semua alamat, router sumber dan
  statusnya, tombol *Baca sekarang*, serta centang lalu *Pantau yang dicentang* untuk langsung memantau dengan ping.
- **Atur Global view**: tombol *Tambah baris* untuk grafik port (sampai 16 grafik), dan isian *Tambah target ping baru*
  (nama, IP, perangkat induk) untuk alamat yang belum terdaftar seperti IP gateway ISP. Target dibuat sebagai perangkat
  ping saja dengan induk FortiGate sebagai bawaan, jadi saat FortiGate down gateway ISP tidak membuat alarm terpisah.
- **Selisih jam tidak lagi jadi problem**: hanya tampil di halaman Versi & jam. Problem selisih jam yang masih terbuka
  selesai sendiri di putaran berikutnya setelah update.
- **Global view**: layar TV baru (menu *Global view*, alamat `/pantau`) ala dashboard Zabbix. Isinya problem terkini
  berwarna per severity dengan durasi berjalan, ubin ping WAN (waktu respons, berkedip merah saat down), ubin uptime,
  dan grafik bandwidth tiap link ISP, total bandwidth semua ISP, serta port uplink pilihan, lengkap dengan angka
  sekarang, min, rata-rata, maks, dan latensi ping. Problem dan ping dimuat tiap 15 detik, grafik tiap menit.
  Engineer mengatur isinya di *Atur isi*; tanpa diatur, link ISP dari SLA link ISP langsung dipakai.
- **Riwayat down**: menu dan tab baru di Problem berisi tiap kejadian down, jam down, jam UP, dan lama down, dengan
  saringan site, status, rentang tanggal, dan unduh CSV. Notifikasi PULIH sekarang menyebut jam down dan jam UP.
- **Insiden jadi fitur opsional, bawaan mati**: menu Insiden, Insiden bulanan, tombol Buat insiden, dan pengelompokan
  otomatis di collector hilang sampai dinyalakan di Sistem bagian Fitur. Data insiden lama tidak dihapus.
- **Putuskan sambungan dari peta**: klik kanan garis di peta Topologi, pilih *Putuskan sambungan*. Sambungan manual
  dihapus; garis yang terdeteksi otomatis (LLDP, CDP, tabel MAC, perangkat induk) disembunyikan dan tidak muncul lagi
  meski terbaca ulang. Kabel dan perangkatnya tidak diubah. Tombol *Tampilkan lagi* di atas peta mengembalikan semua
  garis yang disembunyikan; menyambungkan dua perangkat itu lagi secara manual juga memunculkannya kembali.
- **Susunan topologi yang disimpan tidak lagi diacak ulang**: sebelumnya, satu pasang kartu yang ditaruh berdekatan
  sudah cukup membuat seluruh susunan dianggap tata letak lama dan disusun ulang otomatis. Sekarang penyusunan ulang
  hanya terjadi bila sebagian besar kartu benar-benar bertumpuk (tata letak dari versi lama).
- **Perbaikan "CSRF token mismatch" saat menyambungkan perangkat di peta**: bila halaman Topologi dibiarkan terbuka
  lama atau login ulang di tab lain, token keamanan di form sudah basi. Form sekarang mengambil token baru dan menyimpan
  ulang sekali secara otomatis; bila sesi login memang habis, muncul pesan untuk memuat ulang halaman.
- **Problem baru ala Zabbix**, tidak hanya down atau tidak:
  - **FortiGate**: profil SNMP baru dari FORTINET-FORTIGATE-MIB. CPU, memori, disk log, session aktif, sensor hardware
    (kipas, power supply, suhu, mengikuti alarm perangkat), tiap tunnel VPN IPsec, dan cluster HA. Tunnel down, anggota
    HA hilang, dan sensor alarm menjadi problem.
  - **Kesehatan site UniFi**: status subsystem WAN, LAN, WLAN, internet, dan VPN dibaca dari controller tiap menit,
    tampil di kartu controller, dan yang tidak ok jadi problem. Perangkat UniFi yang punya firmware baru ditandai
    *update ke versi X*, dengan kartu *Bisa di-update* dan problem Info per site. Di form controller bisa dipilih
    perangkat tempat problem site dicatat.
  - **Kecepatan port turun**: port yang dipantau dan berjalan lebih lambat dari kecepatan tertinggi yang pernah terbaca
    (mis. 10G jadi 1G) menjadi problem Warning. Tombol *Terima kecepatan sekarang* untuk perubahan yang disengaja.
  - Migrasi 0068 berjalan otomatis saat update.
- **Klik kanan di peta topologi**: klik kanan kartu perangkat membuka menu *Sambungkan dari sini*, *Buka detail
  perangkat*, dan *Tampilkan info*. Setelah memilih perangkat pertama, klik kanan perangkat kedua menampilkan
  *Sambungkan (perangkat pertama) ke sini* yang langsung membuka popup port.
- **Sambungkan langsung di peta topologi**: tombol *Sambungkan* di atas peta kini menyalakan mode sambung. Klik dua
  perangkat, pilih port di popup, lalu simpan; garis baru langsung muncul tanpa pindah halaman atau memuat ulang.
  Form sambungan manual di bawah peta juga pindah ke popup yang sama.
- **Layar NOC ikut tata letak terbaru**: posisi yang disimpan dari halaman Topologi dipakai Layar NOC yang sedang terbuka
  pada pembaruan berikutnya (paling lama 30 detik), tanpa perlu memuat ulang layar.
- **Klik di peta tidak meleset**: klik pertama di peta tidak lagi menggulir halaman di tengah klik, yang bisa membuat
  kartu yang terpilih bukan yang diklik.
- **Topologi tidak bergoyang lagi**: peta disusun sekali saat dibuka lalu diam. Kartu yang digeser tetap di tempatnya
  tanpa menarik kartu lain, dan tidak tertarik balik saat data diperbarui tiap 30 detik. Susunan awal sama setiap kali
  halaman dibuka. Tekan *Simpan posisi* supaya susunan buatan sendiri dipakai seterusnya; *Atur ulang tata letak*
  menyusun ulang otomatis lalu diam lagi.
- **Job dihapus**: fitur Job (catatan pekerjaan) dibuang beserta datanya (migrasi 0067). Kotak Job di Command Center
  ikut hilang.
- **Dashboard dan Command Center jadi fitur opsional**: keduanya bawaan mati supaya menu tidak dobel dengan Layar NOC.
  Nyalakan di *Sistem, Fitur tambahan*. Saat mati, menunya hilang dan alamatnya tidak bisa dibuka. Bila Dashboard nyala,
  Command Center ada sebagai tombol di Dashboard; bila hanya Command Center yang nyala, ia muncul di menu.
- **Daftarkan radio lawan dari Link radio**: station yang terbaca tersambung ke AP tapi belum ada di ANTAREJA kini
  bisa ditambahkan langsung, satu per satu (tombol *Tambahkan* di barisnya) atau sekaligus (*Tambahkan semua*), dari
  halaman Link radio maupun halaman perangkat AP. Perangkat baru memakai nama station, IP dari AP, kategori Radio PTP /
  PTMP, site sama dengan AP, dan AP sebagai induknya, jadi langsung masuk topologi dan korelasi. SNMP AP bisa ikut
  disalin. IP yang sudah terdaftar tidak dibuat dobel, cukup disambungkan. Hanya untuk engineer dan admin.
- **Angka airMAX AC diperbaiki**: radio airMAX AC (mis. Rocket Prism 5AC) mengirim rate dalam bit/s sehingga tampil
  seperti 400000 Mbps; kini 400 Mbps. CCQ di luar 0 sampai 100 (airMAX AC tidak punya CCQ) dan kualitas/kapasitas
  airMAX yang selalu 0 tidak lagi ditampilkan. Angka lama terkoreksi sendiri pada putaran SNMP berikutnya.
- **SNMP v1 jauh lebih cepat**: perangkat SNMP v1 (mis. radio PTP/PTMP) sebelumnya dibaca satu nilai per permintaan,
  sehingga di agen yang lambat tombol *Uji sekarang* bisa habis waktu ("Collector tidak dapat dihubungi: cURL error
  28") dan polling ikut lambat. Sekarang satu permintaan membaca banyak kolom sekaligus (sekitar 10 kali lebih sedikit
  permintaan), dan tombol Uji hanya menghitung port dari kolom status.
- **Tampilan lebih berwarna**: sidebar merah ANTAREJA bergradasi dengan menu aktif berbentuk pil putih, topbar bergaris
  merah, judul halaman bergaris bawah merah, judul panel dengan penanda merah, header tabel berwarna, dan kotak angka
  dengan strip warna. Tombol berwarna sesuai fungsinya: utama merah, unduh/unggah/impor hijau, ubah biru, muat ulang
  hijau toska, hapus merah, daftar dan layar ungu. Berlaku di tema terang dan gelap. Warna status tidak berubah.
- **Command Center tambang**: layar video wall baru (tombol di Dashboard, alamat `/command-center`) untuk ruang kendali
  tambang. Isinya: angka utama (ketersediaan jaringan, perangkat online, CCTV normal, link radio tersambung, problem,
  insiden, job), status per area dengan yang paling parah di atas, peta tambang, CCTV bergantian 6 kamera tiap 12 detik
  (kamera bermasalah diberi tanda), dan daftar problem. Panel *Info operasional* diisi operator: jadwal blasting,
  cuaca, kondisi jalan, K3, dan informasi umum, dengan waktu mulai dan selesai serta hitung mundur. Blasting yang mulai
  dalam 60 menit muncul sebagai hitung mundur kuning di atas layar dan berkedip merah selama berlangsung. Tombol
  *Akhiri* untuk menyatakan selesai lebih awal. Layar menyesuaikan TV 1080p, video wall 4K, laptop, dan HP. Engineer dan
  admin bisa mengelola info, viewer hanya melihat. Migrasi 0066.
- **Dashboard**: menu *Dashboard* baru di sidebar (di bawah Ringkasan) berisi tombol ke aplikasi tim. Tombol *Job*
  menampilkan jumlah job yang dikerjakan, antre, dan lewat tenggat. Web lain (Grafana, aplikasi tiket, portal vendor,
  dan sebagainya) bisa ditambahkan sendiri lewat *Tambah web*: nama, alamat http atau https, keterangan, warna,
  urutan, dan pilihan buka di tab baru. Engineer dan admin bisa mengatur, viewer hanya melihat. Migrasi 0065.
- **Job**: catatan pekerjaan tim di alamat `/job`. Tiap job punya status (Pending, Dikerjakan, Menunggu, Selesai,
  Batal), prioritas, progres persen, tenggat, PIC, serta site dan perangkat terkait. Status Menunggu mencatat apa yang
  ditunggu (barang, vendor, izin). Halaman Job menampilkan jumlah per status, job yang lewat tenggat atau jatuh tempo
  3 hari lagi, yang sedang dikerjakan, antrean, dan yang baru selesai, dengan tombol cepat Mulai dan Selesai. Setiap
  perubahan status, progres, dan catatan tersimpan di riwayat job. Angka merah di menu Dashboard menunjukkan job yang
  lewat tenggat. Filter *Job saya* untuk melihat pekerjaan sendiri. Viewer hanya bisa melihat. Migrasi 0064.
- **Kamera di NVR**: saat menambah atau mengubah perangkat berkategori NVR, isi login NVR (profil yang ada atau user
  dan password baru) dan semua kamera di NVR langsung ikut ditambahkan begitu disimpan. Bisa juga dari kartu di halaman
  perangkat NVR. ANTAREJA membaca daftar kamera
  di NVR (ISAPI, hanya baca, tiap 5 menit). Kamera yang belum terdaftar langsung jadi perangkat CCTV di site yang sama
  dan masuk menu CCTV lewat channel NVR, tanpa dobel. Status tiap kamera menurut NVR tampil di kartu NVR dan di halaman
  kamera; kamera yang terputus jadi problem Average dan kejadian. Migrasi 0063.
- **SNMP kamera Hikvision**: kamera yang hanya membuka MIB Hikvision (tanpa data standar, sebelumnya gagal dengan
  "grup system tidak tersedia") sekarang terbaca. Model dan firmware tampil, CPU dan penyimpanan kartu memori jadi
  sensor, jam kamera ikut dicek selisihnya. Memori ditampilkan tanpa ambang karena kamera sehat pun melaporkan
  memori hampir penuh. Uptime tidak tersedia di kamera ini, jadi tidak ada kejadian restart palsu.
- **Tampilan baru**: warna mengikuti rambu keselamatan tambang (biru untuk tindakan, hijau aman, kuning waspada,
  merah bahaya), huruf Plus Jakarta Sans, panel putih bertepi tipis, tabel berkepala abu muda. Sidebar batubara
  dengan penanda kuning hi-vis dan menu dikelompokkan (Jaringan, Layanan & aset, Catatan, Pengaturan pantauan,
  Laporan, Administrasi) yang bisa dilipat. Ringkasan dibuka dengan papan kondisi jaringan: satu kalimat status,
  bar proporsi online/down/menunggu, dan rincian yang bisa diklik. Halaman login baru dengan gambar kontur pit.
- **Cek layanan tanpa pilih perangkat**: kolom *Perangkat atau server* dihapus dari form. Cek TCP dan DNS punya
  kolom *Server* sendiri. Perangkat dicari otomatis dari alamat yang dicek; bila belum terdaftar, ANTAREJA
  menambahkannya sebagai perangkat ping saja. Migrasi 0059 mengisi kolom server cek lama dan memindahkan cek HTTP
  ke perangkat yang host-nya sama dengan alamat URL.
- **Cek layanan, tampilan baru**: daftar cek di kiri dengan persen uptime 24 jam dan bar detak 30 cek terakhir,
  detail cek terpilih di kanan: bar detak 90 cek, respons terakhir, rata-rata respons, uptime 24 jam dan 30 hari,
  sisa umur sertifikat, grafik waktu respons 24 jam dengan garis ambang lambat, dan riwayat perubahan status. Bisa
  disaring per status dan dicari. Riwayat diambil dari VictoriaMetrics, tanpa tabel baru. Cek HTTP yang gagal dengan
  kode 400 pada alamat `http://` diberi petunjuk untuk pindah ke `https://`. Halaman memuat ulang sendiri tiap menit.
- **Collector site**: collector kecil di site tambang mengukur ping dan SNMP perangkat lokal lalu mengirim ke pusat
  lewat HTTPS. Saat jalur ke pusat putus, hasil diantrekan di disk site dan dikirim berurutan saat pulih, jadi
  kejadian down/up tetap tercatat dengan jam aslinya dan perangkat site tidak ikut dinyatakan down karena jalurnya.
  Peringatan sistem bila collector site diam lebih dari 5 menit. Menu *Administrasi, Collector site*.
- **Verifikasi dua langkah (TOTP)** lewat aplikasi autentikator, 10 kode cadangan sekali pakai, kebijakan wajib untuk
  admin atau semua akun, reset oleh admin.
- **Login LDAP / Active Directory** (opsional): akun dibuat otomatis, peran dari grup direktori; akun lokal tetap bisa
  masuk walau server direktori mati.
- **Flow trafik** (NetFlow v5, v9, IPFIX di 2055/UDP; sFlow v5 di 6343/UDP): siapa dan aplikasi apa yang memakai
  bandwidth per port dan arah, ringkasan 5 menit (50 percakapan terbesar + lainnya), disimpan 7 hari; pemakai terbesar
  di halaman port. Hanya dari perangkat terdaftar. **Buka 2055/UDP dan 6343/UDP** dari subnet manajemen bila dipakai.
- **Profil login kamera dan tambah CCTV massal** (CCTV, Kelola): user, password, port, dan path RTSP disimpan
  sebagai profil lalu dipilih saat menambah atau mengubah kamera; ganti password profil langsung berlaku untuk semua
  kameranya. *Tambah banyak dari perangkat*: centang perangkat berkategori Kamera CCTV yang belum jadi kamera
  (bisa disaring nama/IP), pilih profil, semua ditambahkan sekaligus dengan nama, IP, dan site dari perangkat.
  Profil ikut ekspor/impor (password hanya di bagian rahasia). Migrasi 0049.
- **Impor dari Zabbix**: halaman Impor perangkat menerima ekspor host Zabbix (JSON dari Data collection, Hosts, Export).
  Nama, IP atau DNS, status aktif/nonaktif, SNMP (versi, port, community termasuk makro host; nilai makro global
  `{$SNMP_COMMUNITY}` bisa diisi), kategori ditebak dari templat dan awalan nama, grup/templat/deskripsi Zabbix
  masuk catatan. IP yang dipakai dua host: yang aktif diambil. Host tanpa IP (VMware, agent) dilewati. Pratinjau dulu.
- **SLA link ISP** (Laporan, *SLA link ISP*): laporan per link internet/Metro-E dari ping ANTAREJA. Gangguan = ping
  gagal atau packet loss di atas ambang link (bawaan 10%); maintenance bisa dikecualikan; waktu tanpa data tidak
  dihitung. Periode minggu lalu/ini, bulan lalu/ini, atau tanggal pilihan. Isi: ketersediaan dengan status Memenuhi /
  Peringatan / Tidak memenuhi (ambang per link, bawaan 98% dan 97%), waktu normal dan gangguan, latensi, jitter, loss
  rata-rata, jumlah sampel ping, tren harian, grafik detail dengan pita gangguan, daftar insiden (mulai, pulih, durasi,
  penyebab), tabel per hari, CSV dan cetak. Link diatur engineer (Atur link). Migrasi 0048.
- **Halaman Grafik trafik** (menu baru): grid grafik trafik semua perangkat SNMP dalam satu layar, 24 per halaman,
  dengan rentang 6 jam sampai 30 hari dan filter site, kategori, dan pencarian. Tiap kartu menjumlahkan port fisik
  saja (ethernet, wifi, radio; bridge, VLAN, dan LAG tidak dihitung dua kali), masuk di atas garis nol dan keluar
  di bawahnya. Grafik riwayat trafik port di halaman perangkat ikut model cermin; trafik live memakai dua garis
  biasa di atas nol (masuk dan keluar), tanpa isian, dengan skala di kanan.
- **Grafik perangkat diperbarui**: grafik latensi tidak lagi memakai dua sumbu. RTT dan pita sebaran min sampai maks
  ada di grafik utama, packet loss di strip terpisah di bawahnya. Grafik trafik (riwayat dan live) memakai warna
  biru untuk masuk dan oranye untuk keluar (lolos cek buta warna, terang dan gelap), garis halus tanpa titik, dan
  nilai muncul di tooltip saat kursor diarahkan. Legenda kosong "Waktu: RTT: Loss:" diganti keterangan warna statis.
- **Form IPAM jadi popup**: Catat IP, Tambah subnet, Tambah/Ubah range, dan Ubah subnet sekarang dibuka lewat tombol,
  jadi tabel Daftar IP dan Subnet memakai lebar penuh. Popup bisa ditutup dengan Esc atau klik di luar.
- **IPAM disederhanakan**: kolom dan isian VLAN tidak ditampilkan lagi (data lama tetap tersimpan). Range peruntukan
  sekarang bisa diubah dari halaman subnet lewat tombol pensil, dan teks peruntukan di daftar subnet langsung
  membuka bagian Peruntukan.
- **IPAM mengikuti mapping IP di Excel** (migrasi 0058): subnet sekarang punya gateway, nama VLAN, dan interface,
  plus range peruntukan di dalamnya (mis. Printer, PC SH, CCTV) lengkap dengan IP kosong berikutnya per range.
  Ada catatan IP per perangkat (nama, jenis, MAC, merk, lokasi, keterangan) dan halaman Daftar IP yang
  membandingkan catatan dengan kenyataan di jaringan (tercatat dan aktif, MAC beda, tercatat tapi tidak terlihat,
  belum tercatat), bisa diunduh CSV. Impor Excel (.xlsx) dengan pratinjau dulu sebelum disimpan; kolom user,
  password, SSID, dan sejenisnya tidak pernah dibaca. Peta alamat subnet besar dipecah per blok /24.
- **Menu dirampingkan**: VLAN & STP, Flow trafik, Versi & jam, dan Jadwal piket ikut mati secara bawaan (menu,
  tautan, widget Piket, dan pilihan kanal "kirim ke yang sedang piket"). Bisa dinyalakan lagi di *Sistem, Fitur
  tambahan*. Collector tidak memakai jadwal piket selama fiturnya mati.
- **Topologi: tetangga luar disembunyikan**: perangkat yang hanya terlihat lewat LLDP/CDP (tulisan BARU, mis. milik
  pihak lain) tidak lagi digambar kecuali pilihan *Tetangga luar* dicentang. Klik tetangga luar lalu *Sembunyikan dari
  peta* untuk membuangnya permanen; *Tampilkan lagi* mengembalikan semuanya.
- **IPAM tidak lagi membuat subnet otomatis** dari IP interface perangkat (link PTP /30 memenuhi daftar). Subnet
  otomatis yang belum pernah diberi nama, site, VLAN, atau catatan dihapus; yang sudah diisi menjadi manual. Migrasi 0056.
- **Hapus backup dari web**: centang backup di Riwayat backup lalu *Hapus N backup*. Berkas dibuang dari disk oleh
  layanan backup dalam 20 detik (web tetap tidak punya akses tulis ke folder backup). Migrasi 0057.
- Perbaikan: peta lokasi menampilkan "Access blocked 403" dari OpenStreetMap karena browser tidak mengirim Referer.
  Tile kini dimuat dengan referrer asal situs sesuai kebijakan pemakaian tile OSM.
- **Mode pantau saja**: ACK problem, Dampak, dan Runbook kini mati secara bawaan. Menu Dampak dan Runbook hilang,
  halaman Problem tidak lagi punya tombol ACK, kolom status ACK, dan filter belum ACK. Tombol ACK di Telegram tidak
  dikirim. Eskalasi tetap jalan dengan teks "masih aktif N menit". Laporan memakai jumlah problem High/Disaster yang
  terbuka. Admin bisa menyalakan lagi di *Sistem, Fitur tambahan*; data lama tidak dihapus.
- **Ubah kamera CCTV**: form ubah di Kelola kamera tidak lagi berupa popup yang terpotong; tombol *Ubah* membuka form
  lengkap di kartu samping (juga perangkat dan site bisa diganti), baris yang sedang diubah ditandai.
- **VLAN dari interface router**: halaman VLAN & STP kini juga mengenali VLAN yang berupa interface (MikroTik
  `/interface vlan`, Cisco `Vlan20` atau subinterface `Gi0/0.20`) lewat tipe interface l2vlan (135) / l3ipvlan (136)
  atau pola nama, bukan hanya tabel VLAN switch. Tabel VLAN switch dan STP kini dibaca juga dari perangkat kategori
  Firewall dan semua MikroTik. Ada daftar perangkat SNMP yang belum melaporkan VLAN beserta hal yang perlu dicek.
- **Grafik flow**: halaman Flow trafik punya grafik bertumpuk per aplikasi, IP sumber, atau IP tujuan (8 teratas +
  lainnya). Riwayat dari ringkasan 5 menit sesuai rentang; mode *Live* menampilkan potongan 10 detik selama 5 menit
  terakhir, diperbarui tiap 10 detik. Data live hanya disimpan di memori collector untuk port yang sedang dibuka
  (maks. 50 port, berhenti 2 menit setelah tidak dilihat). Untuk NetFlow/IPFIX set active timeout router 1 menit.
- **Templat perangkat dan makro** (Pemantauan, *Templat*): satu set ambang, makro, URL exporter dan layanannya, cek
  layanan, dan trigger (cakupan *Perangkat bertemplat*) dipasang ke banyak perangkat lewat form perangkat atau Ubah
  massal, *Pasang templat*. Ubah templat sekali, semua perangkatnya ikut. Ambang perangkat sendiri menang. Makro
  `{HOST}`, `{NAME}`, `{SITE}`, dan `{$NAMA}` (nilai templat, bisa ditimpa per perangkat) dipakai di cek dan URL
  exporter. Ikut ekspor/impor bersama aturan log dan makro perangkat. Migrasi 0047.
- **Peta beban link**: pilihan *Peta beban* di Topologi mewarnai sambungan dengan skala pemakaian (di bawah 30%, 30
  sampai 50, 50 sampai 70, 70 sampai 90, 90% ke atas), menebalkan garis, dan menampilkan persentase masuk/keluar di
  tiap garis; pilihan diingat per browser. Garis di Peta lokasi memakai skala yang sama dengan keterangan pemakaian.
- **VLAN dan STP** (Pemantauan, *VLAN & STP*): VLAN per switch (Q-BRIDGE-MIB, atau VTP untuk Cisco) dengan penanda
  nama yang beda antar switch, VLAN bawaan dan status STP per port di halaman port, root bridge dan jumlah perubahan
  topologi per switch. Perubahan topologi dan pergantian root bridge jadi kejadian *STP berubah*; perubahan di 3
  pembacaan dalam 1 jam jadi problem *STP tidak stabil*. Migrasi 0046.
- **BGP dan OSPF** (Pemantauan, *Routing*; juga di detail perangkat): sesi BGP (BGP4-MIB) dan tetangga OSPF (OSPF-MIB)
  router Core/Distribution/Firewall dan MikroTik tiap putaran SNMP. Sesi BGP yang di-start tetapi tidak established
  dan tetangga OSPF yang tidak full/2-way jadi problem High; yang hilang dari tabel router tetap dipantau sampai
  dilupakan. Perubahan status jadi kejadian *Routing berubah*. Migrasi 0045.
- **Prediksi habis** (Laporan, *Prediksi habis*): kapan disk penuh (tren 7 hari) dan bahan bakar genset habis (sejak
  isi ulang terakhir), dihitung tiap jam dari VictoriaMetrics. Disk penuh dalam 7 hari (Warning) atau 2 hari (Average)
  dan bahan bakar habis dalam 24 jam (Average) atau 6 jam (High) menjadi problem. Migrasi 0044.
- **Templat pesan notifikasi** per kanal (Notifikasi, ubah kanal, *Templat pesan*): isi pesan problem baru dan pulih
  bisa diubah dengan penanda `{judul}`, `{site}`, `{dampak}`, `{runbook}`, dll.; baris yang penandanya kosong
  dibuang, baris pertama jadi subjek email. Tombol Uji mengirim contoh dengan templat. Migrasi 0043.
- **Aturan log** (Log, *Aturan log*): pola teks atau regex pada syslog, N kali dalam jendela waktu per perangkat,
  jadi problem *Pola log* dengan severity pilihan; bisa dibatasi tingkat log, program, site, atau perangkat; pulih
  sendiri setelah sepi. *Uji ke log 24 jam* sebelum disimpan. Regex memakai RE2 (tanpa lookaround). Migrasi 0042.
- **Akun terbatas per site** (Pengguna, ubah akun, *Site yang boleh dilihat*): viewer atau engineer hanya melihat
  Ringkasan, Problem, Perangkat, Sensor, dan Kejadian site terpilih; halaman lain ditolak. Engineer terbatas bisa
  ACK problem site-nya tetapi tidak mengubah perangkat. Admin selalu melihat semua site. Migrasi 0041.
- **Exporter Prometheus**: server Linux (node_exporter) dan Windows (windows_exporter) dipantau tanpa SNMP. CPU,
  memori, disk per mount atau drive, dan status layanan pilihan (unit systemd, layanan Windows) jadi sensor dan
  problem. Diatur di halaman perangkat, *Uji scrape* untuk mencoba, ikut ekspor/impor dan collector site. API
  sensor menerima `source=exporter`. Migrasi 0040. Belum diuji dengan exporter sungguhan di lingkungan pengembangan.
- **Versi & jam perangkat** (menu *Pemantauan, Versi & jam*): versi perangkat lunak, model, dan nomor seri dibaca
  tiap 24 jam (MikroTik dari MIKROTIK-MIB, lainnya dari ENTITY-MIB, IEEE802dot11-MIB, atau "Version" di sysDescr),
  dikelompokkan per model; perangkat yang versinya beda dari mayoritas modelnya ditandai. Kejadian *Versi berubah*
  saat perangkat di-upgrade. Selisih jam dari hrSystemDate tiap putaran SNMP jadi sensor *Selisih jam* (peringatan
  1 menit, kritis 5 menit). Migrasi 0039.
- **Sinyal 4G/LTE** modem MikroTik (RSRP, RSRQ, SINR, RSSI) di halaman Sensor tab Radio, jadi problem bila di bawah
  ambang, bisa dipakai di trigger. Modem Teltonika belum didukung (MIB belum terverifikasi).
- **Uji beban 1.012 perangkat** (lihat `docs/UJI-BEBAN.md`): ping 2,7 detik, SNMP 46,5 detik per putaran di 4 vCPU.
  Pencocokan ulang tetangga LLDP/CDP ditulis ulang lewat indeks (migrasi 0037), puncak CPU database 211% → 96%.
  Log putaran ping dan SNMP kini mencantumkan durasi.
- **API**: `/api/v1/checks` (cek layanan, URL tanpa kredensial), `/api/v1/sensors` (SNMP & Modbus), `/api/v1/macs` (lokasi MAC).
- **Ekspor/impor konfigurasi** kini memuat collector site (tanpa token; collector hasil impor perlu *Ganti token*),
  penempatan perangkat ke collector, setelan dan titik Modbus, cek layanan, dan runbook.
- **Collector site menjalankan cek layanan dan Modbus** untuk perangkat miliknya (diantrekan saat jalur putus, kiriman
  ganda dilewati); konfigurasi dicoba ulang tiap 30 detik bila pusat belum terjangkau.
- **Modbus TCP (hanya baca)** untuk solar controller, baterai, genset, dan sensor daya di menara: titik baca per
  perangkat (register input/holding, tipe 16/32-bit dan float, skala, ambang warning/kritis), dibaca tiap menit dan
  menjadi sensor biasa (halaman Sensor tab Daya, grafik, problem, trigger). *Uji baca* dan salin titik antar perangkat.
- **Lacak MAC ke port switch**: tabel MAC switch Core/Distribution/Access (Q-BRIDGE-MIB, cadangan BRIDGE-MIB) dibaca
  tiap putaran SNMP; tiap MAC diberi lokasi port tepi (bukan uplink), dengan riwayat pindah port 90 hari. Tampil di
  pencarian IPAM, halaman port (*Terpasang di port ini*), dan halaman perangkat (*Terpasang di*).
- **Runbook** (menu *Runbook*): langkah penanganan per jenis problem, kategori, site, atau perangkat; yang paling
  spesifik dipakai. Tampil di daftar problem, halaman perangkat, dan lima langkah pertama ikut di pesan Telegram/email.
- **Cek layanan** (menu *Cek layanan*): HTTP(S) dengan kode status dan teks wajib, port TCP, dan DNS dari server
  pusat tiap 30 detik sampai 1 jam. Gagal dua kali berturut-turut menjadi problem (severity diatur per cek), lambat dan
  sertifikat HTTPS yang hampir habis menjadi Warning. Tombol *Uji sekarang*, kartu di halaman perangkat.
- **Peta dampak** (menu *Dampak*): untuk tiap perangkat down yang induknya tidak down, apa saja yang ikut terganggu
  (perangkat di bawahnya, kamera, layanan, site yang putus total), plus simulasi "bila perangkat ini mati" untuk
  rencana maintenance. Ringkasan dampak juga tampil di daftar problem, halaman perangkat, dan notifikasi problem down.
- **Ubah perangkat massal** di daftar Perangkat: site, induk, kategori, kredensial SNMP, collector, aktif/nonaktif, hapus.
- **Backup ke luar server**: SFTP atau S3/MinIO, retensi di tujuan, peringatan bila gagal.
- Perbaikan: login akun dengan password tersimpan bukan bcrypt (data impor) ditolak biasa, bukan error 500.
- Perbaikan: pengiriman notifikasi sekarang berjalan terpisah dari putaran ping. Sebelumnya kanal yang lambat atau
  tidak terjangkau (Telegram, webhook, SMTP) bisa menghabiskan jatah waktu putaran sehingga penilaian problem berikutnya
  gagal dan perangkat down atau pulih terlambat tercatat.
- Perbaikan: keterangan kamera di grid CCTV tidak lagi diawali koma untuk kamera tanpa site, dan nama perangkat tidak
  diulang bila sama dengan nama kamera (kamera hasil tambah massal).
- Teks layar, pesan notifikasi, dan laporan tidak lagi memakai titik tengah, panah, tanda pisah, atau elipsis.
- **Topologi otomatis untuk semua merek**: perangkat apa pun, termasuk yang hanya di-ping (CCTV, NVR, PC), otomatis
  tersambung ke port switch tempat MAC-nya terlihat. MAC diambil dari interface perangkat (bila ber-SNMP) atau dari
  tabel ARP router untuk IP-nya, lalu dicocokkan ke tabel MAC switch (BRIDGE-MIB/Q-BRIDGE-MIB, standar semua vendor).
  Hanya lokasi yang terlihat 24 jam terakhir; sambungan yang sama dari LLDP/CDP/radio digabung.
- Menghapus perangkat sekarang ikut menghapus kamera CCTV yang terhubung ke perangkat itu (kamera IP, semua kanal
  NVR, atau kamera tanpa tautan dengan IP yang sama). Sebelumnya kamera tetap tampil di halaman CCTV. Di *Kelola
  kamera* ada kondisi baru *Tanpa perangkat* dan tombol untuk menghapus banyak kamera sekaligus, untuk membersihkan
  kamera yang tertinggal dari penghapusan sebelumnya.
- Perbaikan popup ACK (dan popup ubah lain) di dalam tabel: saat tabel hanya berisi sedikit baris, popup terpotong
  dan muncul scrollbar kecil di tabel. Sekarang popup tampil utuh di atas halaman (di atas tombol bila ruang di
  bawah tidak cukup), kolom catatan langsung siap diketik, dan popup tertutup saat klik di luar atau tekan Esc.
- Perbaikan SNMP v1: perangkat yang tidak punya salah satu OID yang diminta (misalnya sysLocation kosong di CPE atau
  UPS tertentu) dulu menolak seluruh permintaan dengan galat noSuchName, sehingga Uji koneksi menampilkan
  "SNMP gagal" dan perangkat tidak terbaca SNMP-nya. Sekarang OID yang tidak ada dilewati dan sisanya tetap terbaca,
  sama seperti v2c.
- **Halaman VLAN & STP disusun ulang** supaya mudah dibaca: ringkasan angka di atas, daftar *Perlu dicek* dengan
  penjelasan dan saran (STP tidak stabil, gateway VLAN down, nama VLAN beda antar switch, lebih dari satu root bridge),
  dan panduan istilah. Tabel VLAN sekarang menampilkan port akses per VLAN, gateway beserta statusnya, dan jumlah
  perangkat yang terlihat di VLAN itu, dengan kolom cari. Spanning tree dikelompokkan per root bridge, dan root bridge
  ditampilkan sebagai nama switch (bukan hanya MAC). Tiap switch menunjukkan port ke root, port cadangan yang diblokir
  STP, dan kondisinya: stabil, berubah dalam 24 jam, atau tidak stabil.
- **Tampilan baru Layar NOC**: panel kaca di atas latar gelap yang bergerak pelan, cincin ketersediaan, angka yang
  bergerak ke nilai baru, dan teks biasa (bukan huruf besar semua). Saat perangkat baru down, layar menampilkan
  peringatan besar berisi nama perangkat dan site selama 7 detik, kotaknya berdenyut, lalu sirene keras tiga kali
  dan pengumuman suara bahasa Indonesia (bila browser punya suara Indonesia). Perangkat pulih diberi tanda hijau dan
  nada pendek. Suara tetap harus dinyalakan sekali lewat tombol *Suara* karena aturan browser.
- **Sensor OID khusus di Templat perangkat** (migrasi 0055 otomatis): untuk merek tanpa profil bawaan (mis. Cambium,
  Mimosa, Siklu), isi OID dari MIB vendornya di templat: satu nilai atau satu kolom tabel, jenis (sinyal, CCQ, rate,
  suhu, tegangan, dll.), satuan, dan pengali. Terbaca di semua perangkat bertemplat itu (collector pusat dan site),
  digrafikkan, dinilai dengan ambang jenisnya, dan jadi problem bila kritis. Ikut ekspor/impor konfigurasi.
- **SLA link ISP berbasis port** (migrasi 0053 otomatis): link ISP sekarang dipilih sebagai router dan port yang
  mengarah ke ISP; satu router boleh punya beberapa port ISP. Ketersediaan dari status port (port down = gangguan
  "Port ke ISP down"), trafik masuk/keluar port per langkah (rata-rata, puncak, persentil 95) dan pemakaian
  dibanding bandwidth kontrak (atau kecepatan port), latensi/jitter/loss dari ping ke perangkat di ujung ISP bila
  dipilih (ping gagal juga gangguan). Grafik trafik dengan garis bandwidth kontrak, kolom trafik di daftar, dan baris
  trafik di CSV. Link lama tanpa port tetap dihitung dari ping seperti sebelumnya sampai portnya dipilih.
- **Link radio MikroTik** (migrasi 0054 otomatis): registration table wireless MikroTik (MIKROTIK-MIB
  mtxrWlRtabTable) dibaca seperti Ubiquiti: sinyal, noise floor (dari SNR), rate, lama tersambung, nama radio.
  Tabel ini tidak memuat IP lawan, jadi IP dicari dari tabel ARP router yang dipantau, lalu dicocokkan ke perangkat
  dan jadi garis topologi. Paket *wifi* RouterOS 7 (wifiwave2) ikut dibaca dari mtxrWifiRegistrationTable: sinyal,
  rate, lama tersambung. Satuan sinyal dan rate di tabel RouterOS 7 tidak ditulis di MIB (dianggap dBm dan bit/s),
  perlu dicek di perangkat asli.
- Perbaikan: putaran SNMP melewati perangkat yang sedang down menurut ping. Sebelumnya ratusan perangkat yang tidak
  terjangkau (mis. satu site padam) menghabiskan waktu putaran dengan timeout, dan hasil baca perangkat yang sehat
  ikut gagal disimpan. Hasil yang sudah terbaca kini disimpan dengan batas waktu sendiri.
- **Link radio Ubiquiti** (migrasi 0052 otomatis): collector membaca tabel station airMAX dan LTU serta status
  airFiber lewat SNMP. Hasilnya ada di menu *Link radio* dan di halaman perangkat: kartu *Link radio* di AP, dan
  *Tersambung lewat radio ke* di CPE. Lawan yang terdaftar dicocokkan lewat IP atau MAC lalu otomatis jadi garis
  di Topologi, berwarna sesuai sinyal (di bawah -70 dBm kuning, di bawah -78 dBm merah) dengan label dBm. Lawan yang
  belum terdaftar tampil sebagai kotak *baru*. Station yang lepas atau kembali dicatat di Kejadian.
  - Profil sensor baru **Ubiquiti airFiber**: daya terima rantai 0 dan 1, daya terima sisi lawan, kapasitas kirim
    dan terima, jarak, suhu radio, status link (putus = problem kritis). Semua perangkat SNMP dideteksi ulang sekali
    setelah pembaruan supaya airFiber yang sudah terdaftar langsung terbaca.
  - OID dari teks MIB Ubiquiti (UBNT-AirMAX-MIB, UBNT-AirFIBER-MIB, UBNT-AFLTU-MIB). Perlu dicek di perangkat
    asli: satuan rate station airMAX (dianggap Kbps), jarak station (dianggap meter), dan lama tersambung.
- **Cari kamera di halaman CCTV**: kolom cari menyaring kotak kamera saat mengetik (nama, site, perangkat, IP); Enter
  membuka live view bila tinggal satu. Halaman perangkat kamera punya tombol **Lihat CCTV** yang langsung membuka live
  view, dan daftar Perangkat menampilkan tombol *Lihat* di baris kamera. Sebelumnya klik dari hasil cari selalu ke
  halaman perangkat (ping dan grafik), bukan ke gambar kamera.
- **Cari di Kelola kamera**: saring daftar kamera menurut nama, IP, site, atau profil, dan menurut kondisi gambar
  (bermasalah, belum dicek, nonaktif). Saringan tetap ada setelah Ubah atau Simpan. Tiap baris punya tombol *Lihat*
  untuk live view.
- **Kontrol ISO/IEC 27001:2022** (pemetaan lengkap di `docs/ISO27001.md`). Migrasi 0050 dan 0051 otomatis.
  - Log audit tahan ubah: hash SHA-256 berantai per baris; database menolak ubah dan hapus kecuali pemangkasan
    sesuai batas simpan. Halaman *Jejak audit* punya saringan (pengguna, aksi, tanggal, teks), *Ekspor CSV* beserta
    hash, dan *Periksa keutuhan*. Logout dan keluar karena diam ikut tercatat. Kolom rahasia apa pun (`*_enc`,
    password, secret, token) tidak pernah tercatat.
  - Kebijakan baru di *Pengguna, Kebijakan login*: keluar otomatis bila admin/engineer diam (bawaan 30 menit),
    nonaktifkan akun tak dipakai (opsional), batas simpan log audit, pemberitahuan di halaman login.
  - *Tinjauan hak akses*: unduhan CSV semua akun (peran, site, 2FA, sumber login, terakhir aktif). Akun tidak dipakai
    lebih dari 90 hari ditandai. *Terakhir aktif* juga menghitung sesi "Ingat saya".
  - Salinan backup ke luar server bisa dienkripsi (AES-256-GCM, kunci Argon2id dari frasa sandi). Buka dengan
    `./antareja.sh decrypt`.
  - Data sesi dienkripsi (`SESSION_ENCRYPT=true`). **Semua pengguna perlu login sekali lagi setelah pembaruan.**
  - Pemindaian kerentanan dependensi di GitHub Actions (govulncheck, composer audit, npm audit), juga tiap minggu.
    Paket Symfony diperbarui ke 7.4.24 untuk menutup 5 CVE (routing, http-kernel, mailer).
    Collector dibangun dengan Go 1.26.11 (sebelumnya 1.25.0) serta `golang.org/x/net` 0.63 dan `x/crypto` 0.59, yang
    menutup kerentanan pustaka standar dan modul yang ditemukan govulncheck.
- Perbaikan Layar NOC: alarm, jumlah problem, dan grafik severity sebelumnya dihitung dari 30 problem teratas saja
  (tertulis "30 problem High/Disaster belum di-ACK" padahal ratusan). Sekarang dihitung dari semua problem terbuka.
- Layar NOC memeriksa perubahan tiap 5 detik lewat permintaan ringan dan langsung memuat ulang bila ada problem baru,
  ACK, pulih, atau perubahan status perangkat (sebelumnya tiap 15 detik). Problem baru 15 menit terakhir yang belum
  di-ACK selalu di urutan teratas walau severity-nya rendah; bunyi alarm untuk semua problem High/Disaster baru, bukan
  hanya yang masuk 20 teratas. Dinding status bergulir sendiri bila perangkat melebihi layar, site dengan perangkat
  down di atas. Umur problem di bawah semenit ditulis "dtk".

## 0.4.0

Pembaruan dari 0.3.0: ganti image lalu jalankan ulang; migrasi 0029 otomatis. Rekap 12 bulan ke belakang diisi
sendiri oleh collector dari data problem yang masih ada.

- **Down bulanan**: persen down per perangkat per bulan, total per site, CSV, API `/api/v1/downtime`; disimpan permanen.
- **Alat diagnosa** di halaman perangkat: ping, traceroute, cek port TCP dari collector ke perangkat itu.

## 0.3.0

Pembaruan dari 0.2.0: cukup ganti image lalu jalankan ulang (`./antareja.sh` atau `docker compose up -d`).
Migrasi database 0020 sampai 0028 dijalankan collector secara otomatis saat start.
Buka port **162/UDP** di firewall VM (hanya dari subnet manajemen perangkat) bila ingin memakai SNMP trap;
`TRAP_PORT` di `.env` opsional (bawaan 162).

### Operasi
- **Incident management**: problem yang berkaitan dikelompokkan jadi insiden, penanggung jawab, penyebab dan tindakan (RCA), linimasa.
- **Laporan insiden bulanan**: MTTA, MTTR, lama gangguan, persentase RCA, per severity/site/penanggung jawab, tren 12 bulan, CSV; ikut laporan email.
- **Jadwal piket**: giliran per orang, pembuat rotasi 8/12/24 jam, kanal email/Telegram "kirim ke yang sedang piket", tampil di Ringkasan dan Layar NOC.
- **ACK dari Telegram**: tombol di pesan problem; hanya engineer/admin terdaftar, tercatat di audit.

### Pemantauan
- **SLA per layanan**: layanan tersusun dari komponen dengan syarat minimal hidup (redundansi), status Tanpa cadangan, ketersediaan bulanan; ikut laporan email, halaman status publik, dan ekspor konfigurasi.
- **Perencanaan kapasitas port**: puncak harian p95, tren, perkiraan kapan penuh.
- **Halaman port lengkap**: trafik, pemakaian, paket, error dan discard, rentang 6 jam sampai 1 tahun; trafik live per port.
- **Trigger custom**: aturan problem dari latensi, loss, sensor, trafik, pemakaian, error dan discard port; durasi, cakupan, jadwal hari/jam.
- **Deteksi anomali**: latensi dan trafik dibanding jam yang sama 14 hari terakhir (median/MAD); tandai wajar dan abaikan sementara.
- **SNMP trap v1/v2c**: trap dikenal diberi ringkasan; trap link/restart/UPS memicu pembacaan segera.
- **Error dan discard port** per menit; **port naik-turun** (flapping) dari polling dan trap, dengan riwayat putus-sambung.
- **Topologi** bergaya kartu dengan label port di kedua ujung, pencocokan tetangga lewat nama/IP/MAC, tombol **Sinkron LLDP sekarang**.
- **Diagnosa SNMP** per perangkat: berkas JSON hasil baca tanpa kredensial untuk membuat profil perangkat baru.

### Integrasi dan keamanan
- **API baca-saja** `/api/v1` dengan token (hash, masa berlaku, batas IP, bisa dicabut). Lihat `docs/API.md`.
- Tes audit hak akses seluruh rute; rute bawaan `/storage/{path}` dimatikan.
- Tampilan web didesain ulang penuh (sistem token warna, tema gelap/terang, nyaman di HP).

### Perbaikan
- Kecepatan port bulat tampil benar (300 Kbps sebelumnya tampil 3 Kbps).
- Pembaca tombol Telegram tidak lagi membanjiri log saat internet putus.

### Dokumen
- `docs/UJI-LAPANGAN.md` (daftar uji dengan perangkat asli), `docs/API.md`, panduan dalam aplikasi diperbarui.

## 0.2.0

Fondasi ANTAREJA NMS: collector Go (ping, SNMP, sensor dan profil perangkat), web Laravel, problem engine dengan
korelasi induk dan maintenance, notifikasi dan eskalasi (Telegram, email, webhook), Layar NOC, topologi LLDP/CDP,
IPAM, CCTV, backup konfigurasi SSH, syslog, discovery, laporan terjadwal, peta lokasi dan denah tambang,
halaman status publik, ekspor/impor konfigurasi, backup NMS, pemantauan kesehatan ANTAREJA sendiri.
