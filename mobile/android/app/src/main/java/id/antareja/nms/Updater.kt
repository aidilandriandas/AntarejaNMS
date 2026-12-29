package id.antareja.nms

import android.app.Notification
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.net.Uri
import android.os.Build
import android.provider.Settings
import java.io.File

/**
 * Pembaruan otomatis dari server ANTAREJA sendiri. Aplikasi memeriksa versi APK di server, mengunduhnya lewat
 * koneksi HTTPS yang sama (sertifikat terpercaya), mencocokkan sha256, lalu memasangnya dengan PackageInstaller.
 * Android sendiri menolak APK yang kunci tanda tangannya berbeda dari aplikasi terpasang.
 *
 * Di Android 12 ke atas pembaruan berikutnya terpasang tanpa ditanya setelah pembaruan pertama dikonfirmasi
 * (aplikasi menjadi pemasang dirinya sendiri). Di Android 8 sampai 11 selalu muncul satu tombol Perbarui.
 */
object Updater {
    private const val INTERVAL_MS = 6 * 60 * 60_000L
    private const val MAX_BYTES = 50L * 1024 * 1024
    const val ID_UPDATE = 6

    /** Konfirmasi pemasangan yang menunggu: dibuka oleh layar aplikasi yang sedang tampil (diizinkan Android). */
    @Volatile var pendingConfirm: Intent? = null
    @Volatile var foreground: android.app.Activity? = null
    private val main = android.os.Handler(android.os.Looper.getMainLooper())

    /** Dipanggil layar aplikasi di onResume/onPause. */
    fun attach(a: android.app.Activity?) {
        foreground = a
        if (a != null) showPending()
    }

    fun showPending() {
        main.post {
            val a = foreground ?: return@post
            val i = pendingConfirm ?: return@post
            pendingConfirm = null
            try { a.startActivity(i) } catch (e: Exception) { }
        }
    }

    /** Versi a lebih baru dari b (dibandingkan per angka, mis. 1.0.12 > 1.0.9). */
    fun newer(a: String, b: String): Boolean {
        val x = a.split('.').map { it.toIntOrNull() ?: 0 }
        val y = b.split('.').map { it.toIntOrNull() ?: 0 }
        for (i in 0 until maxOf(x.size, y.size)) {
            val d = x.getOrElse(i) { 0 } - y.getOrElse(i) { 0 }
            if (d != 0) return d > 0
        }
        return false
    }

    /** Dipanggil layanan Siaga; hanya memeriksa paling sering tiap 6 jam. Jalan di thread latar. */
    fun maybeCheck(ctx: Context) {
        val prefs = Prefs(ctx)
        if (System.currentTimeMillis() - prefs.updateCheckedAt < INTERVAL_MS) return
        try { check(ctx, force = false) } catch (e: Exception) { /* dicoba lagi di pemeriksaan berikutnya */ }
    }

    /** Periksa dan pasang bila ada versi baru. Mengembalikan keterangan untuk ditampilkan. Jalan di thread latar. */
    fun check(ctx: Context, force: Boolean): String {
        val prefs = Prefs(ctx)
        prefs.updateCheckedAt = System.currentTimeMillis()
        val info = Api(prefs.server, prefs.pin, prefs.token).appInfo() ?: return "Server belum punya APK."
        if (!newer(info.version, BuildConfig.VERSION_NAME)) return "Sudah versi terbaru (${BuildConfig.VERSION_NAME})."
        if (!force && prefs.updateFailed == info.version) return "Versi ${info.version} gagal dipasang sebelumnya."
        if (!ctx.packageManager.canRequestPackageInstalls()) {
            if (force || prefs.updateNotified != info.version) {
                prefs.updateNotified = info.version
                notifyPermission(ctx, info.version)
            }
            return "Versi ${info.version} tersedia. Izinkan ANTAREJA memasang aplikasi dulu."
        }
        val dir = File(ctx.cacheDir, "update").apply { mkdirs() }
        dir.listFiles()?.forEach { it.delete() }
        val apk = File(dir, "antareja-${info.version}.apk")
        val sha = Api(prefs.server, prefs.pin, prefs.token).download(info.path, apk, MAX_BYTES)
        if (!sha.equals(info.sha256, ignoreCase = true)) {
            apk.delete()
            throw java.io.IOException("Sidik APK tidak cocok dengan yang dilaporkan server, pembaruan dibatalkan")
        }
        install(ctx, apk, info.version)
        return "Memasang versi ${info.version}."
    }

