package id.antareja.nms

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Siaga menyala lagi setelah HP dinyalakan ulang atau aplikasi diperbarui. */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(ctx: Context, intent: Intent) {
        val p = Prefs(ctx)
        if (p.siaga && p.loggedIn) AlarmService.start(ctx)
    }
}
