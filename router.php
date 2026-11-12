<?php
// Router for local PHP preview only. Apache uses .htaccess in production.
if(preg_match('~/admin/(?:backup(?:-cron)?|setup-key)\.php(?:\?|$)~',$_SERVER['REQUEST_URI'])){http_response_code(404);exit;}
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/');
if(preg_match('~(?:^|/)(?:\.|tools(?:/|$)|content-source(?:/|$)|admin/(?:core|optimize|blog|navigation)\.php)|\.(?:sqlite|py|json|ps1|md|log)$~i',$path) || strpos($path,'..')!==false) { http_response_code(404); exit; }
if($path==='/admin' || $path==='/admin/') { require __DIR__.'/admin/index.php'; return true; }
if($path==='/') { readfile(__DIR__.'/index.html'); return true; }
return false;
