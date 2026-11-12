<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Bucharest');
define('ROOT', getenv('BEBEGYMAPP_SITE_ROOT') ?: __DIR__ . '/..');
function setup_token(): string {
    $token=getenv('BEBEGYMAPP_SETUP_TOKEN');
    if($token)return $token;
    $file=__DIR__.'/setup-key.php';
    return is_file($file)?(string)require $file:'';
}
require_once __DIR__.'/optimize.php';
require_once __DIR__.'/blog.php';
require_once __DIR__.'/navigation.php';
function data_directory(): string {
    $documentRoot=(!empty($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):false) ?: realpath(ROOT);
    return getenv('BEBEGYMAPP_DATA_DIR') ?: dirname($documentRoot) . '/bebegymapp-cms-data';
}
function db(): PDO {
    static $db;
    if ($db) return $db;
    $dir = data_directory();
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('Nu se poate crea spațiul de date.');
    file_put_contents($dir . '/.htaccess', "Require all denied\n");
    $db = new PDO('sqlite:' . $dir . '/cms.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;
      CREATE TABLE IF NOT EXISTS account (id INTEGER PRIMARY KEY, email TEXT, hash TEXT);
      CREATE TABLE IF NOT EXISTS pages (slug TEXT PRIMARY KEY, title TEXT, type TEXT, status TEXT, body TEXT, description TEXT, cover TEXT, category TEXT, updated TEXT, version INTEGER DEFAULT 1);
      CREATE TABLE IF NOT EXISTS revisions (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT, title TEXT, body TEXT, created TEXT);
      CREATE TABLE IF NOT EXISTS settings (id INTEGER PRIMARY KEY, value TEXT);
      CREATE TABLE IF NOT EXISTS attempts (ip TEXT PRIMARY KEY, count INTEGER, start INTEGER);');
    $columns=$db->query('PRAGMA table_info(pages)')->fetchAll();
    if(!in_array('live',array_column($columns,'name'),true)) $db->exec('ALTER TABLE pages ADD COLUMN live TEXT');
    $accounts=array_column($db->query('PRAGMA table_info(account)')->fetchAll(),'name');
    if(!in_array('username',$accounts,true)) {
        $db->exec('ALTER TABLE account ADD COLUMN username TEXT');
        foreach($db->query('SELECT id,email FROM account')->fetchAll() as $a) {
            $username=preg_replace('/[^a-z0-9_-]/','',strtolower(explode('@',$a['email'])[0]));
            $username=strlen($username)>=3?substr($username,0,35):'admin'.$a['id'];
            $q=$db->prepare('UPDATE account SET username=? WHERE id=?');$q->execute([$username,$a['id']]);
        }
    }
    if(!in_array('status',$accounts,true)) $db->exec('ALTER TABLE account ADD COLUMN status TEXT DEFAULT "active"');
    if(!in_array('role',$accounts,true)) $db->exec('ALTER TABLE account ADD COLUMN role TEXT DEFAULT "admin"');
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS account_username ON account(username COLLATE NOCASE); CREATE UNIQUE INDEX IF NOT EXISTS account_email ON account(email COLLATE NOCASE);');
    return $db;
}
function query(string $sql, array $args=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($args); return $s; }
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function doc(string $html): DOMDocument {
    $d=new DOMDocument('1.0','UTF-8'); $old=libxml_use_internal_errors(true);
    $d->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($old);
    foreach (iterator_to_array($d->childNodes) as $n) if ($n->nodeType===XML_PI_NODE) $d->removeChild($n);
    $d->encoding='UTF-8'; return $d;
}
function inner(DOMNode $node): string { $s=''; foreach($node->childNodes as $c) $s.=$node->ownerDocument->saveHTML($c); return $s; }
function xpath(DOMDocument $d, string $q): ?DOMNode { return (new DOMXPath($d))->query($q)->item(0); }
function safe_url(string $v, bool $image=false): bool {
    if (preg_match('/[\x00-\x20\\\\]/', $v)) return false;
    if ($image) return (bool)preg_match('~^images/[a-zA-Z0-9_.%()@,+\-]+$~D', $v);
    if (preg_match('~^(https?://|mailto:|tel:|#)~i',$v)) return true;
    return (bool)preg_match('~^(?:[a-zA-Z0-9_.%()@,+\-]+/)*[a-zA-Z0-9_.%()@,+\-]+(?:#[a-zA-Z0-9_\-]+)?$~D',$v) && strpos($v,'..')===false;
}
function sanitize_editor_style(string $style): string {
    $result=[];
    $color='(?:#[0-9a-f]{3,8}|rgba?\([0-9.,%\s]+\)|transparent|black|white|red|blue|green)';
    foreach(explode(';',$style) as $declaration){
        $pair=explode(':',$declaration,2);if(count($pair)!==2)continue;
        [$key,$value]=array_map('trim',$pair);$key=strtolower($key);$valid=false;
        if(in_array($key,['color','background-color'],true))$valid=(bool)preg_match('~^'.$color.'$~iD',$value);
        if($key==='background-image')$valid=$value==='none'||(bool)preg_match('~^linear-gradient\((?:90|135|180)deg,\s*'.$color.',\s*'.$color.'\)$~iD',$value);
        if($key==='font-size')$valid=(bool)preg_match('~^(?:14|18|24|32)px$~D',$value);
        if($key==='font-family'){
            $font=strtolower(preg_replace('/\s+/',' ',str_replace(['"',"'"],'',$value)));
            $valid=in_array($font,['arial, sans-serif','georgia, serif','verdana, sans-serif','tahoma, sans-serif','trebuchet ms, sans-serif','times new roman, serif','courier new, monospace'],true);
        }
        if($key==='text-align')$valid=in_array($value,['left','center','right','justify'],true);
        if($key==='font-weight')$valid=in_array($value,['bold','normal','700'],true);
        if($key==='font-style')$valid=in_array($value,['italic','normal'],true);
        if(in_array($key,['text-decoration','text-decoration-line'],true))$valid=in_array($value,['underline','line-through','none'],true);
        if($valid)$result[]=$key.': '.$value;
    }
    return implode('; ',$result);
}
function sanitize(string $html): string {
    $d=doc('<div id="cms-root">'.$html.'</div>'); $root=$d->getElementById('cms-root');
    if (!$root) throw new RuntimeException('Conținut invalid.');
    $tags=explode(' ','section article div span p h1 h2 h3 h4 h5 h6 a img audio source figure figcaption ul ol li strong b em i u s br hr blockquote table thead tbody tr td th time small address');
    $walk=function(DOMNode $n) use (&$walk,$tags) {
        foreach(iterator_to_array($n->childNodes) as $c) {
            if ($c instanceof DOMComment) { $n->removeChild($c); continue; }
            if (!($c instanceof DOMElement)) continue;
            $tag=strtolower($c->tagName);
            if (!in_array($tag,$tags,true)) { $n->removeChild($c); continue; }
            foreach(iterator_to_array($c->attributes) as $a) {
                $key=$a->name; $v=$a->value;
                $keep=in_array($key,['class','id','alt','title','loading','width','height','colspan','rowspan','datetime','role','aria-label'],true);
                if($key==='style'){$safe=sanitize_editor_style($v);$keep=$safe!=='';if($keep)$c->setAttribute('style',$safe);}
                if ($key==='href' && $tag==='a') $keep=safe_url($v);
                if ($key==='src' && $tag==='img') $keep=safe_url($v,true);
                if ($key==='src' && in_array($tag,['audio','source'],true)) $keep=(bool)preg_match('~^media/audio/[a-zA-Z0-9_.%\-]+\.mp3$~D',$v);
                if ($key==='controls' && $tag==='audio') $keep=true;
                if ($key==='preload' && $tag==='audio') $keep=in_array($v,['none','metadata'],true);
                if ($key==='type' && $tag==='source') $keep=$v==='audio/mpeg';
                if (!$keep) $c->removeAttribute($key);
            }
            if ($tag==='img' && !$c->hasAttribute('src')) { $n->removeChild($c); continue; }
            $walk($c);
        }
    }; $walk($root); return inner($root);
}
function atomic_write(string $path,string $content): void {
    $tmp=tempnam(dirname($path),'.cms-');
    if (!$tmp || file_put_contents($tmp,$content)===false) throw new RuntimeException('Fișierul nu poate fi salvat.');
    $base=str_replace('\\','/',realpath(ROOT));$directory=str_replace('\\','/',realpath(dirname($path)));
    $public=$directory===$base||strpos($directory,$base.'/')===0;
    if(!chmod($tmp,$public?0644:0600)){@unlink($tmp);throw new RuntimeException('Permisiunile fișierului nu pot fi configurate.');}
    if (!rename($tmp,$path)) { @unlink($tmp); throw new RuntimeException('Publicarea nu a reușit.'); }
}
function import_pages(): void {
    if ((int)query('SELECT COUNT(*) FROM pages')->fetchColumn()) return;
    foreach(glob(ROOT.'/*.html') as $file) {
        if(preg_match('/^blog-[0-9]+[.]html$/',basename($file)))continue;
        $d=doc(file_get_contents($file)); $m=$d->getElementsByTagName('main')->item(0); if (!$m) continue;
        $t=$d->getElementsByTagName('title')->item(0); $title=$t ? trim(explode('·',$t->textContent)[0]) : basename($file,'.html');
        query('INSERT INTO pages(slug,title,type,status,body,description,cover,category,updated) VALUES(?,?,?,?,?,?,?,?,?)',[basename($file,'.html'),$title,'page','published',inner($m),'','','',date(DATE_ATOM)]);
    }
    sync_blog_catalog();
}
function site_settings(): array {
    $v=query('SELECT value FROM settings WHERE id=1')->fetchColumn();
    $settings=$v ? json_decode($v,true) : ['name'=>'BebeGymApp','phone'=>'','email'=>'contact@bebegymapp.example.invalid','address'=>'Orașul Demo · adresă fictivă','menu'=>[['label'=>'Servicii','url'=>'servicii.html'],['label'=>'Echipa','url'=>'antrenori.html'],['label'=>'Program de progres','url'=>'progres.html'],['label'=>'Orar','url'=>'orar.html'],['label'=>'Tarife','url'=>'preturi.html'],['label'=>'Promoții','url'=>'promotii.html'],['label'=>'Blog','url'=>'blog.html'],['label'=>'Contact','url'=>'contact-2.html']]];
    return $settings+['site_url'=>getenv('BEBEGYMAPP_PUBLIC_URL')?:'https://bebegymapp.example.invalid','search_indexing'=>false];
}
function apply_settings(DOMDocument $d,array $s): void {
    $title=$d->getElementsByTagName('title')->item(0);
    if($title) { $text=trim(explode('·',$title->textContent)[0]).' · '.$s['name']; $title->nodeValue=''; $title->appendChild($d->createTextNode($text)); }
    foreach((new DOMXPath($d))->query('//nav[contains(@class,"desktop-nav") or @id="mobile-menu"]') as $nav) {
        while($nav->firstChild) $nav->removeChild($nav->firstChild);
        foreach($s['menu'] as $item) append_navigation_item($d,$nav,$item,$nav->getAttribute('id')==='mobile-menu');
    }
    foreach((new DOMXPath($d))->query('//header//a[starts-with(@href,"tel:")] | //footer//a[starts-with(@href,"tel:")] | //div[contains(@class,"topline")]//a[starts-with(@href,"tel:")]') as $a) { $a->nodeValue=''; $a->appendChild($d->createTextNode($s['phone'])); $a->setAttribute('href','tel:'.preg_replace('/[^+0-9]/','',$s['phone'])); }
    foreach((new DOMXPath($d))->query('//footer//a[starts-with(@href,"mailto:")]') as $a) { $a->nodeValue=''; $a->appendChild($d->createTextNode($s['email'])); $a->setAttribute('href','mailto:'.$s['email']); }
    foreach((new DOMXPath($d))->query('//*[contains(concat(" ",normalize-space(@class)," ")," footer-address ")]') as $el) { $el->nodeValue=''; $el->appendChild($d->createTextNode($s['address'])); }
    $top=xpath($d,'//div[contains(@class,"topline-inner")]/span[2]');
    if($top) { while($top->firstChild) $top->removeChild($top->firstChild); $top->appendChild($d->createTextNode($s['address'])); if($s['phone']) { $top->appendChild($d->createTextNode(' · ')); $a=$d->createElement('a'); $a->setAttribute('href','tel:'.preg_replace('/[^+0-9]/','',$s['phone'])); $a->appendChild($d->createTextNode($s['phone'])); $top->appendChild($a); } }
}
function publish(array $p): void {
    $path=ROOT.'/'.$p['slug'].'.html'; $existing=is_file($path);
    $d=doc(file_get_contents($existing?$path:ROOT.'/index.html')); $main=$d->getElementsByTagName('main')->item(0);
    if (!$main) throw new RuntimeException('Șablonul nu are zona de conținut.');
    while($main->firstChild) $main->removeChild($main->firstChild);
    $fragment=doc('<main>'.$p['body'].'</main>')->getElementsByTagName('main')->item(0);
    foreach(iterator_to_array($fragment->childNodes) as $node) $main->appendChild($d->importNode($node,true));
    if($p['type']==='post' && $p['cover']) {
        $article=xpath($d,'//main//article[contains(@class,"real-content")]');
        if($article) { $figure=$d->createElement('figure'); $figure->setAttribute('class','cms-featured'); $img=$d->createElement('img'); $img->setAttribute('src',$p['cover']); $img->setAttribute('alt',$p['title']); $figure->appendChild($img); $article->insertBefore($figure,$article->firstChild); }
    }
    $title=$d->getElementsByTagName('title')->item(0); $title->nodeValue=''; $title->appendChild($d->createTextNode($p['title'].' · '.site_settings()['name']));
    $meta=xpath($d,'//meta[@name="description"]'); if($meta) $meta->setAttribute('content',$p['description']);
    apply_settings($d,site_settings()); optimize_document($d,$p['slug'],$p);atomic_write($path,$d->saveHTML());write_sitemap();
}
