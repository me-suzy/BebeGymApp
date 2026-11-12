<?php
declare(strict_types=1);
function navigation_groups(string $url): array {
    if($url==='servicii.html')return [
        ['title'=>'Sport','url'=>'sport-2.html','links'=>[['Antrenori','antrenori.html'],['Zona de forță','fitness.html'],['Zona cardio','cardio.html'],['Zona funcțională','zona-functionala.html'],['Escaladă','escalada.html'],['Group Training','antrenamente-de-grup.html'],['Personal Training','antrenamente-personale.html']]],
        ['title'=>'Pool & Spa','url'=>'piscina-spa.html','links'=>[['Cursuri de înot','cursuri-inot.html'],['Spa Therapy','spa-therapy.html'],['Prețuri Spa Therapy','spa-therapy-preturi.html'],['Regulament SPA','recomandari-si-eticheta-spa.html']]],
        ['title'=>'Kids','url'=>'kids.html','links'=>[['Cursuri de înot','inot-copii.html'],['Cursuri de escaladă','escalada-copii.html']]]
    ];
    if($url==='preturi.html')return [['title'=>'Tarife și abonamente','url'=>'preturi.html','links'=>[['Prețuri','preturi.html'],['Abonamente','abonamente.html'],['Prețuri Spa Therapy','spa-therapy-preturi.html']]]];
    return [];
}
function append_navigation_item(DOMDocument $d,DOMNode $nav,array $item,bool $mobile): void {
    $groups=navigation_groups($item['url']);$anchor=$d->createElement('a');$anchor->setAttribute('href',$item['url']);$anchor->appendChild($d->createTextNode($item['label']));
    if(!$groups){$nav->appendChild($anchor);return;}
    $key=($mobile?'mobile-':'desktop-').pathinfo($item['url'],PATHINFO_FILENAME);
    $wrap=$d->createElement('div');$wrap->setAttribute('class','nav-group');$primary=$d->createElement('div');$primary->setAttribute('class','nav-primary');
    $toggle=$d->createElement('button');$toggle->setAttribute('type','button');$toggle->setAttribute('class','submenu-toggle');$toggle->setAttribute('data-submenu',$key);$toggle->setAttribute('aria-controls',$key);$toggle->setAttribute('aria-expanded','false');$toggle->setAttribute('aria-label','Deschide submeniul '.$item['label']);$toggle->appendChild($d->createTextNode($item['label']));$primary->appendChild($toggle);$wrap->appendChild($primary);
    $panel=$d->createElement('div');$panel->setAttribute('class','nav-dropdown');$panel->setAttribute('id',$key);
    foreach($groups as $group){$column=$d->createElement('div');$column->setAttribute('class','dropdown-column');$title=$d->createElement('a');$title->setAttribute('class','dropdown-title');$title->setAttribute('href',$group['url']);$title->appendChild($d->createTextNode($group['title']));$column->appendChild($title);
        foreach($group['links'] as [$label,$url]){$a=$d->createElement('a');$a->setAttribute('href',$url);$a->appendChild($d->createTextNode($label));$column->appendChild($a);}$panel->appendChild($column);
    }
    $wrap->appendChild($panel);$nav->appendChild($wrap);
}
