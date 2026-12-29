package id.antareja.nms

import android.app.NotificationManager
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import android.os.PowerManager
import org.json.JSONArray
import java.time.LocalTime
import java.time.format.DateTimeFormatter

/**
 * Siaga: layanan latar depan yang memeriksa problem aktif di server tiap 30 detik. Problem baru setingkat ambang
 * membunyikan alarm; di bawahnya muncul notifikasi biasa. Saat pertama dinyalakan, problem yang sudah ada tidak
 * membunyikan alarm (hanya yang muncul sesudahnya).
 */
class AlarmService : Service() {
    @Volatile private var running = false
    private var worker: Thread? = null
    private var wake: PowerManager.WakeLock? = null
    private var failSince = 0L
    private var offlineNotified = false

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_STOP) {
            stopSelf()
            return START_NOT_STICKY
        }
        Notifs.setup(this)
        val n = Notifs.siaga(this, "Memeriksa server")
        if (Build.VERSION.SDK_INT >= 34) {
            startForeground(Notifs.ID_SIAGA, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE)
        } else {
            startForeground(Notifs.ID_SIAGA, n)
        }
        if (intent?.action == ACTION_POLL) worker?.interrupt()
        if (!running) {
            running = true
            // CPU harus tetap bangun supaya pemeriksaan tiap 30 detik berjalan saat layar mati
            wake = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "antareja:siaga").apply {
                setReferenceCounted(false)
                acquire()
            }
            worker = Thread({ loop() }, "antareja-siaga").also { it.start() }
        }
        return START_STICKY
    }

    override fun onDestroy() {
        running = false
        worker?.interrupt()
        wake?.let { if (it.isHeld) it.release() }
        super.onDestroy()
    }

    private fun loop() {
        while (running) {
            poll()
            try {
                Thread.sleep(INTERVAL_MS)
            } catch (e: InterruptedException) {
                // diminta memeriksa sekarang, atau dihentikan
            }
        }
    }

    private fun poll() {
        val prefs = Prefs(this)
        if (!prefs.loggedIn) {
            running = false
            stopSelf()
            return
        }
        try {
            val list = Api(prefs.server, prefs.pin, prefs.token).problems()
            handle(prefs, list)
            latest = list
            lastOk = System.currentTimeMillis()
            lastError = ""
            failSince = 0
            if (offlineNotified) {
                offlineNotified = false
                Notifs.cancel(this, Notifs.ID_OFFLINE)
            }
            val alarms = list.count { it.ackedAt == null && it.suppressed.isEmpty() && Severity.rank(it.severity) >= Severity.rank(prefs.alarmFrom) }
            Updater.maybeCheck(this)
            update("Diperiksa ${now()}, ${list.size} problem aktif" + if (alarms > 0) ", $alarms belum di-ACK" else "")
        } catch (e: ApiException) {
            if (e.code == 401) {
                prefs.clearSession()
                Alarm.stopAll(this)
                Notifs.info(this, Notifs.ID_SESSION, "ANTAREJA: login berakhir", "Sesi di HP ini dicabut atau akun dinonaktifkan. Buka aplikasi dan login lagi supaya alarm masuk.")
                running = false
                stopSelf()
                return
            }
            failed(e.message ?: "galat server")
        } catch (e: UntrustedCertException) {
            failed("sertifikat server berubah, buka aplikasi untuk memeriksa")
        } catch (e: Exception) {
            failed(e.message ?: e.javaClass.simpleName)
        }
    }

    private fun failed(msg: String) {
        lastError = msg
        val t = System.currentTimeMillis()
        if (failSince == 0L) failSince = t
        update("Server tidak terjangkau sejak ${LocalTime.now().minusSeconds((t - failSince) / 1000).format(HM)}")
        if (!offlineNotified && t - failSince > OFFLINE_ALERT_MS) {
            offlineNotified = true
            Notifs.info(this, Notifs.ID_OFFLINE, "ANTAREJA tidak terjangkau",
                "HP ini tidak bisa menghubungi server sejak 5 menit lalu ($msg). Alarm tidak bisa masuk sampai tersambung lagi. Periksa WiFi atau VPN.")
        }
    }

    private fun handle(prefs: Prefs, list: List<Problem>) {
        val from = Severity.rank(prefs.alarmFrom)
        val seen = prefs.seen.toMutableSet()
        val baseline = prefs.baseline
        val current = list.associateBy { it.id }
        for (p in list) {
            val rank = Severity.rank(p.severity)
            if (p.id in Alarm.current().map { it.id } && (p.ackedAt != null || p.suppressed.isNotEmpty())) Alarm.stop(this, p.id)
            if (!seen.add(p.id) || !baseline || p.suppressed.isNotEmpty()) continue
            if (rank >= from && p.ackedAt == null) {
                Alarm.ring(this, p)
            } else if (rank >= Severity.rank("average")) {
                Notifs.info(this, 10_000 + (p.id % 100_000).toInt(), "${Severity.LABEL[p.severity]}: ${p.title}",
                    listOf(p.device, p.host, p.site).filter { it.isNotEmpty() }.joinToString(", "))
            }
        }
        // Pulih: aktif di pemeriksaan sebelumnya, sekarang tidak ada
        val before = JSONArray(prefs.lastOpenJson)
        for (i in 0 until before.length()) {
            val o = before.getJSONObject(i)
            val id = o.getLong("id")
            if (id in current) continue
            Alarm.stop(this, id)
            Notifs.cancel(this, 10_000 + (id % 100_000).toInt())
            if (baseline && Severity.rank(o.optString("severity")) >= Severity.rank("average")) {
                Notifs.info(this, 20_000 + (id % 100_000).toInt(), "PULIH: ${o.optString("title")}", "Problem ini sudah selesai.")
            }
        }
        prefs.seen = seen.intersect(current.keys)
        prefs.lastOpenJson = JSONArray(list.map { it.toJson() }).toString()
        prefs.baseline = true
    }

    private fun update(text: String) {
        getSystemService(NotificationManager::class.java).notify(Notifs.ID_SIAGA, Notifs.siaga(this, text))
    }

    companion object {
        private const val INTERVAL_MS = 30_000L
        private const val OFFLINE_ALERT_MS = 5 * 60_000L
        private const val ACTION_STOP = "stop"
        private const val ACTION_POLL = "poll"
        private val HM = DateTimeFormatter.ofPattern("HH:mm")

        @Volatile var latest: List<Problem> = emptyList()
        @Volatile var lastOk = 0L
        @Volatile var lastError = ""

        private fun now() = LocalTime.now().format(HM)

        fun start(ctx: Context) {
            ctx.startForegroundService(Intent(ctx, AlarmService::class.java))
        }

        fun pollNow(ctx: Context) {
            ctx.startForegroundService(Intent(ctx, AlarmService::class.java).setAction(ACTION_POLL))
        }

        fun stop(ctx: Context) {
            ctx.stopService(Intent(ctx, AlarmService::class.java))
        }
    }
}
