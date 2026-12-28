"""ممیزی رنگ‌های ثابت رابط؛ رنگ ثانویه فقط در پالت مرجع تعریف می‌شود."""
from pathlib import Path
import re, colorsys
bad=[]
for base in ('public/assets/css','public/assets/js','laravel/resources/views'):
 for p in Path(base).rglob('*'):
  if p.suffix not in ('.css','.js','.php') or p.name in ('palette.css','kx-icons.css','experience.css'):continue
  for match in re.finditer(r'#[\da-fA-F]{6}(?:[\da-fA-F]{2})?\b',p.read_text()):
   value=match[0][1:7];h,l,s=colorsys.rgb_to_hls(*(int(value[i:i+2],16)/255 for i in (0,2,4)))
   if .65<h<.87 and s>.17:bad.append(str(p)+': '+match[0])
for p in Path('public/assets/img/brand').glob('*.svg'):
 assert '#A984FF' not in p.read_text() and '#7655E4' not in p.read_text(),str(p)
assert not bad,'\n'.join(bad)
for name in ('design-demo.css','design-demo.js'):
 assert not list(Path('public/assets').rglob(name)),name
assert 'data-demo-select' not in Path('public/assets/css/aurora.css').read_text()
print('PASS source audit: no legacy primary literals outside canonical/demo palettes, no selectable demo assets; SVG branding synchronized')
