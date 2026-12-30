package id.antareja.nms

import android.app.Notification
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.media.AudioAttributes
import android.media.MediaPlayer
import android.media.RingtoneManager
import android.net.Uri
import android.os.Handler
import android.os.Looper
import android.os.VibrationEffect
import android.os.Vibrator

/**
 * Alarm keras: bunyi alarm HP diputar berulang dengan volume alarm (tetap bunyi saat mode senyap/getar) plus getar,
 * dan notifikasi layar penuh. Berhenti saat ACK, Diamkan, perangkat up lagi atau di-ACK orang lain, atau setelah 15 menit.
 */
object Alarm {
    private val main = Handler(Looper.getMainLooper())
    private val active = LinkedHashMap<Long, Problem>()
    private var player: MediaPlayer? = null
    private var vibrator: Vibrator? = null
    private val stopLater = Runnable { silenceSound() }
    @Volatile private var appCtx: Context? = null

    @Synchronized
    fun current(): List<Problem> = active.values.toList().reversed()

    @Synchronized
    fun ring(ctx: Context, p: Problem) {
        active[p.id] = p
        post(ctx)
        startSound(ctx.applicationContext)
    }

    /** Hentikan alarm satu problem (pulih, di-ACK, atau didiamkan). */
    @Synchronized
    fun stop(ctx: Context, id: Long) {
        if (active.remove(id) == null) return
        if (active.isEmpty()) {
            silenceSound()
            Notifs.cancel(ctx, Notifs.ID_ALARM)
        } else {
            post(ctx)
        }
    }

    @Synchronized
    fun stopAll(ctx: Context) {
        active.clear()
        silenceSound()
        Notifs.cancel(ctx, Notifs.ID_ALARM)
    }

    /** Uji: bunyi 10 detik dengan notifikasi contoh. */
    fun test(ctx: Context) {
        val p = Problem(-1, "high", "UJI ALARM: Radio Pit A down", "Ini hanya uji dari aplikasi", "down", "UJI Radio Pit A", "10.0.0.1", "PIT",
            java.time.OffsetDateTime.now(), null, null, "", "", 0)
        ring(ctx, p)
        main.postDelayed({ stop(ctx, -1) }, 10_000)
    }

    private fun post(ctx: Context) {
        val list = current()
        val top = list.firstOrNull() ?: return
        val full = PendingIntent.getActivity(
            ctx, 7, Intent(ctx, AlarmActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        val text = listOf(top.host, top.site).filter { it.isNotEmpty() }.joinToString(", ") +
            if (list.size > 1) "\nDan ${list.size - 1} perangkat lain down" else ""
        val b = Notification.Builder(ctx, Notifs.CH_ALARM)
            .setSmallIcon(R.drawable.ic_stat)
            .setContentTitle("DOWN: ${top.device.ifEmpty { top.title }}")
            .setContentText(text)
            .setStyle(Notification.BigTextStyle().bigText(text))
            .setCategory(Notification.CATEGORY_ALARM)
            .setOngoing(true)
            .setColor(0xFFC4232F.toInt())
            .setFullScreenIntent(full, true)
            .setContentIntent(full)
            .setVisibility(Notification.VISIBILITY_PUBLIC)
        if (top.id > 0 && Prefs(ctx).canAck) {
            b.addAction(Notification.Action.Builder(null, "ACK, saya tangani", Notifs.action(ctx, ActionReceiver.ACK, top.id)).build())
        }
        b.addAction(Notification.Action.Builder(null, "Diamkan", Notifs.action(ctx, ActionReceiver.SILENCE, top.id)).build())
        ctx.getSystemService(NotificationManager::class.java).notify(Notifs.ID_ALARM, b.build())
    }

    private fun startSound(ctx: Context) {
        main.removeCallbacks(stopLater)
        main.postDelayed(stopLater, 15 * 60_000L)
        if (player != null) return
        appCtx = ctx
        Loud.begin(ctx)
        // Nada alarm ANTAREJA pilihan pengguna (res/raw/alarm.wav atau siren.wav); bila gagal diputar, pakai nada alarm bawaan HP
        val res = if (Prefs(ctx).sound == "sirine") R.raw.siren else R.raw.alarm
        val own = Uri.parse("android.resource://${ctx.packageName}/$res")
        val fallback = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM)
            ?: RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
        val attrs = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
        player = play(ctx, own, attrs) ?: fallback?.let { play(ctx, it, attrs) }
        @Suppress("DEPRECATION")
        vibrator = (ctx.getSystemService(Context.VIBRATOR_SERVICE) as? Vibrator)?.also {
            it.vibrate(VibrationEffect.createWaveform(longArrayOf(0, 900, 500), 0), attrs)
        }
    }

    private fun play(ctx: Context, uri: Uri, attrs: AudioAttributes): MediaPlayer? = try {
        MediaPlayer().apply {
            setAudioAttributes(attrs)
            setDataSource(ctx, uri)
            isLooping = true
            prepare()
            start()
        }
    } catch (e: Exception) {
        null
    }

    @Synchronized
    private fun silenceSound() {
        main.removeCallbacks(stopLater)
        player?.run { try { stop() } catch (e: Exception) { }; release() }
        player = null
        vibrator?.cancel()
        vibrator = null
        appCtx?.let { Loud.end(it) }
    }

    /** Diamkan bunyi saja; notifikasi tetap sampai ditutup. */
    fun quiet() = silenceSound()
}
