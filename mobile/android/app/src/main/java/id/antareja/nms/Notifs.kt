package id.antareja.nms

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent

/** Kanal dan pembuat notifikasi. Bunyi alarm diputar sendiri (Alarm.kt) memakai volume alarm, bukan bunyi notifikasi. */
object Notifs {
    const val CH_SIAGA = "siaga"
    const val CH_ALARM = "alarm"
    const val CH_INFO = "info"
    const val ID_SIAGA = 1
    const val ID_ALARM = 2
    const val ID_OFFLINE = 3
    const val ID_SESSION = 4

    fun setup(ctx: Context) {
        val nm = ctx.getSystemService(NotificationManager::class.java)
        nm.createNotificationChannel(NotificationChannel(CH_SIAGA, "Siaga (selalu tampil)", NotificationManager.IMPORTANCE_LOW).apply {
            description = "Tanda bahwa ANTAREJA sedang memantau. Boleh disembunyikan, jangan dimatikan aplikasinya."
            setShowBadge(false)
        })
        nm.createNotificationChannel(NotificationChannel(CH_ALARM, "Alarm problem", NotificationManager.IMPORTANCE_HIGH).apply {
            description = "Problem berat. Bunyi diputar dengan volume alarm sampai di-ACK atau didiamkan."
            setSound(null, null)
            enableVibration(false)
            setBypassDnd(true)
            lockscreenVisibility = Notification.VISIBILITY_PUBLIC
        })
        nm.createNotificationChannel(NotificationChannel(CH_INFO, "Problem lain dan pulih", NotificationManager.IMPORTANCE_DEFAULT).apply {
            description = "Problem di bawah ambang alarm, pemberitahuan pulih, dan server tidak terjangkau."
        })
    }

    fun openApp(ctx: Context, req: Int = 0): PendingIntent = PendingIntent.getActivity(
        ctx, req, Intent(ctx, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )

    fun siaga(ctx: Context, text: String): Notification = Notification.Builder(ctx, CH_SIAGA)
        .setSmallIcon(R.drawable.ic_stat)
        .setContentTitle("ANTAREJA siaga")
        .setContentText(text)
        .setOngoing(true)
        .setContentIntent(openApp(ctx))
        .build()

    fun info(ctx: Context, id: Int, title: String, text: String) {
        val n = Notification.Builder(ctx, CH_INFO)
            .setSmallIcon(R.drawable.ic_stat)
            .setContentTitle(title)
            .setContentText(text)
            .setStyle(Notification.BigTextStyle().bigText(text))
            .setAutoCancel(true)
            .setContentIntent(openApp(ctx, id))
            .build()
        ctx.getSystemService(NotificationManager::class.java).notify(id, n)
    }

    fun cancel(ctx: Context, id: Int) = ctx.getSystemService(NotificationManager::class.java).cancel(id)

    fun action(ctx: Context, action: String, id: Long): PendingIntent = PendingIntent.getBroadcast(
        ctx, (action.hashCode() * 31 + id.toInt()), Intent(ctx, ActionReceiver::class.java).setAction(action).putExtra("id", id),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )
}
