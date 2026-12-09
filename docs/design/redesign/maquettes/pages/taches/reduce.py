# Réduit les captures de shots/ pour que le dossier taches reste sous 1 Mo.
# Usage : python3 docs/design/redesign/maquettes/pages/taches/reduce.py   (Pillow requis)
import os, sys
from PIL import Image

here = os.path.dirname(os.path.abspath(__file__))
shots = os.path.join(here, 'shots')
for name in sorted(os.listdir(shots)):
    if not name.endswith('.png'):
        continue
    p = os.path.join(shots, name)
    im = Image.open(p)
    if im.mode != 'P':
        im = im.convert('RGB').quantize(colors=128, method=Image.Quantize.FASTOCTREE, dither=Image.Dither.NONE)
    im.save(p, optimize=True)
    print(f'{name:32} {os.path.getsize(p) // 1024:5} Ko')

total = sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(here) for f in fs)
print(f'dossier taches : {total / 1024:.0f} Ko')
sys.exit(0 if total < 1024 * 1024 else 1)
