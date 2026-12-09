# Réduit les captures de shots/ pour que le dossier socle reste sous 2 Mo.
# Usage : python3 docs/design/redesign/maquettes/socle/reduce.py   (Pillow requis)
# Palette 128 couleurs (octree) (le rendu UI n'a presque que des aplats) ; les planches pleine page passent en ×1.
import os, sys
from PIL import Image

here = os.path.dirname(os.path.abspath(__file__))
shots = os.path.join(here, 'shots')
HALF = {'components-light.png', 'components-dark.png', 'logo-sheet.png'}
for name in sorted(os.listdir(shots)):
    if not name.endswith('.png'):
        continue
    p = os.path.join(shots, name)
    im = Image.open(p).convert('RGB')
    if name in HALF and im.width > 1440:
        im = im.resize((im.width // 2, im.height // 2), Image.LANCZOS)
    im = im.quantize(colors=128, method=Image.Quantize.FASTOCTREE, dither=Image.Dither.NONE)
    im.save(p, optimize=True)
    print(f'{name:36} {os.path.getsize(p) // 1024:5} Ko')

total = sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(here) for f in fs)
print(f'dossier socle : {total / 1024 / 1024:.2f} Mo')
sys.exit(0 if total < 2 * 1024 * 1024 else 1)
