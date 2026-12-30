package id.antareja.nms

import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.os.Bundle
import android.text.InputType
import android.view.View
import android.widget.ScrollView
import id.antareja.nms.Ui.add
import id.antareja.nms.Ui.button
import id.antareja.nms.Ui.column
import id.antareja.nms.Ui.input
import id.antareja.nms.Ui.text
import id.antareja.nms.Ui.topBar

/** Login memakai akun ANTAREJA yang sama dengan web (lokal atau LDAP, dengan 2FA bila aktif). */
class LoginActivity : Activity() {
    private val prefs by lazy { Prefs(this) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val root = column(0)
        root.addView(topBar("ANTAREJA NMS", "Masuk dengan akun yang sama dengan web"))
        val f = column(20)
        val server = input("Alamat server, mis. https://192.168.20.132", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
        server.setText(prefs.server.ifEmpty { "https://" })
        val user = input("Username")
        user.setText(prefs.username)
        val pass = input("Password", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD)
        val code = input("Kode 2FA (6 digit) atau kode cadangan", InputType.TYPE_CLASS_TEXT)
        code.visibility = View.GONE
        val msg = text("", 14f, Ui.DANGER)
        msg.visibility = View.GONE
        f.add(text("Server", 13f, Ui.MUTED, true))
        f.add(server, 4)
        f.add(text("Username", 13f, Ui.MUTED, true), 14)
        f.add(user, 4)
        f.add(text("Password", 13f, Ui.MUTED, true), 14)
        f.add(pass, 4)
        f.add(code, 14)
        f.add(msg, 14)
        lateinit var go: () -> Unit
        val btn = button("Masuk", primary = true) { go() }
        f.add(btn, 20)
        f.add(text("HP harus bisa menjangkau server ANTAREJA (WiFi kantor atau VPN). Alamatnya sama dengan yang dibuka di browser, bagian Aplikasi Android di profil.", 13f, Ui.MUTED), 18)
        root.addView(f)
        setContentView(ScrollView(this).apply { addView(root) })

        go = {
            val url = Api.normalize(server.text.toString())
            server.setText(url)
            msg.visibility = View.GONE
            btn.isEnabled = false
            btn.text = "Menghubungi server"
            val u = user.text.toString().trim()
            val pw = pass.text.toString()
            val c = code.text.toString()
            val pin = if (url == prefs.server) prefs.pin else ""
            Thread {
                try {
                    val (token, me) = Api(url, pin).login(u, pw, c)
                    runOnUiThread {
                        prefs.clearSession()
                        prefs.server = url
                        prefs.pin = pin
                        prefs.token = token
                        prefs.userName = me.name
                        prefs.username = me.username
                        prefs.canAck = me.canAck
                        startActivity(Intent(this, MainActivity::class.java).putExtra("first", true))
                        finish()
                    }
                } catch (e: UntrustedCertException) {
                    runOnUiThread {
                        reset(btn)
                        AlertDialog.Builder(this)
                            .setTitle("Sertifikat server belum dikenal")
                            .setMessage("Sidik jari SHA-256 sertifikat server:\n\n${e.fingerprint}\n\nCocokkan dengan sidik jari di ANTAREJA (Profil, Aplikasi Android) atau hasil ./antareja.sh cek. Tekan Percaya hanya bila sama persis.")
                            .setPositiveButton("Percaya") { _, _ ->
                                prefs.server = url
                                prefs.pin = e.fingerprint
                                go()
                            }
                            .setNegativeButton("Batal", null)
                            .show()
                    }
                } catch (e: ApiException) {
                    runOnUiThread {
                        reset(btn)
                        if (e.needCode) {
                            code.visibility = View.VISIBLE
                            code.requestFocus()
                        }
                        show(msg, e.message ?: "Login gagal")
                    }
                } catch (e: Exception) {
                    runOnUiThread {
                        reset(btn)
                        show(msg, "Tidak bisa menghubungi server: ${e.message ?: e.javaClass.simpleName}")
                    }
                }
            }.start()
        }
    }

    private fun reset(b: android.widget.Button) {
        b.isEnabled = true
        b.text = "Masuk"
    }

    private fun show(v: android.widget.TextView, s: String) {
        v.text = s
        v.visibility = View.VISIBLE
    }
}
