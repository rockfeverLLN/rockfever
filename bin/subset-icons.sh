#!/usr/bin/env bash
# Build the self-hosted font (Inter) and icon sprites (vector SVG + raster PNG fallback) from the same package versions
# locally, in tests and on deploy. Requires Node/npm and Python 3 with pip. All build dependencies stay in a temp dir.
set -euo pipefail
cd "$(dirname "$0")/.."

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
cp .github/fonts/package*.json "$TMP/"
(cd "$TMP" && npm ci --ignore-scripts --no-audit --no-fund)
PYTHON=${PYTHON:-python3}
"$PYTHON" -m pip install --quiet --disable-pip-version-check --target "$TMP/python" --only-binary=:all: \
    -r .github/fonts/requirements.txt
export PYTHONPATH="$TMP/python"
FONTS="$TMP/node_modules"
cp "$FONTS/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2" www/fonts/inter.woff2
cp "$FONTS/@fontsource-variable/inter/LICENSE" www/fonts/inter-LICENSE.txt

# Material Design Icons (<i class="mdi mdi-name">): built as a vector SVG mask sprite (www/images/icons.svg) for normal
# browsers and an identical-layout raster PNG mask sprite (www/images/icons.png) swapped in via <noscript> so icons
# still render when web fonts and SVGs are disabled (e.g. Tor Browser Safest).
MDI_ICONS=$(grep -rhoE --include='*.twig' --include='*.php' --include='*.js' "mdi-[a-z0-9-]+" views src www/js/script.js www/js/guests.js | sort -u | tr '\n' ' ')
echo "MDI icons: $MDI_ICONS"
MDI="$FONTS/@mdi/font"
"$PYTHON" - "$MDI/css/materialdesignicons.min.css" "$MDI/fonts/materialdesignicons-webfont.ttf" \
    www/images/icons.svg www/images/icons.png www/css/style.css src/Events/views/admin/list.print.twig "$MDI_ICONS" <<'PY'
import re, sys
from fontTools.pens.boundsPen import BoundsPen
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont
from PIL import Image, ImageDraw, ImageFont

css_src, ttf_src, svg_dst, png_dst, style_path, print_path, classes_arg = sys.argv[1:8]
classes = sorted(set(classes_arg.split()))
codes = dict(re.findall(r'\.(mdi-[a-z0-9-]+)::?before\{content:"\\([0-9A-F]+)"', open(css_src).read()))
missing = set(classes) - codes.keys()
if missing:
    sys.exit('missing MDI icons: %s' % ' '.join(sorted(missing)))

# 1. Vector SVG sprite (24 x 24*N), each glyph optically centered in its 24x24 cell
tt = TTFont(ttf_src)
cmap = tt.getBestCmap()
glyph_set = tt.getGlyphSet()
upem = tt['head'].unitsPerEm
SVG_CELL = 24.0
SVG_MAX = 23.0  # keep >= 0.5u transparent border around each icon to prevent sprite bleed

def fmt(v):
    s = f'{v:.2f}'.rstrip('0').rstrip('.')
    return '0' if s in ('', '-0') else s

paths = []
for idx, name in enumerate(classes):
    cp = int(codes[name], 16)
    gname = cmap.get(cp)
    if not gname:
        sys.exit(f'missing glyph in TTF for {name} (U+{codes[name]})')
    bp = BoundsPen(glyph_set)
    glyph_set[gname].draw(bp)
    if bp.bounds is None:
        sys.exit(f'empty glyph for {name}')
    x0, y0, x1, y1 = bp.bounds
    scale = SVG_MAX / upem
    if max(x1 - x0, y1 - y0) * scale > SVG_MAX:
        scale = SVG_MAX / max(x1 - x0, y1 - y0)
    tx = SVG_CELL * 0.5 - (x0 + x1) * 0.5 * scale
    ty = idx * SVG_CELL + SVG_CELL * 0.5 + (y0 + y1) * 0.5 * scale
    svg_pen = SVGPathPen(glyph_set, ntos=fmt)
    glyph_set[gname].draw(TransformPen(svg_pen, (scale, 0, 0, -scale, tx, ty)))
    paths.append(f'<path d="{svg_pen.getCommands()}"/>')

svg_height = int(SVG_CELL) * len(classes)
svg_content = (
    f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 {svg_height}" width="24" height="{svg_height}">'
    + ''.join(paths)
    + '</svg>\n'
)
open(svg_dst, 'w', encoding='utf-8').write(svg_content)

# 2. Raster PNG sprite (96 x 96*N), exact same cell order for <noscript> fallback (e.g. Tor Safest)
CELL = 96
MAX_GLYPH = CELL - 4
font = ImageFont.truetype(ttf_src, 92)
sprite_alpha = Image.new('L', (CELL, CELL * len(classes)), 0)

