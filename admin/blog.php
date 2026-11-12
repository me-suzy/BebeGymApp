<?php
declare(strict_types=1);
function sync_file_pages(): void {
    foreach(glob(ROOT.'/*.html') as $file) {
        $slug=basename($file,'.html');if(strpos($slug,'articol-')===0||preg_match('/^blog-[0-9]+$/',$slug))continue;
        $old=query('SELECT * FROM pages WHERE slug=?',[$slug])->fetch();if($old && ((int)$old['version']>1||$old['status']!=='published'))continue;
        $d=doc(file_get_contents($file));$main=$d->getElementsByTagName('main')->item(0);if(!$main)continue;
        $title=trim(explode('·',$d->getElementsByTagName('title')->item(0)->textContent)[0]);$meta=xpath($d,'//meta[@name="description"]');$description=$meta?$meta->getAttribute('content'):'';
        if($old)query('UPDATE pages SET body=?,description=? WHERE slug=?',[inner($main),$description,$slug]);
        else query('INSERT INTO pages(slug,title,type,status,body,description,cover,category,updated,version) VALUES(?,?,?,?,?,?,?,?,?,?)',[$slug,$title,'page','published',inner($main),$description,'','',date(DATE_ATOM),1]);
    }
}
function sync_blog_catalog(): void {
    $file=ROOT.'/tools/blog-catalog.json';if(!is_file($file))return;
    foreach(json_decode(file_get_contents($file),true) as $item) {
        $old=query('SELECT * FROM pages WHERE slug=?',[$item['slug']])->fetch();
        if($old && $old['type']==='post' && ((int)$old['version']>1 || $old['status']!=='published'))continue;
        $path=ROOT.'/'.$item['slug'].'.html';if(!is_file($path))continue;
        $d=doc(file_get_contents($path));$main=$d->getElementsByTagName('main')->item(0);if(!$main)continue;
        $p=['slug'=>$item['slug'],'title'=>$item['title'],'type'=>'post','status'=>'published','body'=>inner($main),'description'=>$item['description'],'cover'=>$item['cover'],'category'=>$item['category'],'updated'=>$item['updated'],'version'=>1];
        query('INSERT OR REPLACE INTO pages(slug,title,type,status,body,description,cover,category,updated,version,live) VALUES(?,?,?,?,?,?,?,?,?,?,?)',array_merge(array_values($p),[json_encode($p,JSON_UNESCAPED_UNICODE)]));
    }
}
function rebuild_blog(): void {
    $posts=[];foreach(query('SELECT live FROM pages WHERE type="post" AND status!="trash" AND live IS NOT NULL ORDER BY updated DESC,slug')->fetchAll() as $row)$posts[]=json_decode($row['live'],true);
    $perPage=12;$total=max(1,(int)ceil(count($posts)/$perPage));
    for($page=1;$page<=$total;$page++) {
        $slug=$page===1?'blog':'blog-'.$page;$d=doc(file_get_contents(ROOT.'/index.html'));$main=$d->getElementsByTagName('main')->item(0);
        while($main->firstChild)$main->removeChild($main->firstChild);
        $markup='<section class="page-intro"><div class="shell"><div class="eyebrow dark">BEBEGYMAPP · BLOG</div><h1>Blogul BebeGymApp</h1><p>Articole, povești și noutăți din comunitatea BebeGymApp.</p></div></section><section class="section" id="cms-articles"><div class="shell"><div class="cards3">';
        foreach(array_slice($posts,($page-1)*$perPage,$perPage) as $p) {
            $markup.='<a class="editorial-card blog-card" href="'.e($p['slug']).'.html">';
            if($p['cover'])$markup.='<img class="blog-cover" src="'.e($p['cover']).'" alt="'.e($p['title']).'" loading="lazy">';
            else $markup.='<div class="blog-brand"><img src="images/brand-light.svg" alt="BebeGymApp" loading="lazy"></div>';
            $markup.='<div class="editorial-body"><div class="overline">'.e($p['category']).'</div><h2>'.e($p['title']).'</h2><p>'.e($p['description']).'</p><span class="text-link">Citește articolul ↗</span></div></a>';
        }
        if(!$posts)$markup.='<p>Articolele publicate vor apărea aici.</p>';
        $markup.='</div><nav class="pagination" aria-label="Paginile blogului"><span>Pagina '.$page.' din '.$total.'</span>';
        for($i=1;$i<=$total;$i++)$markup.='<a class="page-link" href="'.($i===1?'blog':'blog-'.$i).'.html"'.($i===$page?' aria-current="page"':'').'>'.$i.'</a>';
        $markup.='</nav></div></section>';
        $fragment=doc('<main>'.$markup.'</main>')->getElementsByTagName('main')->item(0);foreach(iterator_to_array($fragment->childNodes) as $node)$main->appendChild($d->importNode($node,true));
        $title=$d->getElementsByTagName('title')->item(0);$title->nodeValue='';$title->appendChild($d->createTextNode('Blog'.($page>1?' — pagina '.$page:'').' · '.site_settings()['name']));
        $meta=xpath($d,'//meta[@name="description"]');if($meta)$meta->setAttribute('content','Articolele și poveștile comunității BebeGymApp. Pagina '.$page.' din '.$total.'.');
        apply_settings($d,site_settings());optimize_document($d,$slug);atomic_write(ROOT.'/'.$slug.'.html',$d->saveHTML());
    }
    foreach(glob(ROOT.'/blog-*.html') as $old)if(preg_match('/^blog-(\d+)\.html$/',basename($old),$match)&&(int)$match[1]>$total)unlink($old);
    rebuild_aux_archives($posts);write_sitemap();
}
function rebuild_aux_archives(array $posts): void {
    $groups=['fitness'=>'Fitness','generale'=>'Generale','health'=>'Health','interviuri'=>'Interviuri','lifestyle'=>'Lifestyle','progres'=>'Progres','spa'=>'SPA'];
    $archives=[];foreach($groups as $key=>$label)$archives[]=['slug'=>'categorie-'.$key,'title'=>'Articole — '.$label,'posts'=>array_filter($posts,fn($p)=>stripos($p['category'],$label)!==false)];
    $archives[]=['slug'=>'autor-persoana-1','title'=>'Articole de Persoana 1','posts'=>array_filter($posts,function($p){$d=doc($p['body']);$meta=xpath($d,'//*[contains(@class,"article-meta")]');return $meta&&stripos($meta->textContent,'de Persoana 1')!==false;})];
    foreach($archives as $archive){
        $d=doc(file_get_contents(ROOT.'/blog.html'));$main=$d->getElementsByTagName('main')->item(0);while($main->firstChild)$main->removeChild($main->firstChild);
        $html='<section class="page-intro"><div class="shell"><div class="eyebrow dark">BEBEGYMAPP · BLOG</div><h1>'.e($archive['title']).'</h1></div></section><section class="section"><div class="shell"><p><a class="text-link" href="blog.html">← Toate articolele</a></p><div class="cards3">';
        foreach($archive['posts'] as $p){$html.='<a class="editorial-card blog-card" href="'.e($p['slug']).'.html">';if($p['cover'])$html.='<img class="blog-cover" src="'.e($p['cover']).'" alt="'.e($p['title']).'" loading="lazy">';$html.='<div class="editorial-body"><h2>'.e($p['title']).'</h2><p>'.e($p['description']).'</p></div></a>';}
        if(!$archive['posts'])$html.='<p>Nu există articole publicate în această selecție.</p>';
        $html.='</div></div></section>';$fragment=doc('<main>'.$html.'</main>')->getElementsByTagName('main')->item(0);foreach(iterator_to_array($fragment->childNodes) as $node)$main->appendChild($d->importNode($node,true));
        $title=$d->getElementsByTagName('title')->item(0);$title->nodeValue='';$title->appendChild($d->createTextNode($archive['title'].' · '.site_settings()['name']));$meta=xpath($d,'//meta[@name="description"]');if($meta)$meta->setAttribute('content',$archive['title'].' — arhiva BebeGymApp.');
        optimize_document($d,$archive['slug']);atomic_write(ROOT.'/'.$archive['slug'].'.html',$d->saveHTML());
    }
}
