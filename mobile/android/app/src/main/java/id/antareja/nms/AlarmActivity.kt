package id.antareja.nms

import android.app.Activity
import android.app.KeyguardManager
import android.content.Intent
import android.graphics.Color
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.view.Gravity
import android.view.WindowManager
import android.widget.LinearLayout
import android.widget.ScrollView
import id.antareja.nms.Ui.add
import id.antareja.nms.Ui.badge
import id.antareja.nms.Ui.dp
import id.antareja.nms.Ui.button
import id.antareja.nms.Ui.column
import id.antareja.nms.Ui.stripe
import id.antareja.nms.Ui.text

/** Layar penuh saat alarm bunyi (juga di atas layar kunci). */
class AlarmActivity : Activity() {
    private val main = Handler(Looper.getMainLooper())
    private lateinit var box: LinearLayout
    private val tick = object : Runnable {
        override fun run() {
            if (Alarm.current().isEmpty()) finish() else main.postDelayed(this, 1000)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        window.statusBarColor = Ui.NIGHT
        box = column(24)
        box.setBackgroundColor(Ui.NIGHT)
        box.gravity = Gravity.CENTER_HORIZONTAL
        setContentView(ScrollView(this).apply {
            setBackgroundColor(Ui.NIGHT)
            isFillViewport = true
            addView(box)
        })
        render()
    }

    override fun onNewIntent(intent: Intent?) {
        super.onNewIntent(intent)
        render()
    }

    override fun onResume() {
        super.onResume()
        main.post(tick)
    }

    override fun onPause() {
        main.removeCallbacks(tick)
        super.onPause()
    }

    private fun render() {
        box.removeAllViews()
        val list = Alarm.current()
        val p = list.firstOrNull() ?: run { finish(); return }
        val prefs = Prefs(this)
        box.add(stripe(), 0)
        box.add(badge("PERANGKAT DOWN", Ui.DANGER).apply { textSize = 15f; setPadding(dp(16), dp(6), dp(16), dp(6)) }, 24)
        box.add(text(p.device.ifEmpty { p.title }, 30f, Color.WHITE, true), 12)
        val where = listOf(p.host, p.site).filter { it.isNotEmpty() }.joinToString("\n")
        if (where.isNotEmpty()) box.add(text(where, 18f, Color.WHITE), 12)
        if (p.detail.isNotEmpty()) box.add(text(p.detail, 15f, Ui.ON_BRAND_MUTED), 10)
        box.add(text("Mulai ${Ui.time(p.startedAt)}", 15f, Ui.ON_BRAND_MUTED), 10)
        if (list.size > 1) box.add(text("Dan ${list.size - 1} perangkat lain down", 15f, Color.WHITE, true), 14)
        if (p.id > 0 && prefs.canAck) {
            box.add(button("ACK, saya tangani", primary = false) { ack(p) }.apply { textSize = 18f }, 32)
        }
        box.add(button("Diamkan", primary = false) {
            Alarm.stop(this, p.id)
            if (Alarm.current().isEmpty()) finish() else render()
        }.apply { textSize = 18f }, 12)
        box.add(button("Buka daftar perangkat down", primary = false) {
            Alarm.quiet()
            unlockThen { startActivity(Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
            finish()
        }, 12)
    }

    private fun ack(p: Problem) {
        Alarm.quiet()
        Thread {
            try {
                val prefs = Prefs(this)
                Api(prefs.server, prefs.pin, prefs.token).ack(p.id)
                Alarm.stop(this, p.id)
                runOnUiThread { if (Alarm.current().isEmpty()) finish() else render() }
            } catch (e: Exception) {
                runOnUiThread {
                    box.add(text("ACK gagal: ${e.message}. Coba lagi.", 15f, Color.WHITE, true), 12)
                }
            }
        }.start()
    }

    private fun unlockThen(fn: () -> Unit) {
        val km = getSystemService(KeyguardManager::class.java)
        if (km.isKeyguardLocked) {
            km.requestDismissKeyguard(this, object : KeyguardManager.KeyguardDismissCallback() {
                override fun onDismissSucceeded() = fn()
            })
        } else {
            fn()
        }
    }
}
