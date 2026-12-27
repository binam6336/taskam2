#!/usr/bin/env python3
"""مقایسهٔ واقعی HTTP و تعداد اجرای SQL؛ فقط روی دو checkout محلی و DB آزمایشی."""
from pathlib import Path
import subprocess,os,json,time,re,urllib.request,urllib.parse,http.cookiejar,statistics,socket
root=Path(__file__).resolve().parents[1];old=Path(os.environ.get('KARLIX_BASELINE_ROOT','/workspace/taskam2-baseline'));php=os.environ.get('PHP_BIN','php');out=root/'artifacts/modular';out.mkdir(parents=True,exist_ok=True)
def driver(data):return json.loads(subprocess.check_output([php,str(root/'tests/brand/local-driver.php'),json.dumps(data)]))
f=driver({'action':'fixture'});assert f['testDatabase'].endswith('_test')
fixtures=json.loads((root/'storage/cache/laravel-test-fixtures.json').read_text());user=fixtures[1];admin=f['users'][1];processes=[];changes=[];handles=[]
try:
 for checkout,relative in [(root,'laravel/app/Shared/Database/DB.php'),(old,'app/Core/DB.php')]:
  p=checkout/relative;source=p.read_text();assert '$pdo = new PDO(' in source
  hooked=source.replace('$pdo = new PDO(',"$pdoClass = class_exists('KarlixTestProfilePDO', false) ? \\KarlixTestProfilePDO::class : PDO::class;\n        $pdo = new $pdoClass(")
  p.write_text(hooked);changes.append((p,source,hooked))
 report={}
 for name,checkout,port in [('before',old,8097),('after',root,8096)]:
  log=out/f'profile-{name}.jsonl';log.unlink(missing_ok=True);router=out/f'profile-router-{name}.php';router.write_text("<?php $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if(is_file("+repr(str(checkout/'public'))+".$path))return false;$_SERVER['SCRIPT_NAME']='/index.php';require "+repr(str(checkout/'public/index.php'))+";")
  handle=(out/f'profile-server-{name}.log').open('w');handles.append(handle);env=os.environ|{'KARLIX_PROFILE_LOG':str(log)}
  process=subprocess.Popen([php,'-d','auto_prepend_file='+str(root/'tests/modular/Profile.php'),'-S',f'127.0.0.1:{port}','-t',str(checkout/'public'),str(router)],env=env,stdout=handle,stderr=handle);processes.append(process)
  for attempt in range(50):
   try:
    with socket.create_connection(('127.0.0.1',port),timeout=.2):break
   except OSError:time.sleep(.1)
  base=f'http://127.0.0.1:{port}'
  def session(actor):
   client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()));client.addheaders=[('User-Agent','Karlix-local-benchmark')]
   page=client.open(base+'/login').read().decode();token=re.search(r'name="_csrf" value="([^"]+)"',page)[1]
   client.open(urllib.request.Request(base+'/login',data=urllib.parse.urlencode({'mobile':actor['mobile'],'password':actor['password'],'_csrf':token}).encode())).read();return client
  person=session(user);manager=session(admin);cases=[('/dashboard',person),('/tasks',person),('/projects',person),('/profile',person),('/admin',manager),('/admin/analysis',manager)]
  report[name]={}
  for path,client in cases:
   for _ in range(2):client.open(base+path).read()
   elapsed=[]
   for _ in range(5):
    started=time.perf_counter();response=client.open(base+path);response.read();assert response.status==200;elapsed.append((time.perf_counter()-started)*1000)
   time.sleep(.05)
   rows=[json.loads(line) for line in log.read_text().splitlines() if json.loads(line).get('path')==path and json.loads(line).get('method')=='GET'][-5:]
   assert len(rows)==5 and all(row['queries']>0 for row in rows),'SQL profiler not active'
   report[name][path]={'http_p50_ms':round(statistics.median(elapsed),2),'php_p50_ms':round(statistics.median(row['ms'] for row in rows),2),'sql_counts':[row['queries'] for row in rows]}
 print(json.dumps(report,indent=2));(root/'docs/migration/modular/performance.json').write_text(json.dumps(report,indent=2))
finally:
 for process in processes:
  process.terminate()
  try:process.wait(timeout=5)
  except subprocess.TimeoutExpired:process.kill()
 for handle in handles:handle.close()
 for p,source,hooked in changes:
  if p.read_text()==hooked:p.write_text(source)
  else:raise RuntimeError('Concurrent source edit; preserving it: '+str(p))
 driver({'action':'cleanup','users':f['users']})
