package id.antareja.nms

import android.os.Build
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.security.KeyStore
import java.security.MessageDigest
import java.security.cert.CertificateException
import java.security.cert.X509Certificate
import java.time.OffsetDateTime
import javax.net.ssl.HostnameVerifier
import javax.net.ssl.HttpsURLConnection
import javax.net.ssl.SSLContext
import javax.net.ssl.SSLHandshakeException
import javax.net.ssl.SSLSession
import javax.net.ssl.TrustManager
import javax.net.ssl.TrustManagerFactory
import javax.net.ssl.X509TrustManager

data class Problem(
    val id: Long,
    val severity: String,
    val title: String,
    val detail: String,
    val kind: String,
    val device: String,
    val host: String,
    val site: String,
    val startedAt: OffsetDateTime?,
    val resolvedAt: OffsetDateTime?,
    val ackedAt: OffsetDateTime?,
    val ackedBy: String,
    val suppressed: String,
    val durationS: Long,
) {
    fun toJson(): JSONObject = JSONObject().put("id", id).put("severity", severity).put("title", title).put("device", device)

    companion object {
        fun from(o: JSONObject) = Problem(
            id = o.getLong("id"),
            severity = o.optString("severity", "info"),
            title = o.str("title"),
            detail = o.str("detail"),
            kind = o.str("kind"),
            device = o.str("device"),
            host = o.str("host"),
            site = o.str("site"),
            startedAt = o.time("started_at"),
            resolvedAt = o.time("resolved_at"),
            ackedAt = o.time("acked_at"),
            ackedBy = o.str("acked_by"),
            suppressed = o.str("suppressed"),
            durationS = o.optLong("duration_s", 0),
        )

        private fun JSONObject.str(k: String) = if (isNull(k)) "" else optString(k, "")
        private fun JSONObject.time(k: String) = str(k).takeIf { it.isNotEmpty() }?.let {
            try { OffsetDateTime.parse(it) } catch (e: Exception) { null }
        }
    }
}

data class Me(val name: String, val username: String, val canAck: Boolean)

data class AppInfo(val version: String, val size: Long, val sha256: String, val path: String)

/** Galat dari server (kode HTTP dan pesan yang bisa ditampilkan). */
class ApiException(val code: Int, message: String, val needCode: Boolean = false) : IOException(message)

/** Sertifikat server belum dipercaya: tampilkan sidik jarinya untuk dikonfirmasi pengguna. */
class UntrustedCertException(val fingerprint: String) : IOException("sertifikat server belum dipercaya")

object Severity {
    val ORDER = listOf("info", "warning", "average", "high", "disaster")
    val LABEL = mapOf("info" to "Info", "warning" to "Warning", "average" to "Average", "high" to "High", "disaster" to "Disaster")
    fun rank(s: String) = ORDER.indexOf(s).coerceAtLeast(0)
}

/**
 * Klien HTTPS ke server ANTAREJA. Sertifikat diterima bila dipercaya sistem Android (sertifikat kantor) atau
 * sidik jari SHA-256-nya sama dengan yang sudah dikonfirmasi pengguna (sertifikat self-signed bawaan ANTAREJA).
 */
class Api(private val server: String, private val pin: String, private val token: String = "") {

    fun login(username: String, password: String, code: String): Pair<String, Me> {
        val body = JSONObject().put("username", username).put("password", password).put("device", deviceName())
        if (code.isNotBlank()) body.put("code", code.trim())
        val o = request("POST", "/api/m/v1/login", body)
        return o.getString("token") to me(o.getJSONObject("user"))
    }

    fun me(): Me = me(request("GET", "/api/m/v1/me").getJSONObject("user"))

    /** Perangkat yang sedang down (tidak menjawab ping). Aplikasi hanya memantau ini, bukan semua problem. */
    fun problems(): List<Problem> = list(request("GET", "/api/m/v1/problems?jenis=down").getJSONArray("problems"))

