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

        val sev = card()
        sev.addView(text("Alarm keras mulai dari", 16f, Ui.INK, true))
        sev.add(text("Problem di bawah ambang ini cukup notifikasi biasa (Average ke atas).", 13f, Ui.MUTED), 2)
        val group = RadioGroup(this)
        listOf("average" to "Average ke atas", "high" to "High ke atas", "disaster" to "Disaster saja").forEachIndexed { i, (v, label) ->
            group.addView(RadioButton(this).apply {
                id = 100 + i
                text = label
                textSize = 15f
                isChecked = prefs.alarmFrom == v
                setOnClickListener { prefs.alarmFrom = v }
            })
        }
        sev.add(group, 6)
        body.addView(sev)

        val test = card()
        test.addView(text("Uji alarm", 16f, Ui.INK, true))
        test.add(text("Bunyi 10 detik dengan volume alarm HP. Kunci layar dulu untuk mencoba tampilan layar penuh.", 13f, Ui.MUTED), 2)
        test.add(button("Bunyikan uji alarm") { Alarm.test(this) }, 10)
        body.add(test, 10)

        val perm = card()
        perm.addView(text("Supaya alarm tidak terlewat", 16f, Ui.INK, true))
        val pm = getSystemService(PowerManager::class.java)
        perm.add(text(if (pm.isIgnoringBatteryOptimizations(packageName)) "Penghemat baterai: dikecualikan (baik)." else "Penghemat baterai masih membatasi ANTAREJA. Alarm bisa telat atau tidak bunyi.", 13f,
            if (pm.isIgnoringBatteryOptimizations(packageName)) Ui.OK else Ui.BRAND), 4)
        perm.add(button("Kecualikan dari penghemat baterai") {
            try { startActivity(Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:$packageName"))) } catch (e: Exception) { }
        }, 8)
        perm.add(button("Pengaturan notifikasi ANTAREJA") {
            startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, packageName))
        }, 8)
        perm.add(text("Di HP Xiaomi, Oppo, Vivo dan sejenisnya, aktifkan juga Mulai otomatis (Autostart) dan kunci aplikasi di daftar aplikasi terbaru.", 13f, Ui.MUTED), 8)
        body.add(perm, 10)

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
