package id.antareja.nms

import android.app.NotificationManager
import android.content.Context
import android.media.AudioManager

/**
 * Paksa alarm terdengar: saat alarm mulai, volume alarm HP dinaikkan ke penuh dan mode Jangan Ganggu "senyap total"
 * dilonggarkan ke "hanya alarm" (butuh izin Akses Jangan Ganggu). Saat alarm berhenti semuanya dikembalikan.
 * Nilai asal disimpan di pengaturan supaya tetap bisa dikembalikan walau aplikasi sempat ditutup sistem.
 */
object Loud {
    private const val SP = "antareja_loud"

    fun begin(ctx: Context) {
        val prefs = Prefs(ctx)
        if (!prefs.forceLoud) return
        val sp = ctx.getSharedPreferences(SP, Context.MODE_PRIVATE)
        val am = ctx.getSystemService(AudioManager::class.java)
        val nm = ctx.getSystemService(NotificationManager::class.java)
        val e = sp.edit()
        val f = nm.currentInterruptionFilter
        val blocksAlarms = f == NotificationManager.INTERRUPTION_FILTER_NONE ||
            (f == NotificationManager.INTERRUPTION_FILTER_PRIORITY && nm.notificationPolicy.priorityCategories and NotificationManager.Policy.PRIORITY_CATEGORY_ALARMS == 0)
        if (nm.isNotificationPolicyAccessGranted && blocksAlarms) {
            if (!sp.contains("filter")) e.putInt("filter", nm.currentInterruptionFilter)
            try { nm.setInterruptionFilter(NotificationManager.INTERRUPTION_FILTER_ALARMS) } catch (x: Exception) { }
        }
        val max = am.getStreamMaxVolume(AudioManager.STREAM_ALARM)
        val cur = am.getStreamVolume(AudioManager.STREAM_ALARM)
        if (cur < max) {
            if (!sp.contains("volume")) e.putInt("volume", cur)
            try { am.setStreamVolume(AudioManager.STREAM_ALARM, max, 0) } catch (x: Exception) { /* sebagian HP menolak saat Jangan Ganggu */ }
        }
        e.apply()
    }

    /** Kembalikan volume dan Jangan Ganggu ke keadaan sebelum alarm. Aman dipanggil berkali-kali. */
    fun end(ctx: Context) {
        val sp = ctx.getSharedPreferences(SP, Context.MODE_PRIVATE)
        if (sp.all.isEmpty()) return
        val am = ctx.getSystemService(AudioManager::class.java)
        val nm = ctx.getSystemService(NotificationManager::class.java)
        if (sp.contains("volume")) {
            try { am.setStreamVolume(AudioManager.STREAM_ALARM, sp.getInt("volume", 0), 0) } catch (x: Exception) { }
        }
        if (sp.contains("filter") && nm.isNotificationPolicyAccessGranted) {
            try { nm.setInterruptionFilter(sp.getInt("filter", NotificationManager.INTERRUPTION_FILTER_NONE)) } catch (x: Exception) { }
        }
        sp.edit().clear().apply()
    }

    fun dndAccess(ctx: Context): Boolean = ctx.getSystemService(NotificationManager::class.java).isNotificationPolicyAccessGranted
}
