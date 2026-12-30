package id.antareja.nms

import android.content.Context
import android.content.SharedPreferences
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Pengaturan aplikasi. Token login dienkripsi dengan kunci AES di Android Keystore (kunci tidak bisa dikeluarkan
 * dari HP), jadi salinan data aplikasi tanpa HP-nya tidak bisa dipakai login.
 */
class Prefs(ctx: Context) {
    private val sp: SharedPreferences = ctx.applicationContext.getSharedPreferences("antareja", Context.MODE_PRIVATE)

    var server: String
        get() = sp.getString("server", "") ?: ""
        set(v) = sp.edit().putString("server", v).apply()

    /** Sidik jari SHA-256 sertifikat server yang sudah dikonfirmasi pengguna (huruf besar, dipisah titik dua). */
    var pin: String
        get() = sp.getString("pin", "") ?: ""
        set(v) = sp.edit().putString("pin", v).apply()

    var token: String
        get() = sp.getString("token", null)?.let { decrypt(it) } ?: ""
        set(v) = sp.edit().putString("token", if (v.isEmpty()) null else encrypt(v)).apply()

    var userName: String
        get() = sp.getString("user_name", "") ?: ""
        set(v) = sp.edit().putString("user_name", v).apply()

    var username: String
        get() = sp.getString("username", "") ?: ""
        set(v) = sp.edit().putString("username", v).apply()

    var canAck: Boolean
        get() = sp.getBoolean("can_ack", false)
        set(v) = sp.edit().putBoolean("can_ack", v).apply()

    /** Siaga: layanan latar belakang memeriksa server dan membunyikan alarm. */
    var siaga: Boolean
        get() = sp.getBoolean("siaga", false)
        set(v) = sp.edit().putBoolean("siaga", v).apply()

    /** Suara alarm: "nada" (nada darurat) atau "sirine". */
    var sound: String
        get() = sp.getString("sound", "nada") ?: "nada"
        set(v) = sp.edit().putString("sound", v).apply()

    /** Saat alarm: naikkan volume alarm ke penuh dan longgarkan Jangan Ganggu senyap total. */
    var forceLoud: Boolean
        get() = sp.getBoolean("force_loud", true)
        set(v) = sp.edit().putBoolean("force_loud", v).apply()

    /** Status pemantauan: problem yang sudah dilihat dan problem aktif pada pemeriksaan terakhir. */
    var seen: Set<Long>
        get() = (sp.getStringSet("seen", emptySet()) ?: emptySet()).mapNotNull { it.toLongOrNull() }.toSet()
        set(v) = sp.edit().putStringSet("seen", v.map { it.toString() }.toSet()).apply()

    var lastOpenJson: String
        get() = sp.getString("last_open", "[]") ?: "[]"
        set(v) = sp.edit().putString("last_open", v).apply()

    /** false sampai pemeriksaan pertama setelah Siaga dinyalakan: problem lama tidak membunyikan alarm. */
    var baseline: Boolean
        get() = sp.getBoolean("baseline", false)
        set(v) = sp.edit().putBoolean("baseline", v).apply()

    /** Pembaruan otomatis: waktu pemeriksaan terakhir, versi yang gagal dipasang, versi yang sudah diberitahukan. */
    var updateCheckedAt: Long
        get() = sp.getLong("update_checked", 0)
        set(v) = sp.edit().putLong("update_checked", v).apply()

    var updateFailed: String
        get() = sp.getString("update_failed", "") ?: ""
        set(v) = sp.edit().putString("update_failed", v).apply()

    var updateNotified: String
        get() = sp.getString("update_notified", "") ?: ""
        set(v) = sp.edit().putString("update_notified", v).apply()

    val loggedIn: Boolean get() = server.isNotEmpty() && token.isNotEmpty()

    fun clearSession() {
        sp.edit().remove("token").remove("user_name").remove("username").remove("can_ack").remove("seen")
            .remove("last_open").putBoolean("siaga", false).putBoolean("baseline", false).apply()
    }

    private fun key(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getEntry(ALIAS, null) as? KeyStore.SecretKeyEntry)?.let { return it.secretKey }
        val gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        gen.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .build()
        )
        return gen.generateKey()
    }

    private fun encrypt(plain: String): String {
        val c = Cipher.getInstance("AES/GCM/NoPadding")
        c.init(Cipher.ENCRYPT_MODE, key())
        val out = c.iv + c.doFinal(plain.toByteArray(Charsets.UTF_8))
        return Base64.encodeToString(out, Base64.NO_WRAP)
    }

    private fun decrypt(enc: String): String? = try {
        val raw = Base64.decode(enc, Base64.NO_WRAP)
        val c = Cipher.getInstance("AES/GCM/NoPadding")
        c.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, raw, 0, 12))
        String(c.doFinal(raw, 12, raw.size - 12), Charsets.UTF_8)
    } catch (e: Exception) {
        null
    }

    companion object {
        private const val ALIAS = "antareja_token"
    }
}
