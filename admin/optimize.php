<?php
declare(strict_types=1);
// Shared by the one-time migration and every CMS publication.
function metadata_tag(DOMDocument $d,string $key,string $value,bool $property=false): void {
    $attr=$property?'property':'name'; $el=xpath($d,'//head/meta[@'.$attr.'="'.$key.'"]');
    if(!$el) { $el=$d->createElement('meta');$el->setAttribute($attr,$key);$d->getElementsByTagName('head')->item(0)->appendChild($el); }
    $el->setAttribute('content',$value);
}
function optimize_document(DOMDocument $d,string $slug,array $page=[]): void {
    $head=$d->getElementsByTagName('head')->item(0); $body=$d->getElementsByTagName('body')->item(0);
    $main=$d->getElementsByTagName('main')->item(0); if(!$head || !$body || !$main) return;
    $mapFile=ROOT.'/tools/legacy-url-map.json';$urlMap=is_file($mapFile)?json_decode(file_get_contents($mapFile),true):[];
    foreach(iterator_to_array($d->getElementsByTagName('a')) as $anchor){$href=rtrim($anchor->getAttribute('href'),'/');if(isset($urlMap[$href]))$anchor->setAttribute('href',$urlMap[$href]);}
    $settings=site_settings();$base=rtrim($settings['site_url']??'https://bebegymapp.example.invalid','/');
    $url=$base.($slug==='index'?'/':'/'.$slug.'.html');
    $title=trim($d->getElementsByTagName('title')->item(0)->textContent);
    $description=trim($page['description']??'');
    $existing=xpath($d,'//meta[@name="description"]');
    if(!$description && $existing) $description=trim($existing->getAttribute('content'));
    if(!$description || strpos($description,'— BebeGymApp Demo')!==false) {
        $paragraph=xpath($d,'//main//article//p[string-length(normalize-space(.))>65] | //main//div[contains(@class,"hero-copy")]/p');
        $description=$paragraph?preg_replace('/\s+/u',' ',trim($paragraph->textContent)):trim(explode('·',$title)[0]).' — '.$settings['name'].' Demo.';
    }
    $description=mb_substr($description,0,170,'UTF-8');
    metadata_tag($d,'description',$description);metadata_tag($d,'theme-color','#083442');
    metadata_tag($d,'robots',!empty($settings['search_indexing'])?'index,follow,max-image-preview:large':'noindex,follow');metadata_tag($d,'referrer','strict-origin-when-cross-origin');
    $canonical=xpath($d,'//head/link[@rel="canonical"]');
    if(!$canonical) {$canonical=$d->createElement('link');$canonical->setAttribute('rel','canonical');$head->appendChild($canonical);}
    $canonical->setAttribute('href',$url);
    $manifestFile=ROOT.'/tools/image-variants.json';
    $variants=is_file($manifestFile)?json_decode(file_get_contents($manifestFile),true):[];
    $first=$main->getElementsByTagName('img')->item(0);$share=$page['cover']??'';
    if(!$share && $first) $share=$first->getAttribute('src');
    if(!$share) $share='images/brand.svg';
    $imageIndex=0;$heading=$main->getElementsByTagName('h1')->item(0);$context=$heading?trim($heading->textContent):trim(explode('·',$title)[0]);
    foreach(iterator_to_array($d->getElementsByTagName('img')) as $img) {
        $src=$img->getAttribute('src'); if(!preg_match('~^images/[a-zA-Z0-9_.%()@,+\-]+$~D',$src)) continue;
        $file=ROOT.'/'.rawurldecode($src); if(!is_file($file)) continue;
        $size=@getimagesize($file);
        if(isset($variants[$src]['width'],$variants[$src]['height'])) $size=[$variants[$src]['width'],$variants[$src]['height']];
        if($size) {$img->setAttribute('width',(string)$size[0]);$img->setAttribute('height',(string)$size[1]);}
        $img->setAttribute('decoding','async');
        $inHeader=false;for($a=$img->parentNode;$a;$a=$a->parentNode) if($a instanceof DOMElement && $a->tagName==='header') $inHeader=true;
        $hero=strpos($img->getAttribute('class'),'hero-photo')!==false;
        $img->setAttribute('loading',($inHeader||($first&&$img->isSameNode($first)))?'eager':'lazy');
        if($hero) $img->setAttribute('fetchpriority','high');else $img->removeAttribute('fetchpriority');
        if(isset($variants[$src]) && $variants[$src]['variants']) {
            $img->setAttribute('srcset',implode(', ',array_map(fn($v)=>$v['url'].' '.$v['width'].'w',$variants[$src]['variants'])));
            $sizes='(max-width: 700px) calc(100vw - 36px), 1120px';
            if($hero) $sizes='(max-width: 700px) calc(100vw - 36px), (max-width: 1350px) 46vw, 620px';
            if(strpos($img->getAttribute('class'),'trainer-photo')!==false) $sizes='(max-width: 700px) calc(100vw - 36px), 520px';
            for($a=$img->parentNode;$a && !$a->isSameNode($main);$a=$a->parentNode) {
                if(!($a instanceof DOMElement)) continue;$class=$a->getAttribute('class');
                if(strpos($class,'media-gallery')!==false) $sizes='(max-width: 520px) calc(100vw - 36px), (max-width: 800px) calc((100vw - 54px)/2), 360px';
                if(strpos($class,'person-portrait')!==false) $sizes='(max-width: 700px) calc((100vw - 46px)/2), 300px';
                if(strpos($class,'dept-visual')!==false) $sizes='(max-width: 700px) 114px, 260px';
            }
            $img->setAttribute('sizes',$sizes);
        }
        if(!$img->hasAttribute('alt')) $img->setAttribute('alt','');
        $insideMain=false;for($a=$img->parentNode;$a;$a=$a->parentNode)if($a->isSameNode($main))$insideMain=true;
        if($insideMain) { $imageIndex++;if(trim($img->getAttribute('alt'))==='BebeGymApp')$img->setAttribute('alt',$context.' — imagine '.$imageIndex); }
    }
    foreach(['og:title'=>$title,'og:description'=>$description,'og:url'=>$url,'og:site_name'=>$settings['name'],'og:type'=>(($page['type']??'page')==='post'?'article':'website'),'og:locale'=>'ro_RO','og:image'=>$base.'/'.ltrim($share,'/')] as $k=>$v) metadata_tag($d,$k,$v,true);
    foreach(['twitter:card'=>'summary_large_image','twitter:title'=>$title,'twitter:description'=>$description,'twitter:image'=>$base.'/'.ltrim($share,'/')] as $k=>$v) metadata_tag($d,$k,$v);
    $old=$d->getElementById('bebegymapp-schema');if($old)$old->parentNode->removeChild($old);
    $node=['@type'=>(($page['type']??'page')==='post'?'Article':'WebPage'),'@id'=>$url.'#page','url'=>$url,'name'=>trim(explode('·',$title)[0]),'description'=>$description,'inLanguage'=>'ro-RO','isPartOf'=>['@id'=>$base.'/#website']];
    if(($page['type']??'page')==='post') {$node['headline']=$page['title'];$node['image']=$base.'/'.ltrim($share,'/');$node['publisher']=['@id'=>$base.'/#organization'];if(!empty($page['updated']))$node['dateModified']=$page['updated'];}
    $schema=['@context'=>'https://schema.org','@graph'=>[
        ['@type'=>'Organization','@id'=>$base.'/#organization','name'=>$settings['name'],'url'=>$base.'/','logo'=>$base.'/images/brand.svg','telephone'=>$settings['phone'],'email'=>$settings['email']],
        ['@type'=>'WebSite','@id'=>$base.'/#website','url'=>$base.'/','name'=>$settings['name'],'publisher'=>['@id'=>$base.'/#organization'],'inLanguage'=>'ro-RO'],$node]];
    $script=$d->createElement('script');$script->setAttribute('id','bebegymapp-schema');$script->setAttribute('type','application/ld+json');$script->appendChild($d->createTextNode(json_encode($schema,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)));$head->appendChild($script);
    $main->setAttribute('id','main');$main->setAttribute('tabindex','-1');
    if(!$d->getElementById('privacy-notice')) {
        $notice=$d->createElement('aside');$notice->setAttribute('class','privacy-notice');$notice->setAttribute('id','privacy-notice');$notice->setAttribute('aria-label','Cookie-uri și confidențialitate');$notice->setAttribute('hidden','');
        $p=$d->createElement('p');$p->appendChild($d->createTextNode('Acest website folosește cookie-uri necesare pentru administrare și păstrează local preferința de închidere a acestui mesaj.'));$notice->appendChild($p);
        $button=$d->createElement('button');$button->setAttribute('type','button');$button->setAttribute('id','dismiss-privacy');$button->appendChild($d->createTextNode('Accept'));$notice->appendChild($button);
        $a=$d->createElement('a');$a->setAttribute('href','politica-de-confidentialitate.html');$a->appendChild($d->createTextNode('Politica de confidențialitate'));$notice->appendChild($a);$body->appendChild($notice);
    }
    if(!xpath($d,'//a[contains(concat(" ",normalize-space(@class)," ")," skip-link ")]')) {
        $skip=$d->createElement('a');$skip->setAttribute('class','skip-link');$skip->setAttribute('href','#main');$skip->appendChild($d->createTextNode('Sari la conținut'));$body->insertBefore($skip,$body->firstChild);
    }
    foreach((new DOMXPath($d))->query('//nav//a[@aria-current]') as $a) $a->removeAttribute('aria-current');
    foreach((new DOMXPath($d))->query('//nav//a[@href="'.$slug.'.html"]') as $a) $a->setAttribute('aria-current','page');
}
function write_sitemap(): void {
    $base=rtrim(site_settings()['site_url']??'https://bebegymapp.example.invalid','/');$xml="<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach(glob(ROOT.'/*.html') as $file) {$slug=basename($file,'.html');$url=$base.($slug==='index'?'/':'/'.$slug.'.html');$xml.='<url><loc>'.e($url).'</loc></url>'."\n";}
    atomic_write(ROOT.'/sitemap.xml',$xml.'</urlset>');
    $robots=ROOT.'/robots.txt';$rules=is_file($robots)?file_get_contents($robots):"User-agent: *\nDisallow: /admin/\nDisallow: /tools/\nDisallow: /content-source/\n";
    $line='Sitemap: '.$base.'/sitemap.xml';$rules=preg_match('/^Sitemap:/mi',$rules)?preg_replace('/^Sitemap:.*$/mi',$line,$rules):rtrim($rules)."\n\n".$line."\n";
    if(empty(site_settings()['search_indexing'])) $rules="User-agent: *\nDisallow: /\n\n".$line."\n";
    elseif(strpos($rules,"Disallow: /\n")!==false) $rules="User-agent: *\nDisallow: /admin/\nDisallow: /tools/\nDisallow: /content-source/\n\n".$line."\n";
    atomic_write($robots,$rules);
}
