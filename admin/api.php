<?php
declare(strict_types=1);
require __DIR__.'/core.php';
require __DIR__.'/backup.php';
ini_set('display_errors','0');
session_name('BEBEGYMAPP_'.substr(hash('sha256',realpath(ROOT).'|'.(getenv('BEBEGYMAPP_DATA_DIR')?:'default')),0,16));
$cookiePath=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/admin/api.php')),'/').'/';
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','path'=>$cookiePath]);
session_start();
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
function reply($data,int $status=200): void { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function fail(string $s,int $code=400): void { reply(['error'=>$s],$code); }
function fail_fields(array $fields,int $code=400): void {
    reply(['error'=>reset($fields),'fields'=>$fields],$code);
}
try {
    $action=$_GET['action']??'state'; $method=$_SERVER['REQUEST_METHOD'];
    $_SESSION['csrf']=$_SESSION['csrf']??bin2hex(random_bytes(32));
    $configured=(bool)query('SELECT COUNT(*) FROM account')->fetchColumn();
    if(!$configured) unset($_SESSION['user']);
    $actor=!empty($_SESSION['user'])?query('SELECT id,email,username,role,status FROM account WHERE id=?',[$_SESSION['user']])->fetch():null;
    if(!$actor || $actor['status']!=='active') {unset($_SESSION['user']);$actor=null;}
    $local=in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
    if($action==='state') reply(['configured'=>$configured,'authenticated'=>(bool)$actor,'csrf'=>$_SESSION['csrf'],'setup_remote'=>!$local,'setup_available'=>$local||strlen(setup_token()?:'')>=32]);
    $input=json_decode(file_get_contents('php://input'),true)?:[];
    if($method!=='GET' && !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'')) fail('Sesiunea a expirat. Reîncarcă pagina.',403);
    if($method!=='GET'&&$action!=='backup-create')$writeLock=site_write_lock();
    if(in_array($action,['setup','login','register'],true)) {
        if($method!=='POST') fail('Metodă nepermisă.',405);
        $value=static fn(string $key): string => is_string($input[$key]??null)?$input[$key]:'';
        $email=trim($value('email')); $password=$value('password');
        $username=strtolower(trim($value('username')));
        if($action==='setup' || $action==='register') {
            if($action==='setup' && !$local && !(strlen(setup_token()?:'')>=32 && hash_equals(setup_token(),$value('setup_code')))) fail_fields(['setup_code'=>'Codul de instalare lipsește sau este incorect.'],403);
            $errors=[];
            if($username==='')$errors['username']='Introdu numele de utilizator.';
            elseif(!preg_match('/^[a-z0-9_-]{3,40}$/D',$username))$errors['username']='Numele de utilizator trebuie să aibă 3–40 de caractere: litere fără diacritice, cifre, cratimă sau underscore (_).';
            if(!filter_var($email,FILTER_VALIDATE_EMAIL))$errors['email']=$email===''?'Introdu adresa de e-mail.':'Introdu o adresă de e-mail validă.';
            if(mb_strlen($password)<12)$errors['password']=$password===''?'Introdu parola.':'Parola trebuie să aibă cel puțin 12 caractere.';
            if(array_key_exists('confirmation',$input)&&$value('confirmation')!==$password)$errors['confirmation']='Confirmarea nu coincide cu parola.';
            if($errors)fail_fields($errors);
            if($action==='register') {
                if(!$configured) fail('Primul cont trebuie configurat de proprietarul site-ului.',409);
                $ip='register:'.($_SERVER['REMOTE_ADDR']??'unknown');$a=query('SELECT * FROM attempts WHERE ip=?',[$ip])->fetch();
                $count=$a && time()-(int)$a['start']<900?(int)$a['count']+1:1;
                if($count>8) fail('Prea multe cereri. Încearcă din nou peste 15 minute.',429);
                query('INSERT OR REPLACE INTO attempts VALUES(?,?,?)',[$ip,$count,$count===1?time():(int)$a['start']]);
                $duplicates=[];
                if(query('SELECT COUNT(*) FROM account WHERE lower(username)=lower(?)',[$username])->fetchColumn())$duplicates['username']='Acest nume de utilizator este deja folosit.';
                if(query('SELECT COUNT(*) FROM account WHERE lower(email)=lower(?)',[$email])->fetchColumn())$duplicates['email']='Această adresă de e-mail este deja folosită.';
                if($duplicates)fail_fields($duplicates,409);
                query('INSERT INTO account(email,hash,username,status,role) VALUES(?,?,?,?,?)',[$email,password_hash($password,PASSWORD_DEFAULT),$username,'pending','editor']);
                reply(['ok'=>true,'pending'=>true,'message'=>'Contul a fost creat. Administratorul trebuie să aprobe accesul înainte de autentificare.']);
            }
            db()->beginTransaction();
            if(query('SELECT COUNT(*) FROM account')->fetchColumn()) { db()->rollBack(); fail('Contul este deja configurat.',409); }
            query('INSERT INTO account(id,email,hash,username,status,role) VALUES(1,?,?,?,?,?)',[$email,password_hash($password,PASSWORD_DEFAULT),$username,'active','admin']); import_pages(); db()->commit();$account=['id'=>1];
        } else {
            $ip=$_SERVER['REMOTE_ADDR']??'unknown'; $attempt=query('SELECT * FROM attempts WHERE ip=?',[$ip])->fetch();
            if($attempt && (int)$attempt['count']>=8 && time()-(int)$attempt['start']<900) fail('Prea multe încercări. Încearcă din nou peste 15 minute.',429);
            $identity=trim(array_key_exists('identity',$input)?$value('identity'):$email);
            $errors=[];
            if($identity==='')$errors['identity']='Introdu numele de utilizator sau adresa de e-mail.';
            elseif(!filter_var($identity,FILTER_VALIDATE_EMAIL)&&!preg_match('/^[a-z0-9_-]{3,40}$/iD',$identity))$errors['identity']='Introdu un nume de utilizator valid sau o adresă de e-mail validă.';
            if($password==='')$errors['password']='Introdu parola.';
            if($errors)fail_fields($errors);
            $account=query('SELECT * FROM account WHERE lower(email)=lower(?) OR lower(username)=lower(?)',[$identity,$identity])->fetch();
            if(!$account || !password_verify($password,$account['hash'])) {
                $count=$attempt && time()-(int)$attempt['start']<900 ? (int)$attempt['count']+1 : 1;
                query('INSERT OR REPLACE INTO attempts VALUES(?,?,?)',[$ip,$count,$count===1?time():(int)$attempt['start']]); fail('Username, e-mail sau parolă incorectă.',401);
            }
            if($account['status']!=='active') fail('Contul nu are încă acces aprobat de administrator.',403);
            query('DELETE FROM attempts WHERE ip=?',[$ip]);
        }
        session_regenerate_id(true); $_SESSION['user']=(int)$account['id']; $_SESSION['csrf']=bin2hex(random_bytes(32)); reply(['ok'=>true,'csrf'=>$_SESSION['csrf']]);
    }
    if(empty($_SESSION['user'])) fail('Autentificare necesară.',401);
    if($action==='logout' && $method==='POST') { $_SESSION=[]; session_destroy(); reply(['ok'=>true]); }
    if($action==='list' && $method==='GET' && $actor['role']==='client')reply(['pages'=>[],'settings'=>[],'user'=>$actor]);
    if($actor['role']==='client' && $action!=='password')fail('Acest cont are acces numai la propriul profil.',403);
    if(!in_array($actor['role'],['admin','editor','client'],true))fail('Rol fără permisiuni.',403);
    if($action==='create-user' && $method==='POST'){
        if($actor['role']!=='admin')fail('Doar administratorul poate crea utilizatori.',403);
        $username=strtolower(trim($input['username']??''));$email=trim($input['email']??'');$password=$input['password']??'';$role=$input['role']??'';
        if(!preg_match('/^[a-z0-9_-]{3,40}$/D',$username)||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12)fail('Verifică username-ul, e-mailul și parola de minimum 12 caractere.');
        if(!in_array($role,['admin','editor','client'],true))fail('Rol invalid.');
        if(query('SELECT COUNT(*) FROM account WHERE lower(username)=lower(?) OR lower(email)=lower(?)',[$username,$email])->fetchColumn())fail('Username-ul sau e-mailul este deja folosit.',409);
        query('INSERT INTO account(email,hash,username,status,role) VALUES(?,?,?,?,?)',[$email,password_hash($password,PASSWORD_DEFAULT),$username,'active',$role]);reply(['ok'=>true]);
    }
    if($action==='update-user' && $method==='POST'){
        if($actor['role']!=='admin')fail('Doar administratorul poate modifica accesul.',403);
        $id=(int)($input['id']??0);$role=$input['role']??'';$status=$input['status']??'';
        if(!in_array($role,['admin','editor','client'],true)||!in_array($status,['active','pending','rejected','disabled'],true))fail('Rol sau stare invalidă.');
        db()->beginTransaction();$target=query('SELECT * FROM account WHERE id=?',[$id])->fetch();if(!$target){db()->rollBack();fail('Contul nu există.',404);}
        if($id===(int)$actor['id']&&($role!=='admin'||$status!=='active')){db()->rollBack();fail('Nu îți poți retrage propriul acces de administrator.');}
        if($target['role']==='admin'&&$target['status']==='active'&&($role!=='admin'||$status!=='active')&&(int)query('SELECT COUNT(*) FROM account WHERE role="admin" AND status="active"')->fetchColumn()<=1){db()->rollBack();fail('Trebuie să rămână cel puțin un administrator activ.');}
        query('UPDATE account SET role=?,status=? WHERE id=?',[$role,$status,$id]);db()->commit();reply(['ok'=>true]);
    }
    if(in_array($action,['backups','backup-create','backup-download'],true)){
        if($actor['role']!=='admin')fail('Backupurile sunt rezervate administratorului.',403);
        if($action==='backups'&&$method==='GET')reply(backup_status());
        if($action==='backup-create'&&$method==='POST'){session_write_close();set_time_limit(300);reply(create_backup(true));}
        if($action==='backup-download'&&$method==='GET'){
            $name=$_GET['name']??'';if(!preg_match('/^bebegymapp-[0-9_-]+-[a-f0-9]{6}\.zip$/D',$name))fail('Arhivă invalidă.');
            $file=backup_directory().'/'.$name;if(!is_file($file))fail('Arhiva nu există.',404);
            session_write_close();header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.$name.'"');header('Content-Length: '.filesize($file));readfile($file);exit;
        }
        fail('Metodă nepermisă.',405);
    }
    if($action==='list' && $method==='GET') reply(['pages'=>query('SELECT slug,title,type,status,description,cover,category,updated,version FROM pages ORDER BY updated DESC')->fetchAll(),'settings'=>site_settings(),'user'=>$actor]);
    if($action==='users' && $method==='GET') {if($actor['role']!=='admin')fail('Acces rezervat administratorului.',403);reply(query('SELECT id,email,username,role,status FROM account ORDER BY id')->fetchAll());}
    if($action==='repair-permissions'&&$method==='POST'){
        if($actor['role']!=='admin')fail('Doar administratorul poate repara permisiunile.',403);
        $count=0;foreach(array_merge(glob(ROOT.'/*.html')?:[],[ROOT.'/sitemap.xml',ROOT.'/robots.txt']) as $file){
            if(is_link($file)||!is_file($file))continue;
            if(!chmod($file,0644))fail('Nu se pot repara permisiunile pentru '.basename($file).'.',500);$count++;
        }
        reply(['ok'=>true,'files'=>$count]);
    }
    if($action==='approve-user' && $method==='POST') {
        if($actor['role']!=='admin')fail('Acces rezervat administratorului.',403);
        query('UPDATE account SET status=? WHERE id=? AND role="editor"',[($input['approve']??false)?'active':'rejected',(int)($input['id']??0)]);reply(['ok'=>true]);
    }
    if($action==='page' && $method==='GET') { $p=query('SELECT * FROM pages WHERE slug=?',[$_GET['slug']??''])->fetch(); if(!$p) fail('Pagina nu există.',404); reply($p); }
    if($action==='revisions' && $method==='GET') reply(query('SELECT id,title,created FROM revisions WHERE slug=? ORDER BY id DESC LIMIT 30',[$_GET['slug']??''])->fetchAll());
    if($action==='revision' && $method==='GET') { $r=query('SELECT * FROM revisions WHERE id=?',[(int)($_GET['id']??0)])->fetch(); if(!$r) fail('Versiunea nu există.',404); reply($r); }
    if($action==='media' && $method==='GET') {
        $manifest=is_file(ROOT.'/tools/image-variants.json')?json_decode(file_get_contents(ROOT.'/tools/image-variants.json'),true):[];
        $media=[]; foreach(glob(ROOT.'/images/*') as $f) if(in_array(strtolower(pathinfo($f,PATHINFO_EXTENSION)),['jpg','jpeg','png','gif','webp'],true)) {
            $src='images/'.basename($f);$media[]=['url'=>$src,'thumbnail'=>$manifest[$src]['variants'][0]['url']??$src,'name'=>basename($f),'size'=>filesize($f)];
        }
        reply($media);
    }
    if($action==='upload' && $method==='POST') {
        $f=$_FILES['file']??null; if(!$f || $f['error']!==UPLOAD_ERR_OK) fail('Încărcarea nu a reușit. Limita este de 8 MB.');
        if($f['size']>8*1024*1024 || !is_uploaded_file($f['tmp_name'])) fail('Imagine invalidă sau mai mare de 8 MB.');
        $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif']; $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if(!isset($types[$mime]) || !getimagesize($f['tmp_name'])) fail('Acceptăm JPG, PNG, WEBP și GIF.');
        $name='upload-'.date('Ymd').'-'.bin2hex(random_bytes(8)).'.'.$types[$mime];
        if(!move_uploaded_file($f['tmp_name'],ROOT.'/images/'.$name)) fail('Imaginea nu poate fi salvată.',500);
        reply(['url'=>'images/'.$name,'name'=>$name]);
    }
    if($action==='save' && $method==='POST') {
        $slug=$input['slug']??''; if(!preg_match('/^[a-z0-9][a-z0-9-]{0,100}$/D',$slug)) fail('Adresa paginii poate conține litere mici, cifre și cratime.');
        $title=trim($input['title']??''); if(!$title || strlen($title)>300) fail('Completează titlul (maximum 300 caractere).');
        $body=$input['body']??''; if(strlen($body)>2000000) fail('Conținutul este prea mare.'); $body=sanitize($body);
        $type=($input['type']??'page')==='post'?'post':'page'; $status=($input['status']??'draft')==='published'?'published':'draft';
        if($status==='draft' && $slug==='index') { /* A draft leaves the public homepage in place. */ }
        $cover=$input['cover']??''; if($cover && !safe_url($cover,true)) fail('Imagine principală invalidă.');
        db()->exec('BEGIN IMMEDIATE');
        $old=query('SELECT * FROM pages WHERE slug=?',[$slug])->fetch();
        if($old && (int)($input['version']??0)!==(int)$old['version']) { db()->exec('ROLLBACK'); fail('Pagina a fost modificată între timp. Reîncarcă înainte de salvare.',409); }
        if(!$old && is_file(ROOT.'/'.$slug.'.html')) { db()->exec('ROLLBACK'); fail('Această adresă este deja folosită.',409); }
        if($old) query('INSERT INTO revisions(slug,title,body,created) VALUES(?,?,?,?)',[$slug,$old['title'],$old['body'],date(DATE_ATOM)]);
        $p=['slug'=>$slug,'title'=>$title,'type'=>$old?$old['type']:$type,'status'=>$status,'body'=>$body,'description'=>substr(trim($input['description']??''),0,1500),'cover'=>$cover,'category'=>substr(trim($input['category']??''),0,120),'updated'=>date(DATE_ATOM),'version'=>$old?(int)$old['version']+1:1];
        query('INSERT OR REPLACE INTO pages(slug,title,type,status,body,description,cover,category,updated,version) VALUES(?,?,?,?,?,?,?,?,?,?)',array_values($p));
        query('UPDATE pages SET live=? WHERE slug=?',[$status==='published'?json_encode($p,JSON_UNESCAPED_UNICODE):($old['live']??null),$slug]);
        if($status==='published') publish($p);
        // Drafting an already-published document keeps its last public version.
        if(($p['type']==='post' || $slug==='blog') && $status==='published') rebuild_blog();
        db()->exec('COMMIT'); reply($p);
    }
    if($action==='trash' && $method==='POST') {
        $slug=$input['slug']??''; $p=query('SELECT * FROM pages WHERE slug=?',[$slug])->fetch();
        if(!$p) fail('Pagina nu există.',404); if($p['type']!=='post') fail('Paginile existente se păstrează pentru a evita ruperea linkurilor.');
        query('INSERT INTO revisions(slug,title,body,created) VALUES(?,?,?,?)',[$slug,$p['title'],$p['body'],date(DATE_ATOM)]);
        query('UPDATE pages SET status="trash",version=version+1 WHERE slug=?',[$slug]);
        if(is_file(ROOT.'/'.$slug.'.html') && !unlink(ROOT.'/'.$slug.'.html')) fail('Articolul nu a putut fi retras.',500);
        rebuild_blog();write_sitemap(); reply(['ok'=>true]);
    }
    if($action==='settings' && $method==='POST') {
        if($actor['role']!=='admin')fail('Doar administratorul poate schimba setările și meniurile.',403);
        $s=['name'=>trim($input['name']??''),'phone'=>trim($input['phone']??''),'email'=>trim($input['email']??''),'address'=>trim($input['address']??''),'menu'=>$input['menu']??[],'site_url'=>rtrim(trim($input['site_url']??site_settings()['site_url']),'/'),'search_indexing'=>!empty($input['search_indexing'])];
        if(!filter_var($s['site_url'],FILTER_VALIDATE_URL) || parse_url($s['site_url'],PHP_URL_SCHEME)!=='https' || parse_url($s['site_url'],PHP_URL_QUERY) || parse_url($s['site_url'],PHP_URL_FRAGMENT) || parse_url($s['site_url'],PHP_URL_USER)) fail('Adresa publică trebuie să fie o adresă HTTPS validă, fără parametri.');
        if(!$s['name'] || !filter_var($s['email'],FILTER_VALIDATE_EMAIL) || !$s['menu'] || count($s['menu'])>12) fail('Verifică numele, e-mailul și meniul (1–12 linkuri).');
        foreach($s['menu'] as $item) if(empty($item['label']) || !safe_url($item['url']??'')) fail('Meniul conține un link invalid.');
        query('INSERT OR REPLACE INTO settings VALUES(1,?)',[json_encode($s,JSON_UNESCAPED_UNICODE)]);
        foreach(glob(ROOT.'/*.html') as $file) {
            $d=doc(file_get_contents($file));apply_settings($d,$s);$slug=basename($file,'.html');
            $row=query('SELECT live FROM pages WHERE slug=?',[$slug])->fetch();$live=$row&&!empty($row['live'])?json_decode($row['live'],true):[];
            optimize_document($d,$slug,$live);atomic_write($file,$d->saveHTML());
        }
        write_sitemap();
        reply(['ok'=>true]);
    }
    if($action==='password' && $method==='POST') {
        $a=query('SELECT * FROM account WHERE id=?',[$actor['id']])->fetch();
        if(!password_verify($input['current']??'',$a['hash'])) fail('Parola actuală este incorectă.');
        if(strlen($input['password']??'')<12) fail('Parola nouă trebuie să aibă minimum 12 caractere.');
        query('UPDATE account SET hash=? WHERE id=?',[password_hash($input['password'],PASSWORD_DEFAULT),$actor['id']]); session_regenerate_id(true); reply(['ok'=>true]);
    }
    fail('Acțiune necunoscută.',404);
} catch(Throwable $error) { if(isset($db) && $db->inTransaction()) $db->rollBack(); error_log((string)$error); reply(['error'=>'Operația nu a reușit. Verifică drepturile de scriere și jurnalul serverului.'],500); }
