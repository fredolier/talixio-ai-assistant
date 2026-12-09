#!/usr/bin/env python3
"""Réduit les captures de shots/ (palette 128 couleurs, sans tramage) et vérifie que le dossier reste < 1,5 Mo.
Usage : python3 reduce.py [couleurs]   — à lancer après node shots.mjs. Code 1 si le dossier dépasse la limite."""
import os, sys
from PIL import Image

here = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'shots')
colors = int(sys.argv[1]) if len(sys.argv) > 1 else 128
LIMIT = 1.5 * 1024 * 1024
for name in sorted(os.listdir(here)):
    if not name.endswith('.png'):
        continue
    p = os.path.join(here, name)
    im = Image.open(p)
    if im.mode == 'P':
        continue  # déjà réduite
    im.convert('RGB').quantize(colors=colors, method=Image.Quantize.FASTOCTREE, dither=Image.Dither.NONE).save(p, optimize=True)
total = sum(os.path.getsize(os.path.join(here, n)) for n in os.listdir(here))
print(f'{len(os.listdir(here))} captures, {total / 1024:.0f} Ko')
sys.exit(0 if total < LIMIT else 1)
