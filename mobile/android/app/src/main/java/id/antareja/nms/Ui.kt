package id.antareja.nms

import android.app.Activity
import android.content.Context
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.text.InputType
import android.util.TypedValue
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import java.time.Duration
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter

/** Pembantu tampilan sederhana (tanpa XML layout dan tanpa pustaka luar). */
object Ui {
    const val BRAND = 0xFFC4232F.toInt()
    const val BRAND_DARK = 0xFF8E1520.toInt()
    const val INK = 0xFF1D1B1B.toInt()
    const val MUTED = 0xFF6B6463.toInt()
    const val SURFACE = 0xFFF6F3F2.toInt()
    const val CARD = Color.WHITE
    const val OK = 0xFF16794A.toInt()
    const val WARN = 0xFF8A5A00.toInt()

    fun sevColor(s: String) = when (s) {
        "disaster" -> 0xFF8E1520.toInt()
        "high" -> 0xFFC4232F.toInt()
        "average" -> 0xFFD9730D.toInt()
        "warning" -> 0xFFB58900.toInt()
        else -> 0xFF5B6B7A.toInt()
    }

    fun Context.dp(v: Int) = TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v.toFloat(), resources.displayMetrics).toInt()

    fun Context.column(pad: Int = 16) = LinearLayout(this).apply {
        orientation = LinearLayout.VERTICAL
        setPadding(dp(pad), dp(pad), dp(pad), dp(pad))
    }

    fun Context.row() = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
    }

    fun Context.text(s: CharSequence, size: Float = 15f, color: Int = INK, bold: Boolean = false) = TextView(this).apply {
        text = s
        textSize = size
        setTextColor(color)
        if (bold) typeface = Typeface.DEFAULT_BOLD
    }

    fun Context.button(label: String, primary: Boolean = false, onClick: () -> Unit) = Button(this).apply {
        text = label
        isAllCaps = false
        textSize = 15f
        setTextColor(if (primary) Color.WHITE else BRAND)
        background = rounded(if (primary) BRAND else Color.WHITE, if (primary) BRAND else 0xFFE3D9D8.toInt())
        setPadding(dp(16), dp(10), dp(16), dp(10))
        setOnClickListener { onClick() }
    }

    fun Context.input(hint: String, type: Int = InputType.TYPE_CLASS_TEXT) = EditText(this).apply {
        this.hint = hint
        inputType = type
        textSize = 16f
        setSingleLine(true)
        background = rounded(Color.WHITE, 0xFFD8CFCE.toInt())
        setPadding(dp(12), dp(12), dp(12), dp(12))
    }

    fun Context.card() = column(14).apply { background = rounded(CARD, 0xFFEAE2E1.toInt(), 10) }

    fun Context.rounded(fill: Int, stroke: Int, radius: Int = 8) = GradientDrawable().apply {
        setColor(fill)
        cornerRadius = dp(radius).toFloat()
        setStroke(dp(1), stroke)
    }

    fun Context.badge(label: String, color: Int) = text(label, 12f, Color.WHITE, true).apply {
        background = GradientDrawable().apply { setColor(color); cornerRadius = dp(4).toFloat() }
        setPadding(dp(7), dp(2), dp(7), dp(2))
    }

    fun gap(v: View, top: Int) {
        val lp = (v.layoutParams as? ViewGroup.MarginLayoutParams)
            ?: LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT)
        lp.topMargin = v.context.dp(top)
        v.layoutParams = lp
    }

    fun LinearLayout.add(v: View, top: Int = 0): View {
        addView(v)
        if (top > 0) gap(v, top)
        return v
    }

    /** Bar judul merah dengan tombol di kanan. */
    fun Activity.topBar(title: String, sub: String = "", action: Pair<String, () -> Unit>? = null): LinearLayout = row().apply {
        setBackgroundColor(BRAND)
        setPadding(dp(16), dp(14), dp(12), dp(14))
        val t = column(0)
        t.addView(text(title, 19f, Color.WHITE, true))
        if (sub.isNotEmpty()) t.addView(text(sub, 13f, 0xFFF6D6D8.toInt()))
        addView(t, LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f))
        action?.let { (label, fn) ->
            addView(text(label, 15f, Color.WHITE, true).apply {
                setPadding(dp(12), dp(8), dp(12), dp(8))
                setOnClickListener { fn() }
            })
        }
    }

    private val DT = DateTimeFormatter.ofPattern("dd/MM HH:mm")

    fun time(t: OffsetDateTime?): String = t?.atZoneSameInstant(ZoneId.systemDefault())?.format(DT) ?: ""

    fun duration(seconds: Long): String {
        val d = Duration.ofSeconds(seconds.coerceAtLeast(0))
        val days = d.toDays()
        val h = d.toHours() % 24
        val m = d.toMinutes() % 60
        return when {
            days > 0 -> "$days hari" + if (h > 0) " $h jam" else ""
            h > 0 -> "$h jam" + if (m > 0) " $m menit" else ""
            m > 0 -> "$m menit"
            else -> "kurang dari 1 menit"
        }
    }

    fun since(t: OffsetDateTime?): String = t?.let { duration(Duration.between(it, OffsetDateTime.now()).seconds) } ?: ""
}
