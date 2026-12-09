# Réduit les captures (palette 256 couleurs, sans tramage). Usage : python3 compress.py
import glob, os
from PIL import Image
here = os.path.dirname(os.path.abspath(__file__))
for f in sorted(glob.glob(os.path.join(here, 'shots', '*.png'))):
    im = Image.open(f).convert('RGB')
    im.quantize(colors=256, method=Image.Quantize.FASTOCTREE, dither=Image.Dither.NONE).save(f, optimize=True)
    print(os.path.basename(f), os.path.getsize(f) // 1024, 'Ko')
