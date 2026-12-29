"""Cari elemen di dump uiautomator: ui.py <xml> <regex teks|class:Nama> [urutan] -> 'x y' titik tengahnya."""
import re, sys, xml.etree.ElementTree as ET
root = ET.parse(sys.argv[1]).getroot()
q, idx = sys.argv[2], int(sys.argv[3]) if len(sys.argv) > 3 else 0
hits = []
for n in root.iter("node"):
    if q.startswith("class:"):
        ok = n.get("class", "").endswith(q[6:])
    else:
        ok = re.search(q, n.get("text", "") or "", re.I) is not None
    if ok:
        a, b, c, d = map(int, re.findall(r"\d+", n.get("bounds")))
        hits.append(((a + c) // 2, (b + d) // 2))
if len(hits) <= idx:
    sys.exit(f"tidak ketemu: {q}")
print(*hits[idx])
