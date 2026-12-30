package id.antareja.nms

import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.os.PowerManager
import android.provider.Settings
import android.widget.RadioButton
import android.widget.RadioGroup
import android.widget.ScrollView
import id.antareja.nms.Ui.add
import id.antareja.nms.Ui.button
import id.antareja.nms.Ui.card
import id.antareja.nms.Ui.column
import id.antareja.nms.Ui.text
import id.antareja.nms.Ui.topBar

class SettingsActivity : Activity() {
    private val prefs by lazy { Prefs(this) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val root = column(0)
        root.addView(topBar("Pengaturan", "", "Tutup" to { finish() }))
        val body = column(14)

        val what = card()
        what.addView(text("Yang dipantau", 16f, Ui.INK, true))
        what.add(text("Hanya perangkat down, yaitu perangkat yang tidak menjawab ping. Setiap perangkat yang baru down langsung membunyikan alarm, dan ada pemberitahuan saat up lagi. Problem lain (trafik, sinyal, port) tetap dilihat di web.", 13f, Ui.MUTED), 4)
        body.addView(what)

        val test = card()
        test.addView(text("Suara alarm", 16f, Ui.INK, true))
        test.add(text("Diputar dengan volume alarm HP, tetap bunyi saat mode senyap. Uji bunyi 10 detik; kunci layar dulu untuk mencoba tampilan layar penuh.", 13f, Ui.MUTED), 2)
        val group = RadioGroup(this)
        listOf("nada" to "Nada darurat", "sirine" to "Sirine").forEachIndexed { i, (v, label) ->
            group.addView(RadioButton(this).apply {
                id = 200 + i
                text = label
                textSize = 15f
                isChecked = prefs.sound == v
                setOnClickListener {
                    prefs.sound = v
                    Alarm.stopAll(this@SettingsActivity)
                }
            })
        }
        test.add(group, 6)
        val loud = android.widget.Switch(this).apply {
            text = "Tetap bunyi keras walau volume 0, senyap, atau Jangan Ganggu"
            textSize = 14f
            isChecked = prefs.forceLoud
            setOnCheckedChangeListener { _, on -> prefs.forceLoud = on }
        }
        test.add(loud, 8)
        val dnd = Loud.dndAccess(this)
        test.add(text(if (dnd) "Akses Jangan Ganggu: aktif (baik)." else "Akses Jangan Ganggu belum diizinkan. Volume tetap dinaikkan, tapi Jangan Ganggu mode senyap total masih bisa meredam alarm.", 13f, if (dnd) Ui.OK else Ui.DANGER), 6)
        if (!dnd) test.add(button("Izinkan akses Jangan Ganggu") {
            try { startActivity(Intent(Settings.ACTION_NOTIFICATION_POLICY_ACCESS_SETTINGS)) } catch (e: Exception) { }
        }, 8)
        test.add(button("Bunyikan uji alarm") { Alarm.test(this) }, 10)
        body.add(test, 10)

        val perm = card()
        perm.addView(text("Supaya alarm tidak terlewat", 16f, Ui.INK, true))
        val pm = getSystemService(PowerManager::class.java)
        perm.add(text(if (pm.isIgnoringBatteryOptimizations(packageName)) "Penghemat baterai: dikecualikan (baik)." else "Penghemat baterai masih membatasi ANTAREJA. Alarm bisa telat atau tidak bunyi.", 13f,
            if (pm.isIgnoringBatteryOptimizations(packageName)) Ui.OK else Ui.DANGER), 4)
        perm.add(button("Kecualikan dari penghemat baterai") {
            try { startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName"))) } catch (e: Exception) { }
        }, 8)
        perm.add(button("Pengaturan notifikasi ANTAREJA") {
            startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, packageName))
        }, 8)
        perm.add(text("Di HP Xiaomi, Oppo, Vivo dan sejenisnya, aktifkan juga Mulai otomatis (Autostart) dan kunci aplikasi di daftar aplikasi terbaru.", 13f, Ui.MUTED), 8)
        body.add(perm, 10)

        val upd = card()
        upd.addView(text("Pembaruan otomatis", 16f, Ui.INK, true))
        upd.add(text("Versi terpasang ${BuildConfig.VERSION_NAME}. Aplikasi memeriksa server ANTAREJA tiap 6 jam dan memasang versi baru sendiri.", 13f, Ui.MUTED), 2)
        val canInstall = packageManager.canRequestPackageInstalls()
        upd.add(text(if (canInstall) "Izin memasang pembaruan: aktif (baik)." else "Izin memasang pembaruan belum aktif. Pembaruan tidak bisa terpasang.", 13f, if (canInstall) Ui.OK else Ui.DANGER), 4)
        if (!canInstall) {
            upd.add(button("Izinkan memasang pembaruan") {
                try { startActivity(Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:$packageName"))) } catch (e: Exception) { }
            }, 8)
        }
        val updMsg = text("", 13f, Ui.MUTED)
        upd.add(button("Periksa pembaruan sekarang") {
            updMsg.text = "Memeriksa"
            Thread {
                val m = try { Updater.check(this, force = true) } catch (e: Exception) { "Gagal: ${e.message ?: e.javaClass.simpleName}" }
                runOnUiThread { updMsg.text = m }
            }.start()
        }, 8)
        upd.add(updMsg, 6)
        body.add(upd, 10)

        val acc = card()
        acc.addView(text("Akun", 16f, Ui.INK, true))
        acc.add(text("${prefs.userName} (${prefs.username})\n${prefs.server}", 14f, Ui.MUTED), 4)
        if (prefs.pin.isNotEmpty()) acc.add(text("Sidik jari sertifikat yang dipercaya:\n${prefs.pin}", 12f, Ui.MUTED), 6)
        acc.add(text("Versi aplikasi ${BuildConfig.VERSION_NAME}", 13f, Ui.MUTED), 6)
        acc.add(button("Keluar dari HP ini") { logout() }, 10)
        body.add(acc, 10)

        root.addView(body)
        setContentView(ScrollView(this).apply { addView(root) })
    }

    override fun onResume() {
        super.onResume()
        Updater.attach(this)
    }

    override fun onPause() {
        Updater.attach(null)
        super.onPause()
    }

    private fun logout() {
        AlertDialog.Builder(this)
            .setTitle("Keluar?")
            .setMessage("Siaga dimatikan dan HP ini tidak akan menerima alarm lagi sampai login ulang.")
            .setPositiveButton("Keluar") { _, _ ->
                val api = Api(prefs.server, prefs.pin, prefs.token)
                Thread { try { api.logout() } catch (e: Exception) { } }.start()
                AlarmService.stop(this)
                Alarm.stopAll(this)
                prefs.clearSession()
                startActivity(Intent(this, LoginActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK))
                finish()
            }
            .setNegativeButton("Batal", null)
            .show()
    }
}