    fun downs(days: Int = 7): List<Problem> = list(request("GET", "/api/m/v1/downs?hari=$days").getJSONArray("downs"))

    fun ack(id: Long): Problem = Problem.from(request("POST", "/api/m/v1/problems/$id/ack", JSONObject()).getJSONObject("problem"))

    fun appInfo(): AppInfo? = request("GET", "/api/m/v1/app").optJSONObject("app")?.let {
        AppInfo(it.getString("version"), it.optLong("size"), it.getString("sha256"), it.getString("path"))
    }

    /** Unduh berkas dari server (lewat koneksi yang sama terpercayanya), kembalikan sha256-nya. */
    fun download(path: String, dest: java.io.File, maxBytes: Long): String {
        val c = try { open(path) } catch (e: SSLHandshakeException) { throw untrusted() ?: e }
        try {
            c.connectTimeout = 10_000
            c.readTimeout = 30_000
            c.setRequestProperty("X-Antareja-App", BuildConfig.VERSION_NAME)
            val status = try { c.responseCode } catch (e: SSLHandshakeException) { throw untrusted() ?: e }
            if (status != 200) throw ApiException(status, "Unduh gagal, server menjawab $status")
            val md = MessageDigest.getInstance("SHA-256")
            var total = 0L
            c.inputStream.use { input ->
                dest.outputStream().use { out ->
                    val buf = ByteArray(16 * 1024)
                    while (true) {
                        val n = input.read(buf)
                        if (n < 0) break
                        total += n
                        if (total > maxBytes) throw IOException("Berkas terlalu besar")
                        md.update(buf, 0, n)
                        out.write(buf, 0, n)
                    }
                }
            }
            return md.digest().joinToString("") { "%02x".format(it) }
        } finally {
            c.disconnect()
        }
    }

    fun logout() {
        request("POST", "/api/m/v1/logout", JSONObject())
    }

    private fun me(u: JSONObject) = Me(u.optString("name"), u.optString("username"), u.optBoolean("can_ack"))

    private fun list(a: JSONArray) = (0 until a.length()).map { Problem.from(a.getJSONObject(it)) }

    private fun request(method: String, path: String, body: JSONObject? = null): JSONObject = try {
        send(method, path, body)
    } catch (e: SSLHandshakeException) {
        throw untrusted() ?: e
    }

    private fun send(method: String, path: String, body: JSONObject?): JSONObject {
        val c = open(path)
        try {
            c.requestMethod = method
            c.connectTimeout = 10_000
            c.readTimeout = 15_000
            c.setRequestProperty("Accept", "application/json")
            c.setRequestProperty("X-Antareja-App", BuildConfig.VERSION_NAME)
            if (token.isNotEmpty()) c.setRequestProperty("Authorization", "Bearer $token")
            if (body != null) {
                c.doOutput = true
                c.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                c.outputStream.use { it.write(body.toString().toByteArray(Charsets.UTF_8)) }
            }
            val status = c.responseCode
            val text = (if (status >= 400) c.errorStream else c.inputStream)?.bufferedReader()?.use { it.readText() } ?: ""
            val json = try { JSONObject(text) } catch (e: Exception) { JSONObject() }
            if (status >= 400) {
                val msg = json.optString("error").ifEmpty { json.optString("message").ifEmpty { "Server menjawab $status" } }
                throw ApiException(status, msg, json.optBoolean("need_code"))
            }
            return json
        } finally {
            c.disconnect()
        }
    }

    private fun open(path: String): HttpsURLConnection {
        val url = URL(server.trimEnd('/') + path)
        if (url.protocol != "https") throw IOException("Alamat server harus diawali https://")
        val c = url.openConnection() as HttpsURLConnection
        val ctx = SSLContext.getInstance("TLS")
        ctx.init(null, arrayOf<TrustManager>(PinningTrustManager(pin)), null)
        c.sslSocketFactory = ctx.socketFactory
        c.hostnameVerifier = PinningHostnameVerifier(pin)
        return c
    }

