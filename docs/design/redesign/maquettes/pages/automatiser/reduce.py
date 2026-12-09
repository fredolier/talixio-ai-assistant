# Réduit les captures de shots/ pour que le dossier « automatiser » reste sous 2 Mo.
# Usage : python3 docs/design/redesign/maquettes/pages/automatiser/reduce.py   (Pillow requis), après node shots.mjs
# Palette réduite (median cut, qui garde les gris proches du mode sombre ; sans tramage : le rendu UI est fait d'aplats) ; les captures téléphone (×2) passent à
# 1,5 fois la largeur CSS. Ne retraite pas une image déjà en palette.
import os, sys
from PIL import Image

here = os.path.dirname(os.path.abspath(__file__))
shots = os.path.join(here, 'shots')
COLORS = int(os.environ.get('COLORS', '128'))
for name in sorted(os.listdir(shots)):
    if not name.endswith('.png'):
        continue
    p = os.path.join(shots, name)
    im = Image.open(p)
    if im.mode == 'P':
        continue
    im = im.convert('RGB')
    if im.width == 780:  # téléphone 390 × 2
        im = im.resize((585, round(im.height * 585 / 780)), Image.LANCZOS)
    im = im.quantize(colors=COLORS, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
    im.save(p, optimize=True)
    print(f'{name:48} {os.path.getsize(p) // 1024:5} Ko')

total = sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(here) for f in fs)
print(f'dossier automatiser : {total / 1024 / 1024:.2f} Mo')
sys.exit(0 if total < 2 * 1024 * 1024 else 1)
