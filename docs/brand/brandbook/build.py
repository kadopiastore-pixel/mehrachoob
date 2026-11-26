"""Inline the Estedad font into index.src.html -> index.html (artifact CSP blocks external font hosts)."""
import base64, pathlib
here = pathlib.Path(__file__).parent
font = here.parents[2] / "wp-content/themes/woodshop-child/assets/fonts/Estedad-VF.woff2"
b64 = base64.b64encode(font.read_bytes()).decode()
src = (here / "index.src.html").read_text(encoding="utf-8")
(here / "index.html").write_text(src.replace("__ESTEDAD__", b64), encoding="utf-8")
print("built index.html")
