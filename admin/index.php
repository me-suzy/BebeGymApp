<?php
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
?><!doctype html>
<html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administrare · BebeGymApp</title><link rel="icon" href="../images/simbol.svg"><link rel="stylesheet" href="admin.css"><script src="admin.js" defer></script></head>
<body><div id="app"><p class="loading">Se deschide panoul BebeGymApp…</p></div><div id="toast" role="status" aria-live="polite"></div><dialog id="media-dialog"><div class="dialog-head"><h2>Alege o imagine</h2><div class="actions"><button id="picker-upload">+ Încarcă imagine</button><button id="close-media" class="secondary">Închide</button></div></div><input id="picker-file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden><label>Caută în bibliotecă<input id="media-search" placeholder="Numele imaginii"></label><div id="picker" class="media-grid"></div></dialog></body></html>
