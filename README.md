# BebeGymApp

Prototip independent de site pentru un club de fitness, în română. Conține pagini publice HTML, un blog cu 42 de articole de probă și un CMS PHP/SQLite pentru pagini, articole, imagini, utilizatori și backupuri. Toate profilurile, datele de contact, orarele și tarifele sunt fictive. Sigla, avatarele și ilustrațiile demo sunt originale.

## Pornire locală

Deschide `index.html` pentru paginile statice. Pentru administrare folosește PHP 8.3 sau o versiune compatibilă mai nouă, cu PDO SQLite, DOM, mbstring și fileinfo. Extensia zip este necesară pentru backupuri.

Pe Windows poți rula `PORNESTE-ADMIN.cmd`. Alternativ, din directorul proiectului:

```sh
php -S 127.0.0.1:8881 router.php
```

- Site: http://127.0.0.1:8881/
- Administrare: http://127.0.0.1:8881/admin/

La prima accesare, alege **Creează cont** și folosește date fictive. Baza SQLite este creată separat, în directorul vecin `bebegymapp-cms-data`. Poți indica alt director privat cu `BEBEGYMAPP_DATA_DIR`. Nu sunt incluse conturi preconfigurate.

## Structura proiectului

| Locație | Conținut |
| --- | --- |
| `index.html` și celelalte fișiere HTML | Pagina principală, servicii, orar, tarife, echipă fictivă și blog demo |
| `style.css`, `content.css`, `site.js` | Aspectul și interacțiunile site-ului public |
| `images/` | Sigla BebeGymApp, avatare și ilustrații originale |
| `admin/` | Autentificare, editor, publicare, bibliotecă media, roluri și backupuri |
| `tools/blog-catalog.json` | Articolele demo pe care administrarea le importă la prima configurare |
| `tools/test_cms.py` | Teste de integrare cu o bază temporară și o copie temporară a paginilor |

Pentru testele de integrare, instalează pachetele Python `requests` și `beautifulsoup4`, setează `PHP_BIN` la calea executabilului PHP și rulează `python tools/test_cms.py`. Testele verifică autentificarea, validarea formularelor, rolurile, publicarea și backupul.

## Publicare

Poți încărca sursele într-un repository GitHub. GitHub Pages afișează numai partea statică; dashboardul necesită o găzduire care execută PHP și permite scrierea în directoarele site-ului și ale bazei de date. Pentru instalarea la distanță configurează `BEBEGYMAPP_SETUP_TOKEN` cu un secret de minimum 32 de caractere, creează primul administrator și elimină apoi secretul de instalare. Ține baza de date și backupurile în afara directorului public.

Adresa implicită `https://bebegymapp.example.invalid` este fictivă. Dacă publici aplicația, setează adresa HTTPS reală în **Setări și meniuri** sau prin `BEBEGYMAPP_PUBLIC_URL`. Prototipul pornește cu indexarea dezactivată.

Backupurile se găsesc în **Backupuri**. Pentru programare pe server rulează periodic `php admin/backup-cron.php` cu același director privat ca aplicația; scriptul creează o copie când au trecut 48 de ore. Nu urca în repository baze de date, backupuri, loguri, imagini încărcate din administrare sau chei de instalare.
