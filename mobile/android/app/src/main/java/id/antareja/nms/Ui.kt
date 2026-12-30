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
    // Biru ANTAREJA untuk tampilan; merah hanya untuk tanda bahaya (DOWN, alarm, galat)
    const val BRAND = 0xFF1D4ED8.toInt()
    const val BRAND_DARK = 0xFF1E3A8A.toInt()
    const val BRAND_SOFT = 0xFFE8EFFE.toInt()
    const val ON_BRAND_MUTED = 0xFFC7D7FE.toInt()
    const val INK = 0xFF0F172A.toInt()
    const val MUTED = 0xFF5B6B82.toInt()
    const val SURFACE = 0xFFF1F5FB.toInt()
    const val CARD = Color.WHITE
    const val LINE = 0xFFDCE3EE.toInt()
    const val OK = 0xFF15803D.toInt()
    const val OK_SOFT = 0xFFE7F6EC.toInt()
    const val DANGER_SOFT = 0xFFFDECEC.toInt()
    const val WARN = 0xFF8A5A00.toInt()
    const val DANGER = 0xFFDC2626.toInt()
    const val NIGHT = 0xFF0B1730.toInt()

    fun sevColor(s: String) = when (s) {
        "disaster" -> 0xFF991B1B.toInt()
        "high" -> DANGER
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
        background = rounded(if (primary) BRAND else BRAND_SOFT, if (primary) BRAND else BRAND_SOFT, 12)
        stateListAnimator = null
        typeface = Typeface.DEFAULT_BOLD
        minHeight = dp(48)
        setPadding(dp(16), dp(12), dp(16), dp(12))
        setOnClickListener { onClick() }
    }

    fun Context.input(hint: String, type: Int = InputType.TYPE_CLASS_TEXT) = EditText(this).apply {
        this.hint = hint
        inputType = type
        textSize = 16f
        setSingleLine(true)
        background = rounded(Color.WHITE, LINE, 12)
        setPadding(dp(12), dp(12), dp(12), dp(12))
    }

    fun Context.card(accent: Int? = null) = column(16).apply {
        background = if (accent == null) rounded(CARD, LINE, 16) else android.graphics.drawable.LayerDrawable(arrayOf(
            GradientDrawable().apply { setColor(accent); cornerRadius = dp(16).toFloat() },
            GradientDrawable().apply { setColor(CARD); cornerRadius = dp(16).toFloat() },
        )).apply { setLayerInset(1, dp(5), 0, 0, 0) }
        if (accent != null) setPadding(dp(20), dp(16), dp(16), dp(16))
        elevation = dp(1).toFloat()
    }

    /** Pita tiga warna ANTAREJA: biru, merah, hijau. */
    fun Context.stripe(): View = row().apply {
        for (c in intArrayOf(BRAND, DANGER, OK)) addView(View(context).apply { setBackgroundColor(c) },
            LinearLayout.LayoutParams(0, dp(4), 1f))
    }

    /** Ubin ringkasan: angka besar berwarna dengan label. */
    fun Context.tile(value: String, label: String, color: Int, soft: Int) = column(12).apply {
        background = rounded(soft, soft, 14)
        addView(text(value, 26f, color, true))
        addView(text(label, 13f, color))
    }

    fun Context.rounded(fill: Int, stroke: Int, radius: Int = 8) = GradientDrawable().apply {
        setColor(fill)
        cornerRadius = dp(radius).toFloat()
        setStroke(dp(1), stroke)
    }

    fun Context.badge(label: String, color: Int) = text(label, 12f, Color.WHITE, true).apply {
        background = GradientDrawable().apply { setColor(color); cornerRadius = dp(20).toFloat() }
        setPadding(dp(10), dp(3), dp(10), dp(3))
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

    /** Bar judul biru dengan tombol di kanan. */
    fun Activity.topBar(title: String, sub: String = "", action: Pair<String, () -> Unit>? = null): LinearLayout = column(0).apply {
        addView(bar(title, sub, action))
        addView(stripe())
    }

    private fun Activity.bar(title: String, sub: String, action: Pair<String, () -> Unit>?): LinearLayout = row().apply {
        background = GradientDrawable(GradientDrawable.Orientation.TL_BR, intArrayOf(BRAND_DARK, BRAND))
        setPadding(dp(18), dp(18), dp(10), dp(18))
        val t = column(0)
        t.addView(text(title, 19f, Color.WHITE, true))
        if (sub.isNotEmpty()) t.addView(text(sub, 13f, ON_BRAND_MUTED))
        addView(t, LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f))
        action?.let { (label, fn) ->
            addView(text(label, 14f, Color.WHITE, true).apply {
                background = GradientDrawable().apply { setColor(0x33FFFFFF); cornerRadius = dp(20).toFloat() }
                setPadding(dp(14), dp(8), dp(14), dp(8))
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
