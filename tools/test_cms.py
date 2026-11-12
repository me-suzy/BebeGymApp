"""Integration checks run against a temporary site and a temporary database."""
from pathlib import Path
import tempfile,subprocess,os,time,secrets,shutil,json,re
import requests

ROOT=Path(__file__).resolve().parents[1]
PHP=Path(os.environ.get('PHP_BIN',r'C:\xampp\php\php.exe'))
def run():
 with tempfile.TemporaryDirectory(prefix='bebegymapp-cms-test-') as temporary:
  t=Path(temporary); site=t/'site';site.mkdir();(site/'images').mkdir()
  for f in ROOT.glob('*.html'):shutil.copy2(f,site/f.name)
  shutil.copy2(ROOT/'images'/'demo-01.png',site/'images'/'test.png')
  for name in ['brand.svg','brand-light.svg']:
   shutil.copy2(ROOT/'images'/name,site/'images'/name)
  (site/'tools').mkdir();shutil.copy2(ROOT/'tools'/'blog-catalog.json',site/'tools'/'blog-catalog.json')
  env=os.environ.copy();env.update(BEBEGYMAPP_DATA_DIR=str(t/'private'),BEBEGYMAPP_SITE_ROOT=str(site),BEBEGYMAPP_PUBLIC_URL='https://bebegymapp.example.invalid')
  log=open(t/'server.log','w',encoding='utf-8')
  server=subprocess.Popen([str(PHP),'-d','upload_max_filesize=8M','-d','post_max_size=10M','-S','127.0.0.1:8883','-t',str(ROOT),str(ROOT/'router.php')],env=env,stdout=log,stderr=log,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
  try:
   base='http://127.0.0.1:8883/admin/api.php';s=requests.Session()
   for _ in range(40):
    try:
     state=s.get(base,timeout=1).json();break
    except requests.RequestException:time.sleep(.15)
   else:raise RuntimeError('PHP server failed to start')
   csrf=state['csrf']; password=secrets.token_urlsafe(24)
   def call(action,data=None,code=200,**params):
    nonlocal csrf
    r=s.get(base,params={'action':action,**params}) if data is None else s.post(base,params={'action':action},json=data,headers={'X-CSRF-Token':csrf})
    assert r.status_code==code,(action,r.status_code,r.text)
    body=r.json()
    if body.get('csrf') if isinstance(body,dict) else False:csrf=body['csrf']
    return body
   call('list',code=401)
   assert s.post(base+'?action=setup',json={}).status_code==403
   invalid=call('setup',{'email':'invalid','username':'cu spațiu','password':'scurt','confirmation':'diferit'},400)
   assert set(invalid['fields'])=={'username','email','password','confirmation'}
   invalid=call('login',{'identity':'','password':''},400)
   assert set(invalid['fields'])=={'identity','password'}
   call('setup',{'email':'test@example.invalid','username':'owner-test','password':password})
   call('setup',{'email':'test@example.invalid','username':'owner-test','password':password},409)
   listing=call('list');assert len(listing['pages'])==sum(not re.match(r'^blog-[0-9]+\.html$',f.name) for f in ROOT.glob('*.html'))
   assert listing['user']['username']=='owner-test'
   assert sum(p['type']=='post' for p in listing['pages'])==42
   call('register',{'email':'editor@example.invalid','username':'new-editor','password':password})
   assert set(call('register',{'email':'editor@example.invalid','username':'alt-editor','password':password},409)['fields'])=={'email'}
   assert set(call('register',{'email':'alt@example.invalid','username':'new-editor','password':password},409)['fields'])=={'username'}
   assert 'fields' not in call('login',{'identity':'owner-test','password':'incorecta'},401)
   other=requests.Session();other_csrf=other.get(base).json()['csrf']
   r=other.post(base+'?action=login',json={'identity':'new-editor','password':password},headers={'X-CSRF-Token':other_csrf});assert r.status_code==403
   pending=next(u for u in call('users') if u['username']=='new-editor')
   call('approve-user',{'id':pending['id'],'approve':True})
   r=other.post(base+'?action=login',json={'identity':'new-editor','password':password},headers={'X-CSRF-Token':other_csrf});assert r.status_code==200,r.text
   other_csrf=r.json()['csrf'];assert other.get(base+'?action=list').json()['user']['role']=='editor'
   assert other.get(base+'?action=users').status_code==403
   assert other.post(base+'?action=settings',json=listing['settings'],headers={'X-CSRF-Token':other_csrf}).status_code==403
   assert other.post(base+'?action=repair-permissions',json={},headers={'X-CSRF-Token':other_csrf}).status_code==403
   old_blog=(site/'blog.html').read_bytes();os.chmod(site/'blog.html',0o600)
   repaired=call('repair-permissions',{});assert repaired['files']>=140;assert (site/'blog.html').read_bytes()==old_blog
   if os.name!='nt':assert (site/'blog.html').stat().st_mode&0o777==0o644
   assert other.post(base+'?action=create-user',json={'username':'bad-admin','email':'bad@example.invalid','password':password,'role':'admin'},headers={'X-CSRF-Token':other_csrf}).status_code==403
   call('create-user',{'username':'client-test','email':'client@example.invalid','password':password,'role':'client'})
   call('create-user',{'username':'client-test','email':'duplicate@example.invalid','password':password,'role':'admin'},409)
   call('create-user',{'username':'bad-role','email':'badrole@example.invalid','password':password,'role':'owner'},400)
   client=requests.Session();client_csrf=client.get(base).json()['csrf']
   response=client.post(base+'?action=login',json={'identity':'client-test','password':password},headers={'X-CSRF-Token':client_csrf});assert response.status_code==200
   client_csrf=response.json()['csrf'];client_list=client.get(base+'?action=list').json();assert client_list['pages']==[] and client_list['settings']==[]
   for action in ['page&slug=index','media','users','backups','backup-download&name=bad']:
    assert client.get(base+'?action='+action).status_code==403,action
   for action in ['save','upload','settings','create-user','update-user','backup-create']:
    assert client.post(base+'?action='+action,json={},headers={'X-CSRF-Token':client_csrf}).status_code==403,action
   client_id=next(u['id'] for u in call('users') if u['username']=='client-test')
   call('update-user',{'id':client_id,'role':'editor','status':'active'})
   assert client.get(base+'?action=list').json()['pages']
   call('update-user',{'id':client_id,'role':'client','status':'disabled'})
   assert client.get(base+'?action=list').status_code==401
   call('update-user',{'id':1,'role':'client','status':'active'},400)
   call('create-user',{'username':'second-admin','email':'secondadmin@example.invalid','password':password,'role':'admin'})
   assert next(u for u in call('users') if u['username']=='second-admin')['role']=='admin'
   assert other.get(base+'?action=backups').status_code==403
   assert other.post(base+'?action=backup-create',json={},headers={'X-CSRF-Token':other_csrf}).status_code==403
   backup=call('backup-create',{});assert backup['name'].endswith('.zip')
   import zipfile,sqlite3
   archive=t/'private'/'backup'/backup['name'];assert archive.is_file()
   with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None;assert {'site/index.html','site/images/test.png','private/cms.sqlite','BACKUP-INFO.json'}.issubset(z.namelist())
    assert not any('/backup/' in n for n in z.namelist())
    snapshot=t/'snapshot.sqlite';snapshot.write_bytes(z.read('private/cms.sqlite'))
   connection=sqlite3.connect(snapshot);assert connection.execute('select count(*) from account').fetchone()[0]>=4;connection.close()
   download=s.get(base,params={'action':'backup-download','name':backup['name']});assert download.status_code==200 and download.content==archive.read_bytes()
   call('backup-download',code=400,name='../cms.sqlite')
   cli=subprocess.run([str(PHP),str(ROOT/'admin'/'backup-cron.php')],env=env,capture_output=True,text=True);assert cli.returncode==0,cli.stderr;assert json.loads(cli.stdout)['skipped']
   statefile=t/'private'/'backup'/'state.json';schedule=json.loads(statefile.read_text());schedule['last_success']='2020-01-01T00:00:00+00:00';statefile.write_text(json.dumps(schedule))
   cli=subprocess.run([str(PHP),str(ROOT/'admin'/'backup-cron.php')],env=env,capture_output=True,text=True);assert cli.returncode==0,cli.stderr;assert json.loads(cli.stdout)['name']
   assert len(call('backups')['files'])==2
   original=(site/'index.html').read_text(encoding='utf-8')
   home=call('page',slug='index');home.update(body='<section><h1>Draft homepage</h1></section>',status='draft')
   saved=call('save',home);assert (site/'index.html').read_text(encoding='utf-8')==original
   call('save',home,409)
   revs=call('revisions',slug='index');assert len(revs)==1
   revision=call('revision',id=revs[0]['id']);assert 'ritmul' in revision['body']
   post={'slug':'cms-test-article','title':'Test articol','type':'post','status':'draft','version':0,'body':'<section><h1>Un articol</h1><p>Text <strong>real</strong></p><script>alert(1)</script><img src="images/test.png" onerror="alert(2)"><a href="javascript:alert(3)">Link</a></section>','description':'Rezumat','cover':'images/test.png','category':'Comunitate'}
   saved=call('save',post);assert not (site/'cms-test-article.html').exists();assert '<script' not in saved['body'] and 'onerror' not in saved['body'] and 'javascript:' not in saved['body']
   saved['status']='published';saved=call('save',saved)
   if os.name!='nt':assert (site/'cms-test-article.html').stat().st_mode&0o777==0o644 and (site/'blog.html').stat().st_mode&0o777==0o644
   assert (site/'cms-test-article.html').exists() and 'cms-test-article.html' in (site/'blog.html').read_text(encoding='utf-8')
   from bs4 import BeautifulSoup
   published=BeautifulSoup((site/'cms-test-article.html').read_text(encoding='utf-8'),'html.parser')
   assert published.select_one('link[rel="canonical"]')['href']=='https://bebegymapp.example.invalid/cms-test-article.html'
   assert published.select_one('meta[property="og:type"]')['content']=='article'
   assert published.select_one('main img')['width'] and published.select_one('main img')['height']
   assert 'cms-test-article.html' in (site/'sitemap.xml').read_text(encoding='utf-8')
   live=(site/'cms-test-article.html').read_text(encoding='utf-8');saved.update(status='draft',title='PRIVATE DRAFT TITLE');saved=call('save',saved)
   assert (site/'cms-test-article.html').read_text(encoding='utf-8')==live
   # Publishing another article must not leak the previous article's draft metadata.
   post.update(slug='second-test',version=0,title='Al doilea',status='published');call('save',post)
   blog=(site/'blog.html').read_text(encoding='utf-8');assert 'PRIVATE DRAFT TITLE' not in blog and 'cms-test-article.html' in blog
   call('save',{**post,'slug':'../outside'},400)
   r=s.post(base+'?action=upload',files={'file':('test.php',b'<?php echo 1;?>','image/png')},headers={'X-CSRF-Token':csrf});assert r.status_code==400
   with (site/'images'/'test.png').open('rb') as file:
    r=s.post(base+'?action=upload',files={'file':('photo.png',file,'image/png')},headers={'X-CSRF-Token':csrf});assert r.status_code==200,r.text;assert (site/r.json()['url']).is_file()
   cfg=listing['settings'];cfg['menu'].append({'label':'Test meniu','url':'second-test.html'});cfg['site_url']='https://preview.example.invalid';call('settings',cfg)
   assert 'Test meniu' in (site/'index.html').read_text(encoding='utf-8')
   assert 'https://preview.example.invalid/sitemap.xml' in (site/'robots.txt').read_text(encoding='utf-8')
   assert 'https://preview.example.invalid/cms-test-article.html' in (site/'cms-test-article.html').read_text(encoding='utf-8')
   call('trash',{'slug':'cms-test-article'});assert not (site/'cms-test-article.html').exists();assert 'cms-test-article.html' not in (site/'blog.html').read_text(encoding='utf-8')
   call('trash',{'slug':'index'},400)
   assert s.get('http://127.0.0.1:8883/admin/core.php').status_code==404
   assert s.get('http://127.0.0.1:8883/tools/test_cms.py').status_code==404
   call('password',{'current':password,'password':password+'new'})
   call('logout',{});call('list',code=401)
   # Logout invalidates CSRF state: refresh before another login.
   state=call('state');csrf=state['csrf'];call('login',{'identity':'owner-test','password':password+'new'})
   call('logout',{});state=call('state');csrf=state['csrf'];call('login',{'identity':'test@example.invalid','password':password+'new'})
   print('PASS: authentication, CSRF, page import and registration approvals, private drafts, version conflicts, revisions, publishing, blog, sanitization, upload validation, media storage, menus, trash, password change, protected server files.')
  except Exception:
   log.flush();print((t/'server.log').read_text(encoding='utf-8',errors='replace')[-5000:]);raise
  finally:
   server.terminate();server.wait(timeout=10);log.close()
if __name__=='__main__':run()
