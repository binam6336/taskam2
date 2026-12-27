#!/usr/bin/env python3
"""اعتبارسنجی بستهٔ commit‌شده بدون Composer، بدون فایل/پوشهٔ MVC قدیمی."""
from pathlib import Path
import subprocess,os,zipfile,shutil,json,time,socket,urllib.request
root=Path(__file__).resolve().parents[1];art=root/'artifacts/modular';art.mkdir(parents=True,exist_ok=True);package=art/'shared-host.zip';target=art/'shared-host';php=os.environ.get('PHP_BIN','php');process=None;serverlog=None
subprocess.run(['git','archive','--format=zip','-o',str(package),'HEAD'],cwd=root,check=True)
with zipfile.ZipFile(package) as archive:
 names=archive.namelist();bad=[name for name in names if Path(name).name in ['.env','vapid.json'] or Path(name).name.startswith('sess_') or name.endswith('.log') or name.startswith(('app/Core/','app/Controllers/','app/Services/'))]
 assert not bad,bad
 assert all(name in names for name in ['public/index.php','laravel/vendor/autoload.php','laravel/bootstrap/app.php','laravel/bootstrap/class-map.php'])
 if target.exists():shutil.rmtree(target)
 archive.extractall(target)
shutil.copy2(root/'.env',target/'.env');os.chmod(target/'.env',0o600)
try:
 script='''$app=require $argv[1].'/laravel/bootstrap/app.php';if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);if(!$app instanceof Illuminate\\Foundation\\Application)exit(2);if(KarlixLaravel\\Shared\\Database\\DB::value('SELECT 1')!==1)exit(3);foreach(get_included_files()as$file)if(str_starts_with($file,$argv[1].'/app/'))exit(4);echo "PASS isolated package boots Laravel and database without Composer or old MVC\\n";'''
 result=subprocess.run([php,'-r',script,str(target)],capture_output=True,text=True);assert result.returncode==0,result.stdout+result.stderr;print(result.stdout.strip())
 router=art/'package-router.php';router.write_text("<?php $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if(is_file("+repr(str(target/'public'))+".$path))return false;$_SERVER['SCRIPT_NAME']='/index.php';require "+repr(str(target/'public/index.php'))+";")
 serverlog=(art/'package-server.log').open('w');process=subprocess.Popen([php,'-S','127.0.0.1:8098','-t',str(target/'public'),str(router)],stdout=serverlog,stderr=serverlog)
 for i in range(50):
  try:
   with socket.create_connection(('127.0.0.1',8098),timeout=.2):break
  except OSError:time.sleep(.1)
 with urllib.request.urlopen('http://127.0.0.1:8098/login')as response:body=response.read().decode();assert response.status==200 and 'form-login' in body and 'name="_csrf"' in body
 print('PASS extracted shared-host package serves real login and CSRF form')
 (root/'docs/migration/modular/package-test.json').write_text(json.dumps({'files':len(names),'bytes':package.stat().st_size,'php':subprocess.check_output([php,'-r','echo PHP_VERSION;'],text=True),'composer_on_host':False,'old_mvc':False,'login_http':200},indent=2))
finally:
 if process:
  process.terminate()
  try:process.wait(timeout=5)
  except subprocess.TimeoutExpired:process.kill()
 if serverlog:serverlog.close()
 # تنظیمات محلی هرگز در بستهٔ قابل تحویل قرار نمی‌گیرد.
 (target/'.env').unlink(missing_ok=True)
