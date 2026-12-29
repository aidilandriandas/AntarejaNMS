package id.antareja.nms

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Tombol di notifikasi alarm: ACK ke server, atau diamkan. */
class ActionReceiver : BroadcastReceiver() {
    override fun onReceive(ctx: Context, intent: Intent) {
        val id = intent.getLongExtra("id", 0)
        when (intent.action) {
            SILENCE -> Alarm.stop(ctx, id)
            ACK -> {
                Alarm.quiet()
                val pending = goAsync()
                Thread {
                    try {
                        val prefs = Prefs(ctx)
                        Api(prefs.server, prefs.pin, prefs.token).ack(id)
                        Alarm.stop(ctx, id)
                    } catch (e: Exception) {
                        Notifs.info(ctx, 5000 + (id % 1000).toInt(), "ACK gagal", "Problem #$id belum di-ACK: ${e.message}. Buka aplikasi dan coba lagi.")
                    } finally {
                        pending.finish()
                    }
                }.start()
            }
        }
    }

    companion object {
        const val ACK = "id.antareja.nms.ACK"
        const val SILENCE = "id.antareja.nms.SILENCE"
    }
}