    private fun install(ctx: Context, apk: File, version: String) {
        val installer = ctx.packageManager.packageInstaller
        val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL)
        params.setAppPackageName(ctx.packageName)
        if (Build.VERSION.SDK_INT >= 31) params.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
        val id = installer.createSession(params)
        installer.openSession(id).use { s ->
            s.openWrite("antareja.apk", 0, apk.length()).use { out ->
                apk.inputStream().use { it.copyTo(out) }
                s.fsync(out)
            }
            val i = Intent(ctx, InstallReceiver::class.java).setAction(InstallReceiver.ACTION).putExtra("version", version)
            // FLAG_MUTABLE wajib: sistem mengisi status pemasangan ke intent ini (komponennya eksplisit)
            val pi = PendingIntent.getBroadcast(ctx, id, i, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_MUTABLE)
            s.commit(pi.intentSender)
        }
        apk.delete()
    }

    private fun notifyPermission(ctx: Context, version: String) {
        val open = PendingIntent.getActivity(
            ctx, 61, Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${ctx.packageName}")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        post(ctx, "Pembaruan ANTAREJA $version tersedia", "Ketuk lalu aktifkan Izinkan dari sumber ini supaya ANTAREJA bisa memperbarui dirinya sendiri.", open)
    }

    fun post(ctx: Context, title: String, text: String, tap: PendingIntent?) {
        val b = Notification.Builder(ctx, Notifs.CH_INFO)
            .setSmallIcon(R.drawable.ic_stat)
            .setContentTitle(title)
            .setContentText(text)
            .setStyle(Notification.BigTextStyle().bigText(text))
            .setAutoCancel(true)
        if (tap != null) b.setContentIntent(tap)
        ctx.getSystemService(NotificationManager::class.java).notify(ID_UPDATE, b.build())
    }
}

/** Status pemasangan dari PackageInstaller. */
class InstallReceiver : BroadcastReceiver() {
    override fun onReceive(ctx: Context, intent: Intent) {
        val version = intent.getStringExtra("version") ?: ""
        when (val status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE)) {
            PackageInstaller.STATUS_PENDING_USER_ACTION -> {
                // versi bertipe getParcelableExtra bermasalah di Android 13, jadi baru dipakai mulai Android 14
                val confirm = if (Build.VERSION.SDK_INT >= 34) {
                    intent.getParcelableExtra(Intent.EXTRA_INTENT, Intent::class.java)
                } else {
                    @Suppress("DEPRECATION") intent.getParcelableExtra(Intent.EXTRA_INTENT)
                } ?: return
                confirm.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                val tap = PendingIntent.getActivity(ctx, 62, confirm, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
                Updater.post(ctx, "Pembaruan ANTAREJA $version siap", "Ketuk lalu pilih Perbarui. Pembaruan berikutnya terpasang otomatis.", tap)
                Updater.pendingConfirm = confirm
                Updater.showPending()
            }
            PackageInstaller.STATUS_SUCCESS -> Notifs.cancel(ctx, Updater.ID_UPDATE)
            PackageInstaller.STATUS_FAILURE_ABORTED -> { /* pengguna menekan Batal; ditawarkan lagi di pemeriksaan berikutnya */ }
            else -> {
                Prefs(ctx).updateFailed = version
                val why = when (status) {
                    PackageInstaller.STATUS_FAILURE_CONFLICT, PackageInstaller.STATUS_FAILURE_INCOMPATIBLE ->
                        "APK baru ditandatangani kunci yang berbeda dengan aplikasi di HP ini. Hapus aplikasi ANTAREJA lalu pasang ulang dari halaman Aplikasi Android di web."
                    PackageInstaller.STATUS_FAILURE_STORAGE -> "Penyimpanan HP penuh."
                    else -> intent.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE) ?: "Pemasangan gagal."
                }
                Updater.post(ctx, "Pembaruan ANTAREJA $version gagal", why, null)
            }
        }
    }

    companion object {
        const val ACTION = "id.antareja.nms.INSTALL_STATUS"
    }
}
