package id.antareja.nms

import android.Manifest
import android.app.Activity
import android.app.NotificationManager
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Switch
import android.widget.TextView
import id.antareja.nms.Ui.add
import id.antareja.nms.Ui.badge
import id.antareja.nms.Ui.button
import id.antareja.nms.Ui.card
import id.antareja.nms.Ui.column
import id.antareja.nms.Ui.dp
import id.antareja.nms.Ui.rounded
import id.antareja.nms.Ui.row
import id.antareja.nms.Ui.text
import id.antareja.nms.Ui.tile
import id.antareja.nms.Ui.topBar

/** Layar utama: tombol Siaga, daftar perangkat down (dengan ACK) dan riwayat down. */
class MainActivity : Activity() {
    private val prefs by lazy { Prefs(this) }
    private val main = Handler(Looper.getMainLooper())
    private lateinit var list: LinearLayout
    private lateinit var status: TextView
    private lateinit var siaga: Switch
    private lateinit var tabOpen: TextView
    private lateinit var tabDown: TextView
    private var showDowns = false
    private val refresher = object : Runnable {
        override fun run() {
            load()
            main.postDelayed(this, 30_000)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (!prefs.loggedIn) {
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
            return
        }
        Notifs.setup(this)
        val root = column(0)
        root.addView(topBar("ANTAREJA NMS", prefs.userName, "Atur" to { startActivity(Intent(this, SettingsActivity::class.java)) }))

        val body = column(14)
        val sw = card()
        val r = row()
        val txt = column(0)
        txt.addView(text("Siaga alarm", 17f, Ui.INK, true))
        txt.addView(text("Periksa tiap 30 detik dan bunyikan alarm keras begitu ada perangkat down.", 13f, Ui.MUTED))
        r.addView(txt, LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f))
        siaga = Switch(this).apply {
            val st = arrayOf(intArrayOf(android.R.attr.state_checked), intArrayOf())
            thumbTintList = android.content.res.ColorStateList(st, intArrayOf(Ui.OK, 0xFFF8FAFC.toInt()))
            trackTintList = android.content.res.ColorStateList(st, intArrayOf(0xFF86D3A1.toInt(), 0xFFB6C2D3.toInt()))
        }
        r.addView(siaga)
        sw.addView(r)
        status = text("", 13f, Ui.MUTED)
        sw.add(status, 8)
        body.addView(sw)

        val tabs = row()
        tabOpen = tab("Perangkat down") { switchTab(false) }
        tabDown = tab("Riwayat down 7 hari") { switchTab(true) }
        tabs.addView(tabOpen, LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f))
        tabs.addView(tabDown, LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f))
        tabs.background = rounded(Ui.BRAND_SOFT, Ui.BRAND_SOFT, 14)
        tabs.setPadding(dp(4), dp(4), dp(4), dp(4))
        body.add(tabs, 16)
        list = column(0)
        body.add(list, 8)
        root.addView(body)
        setContentView(ScrollView(this).apply { addView(root) })

        siaga.isChecked = prefs.siaga
        siaga.setOnCheckedChangeListener { _, on -> setSiaga(on) }
        if (prefs.siaga) AlarmService.start(this)
        Thread { Updater.maybeCheck(this) }.start()
        if (intent.getBooleanExtra("first", false)) askPermissions()
    }

    override fun onResume() {
        super.onResume()
        if (!prefs.loggedIn) {
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
            return
        }
        siaga.isChecked = prefs.siaga
        main.post(refresher)
        Updater.attach(this)
    }

    override fun onPause() {
        Updater.attach(null)
        main.removeCallbacks(refresher)
        super.onPause()
    }

    private fun tab(label: String, onClick: () -> Unit) = text(label, 15f, Ui.MUTED, true).apply {
        gravity = Gravity.CENTER
        textSize = 14f
        setPadding(dp(8), dp(10), dp(8), dp(10))
        setOnClickListener { onClick() }
    }

    private fun switchTab(downs: Boolean) {
        if (downs == showDowns) return
        showDowns = downs
        list.removeAllViews()
        list.addView(card().apply { addView(text("Memuat", 14f, Ui.MUTED)) })
        load()
    }

    private fun setSiaga(on: Boolean) {
        prefs.siaga = on
        if (on) {
            prefs.baseline = false
            askPermissions()
            AlarmService.start(this)
        } else {
            AlarmService.stop(this)
            Alarm.stopAll(this)
        }
        showStatus()
    }

    /** Izin yang dibutuhkan supaya alarm benar-benar bunyi saat HP terkunci. */
    private fun askPermissions() {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), 1)
        }
        val pm = getSystemService(PowerManager::class.java)
        if (!pm.isIgnoringBatteryOptimizations(packageName)) {
            try {
                startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName")))
            } catch (e: Exception) { }
        }
        if (Build.VERSION.SDK_INT >= 34 && !getSystemService(NotificationManager::class.java).canUseFullScreenIntent()) {
            try {
                startActivity(Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT, Uri.parse("package:$packageName")))
            } catch (e: Exception) { }
        }
    }

    private fun showStatus() {
        status.text = when {
            !prefs.siaga -> "Mati. Alarm tidak akan bunyi."
            AlarmService.lastError.isNotEmpty() -> "Menyala, tapi server tidak terjangkau: ${AlarmService.lastError}"
            AlarmService.lastOk > 0 -> "Menyala. Terakhir diperiksa ${android.text.format.DateFormat.format("HH:mm:ss", AlarmService.lastOk)}."
            else -> "Menyala."
        }
        status.setTextColor(if (prefs.siaga && AlarmService.lastError.isEmpty()) Ui.OK else if (prefs.siaga) Ui.DANGER else Ui.MUTED)
    }

    private fun load() {
        showStatus()
        for ((t, on) in listOf(tabOpen to !showDowns, tabDown to showDowns)) {
            t.setTextColor(if (on) android.graphics.Color.WHITE else Ui.BRAND)
            t.background = if (on) rounded(Ui.BRAND, Ui.BRAND, 11) else null
        }
        val downs = showDowns
        Thread {
            try {
                val api = Api(prefs.server, prefs.pin, prefs.token)
                val rows = if (downs) api.downs(7) else api.problems()
                runOnUiThread { if (downs == showDowns) render(rows, downs) }
            } catch (e: ApiException) {
                runOnUiThread {
                    if (e.code == 401) {
                        prefs.clearSession()
                        AlarmService.stop(this)
                        startActivity(Intent(this, LoginActivity::class.java))
                        finish()
                    } else {
                        message(e.message ?: "Galat server")
                    }
                }
            } catch (e: UntrustedCertException) {
                runOnUiThread { message("Sertifikat server berubah. Sidik jari baru: ${e.fingerprint}. Bila memang diganti admin, keluar lalu login lagi untuk mengonfirmasi.") }
            } catch (e: Exception) {
                runOnUiThread { message("Tidak bisa menghubungi server: ${e.message ?: e.javaClass.simpleName}") }
            }
        }.start()
    }

    private fun message(s: String) {
        list.removeAllViews()
        list.addView(card(Ui.DANGER).apply { addView(text(s, 14f, Ui.DANGER)) })
    }

    private fun render(rows: List<Problem>, downs: Boolean) {
        list.removeAllViews()
        val still = rows.count { it.resolvedAt == null }
        val tiles = row()
        val lp = { LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f) }
        tiles.addView(tile("$still", "masih down", if (still > 0) Ui.DANGER else Ui.OK, if (still > 0) Ui.DANGER_SOFT else Ui.OK_SOFT), lp())
        tiles.addView(View(this), LinearLayout.LayoutParams(dp(10), 1))
        if (downs) {
            tiles.addView(tile("${rows.size - still}", "pulih 7 hari", Ui.OK, Ui.OK_SOFT), lp())
        } else {
            val acked = rows.count { it.ackedAt != null }
            tiles.addView(tile("${rows.size - acked}", "belum di-ACK", if (rows.size > acked) Ui.BRAND else Ui.OK, if (rows.size > acked) Ui.BRAND_SOFT else Ui.OK_SOFT), lp())
        }
        list.addView(tiles)
        if (rows.isEmpty()) {
            list.add(card(Ui.OK).apply {
                addView(text(if (downs) "Tidak ada perangkat down dalam 7 hari terakhir." else "Semua perangkat up.", 15f, Ui.OK, true))
            }, 8)
            return
        }
        for (p in rows) list.add(item(p, downs), 8)
    }

    private fun item(p: Problem, downs: Boolean): View {
        val c = card(if (p.resolvedAt != null) Ui.OK else if (p.ackedAt != null) Ui.BRAND else Ui.DANGER)
        val head = row()
        head.addView(if (downs && p.resolvedAt != null) badge("UP", Ui.OK) else badge("DOWN", Ui.sevColor(p.severity)))
        val when_ = if (downs) {
            if (p.resolvedAt == null) "masih down, ${Ui.since(p.startedAt)}" else "down ${Ui.duration(p.durationS)}"
        } else {
            Ui.since(p.startedAt)
        }
        head.addView(text("  ${Ui.time(p.startedAt)}, $when_", 13f, Ui.MUTED))
        c.addView(head)
        c.add(text(p.device.ifEmpty { p.title }, 17f, Ui.INK, true), 6)
        val where = listOf(p.host, p.site).filter { it.isNotEmpty() }.joinToString(", ")
        if (where.isNotEmpty()) c.add(text(where, 14f, Ui.MUTED), 2)
        if (p.detail.isNotEmpty() && !downs) c.add(text(p.detail, 13f, Ui.MUTED), 4)
        when {
            p.suppressed.isNotEmpty() -> c.add(text("Diredam: ${p.suppressed}", 13f, Ui.WARN), 6)
            p.ackedAt != null -> c.add(text("ACK oleh ${p.ackedBy.ifEmpty { "engineer" }}, ${Ui.time(p.ackedAt)}", 13f, Ui.OK), 6)
            !downs && p.resolvedAt == null && prefs.canAck -> c.add(button("ACK, saya tangani", primary = true) { ack(p) }, 10)
        }
        if (downs && p.resolvedAt != null) c.add(text("Pulih ${Ui.time(p.resolvedAt)}", 13f, Ui.OK), 6)
        return c
    }

    private fun ack(p: Problem) {
        Thread {
            try {
                Api(prefs.server, prefs.pin, prefs.token).ack(p.id)
                Alarm.stop(this, p.id)
                runOnUiThread { load() }
            } catch (e: Exception) {
                runOnUiThread { android.widget.Toast.makeText(this, "ACK gagal: ${e.message}", android.widget.Toast.LENGTH_LONG).show() }
            }
        }.start()
    }
}