for idx, name in enumerate(classes):
    ch = chr(int(codes[name], 16))
    canvas = Image.new('L', (CELL * 2, CELL * 2), 0)
    draw = ImageDraw.Draw(canvas)
    draw.text((CELL // 2, CELL // 2), ch, fill=255, font=font)
    bbox = canvas.getbbox()
    if bbox is None:
        sys.exit(f'empty raster glyph for {name}')
    glyph = canvas.crop(bbox)
    w, h = glyph.size
    if w > MAX_GLYPH or h > MAX_GLYPH:
        scale = MAX_GLYPH / max(w, h)
        glyph = glyph.resize((max(1, round(w * scale)), max(1, round(h * scale))), Image.Resampling.LANCZOS)
        w, h = glyph.size
    x = (CELL - w) // 2
    y = idx * CELL + (CELL - h) // 2
    sprite_alpha.paste(glyph, (x, y))

# 16-level alpha palette PNG: 4-bit smooth anti-aliasing in ~19 KB for the entire sprite
quantized = sprite_alpha.point(lambda a: round(a / 17))
pal = Image.frombytes('P', quantized.size, quantized.tobytes())
pal.putpalette([0, 0, 0] * 16)
pal.save(png_dst, format='PNG', transparency=bytes(i * 17 for i in range(16)), optimize=True)

def build_rules(icon_names, indent=''):
    count = len(classes)
    rules = [
        '/* Vector SVG mask by default; views/noscriptIcons.twig swaps in icons.png when JS/SVG are disabled (e.g. Tor Safest) */',
        '.mdi:before {',
        '    content: "";',
        '    display: inline-block;',
        '    width: 1em;',
        '    height: 1em;',
        '    vertical-align: -0.125em;',
        '    background-color: currentColor;',
        '    -webkit-mask-image: url(/images/icons.svg);',
        '    mask-image: url(/images/icons.svg);',
        '    -webkit-mask-repeat: no-repeat;',
        '    mask-repeat: no-repeat;',
        f'    -webkit-mask-size: 1em {count}em;',
        f'    mask-size: 1em {count}em;',
        '    forced-color-adjust: none;',
        '    -webkit-print-color-adjust: exact;',
        '    print-color-adjust: exact;',
        '}',
        '',
    ]
    index_by_name = {name: i for i, name in enumerate(classes)}
    for name in icon_names:
        i = index_by_name[name]
        pos = '0 0' if i == 0 else f'0 -{i}em'
        # Fanboy hides .mdi-facebook. Keep the MDI name in the prefixed class so grep still finds the glyph.
        css_class = 'rf-mdi-facebook' if name == 'mdi-facebook' else name
        rules.append(f'.{css_class}:before {{ -webkit-mask-position: {pos}; mask-position: {pos}; }}')
    return [indent + line if line else '' for line in rules]

def replace_block(path, icon_names, indent=''):
    start = f'{indent}/* Material Design Icons: generated by bin/subset-icons.sh */'
    end = f'{indent}/* End of Material Design Icons */'
    text = open(path, newline='').read()
    newline = '\r\n' if '\r\n' in text else '\n'
    block = newline.join([start, *build_rules(icon_names, indent), end])
    if start in text:
        text = re.sub(re.escape(start) + '.*?' + re.escape(end), lambda _: block, text, flags=re.S)
    else:
        text = text.rstrip() + newline * 2 + block + newline
    open(path, 'w', newline='').write(text)

replace_block(style_path, classes)
print_icons = sorted(set(re.findall(r'mdi-[a-z0-9-]+', open(print_path).read().split('/* End of Material Design Icons */')[-1])))
replace_block(print_path, print_icons, indent='        ')
print(len(classes), 'MDI icons')
PY
ls -l www/images/icons.svg www/images/icons.png

# Browsers keep fonts and sprites for a year: point every reference to the new files with a version from their content
INTER_VERSION=$(shasum www/fonts/inter.woff2 | cut -c1-8)
perl -pi -e "s{/fonts/inter\.woff2(\?v=[0-9a-f]+)?}{/fonts/inter.woff2?v=$INTER_VERSION}g" www/css/style.css views/layout.twig

SVG_VERSION=$(shasum www/images/icons.svg | cut -c1-8)
perl -pi -e "s{/images/icons\.svg(\?v=[0-9a-f]+)?}{/images/icons.svg?v=$SVG_VERSION}g" \
    www/css/style.css views/layout.twig src/Events/views/admin/list.print.twig

PNG_VERSION=$(shasum www/images/icons.png | cut -c1-8)
perl -pi -e "s{/images/icons\.png(\?v=[0-9a-f]+)?}{/images/icons.png?v=$PNG_VERSION}g" \
    views/noscriptIcons.twig src/Events/views/admin/list.print.twig