    /**
     * Jabat tangan gagal: bila sertifikat server tidak sama dengan yang dipercaya (belum pernah dikonfirmasi, atau
     * sertifikat server diganti), kembalikan sidik jarinya untuk ditanyakan ke pengguna.
     */
    private fun untrusted(): UntrustedCertException? {
        val fp = probeFingerprint(server) ?: return null
        return if (fp == pin) null else UntrustedCertException(fp)
    }

    companion object {
        fun deviceName(): String = "${Build.MANUFACTURER.replaceFirstChar { it.uppercase() }} ${Build.MODEL}".take(128)

        fun fingerprint(cert: X509Certificate): String =
            MessageDigest.getInstance("SHA-256").digest(cert.encoded).joinToString(":") { "%02X".format(it) }

        /** Baca sertifikat server tanpa mengirim data apa pun (hanya jabat tangan TLS). */
        fun probeFingerprint(server: String): String? = try {
            var leaf: X509Certificate? = null
            val capture = object : X509TrustManager {
                override fun checkClientTrusted(chain: Array<X509Certificate>, authType: String) {}
                override fun checkServerTrusted(chain: Array<X509Certificate>, authType: String) {
                    leaf = chain.firstOrNull()
                    throw CertificateException("hanya membaca sertifikat")
                }
                override fun getAcceptedIssuers(): Array<X509Certificate> = emptyArray()
            }
            val ctx = SSLContext.getInstance("TLS")
            ctx.init(null, arrayOf<TrustManager>(capture), null)
            val c = URL(server.trimEnd('/') + "/api/m/v1/me").openConnection() as HttpsURLConnection
            c.sslSocketFactory = ctx.socketFactory
            c.connectTimeout = 10_000
            c.readTimeout = 10_000
            try { c.connect() } catch (e: IOException) { /* sengaja: koneksi dihentikan setelah sertifikat terbaca */ }
            c.disconnect()
            leaf?.let { fingerprint(it) }
        } catch (e: Exception) {
            null
        }

        /** Normalisasi alamat server: tambah https:// bila lupa, buang garis miring di akhir. */
        fun normalize(input: String): String {
            var s = input.trim().trimEnd('/')
            if (s.isEmpty()) return s
            if (!s.startsWith("https://") && !s.startsWith("http://")) s = "https://$s"
            return s
        }
    }
}

private class PinningTrustManager(private val pin: String) : X509TrustManager {
    private val system: X509TrustManager = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).run {
        init(null as KeyStore?)
        trustManagers.filterIsInstance<X509TrustManager>().first()
    }

    override fun checkClientTrusted(chain: Array<X509Certificate>, authType: String) = system.checkClientTrusted(chain, authType)

    override fun checkServerTrusted(chain: Array<X509Certificate>, authType: String) {
        if (pin.isNotEmpty() && chain.isNotEmpty() && Api.fingerprint(chain[0]) == pin) return
        try {
            system.checkServerTrusted(chain, authType)
        } catch (e: CertificateException) {
            throw CertificateException(if (pin.isEmpty()) "tidak dipercaya" else "pin tidak cocok", e)
        }
    }

    override fun getAcceptedIssuers(): Array<X509Certificate> = system.acceptedIssuers
}

/** Sertifikat yang sidik jarinya dikonfirmasi pengguna diterima walau namanya tidak sama dengan alamat (mis. akses lewat IP). */
private class PinningHostnameVerifier(private val pin: String) : HostnameVerifier {
    override fun verify(hostname: String, session: SSLSession): Boolean {
        val leaf = session.peerCertificates.firstOrNull() as? X509Certificate
        if (pin.isNotEmpty() && leaf != null && Api.fingerprint(leaf) == pin) return true
        return HttpsURLConnection.getDefaultHostnameVerifier().verify(hostname, session)
    }
}
