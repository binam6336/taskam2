from pathlib import Path
import re
r=Path(__file__).resolve().parent.parent;variant=re.search(r"return '(.+)'",(r/'config/experience.php').read_text())[1]
css=(r/'public/assets/css/experience.css').read_text()
pal=r/'public/assets/css/palette.css';s=pal.read_text()
tokens={}
for mode in ['dark','light']:
 selector=('html[data-experience]' if variant=='desk' else 'html[data-experience='+variant+']')+'[data-mode='+mode+']'
 block=css.split(selector+' {',1)[1].split('}',1)[0];d=dict(re.findall(r'(--[\w-]+):([^;]+);',block));tokens[mode]=d
 target='html[data-mode="'+mode+'"] {';a=s.index(target)+len(target);b=s.index('}',a);body=s[a:b]
 for k,v in d.items():
  if re.search(re.escape(k)+r':',body):body=re.sub(re.escape(k)+r':[^;]+;',lambda m:k+':'+v+';',body)
 for k in ['--main','--btn-bg','--btn-bg-hover','--c-sel','--c-sel-strong','--main-ink']:
  assert k in d
 body=re.sub(r'--accent-rgb:[^;]+;', '--accent-rgb:'+','.join(str(int(d['--main'][i:i+2],16)) for i in [1,3,5])+';',body)
 s=s[:a]+body+s[b:]
bright=tokens['dark']['--main-ink'];main=tokens['light']['--main'];bg=tokens['dark']['--bg'];button=tokens['dark']['--btn-bg']
s=re.sub(r'--ui-bright:[^;]+;', '--ui-bright:'+bright+';',s);s=re.sub(r'--ui-accent:[^;]+;', '--ui-accent:'+main+';',s);s=re.sub(r'--ui-strong:[^;]+;', '--ui-strong:'+tokens['light']['--main-ink']+';',s)
s=re.sub(r'--ui-light-rgb:[^;]+;', '--ui-light-rgb:'+','.join(str(int(bright[i:i+2],16)) for i in [1,3,5])+';',s)
pal.write_text(s)
labels={'desk':'میزکار سرمه‌ای','studio':'استودیو بنفش','focus':'میزکار متمرکز'}
out='<?php\n// رنگ مرجع همین شاخه؛ شناسه‌های قبلی تم برای سازگاری روشن/تیره حفظ شده‌اند.\nreturn [\n'
for mode in ['dark','light']:
 d=tokens[mode];out+="    'violet-"+mode+"' => [\n        'title' => '"+labels[variant]+(' تیره' if mode=='dark' else ' روشن')+"', 'desc' => 'هویت یکپارچهٔ همین تجربه', 'mode' => '"+mode+"',\n        'meta' => '"+d['--bg']+"',\n        'palette' => ["+','.join("'"+d[k]+"'" for k in ['--bg-2','--btn-bg','--main-ink','--surface','--bg'])+"],\n        'preview' => ["+','.join("'"+d[k]+"'" for k in ['--bg','--bg-2','--surface','--main'])+"],\n    ],\n"
out+='];\n';(r/'config/themes.php').write_text(out)
for p in (r/'public/assets/img/brand').glob('*.svg'):
 t=p.read_text().replace('#087D72',button).replace('#7DE0CE',bright).replace('#101C1E',bg);p.write_text(t)
p=r/'laravel/app/Shared/helpers.php';t=p.read_text().replace('fill="#101C1E"','fill="\' . e(themes()[THEME_DEFAULT][\'meta\']) . \'"');p.write_text(t)
p=r/'public/assets/css/aurora.css';t=p.read_text().replace('rgba(8,125,114,.25)','rgba(var(--accent-rgb),.25)').replace('background:#24342E;color:#E5EEEC;border-color:#536961','background:var(--surface-2);color:var(--text);border-color:var(--border-2)').replace('background:#30433B','background:var(--surface-3)');
for color in ['#ACC3B9','#B4C7BE','#91B9A1','#9BBAB5']:t=t.replace('color:'+color,'color:var(--main-ink)')
p.write_text(t)
p=r/'public/assets/css/swagger.css';t=p.read_text().replace('background:#151F23!important;color:#C4CECF!important','background:var(--surface-0)!important;color:var(--text)!important').replace('background-color:#3A4B50;border:1px solid #6B7E82','background-color:var(--surface-2);border:1px solid var(--border-2)');p.write_text(t)
p=r/'laravel/resources/views/pwa/offline.php';t=p.read_text().replace('#0a1614',bg);p.write_text(t)
