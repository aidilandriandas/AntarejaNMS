#!/usr/bin/env bash
# Ambil screenshot aplikasi di emulator memakai server tiruan. Dipanggil workflow android-screenshot.yml.
set -u
APK="$1"; OUT="$2"; mkdir -p "$OUT"
D=$(dirname "$0")
PKG=id.antareja.nms
ui() { adb shell uiautomator dump /sdcard/ui.xml >/dev/null; adb pull -q /sdcard/ui.xml /tmp/ui.xml >/dev/null; python3 "$D/ui.py" /tmp/ui.xml "$@"; }
anr() { local xy; xy=$(ui "isn't responding" 2>/dev/null) && { xy=$(ui "^wait$") && adb shell input tap $xy; sleep 1; }; return 0; }
tap() { anr; local xy; xy=$(ui "$@") || { echo "lewati: $*"; return 1; }; adb shell input tap $xy; sleep 1.5; }
shot() { sleep "${2:-2}"; adb exec-out screencap -p > "$OUT/$1.png"; echo "foto $1"; }

adb root >/dev/null; sleep 3
adb shell settings put global window_animation_scale 0
adb shell settings put global anr_show_background 0
adb shell settings put global transition_animation_scale 0
adb shell settings put global animator_duration_scale 0
adb shell cmd uimode night no
adb install -r "$APK"
adb shell pm grant $PKG android.permission.POST_NOTIFICATIONS
adb shell dumpsys deviceidle whitelist +$PKG
adb shell am start -n $PKG/.MainActivity; shot 01-login 4

xy=$(ui "class:EditText" 0) && adb shell input tap $xy && adb shell input keyevent KEYCODE_MOVE_END && adb shell input text "10.0.2.2:8443"
xy=$(ui "class:EditText" 1) && adb shell input tap $xy && adb shell input text "rudi"
xy=$(ui "class:EditText" 2) && adb shell input tap $xy && adb shell input text "rahasia123"
adb shell input keyevent KEYCODE_BACK; shot 02-login-isi 1
tap "^Masuk$"; shot 03-sertifikat 4
tap "^percaya$"; shot 04-problem-aktif 5

tap "class:Switch"; sleep 8
curl -s -X POST http://127.0.0.1:8080/control/add; echo
adb shell am broadcast -a noop >/dev/null
adb shell am startservice -n $PKG/.AlarmService -a poll >/dev/null 2>&1 || adb shell am start-foreground-service -n $PKG/.AlarmService -a poll
sleep 6; shot 05-alarm-notifikasi 1
adb shell am start -n $PKG/.AlarmActivity; shot 06-alarm-layar-penuh 3
tap "^Diamkan$"
adb shell am start -n $PKG/.MainActivity; shot 07-siaga-aktif 4
adb shell cmd statusbar expand-notifications; shot 08-bilah-notifikasi 2
adb shell cmd statusbar collapse
tap "^Riwayat down"; shot 09-riwayat-down 8
tap "^Atur$"; shot 10-pengaturan 3
adb shell input swipe 500 1600 500 300 400; shot 11-pengaturan-bawah 2

# Tetap bunyi walau volume alarm 0 dan Jangan Ganggu senyap total
loud() { echo "$1: vol=$(adb shell cmd media_session volume --stream 4 --get 2>/dev/null | grep -o 'volume is [0-9]*') zen=$(adb shell settings get global zen_mode) main=$(adb shell dumpsys audio | grep -m1 -A1 'player piid' | tr -s ' ' | head -c 0)$(adb shell dumpsys audio | grep -c 'state:started')" | tee -a "$OUT/loud.txt"; }
adb shell cmd notification allow_dnd $PKG
adb shell cmd media_session volume --stream 4 --set 0 >/dev/null 2>&1
adb shell cmd notification set_dnd on
loud "sebelum"
adb shell am start -n $PKG/.SettingsActivity; sleep 3
tap "^Bunyikan uji alarm$"; sleep 3
loud "saat alarm"
sleep 10
loud "sesudah"
adb shell cmd notification set_dnd off

# Pembaruan otomatis: server menawarkan 1.0.2. Pembaruan pertama dikonfirmasi pengguna (aplikasi dipasang lewat adb).
ver() { adb shell dumpsys package $PKG | grep -m1 versionName | tr -d ' '; }
echo "terpasang: $(ver)"
adb shell appops set $PKG REQUEST_INSTALL_PACKAGES allow
curl -s -X POST http://127.0.0.1:8080/control/app/1.0.2; echo
adb shell input swipe 500 1600 500 300 400; sleep 1
tap "^Periksa pembaruan sekarang$"; sleep 8; shot 12-konfirmasi-pembaruan 1
adb shell dumpsys notification --noredact | grep -iE "pkg=id.antareja|android.title|android.text" | head -40 > "$OUT/notifikasi.txt"
adb shell cmd statusbar expand-notifications; shot 12b-notifikasi-pembaruan 2
adb shell cmd statusbar collapse
tap "^(update|perbarui)$" || tap "^install$"; sleep 15
echo "setelah pembaruan pertama: $(ver)" | tee "$OUT/versi.txt"

# Pembaruan kedua (1.0.3) harus terpasang tanpa ditanya
curl -s -X POST http://127.0.0.1:8080/control/app/1.0.3; echo
adb shell am start -n $PKG/.SettingsActivity; sleep 4
adb shell input swipe 500 1600 500 300 400; sleep 1
tap "^Periksa pembaruan sekarang$"; sleep 8; shot 13-pembaruan-kedua 1
if ui "^update$" >/dev/null 2>&1; then echo "pembaruan kedua MASIH MINTA KONFIRMASI" | tee -a "$OUT/versi.txt"; tap "^update$"; else echo "pembaruan kedua tanpa konfirmasi" | tee -a "$OUT/versi.txt"; fi
sleep 12
echo "setelah pembaruan kedua: $(ver)" | tee -a "$OUT/versi.txt"
adb shell am start -n $PKG/.SettingsActivity; sleep 4
adb shell input swipe 500 1600 500 300 400; shot 14-versi-baru 2
adb logcat -d -t 4000 > "$OUT/logcat-lengkap.txt"
ls -la "$OUT"
