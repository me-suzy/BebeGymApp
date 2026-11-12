'use strict';
const $=s=>document.querySelector(s), app=$('#app');
let currentUser=null;
let csrf='', pages=[],settings={},view='dashboard',current=null,dirty=false,editorRange=null,media=[],mediaCallback=null,sourceMode=false;
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const date=v=>new Date(v).toLocaleString('ro-RO',{dateStyle:'medium',timeStyle:'short'});
function toast(text){$('#toast').textContent=text;$('#toast').classList.add('show');setTimeout(()=>$('#toast').classList.remove('show'),5500)}
async function api(action,data,extra=''){
 const form=data instanceof FormData; const r=await fetch('api.php?action='+action+extra,{method:data===undefined?'GET':'POST',headers:data===undefined?{}:form?{'X-CSRF-Token':csrf}:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:data===undefined?undefined:form?data:JSON.stringify(data)});
 const json=await r.json();if(!r.ok){const error=Error(json.error||'Operația nu a reușit.');error.fields=json.fields;throw error;}return json;
}
async function start(){try{const s=await api('state');csrf=s.csrf;if(!s.authenticated)return auth(s.configured,undefined,s);await reload();shell()}catch(e){app.innerHTML='<p class="loading error">'+esc(e.message)+'</p>'}}
function passwordField(name,label,autocomplete='new-password',minimum=12){return `<div class="password-field"><label for="pw-${name}">${label}</label><div class="password-wrap"><input id="pw-${name}" name="${name}" type="password" autocomplete="${autocomplete}" minlength="${minimum}" required><button type="button" class="password-toggle secondary" data-password="pw-${name}" aria-controls="pw-${name}" aria-pressed="false" aria-label="Arată parola">Arată</button></div></div>`}
function bindPasswordToggles(){document.querySelectorAll('[data-password]').forEach(button=>button.onclick=()=>{const input=document.getElementById(button.dataset.password),shown=input.type==='password';input.type=shown?'text':'password';button.textContent=shown?'Ascunde':'Arată';button.setAttribute('aria-pressed',String(shown));button.setAttribute('aria-label',shown?'Ascunde parola':'Arată parola')})}
function authErrors(form,fields={},message=''){
 form.querySelector('#auth-error').textContent=message;
 for(const input of form.querySelectorAll('input')){
  const issue=fields[input.name]||'';
  let hint=form.querySelector('#auth-field-'+input.name);
  if(!hint){hint=document.createElement('p');hint.id='auth-field-'+input.name;hint.className='error auth-field-error';(input.closest('.password-wrap')||input).after(hint);}
  hint.textContent=issue;hint.hidden=!issue;
  if(issue){input.setAttribute('aria-invalid','true');input.setAttribute('aria-describedby',hint.id);}
  else{input.removeAttribute('aria-invalid');input.removeAttribute('aria-describedby');}
 }
 form.querySelector('[aria-invalid="true"]')?.focus();
}
function validateAuth(form,data,create){
 const errors={};
 if(create){
  const username=data.username.trim();
  if(!username)errors.username='Introdu numele de utilizator.';
  else if(!/^[A-Za-z0-9_-]{3,40}$/.test(username))errors.username='Folosește 3–40 de caractere: litere fără diacritice, cifre, cratimă sau underscore (_). Fără spații.';
  if(!data.email.trim())errors.email='Introdu adresa de e-mail.';
  else if(form.elements.email.validity.typeMismatch)errors.email='Introdu o adresă de e-mail validă, de exemplu nume@example.com.';
  if(!data.password)errors.password='Introdu parola.';
  else if([...data.password].length<12)errors.password='Parola trebuie să aibă cel puțin 12 caractere.';
  if(!data.confirmation)errors.confirmation='Confirmă parola.';
  else if(data.password!==data.confirmation)errors.confirmation='Confirmarea nu coincide cu parola.';
  if('setup_code' in data&&!data.setup_code.trim())errors.setup_code='Introdu codul de instalare.';
 }else{
  const identity=data.identity.trim();
  if(!identity)errors.identity='Introdu numele de utilizator sau adresa de e-mail.';
  else if(!/^[A-Za-z0-9_-]{3,40}$/.test(identity)&&!/^\S+@[^\s@]+\.[^\s@]+$/.test(identity))errors.identity='Introdu un nume de utilizator valid sau o adresă de e-mail validă.';
  if(!data.password)errors.password='Introdu parola.';
 }
 return errors;
}
function auth(configured,mode=configured?'login':'create',state={}){
 const create=mode==='create';
 app.innerHTML=`<main class="auth"><img src="../images/brand.svg" alt="BebeGymApp" width="560" height="148" decoding="async"><div class="eyebrow">ADMINISTRARE WEBSITE</div><div class="auth-tabs" role="group" aria-label="Acces cont"><button type="button" class="${!create?'selected':''}" data-auth="login">Login</button><button type="button" class="${create?'selected':''}" data-auth="create">Creează cont</button></div><h1>${create?'Creează contul.':'Bine ai revenit.'}</h1><p class="muted">${create?(configured?'Introdu e-mailul, username-ul și o parolă. Accesul la administrare se aprobă de proprietarul site-ului.':'Configurează primul administrator al site-ului. Alege username-ul, e-mailul și o parolă de minimum 12 caractere.'):'Autentifică-te cu username sau e-mail și parola ta.'}</p><form id="auth-form">${create?'<label>Username<input name="username" autocomplete="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9_-]+" required></label><label>E-mail<input name="email" type="email" autocomplete="email" required></label>':'<label>Username sau e-mail<input name="identity" autocomplete="username" required></label>'}${passwordField('password','Parolă',create?'new-password':'current-password',create?12:1)}${create?passwordField('confirmation','Confirmă parola'):''}${create&&!configured&&state.setup_remote?'<label>Cod de instalare<input name="setup_code" type="password" autocomplete="off" required></label>':''}<p id="auth-error" class="error" role="alert"></p><button type="submit">${create?'Creează contul':'Login'}</button></form><p class="muted" style="margin-top:20px"><a href="../index.html">← Înapoi la site</a></p></main>`;
 document.querySelectorAll('[data-auth]').forEach(button=>button.onclick=()=>auth(configured,button.dataset.auth,state));bindPasswordToggles();
 const form=$('#auth-form');form.noValidate=true;
 form.addEventListener('input',event=>{const input=event.target;if(!input.name)return;const hint=form.querySelector('#auth-field-'+input.name);if(hint){hint.textContent='';hint.hidden=true;}input.removeAttribute('aria-invalid');input.removeAttribute('aria-describedby');form.querySelector('#auth-error').textContent='';});
 form.onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(form));const fields=validateAuth(form,data,create);authErrors(form,fields);if(Object.keys(fields).length)return;const button=form.querySelector('[type="submit"]');button.disabled=true;try{const r=await api(create?(configured?'register':'setup'):'login',data);if(r.pending){auth(true,'login',state);toast(r.message);return}csrf=r.csrf;await reload();shell()}catch(err){authErrors(form,err.fields||{},err.fields?'':err.message);button.disabled=false}};
}
async function reload(){const r=await api('list');pages=r.pages;settings=r.settings;currentUser=r.user}
const names={dashboard:'Privire de ansamblu',pages:'Pagini',posts:'Articole',media:'Bibliotecă media',settings:'Setări și meniuri',account:'Contul meu',backups:'Backupuri'};
function shell(){if(currentUser?.role==='client')view='account';app.innerHTML=`<div class="layout"><aside class="sidebar"><img src="../images/brand-light.svg" alt="BebeGymApp" width="560" height="148" decoding="async"><div class="eyebrow">PANOU DE ADMINISTRARE</div><button class="admin-menu-toggle secondary" id="admin-menu-toggle" aria-expanded="false" aria-controls="admin-nav">Meniu administrare ☰</button><nav id="admin-nav">${Object.entries(names).filter(([id])=>currentUser?.role==='client'?id==='account':!['settings','backups'].includes(id)||currentUser?.role==='admin').map(([id,label])=>`<button data-view="${id}">${label}</button>`).join('')}</nav><div class="bottom"><p>Conținutul tău.<br>Designul BebeGymApp.</p><a href="../index.html" target="_blank" rel="noopener">Deschide site-ul ↗</a><button class="secondary" id="logout">Deconectare</button></div></aside><div class="workspace"><header class="topbar"><strong>BebeGymApp <span> / Administrare</span></strong><a href="../index.html" target="_blank" rel="noopener">Vezi site-ul ↗</a></header><main class="content" id="content"></main></div></div>`;$('#admin-menu-toggle').onclick=()=>{const open=$('.sidebar').classList.toggle('menu-open');$('#admin-menu-toggle').setAttribute('aria-expanded',String(open))};document.querySelectorAll('[data-view]').forEach(b=>b.onclick=()=>navigate(b.dataset.view));$('#logout').onclick=async()=>{if(!(await discard()))return;await api('logout',{});clearAllRecovery();location.reload()};openAdminRoute(readAdminRoute(),true)}
async function discard(){if(!dirty)return true;const yes=await askConfirm('Ai modificări nesalvate. Vrei să părăsești editorul?');if(yes){clearRecovery();dirty=false;}return yes;}
async function navigate(next,force=false,writeRoute=true){if(!force&&!(await discard()))return;dirty=false;current=null;view=allowedAdminView(next);if(writeRoute)setAdminRoute('#/'+view);$('.sidebar').classList.remove('menu-open');$('#admin-menu-toggle').setAttribute('aria-expanded','false');document.querySelectorAll('[data-view]').forEach(b=>b.classList.toggle('active',b.dataset.view===view));({dashboard, pages:()=>listing('page'),posts:()=>listing('post'),media:library,settings:settingsView,account:accountView,backups:backupsView}[view]||dashboard)()}
function heading(title,sub='',buttons=''){return `<div class="page-heading"><div><div class="eyebrow">BEBEGYMAPP / ${esc(names[view]||'EDITOR')}</div><h1>${title}</h1><p class="muted">${sub}</p></div><div class="actions">${buttons}</div></div>`}
function dashboard(){const ps=pages.filter(p=>p.type==='page'),posts=pages.filter(p=>p.type==='post'&&p.status!=='trash');$('#content').innerHTML=heading('Totul începe de aici.','Administrează site-ul fără să modifici fișierele HTML.')+`<div class="cards"><div class="card"><strong>${ps.length}</strong><span>Pagini în site</span></div><div class="card"><strong>${posts.length}</strong><span>Articole</span></div><div class="card"><strong>${pages.filter(p=>p.status==='draft').length}</strong><span>Ciorne în lucru</span></div></div><section class="welcome"><div class="eyebrow">CONȚINUT NOU, ACELAȘI DESIGN</div><h2>O poveste nouă pentru comunitate.</h2><p>Scrie un articol, adaugă fotografii și publică-l pe blog. Paginile existente se editează direct în aspectul lor actual.</p><button id="new-post">Scrie un articol ↗</button></section><div class="panel"><h2>Modificate recent</h2>${pages.slice(0,6).map(p=>`<p><button class="text-button" data-edit="${p.slug}">${esc(p.title)}</button> <small class="muted">· ${date(p.updated)}</small></p>`).join('')}</div>`;$('#new-post').onclick=()=>newPage('post');bindEdits()}
function bindEdits(){document.querySelectorAll('[data-edit]').forEach(b=>b.onclick=()=>edit(b.dataset.edit))}
function listing(type){$('#content').innerHTML=heading(type==='post'?'Articolele tale.':'Paginile site-ului.',type==='post'?'Ciornele rămân private până când apeși Publică.':'Selectează o pagină pentru a-i edita textele și imaginile.',`<button id="add-new">+ ${type==='post'?'Articol nou':'Pagină nouă'}</button>`)+`<div class="filters"><input id="search" type="search" placeholder="Caută după titlu…" aria-label="Caută după titlu"><select id="status" aria-label="Stare"><option value="">Toate stările</option><option value="published">Publicate</option><option value="draft">Ciorne</option><option value="trash">Coș de gunoi</option></select></div><div class="table-wrap" id="page-table"></div>`;$('#add-new').onclick=()=>newPage(type);$('#search').oninput=()=>rows(type);$('#status').onchange=()=>rows(type);rows(type)}
function rows(type){const q=$('#search').value.toLowerCase(),status=$('#status').value;const selected=pages.filter(p=>p.type===type&&p.title.toLowerCase().includes(q)&&(!status||p.status===status));$('#page-table').innerHTML=`<table><thead><tr><th>Titlu</th><th>Stare</th><th>Ultima modificare</th><th>Acțiuni</th></tr></thead><tbody>${selected.map(p=>`<tr><td><strong>${esc(p.title)}</strong><small>${esc(p.slug)}.html</small></td><td data-label="Stare"><span class="badge ${p.status}">${({published:'Publicat',draft:'Ciornă',trash:'În coș'})[p.status]}</span></td><td data-label="Modificat">${date(p.updated)}</td><td data-label="Acțiuni"><div class="actions"><button class="secondary" data-edit="${p.slug}">${p.status==='trash'?'Restaurează / editează':'Editează'}</button>${p.status==='published'?`<a href="../${p.slug}.html" target="_blank" rel="noopener">Vezi ↗</a>`:''}</div></td></tr>`).join('')}</tbody></table>${selected.length?'':'<p class="empty">Nu există rezultate.</p>'}`;bindEdits()}
async function newPage(type){if(!(await discard()))return;editObject({slug:'',title:'',type,status:'draft',body:'',description:'',cover:'',category:'',version:0})}
async function edit(slug){if(!(await discard()))return;try{editObject(await api('page',undefined,'&slug='+encodeURIComponent(slug)))}catch(e){toast(e.message)}}
function template(title){return `<section class="page-intro"><div class="shell"><div class="eyebrow dark">BebeGymApp · DEMO</div><h1 data-placeholder="TITLUL">${esc(title||'')}</h1></div></section><section class="section"><div class="shell content-shell"><article class="real-content"><p data-placeholder="Scrie aici conținutul tău."></p></article></div></section>`}
function editObject(p){current=p;view=p.type==='post'?'posts':'pages';setAdminRoute('#/'+view+(p.version?'/edit/'+encodeURIComponent(p.slug):'/new'));document.querySelectorAll('[data-view]').forEach(b=>b.classList.toggle('active',b.dataset.view===view));dirty=!!p._recovered;sourceMode=false;editorRange=null;$('#content').innerHTML=heading(p.version?'Editează conținutul.':p.type==='post'?'Un articol nou.':'O pagină nouă.','Modifică direct textul. Pune cursorul unde vrei să inserezi un bloc sau o imagine.',`<button class="secondary" id="back">Înapoi</button><button class="secondary" id="save-draft">Salvează ciorna</button><button id="publish">Publică${p.version?' modificările':''} ↗</button>${publishedPageButton(p)}`)+`<div class="editor-layout"><div><div class="toolbar" aria-label="Formatare"><button class="secondary" data-cmd="bold"><b>B</b></button><button class="secondary" data-cmd="italic"><i>I</i></button><button class="secondary" data-block="p">Paragraf</button><button class="secondary" data-block="h2">Titlu H2</button><button class="secondary" data-block="h3">Subtitlu H3</button><button class="secondary" data-cmd="insertUnorderedList">Listă</button><button class="secondary" id="insert-text">+ Text</button><button class="secondary" id="insert-image">+ Imagine</button><button class="secondary" id="insert-link">Link</button><button class="secondary" id="replace-image">Înlocuiește imaginea</button><button class="secondary" id="undo" title="Undo (Ctrl+Z)">↶ Undo</button><button class="secondary" id="redo" title="Redo (Ctrl+Y)">↷ Redo</button><button class="secondary" data-cmd="underline">Subliniat</button><button class="secondary" data-cmd="insertOrderedList">Listă numerotată</button><button class="secondary" data-cmd="justifyLeft">Stânga</button><button class="secondary" data-cmd="justifyCenter">Centru</button><button class="secondary" data-cmd="justifyRight">Dreapta</button><button class="secondary" data-cmd="justifyFull">Justify</button><button class="secondary" data-cmd="removeFormat">Șterge formatarea</button><button class="secondary" id="source-toggle">HTML</button><select id="writing-style" aria-label="Styles — stil de scriere"><option value="">Styles</option>${writingStyles.map((style,i)=>`<option value="${i}">${esc(style.label)}</option>`).join('')}</select></div><iframe class="editor-frame" id="editor" title="Editor vizual al paginii" sandbox="allow-same-origin"></iframe><textarea class="source" id="source" aria-label="Cod HTML" hidden></textarea><p class="editor-hint" id="save-state">${p.version?'Ultima salvare: '+date(p.updated):'Document nou, încă nesalvat.'} · Imaginile existente se înlocuiesc selectându-le.</p></div><aside><div class="panel block-settings"><h2>Aspectul blocului</h2><p class="muted">Selectează textul sau pune cursorul în blocul de modificat.</p><label>Culoare text<input type="color" id="text-color" value="#083442"></label><label>Mărime font<select id="font-size"><option value="">Alege…</option><option value="14px">S — 14 px</option><option value="18px">M — 18 px</option><option value="24px">L — 24 px</option><option value="32px">XL — 32 px</option></select></label><label>Fundal bloc<input type="color" id="block-color" value="#ffffff"></label><details><summary>Gradient fundal</summary><label>Prima culoare<input type="color" id="gradient-start" value="#083442"></label><label>A doua culoare<input type="color" id="gradient-end" value="#006cb5"></label><label>Direcție<select id="gradient-angle"><option value="90">Orizontal</option><option value="180">Vertical</option><option value="135">Diagonal</option></select></label><button class="secondary" id="apply-gradient">Aplică gradient</button></details><button class="secondary" id="clear-background">Elimină fundalul</button><details><summary>Atribute și opțiuni avansate</summary><label>Ancoră HTML (ID)<input id="block-id" placeholder="exemplu-sectiune"></label><label>Clase CSS suplimentare<input id="block-class" placeholder="clasa-mea"></label><button class="secondary" id="apply-attributes">Aplică atributele</button></details></div><div class="panel"><h2>Detaliile paginii</h2><label>Titlu<input id="title" value="${esc(p.title)}" maxlength="200" required></label><label>Adresă (fără .html)<input id="slug" value="${esc(p.slug)}" ${p.version?'readonly':''} pattern="[a-z0-9-]+" placeholder="exemplu-articol"></label><label>Descriere scurtă / SEO<textarea id="description">${esc(p.description)}</textarea></label>${p.type==='post'?`<label>Categorie<input id="category" value="${esc(p.category)}" placeholder="Mișcare, comunitate…"></label><label>Imagine principală<input id="cover" value="${esc(p.cover)}" readonly></label><button class="secondary" id="choose-cover">Alege imaginea</button>`:''}<p class="note" style="margin-top:18px">Salvarea unei ciorne nu schimbă versiunea publică. Publicarea actualizează fișierul HTML${p.type==='post'?' și lista de pe blog':''}.</p></div>${p.version?`<div class="panel" style="margin-top:18px"><h2>Istoric de versiuni</h2><button class="secondary" id="history">Vezi versiunile</button><div id="history-list"></div>${p.type==='post'?'<hr><button class="danger" id="trash">Mută articolul în coș</button>':''}</div>`:''}</aside></div>`;
 loadEditor(p.body||template(p.title));$('#back').onclick=()=>navigate(p.type==='post'?'posts':'pages');$('#save-draft').onclick=()=>save('draft');$('#publish').onclick=()=>save('published');
 let manualTitle=!!p._manualTitle,manualSlug=!!p.version||!!p._manualSlug;
 for(const id of ['title','slug','description','category'])if($('#'+id))$('#'+id).oninput=()=>{dirty=true;if(id==='title'){manualTitle=true;current._manualTitle=true;}if(id==='slug'){manualSlug=true;current._manualSlug=true;}};
 current.syncHeading=text=>{if(!manualTitle)$('#title').value=text;if(!manualSlug)$('#slug').value=slugify(text);};
 bindBlockControls();$('#writing-style').onchange=event=>{if(event.target.value!=='')applyWritingStyle(Number(event.target.value));event.target.value='';};
 document.querySelectorAll('[data-cmd]').forEach(b=>b.onmousedown=e=>{e.preventDefault();command(b.dataset.cmd)});document.querySelectorAll('[data-block]').forEach(b=>b.onmousedown=e=>{e.preventDefault();command('formatBlock',b.dataset.block)});
 $('#insert-text').onclick=()=>insert('<p data-placeholder="Scrie aici conținutul tău."><br></p>');$('#insert-image').onclick=()=>pick(url=>insertImageAtCursor(url));$('#insert-link').onclick=async()=>{const url=await askText('Adresa linkului (https://… sau nume-pagina.html):');if(url&&safeLink(url))command('createLink',url);else if(url)toast('Adresa linkului nu este validă.')};
 $('#replace-image').onclick=()=>{const selected=$('#editor').contentDocument.querySelector('[data-cms-selected]');if(!selected)return toast('Selectează mai întâi o imagine în editor.');pick(async url=>{const alt=await askText('Descrierea imaginii:',selected.alt);if(alt===null)return;selected.src=url;selected.alt=alt;dirty=true})};$('#undo').onclick=()=>editorUndo(-1);$('#redo').onclick=()=>editorUndo(1);$('#source-toggle').onclick=toggleSource;
 if($('#choose-cover'))$('#choose-cover').onclick=()=>pick(url=>{$('#cover').value=url;dirty=true});if($('#history'))$('#history').onclick=showRevisions;if($('#trash'))$('#trash').onclick=trash;
}
function slugify(s){return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,100)}
function safeLink(s){return !/[\x00-\x20\\]/.test(s)&&(/^(https?:\/\/|mailto:|tel:|#)/i.test(s)||/^[a-z0-9_.-]+(?:\.html)?(?:#[a-z0-9_-]+)?$/i.test(s))}
function loadEditor(body){const frame=$('#editor');frame.dataset.ready='';frame.onload=()=>{const d=frame.contentDocument,main=d.querySelector('main');main.contentEditable='false';main.spellcheck=true;frame.dataset.ready='1';
main.querySelectorAll('h1,p').forEach(el=>{if(['Titlul paginii','Scrie aici conținutul tău…','Scrie textul aici…'].includes(el.textContent.trim())){el.dataset.placeholder=el.tagName==='H1'?'TITLUL':'Scrie aici conținutul tău.';el.textContent='';}});
prepareWritingAreas(main);initEditorHistory(main);
main.addEventListener('beforeinput',event=>{if(event.inputType==='historyUndo'||event.inputType==='historyRedo'){event.preventDefault();editorUndo(event.inputType==='historyUndo'?-1:1);}});
main.addEventListener('keydown',event=>{if((event.ctrlKey||event.metaKey)&&['z','y'].includes(event.key.toLowerCase())){event.preventDefault();editorUndo(event.key.toLowerCase()==='y'||event.shiftKey?1:-1);}});
d.addEventListener('keydown',event=>{if(['Delete','Backspace'].includes(event.key)&&!event.ctrlKey&&!event.metaKey&&!event.altKey&&deleteSelectedImage()){event.preventDefault();event.stopPropagation();}});

main.addEventListener('click',event=>{let el=event.target.closest('[data-placeholder]');if(!el){const article=event.target.closest('.real-content');if(article&&!article.textContent.trim())el=article.querySelector('[data-placeholder]');}if(el&&!el.textContent.trim()){main.querySelectorAll('.cms-placeholder-active').forEach(node=>node.classList.remove('cms-placeholder-active'));el.classList.add('cms-placeholder-active');el.innerHTML='<br>';const range=d.createRange();range.setStart(el,0);range.collapse(true);const selection=d.getSelection();selection.removeAllRanges();selection.addRange(range);editorRange=range.cloneRange();}});
main.addEventListener('focusout',event=>{if(!main.contains(event.relatedTarget))main.querySelectorAll('.cms-placeholder-active').forEach(el=>el.classList.remove('cms-placeholder-active'));});
main.addEventListener('input',event=>{const content=event.target.closest('.real-content');if(content)content.querySelectorAll('[data-placeholder]').forEach(el=>el.removeAttribute('data-placeholder'));refreshEditorPlaceholders(main);const h=main.querySelector('h1');if(h&&h.contains(event.target)||event.target===h)current.syncHeading?.(h.textContent.trim());else if(h&&d.getSelection()?.anchorNode&&h.contains(d.getSelection().anchorNode))current.syncHeading?.(h.textContent.trim());dirty=true;$('#save-state').textContent='Modificări nesalvate.'});d.addEventListener('selectionchange',()=>{const sel=d.getSelection();if(sel.rangeCount&&main.contains(sel.anchorNode))editorRange=sel.getRangeAt(0).cloneRange()});main.addEventListener('click',e=>{const a=e.target.closest('a');if(a)e.preventDefault();d.querySelectorAll('[data-cms-selected]').forEach(el=>el.removeAttribute('data-cms-selected'));if(e.target.tagName==='IMG'){e.target.setAttribute('data-cms-selected','true');const host=e.target.closest('[contenteditable="true"]')||main;if(host===main)main.tabIndex=-1;host.focus();const range=d.createRange();range.selectNode(e.target);const selection=d.getSelection();selection.removeAllRanges();selection.addRange(range);editorRange=range.cloneRange();}});main.addEventListener('paste',e=>{e.preventDefault();d.execCommand('insertText',false,e.clipboardData.getData('text/plain'))});};frame.srcdoc=`<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src 'self'; media-src 'self'; style-src 'self' 'unsafe-inline'; base-uri 'self'"><base href="${esc(new URL('../',location.href).href)}"><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="content.css"><style>body{margin:0}main{min-height:600px;outline:none}[contenteditable]:focus{outline:none}.real-content{min-height:260px;cursor:text}.real-content p{min-height:1.8em}.real-content:focus{outline:none}img[data-cms-selected]{outline:5px solid #f68e34;outline-offset:3px}a{cursor:text}[data-placeholder][data-cms-empty="true"]::before{content:attr(data-placeholder);opacity:.6;pointer-events:none}[data-placeholder].cms-placeholder-active::before{content:none}[data-placeholder]{min-height:1.2em}</style></head><body><main>${body}</main></body></html>`}
function restoreRange(){const d=$('#editor').contentDocument,main=d.querySelector('main');main.focus();const sel=d.getSelection();if(editorRange&&main.contains(editorRange.startContainer)){sel.removeAllRanges();sel.addRange(editorRange)}else{const r=d.createRange();const content=main.querySelector('.real-content');const target=content?(content.lastElementChild||content):(main.querySelector('[contenteditable="true"]')||main);target.focus();r.selectNodeContents(target);r.collapse(false);sel.removeAllRanges();sel.addRange(r)}}
function command(cmd,value=null){if(sourceMode)return toast('Revino la editorul vizual folosind butonul HTML.');commitEditorHistory();restoreRange();$('#editor').contentDocument.execCommand(cmd,false,value);dirty=true;commitEditorHistory()}
function insert(markup){command('insertHTML',markup)}
function getBody(){if(sourceMode)return $('#source').value;const clone=$('#editor').contentDocument.querySelector('main').cloneNode(true);clone.querySelectorAll('[contenteditable]').forEach(el=>el.removeAttribute('contenteditable'));clone.querySelectorAll('[data-cms-selected]').forEach(el=>el.removeAttribute('data-cms-selected'));clone.querySelectorAll('[data-placeholder]').forEach(el=>{el.removeAttribute('data-placeholder');el.removeAttribute('data-cms-empty');el.classList.remove('cms-placeholder-active');if(!el.className)el.removeAttribute('class');});return clone.innerHTML}
function toggleSource(){if(!sourceMode){$('#source').value=getBody();$('#source').hidden=false;$('#editor').hidden=true;sourceMode=true;$('#source').oninput=()=>dirty=true}else{const body=$('#source').value;sourceMode=false;$('#source').hidden=true;$('#editor').hidden=false;loadEditor(body)}}
async function save(status){const buttons=[$('#publish'),$('#save-draft')];buttons.forEach(b=>b.disabled=true);try{const p={...current,title:$('#title').value,slug:$('#slug').value,description:$('#description').value,category:$('#category')?.value||'',cover:$('#cover')?.value||'',body:getBody(),status};const saved=await api('save',p);clearRecovery();dirty=false;await reload();editObject(saved);toast(status==='published'?'Publicat. Modificările sunt vizibile pe site.':'Ciorna a fost salvată.')}catch(e){toast(e.message);buttons.forEach(b=>b.disabled=false)}}
async function showRevisions(){try{const list=await api('revisions',undefined,'&slug='+current.slug);$('#history-list').innerHTML=list.length?list.map(r=>`<p style="margin-top:15px"><button class="text-button" data-revision="${r.id}">${date(r.created)}</button></p>`).join(''):'<p class="muted" style="margin-top:15px">Istoricul apare după prima modificare salvată.</p>';document.querySelectorAll('[data-revision]').forEach(b=>b.onclick=async()=>{if(!(await discard()))return;try{const r=await api('revision',undefined,'&id='+b.dataset.revision);sourceMode=false;$('#source').hidden=true;$('#editor').hidden=false;loadEditor(r.body);$('#title').value=r.title;dirty=true;toast('Versiunea a fost încărcată în editor. Salvează sau publică pentru a o aplica.')}catch(e){toast(e.message)}})}catch(e){toast(e.message)}}
async function trash(){if(!(await askConfirm('Retragi articolul de pe site și îl muți în coș? Conținutul rămâne recuperabil.')))return;try{await api('trash',{slug:current.slug});dirty=false;await reload();navigate('posts');toast('Articolul a fost mutat în coș.')}catch(e){toast(e.message)}}
async function fetchMedia(){media=await api('media');return media}
function mediaCards(items){return items.map(m=>`<button class="media-item" data-media="${esc(m.url)}"><img src="../${esc(m.thumbnail||m.url)}" alt="${esc(m.name)}" loading="lazy" decoding="async" width="320" height="240"><span>${esc(m.name)}</span></button>`).join('')}
async function pick(callback){try{mediaCallback=callback;await fetchMedia();$('#media-search').value='';renderPicker();$('#media-dialog').showModal()}catch(e){toast(e.message)}}
function renderPicker(){const q=$('#media-search').value.toLowerCase();$('#picker').innerHTML=mediaCards(media.filter(m=>m.name.toLowerCase().includes(q)));$('#picker').querySelectorAll('[data-media]').forEach(b=>b.onclick=()=>{$('#media-dialog').close();mediaCallback(b.dataset.media)})}
$('#close-media').onclick=()=>$('#media-dialog').close();$('#media-search').oninput=renderPicker;
async function library(){try{await fetchMedia();$('#content').innerHTML=heading('Fotografiile clubului.',`${media.length} imagini disponibile. Formate acceptate: JPG, PNG, WEBP, GIF. Maximum 8 MB.`,`<button id="upload-trigger">+ Încarcă imagine</button><input id="upload-file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden>`)+`<div class="filters"><input id="library-search" type="search" placeholder="Caută după numele imaginii…" aria-label="Caută imagini"></div><div class="media-grid" id="library-grid"></div>`;const render=()=>{$('#library-grid').innerHTML=mediaCards(media.filter(m=>m.name.toLowerCase().includes($('#library-search').value.toLowerCase())));$('#library-grid').querySelectorAll('[data-media]').forEach(b=>b.onclick=()=>{navigator.clipboard?.writeText(b.dataset.media).then(()=>toast('Adresa imaginii a fost copiată.')).catch(()=>toast(b.dataset.media))})};render();$('#library-search').oninput=render;$('#upload-trigger').onclick=()=>$('#upload-file').click();$('#upload-file').onchange=async()=>{const f=$('#upload-file').files[0];if(!f)return;const form=new FormData();form.append('file',f);$('#upload-trigger').disabled=true;try{await api('upload',form);await library();toast('Imaginea a fost încărcată. O poți insera din editor.')}catch(e){toast(e.message);$('#upload-trigger').disabled=false}}}catch(e){toast(e.message)}}
function settingsView(){const s=settings;$('#content').innerHTML=heading('Setările site-ului.','Meniul și datele de contact se aplică pe toate paginile publicate.')+`<form id="settings-form"><div class="settings-grid"><section class="panel"><h2>Identitate și contact</h2><button type="button" class="secondary" id="repair-permissions">Repară accesul paginilor publice</button><p class="muted">Corectează permisiunile paginilor care afișează eroarea 403.</p><label class="checkbox-label"><input type="checkbox" name="search_indexing" value="1" ${s.search_indexing?'checked':''}> Permite indexarea în motoarele de căutare</label><p class="muted">Păstrează indexarea oprită pentru prototip.</p><label>Adresa publică a site-ului (SEO)<input name="site_url" type="url" value="${esc(s.site_url||'https://bebegymapp.example.invalid')}" required></label><label>Numele site-ului<input name="name" value="${esc(s.name)}" required></label><label>Telefon<input name="phone" value="${esc(s.phone)}"></label><label>E-mail<input name="email" type="email" value="${esc(s.email)}" required></label><label>Adresă<input name="address" value="${esc(s.address)}" required></label></section><section class="panel"><h2>Meniul principal</h2><p class="muted">Ordinea rândurilor este ordinea din meniu. Poți adăuga pagini noi folosind adresa lor .html.</p><div id="menu-rows"></div><button type="button" class="secondary" id="menu-add">+ Adaugă link</button></section></div><button style="margin-top:25px">Salvează setările</button></form>`;$('#repair-permissions').onclick=async()=>{const button=$('#repair-permissions');button.disabled=true;try{const result=await api('repair-permissions',{});toast('Acces reparat pentru '+result.files+' fișiere.');}catch(error){toast(error.message);}finally{button.disabled=false;}};s.menu.forEach(menuRow);$('#menu-add').onclick=()=>menuRow({label:'',url:''});$('#settings-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));data.menu=[...document.querySelectorAll('.menu-row')].map(row=>({label:row.querySelector('[data-label]').value,url:row.querySelector('[data-url]').value}));try{await api('settings',data);await reload();toast('Setările și meniul au fost actualizate.')}catch(err){toast(err.message)}}}
function menuRow(item){const row=document.createElement('div');row.className='menu-row';row.innerHTML=`<input data-label value="${esc(item.label)}" placeholder="Denumire" aria-label="Denumirea linkului" required><input data-url value="${esc(item.url)}" placeholder="pagina.html" aria-label="Adresa linkului" required><button class="danger" type="button" aria-label="Elimină linkul">×</button>`;row.querySelector('button').onclick=()=>row.remove();$('#menu-rows').append(row)}
async function accountView(){
 $('#content').innerHTML=heading('Contul meu.','Datele de autentificare și accesul la administrare.')+`<div class="settings-grid"><div class="panel"><h2>Datele contului</h2><p><strong>Username:</strong> ${esc(currentUser?.username)}</p><p><strong>E-mail:</strong> ${esc(currentUser?.email)}</p><p><strong>Rol:</strong> ${({admin:'Administrator',editor:'Editor',client:'Client'})[currentUser?.role]||'Fără acces'}</p></div><form id="password-form" class="panel"><h2>Schimbă parola</h2>${passwordField('current','Parola actuală','current-password',1)}${passwordField('password','Parola nouă')}${passwordField('confirmation','Confirmă parola nouă')}<button>Actualizează parola</button></form></div>${currentUser?.role==='admin'?'<div class="panel" style="margin-top:22px"><h2>Cereri de acces</h2><p class="muted">Conturile noi pot edita site-ul numai după aprobarea ta.</p><div id="pending-users"></div></div>':''}`;
 if(currentUser?.role==='admin')await userManagementView();bindPasswordToggles();$('#password-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));if(data.password!==data.confirmation)return toast('Parolele nu coincid.');try{await api('password',data);e.target.reset();toast('Parola a fost actualizată.')}catch(err){toast(err.message)}};
 if(currentUser?.role==='admin')try{const users=await api('users'),pending=users.filter(u=>u.status==='pending');$('#pending-users').innerHTML=pending.length?pending.map(u=>`<div class="access-request"><div><strong>${esc(u.username)}</strong><br>${esc(u.email)}</div><div class="actions"><button data-approve="${u.id}">Aprobă accesul</button><button class="danger" data-reject="${u.id}">Respinge</button></div></div>`).join(''):'<p class="muted">Nu există cereri în așteptare.</p>';document.querySelectorAll('[data-approve],[data-reject]').forEach(b=>b.onclick=async()=>{try{await api('approve-user',{id:Number(b.dataset.approve||b.dataset.reject),approve:!!b.dataset.approve});await accountView();toast('Cererea a fost actualizată.')}catch(e){toast(e.message)}})}catch(e){toast(e.message)}
}
window.addEventListener('beforeunload',e=>{persistRecovery();if(dirty){e.preventDefault();e.returnValue=''}});

$('#picker-upload').onclick=()=>$('#picker-file').click();
$('#picker-file').onchange=async()=>{const file=$('#picker-file').files[0];if(!file)return;const form=new FormData();form.append('file',file);$('#picker-upload').disabled=true;try{const uploaded=await api('upload',form);$('#media-dialog').close();if(mediaCallback)await mediaCallback(uploaded.url);toast('Imagine încărcată și adăugată.')}catch(e){toast(e.message)}finally{$('#picker-upload').disabled=false;$('#picker-file').value=''}};

function localDialog(message,value,isConfirm){return new Promise(resolve=>{const d=document.createElement('dialog');d.innerHTML=`<form><h2>${esc(message)}</h2>${isConfirm?'':`<label>Valoare<input value="${esc(value)}" autofocus></label>`}<div class="actions"><button type="button" class="secondary" data-cancel>Anulează</button><button type="submit">${isConfirm?'Continuă':'Aplică'}</button></div></form>`;const finish=result=>{d.close();d.remove();resolve(result)};d.querySelector('[data-cancel]').onclick=()=>finish(isConfirm?false:null);d.oncancel=e=>{e.preventDefault();finish(isConfirm?false:null)};d.querySelector('form').onsubmit=e=>{e.preventDefault();finish(isConfirm?true:d.querySelector('input').value)};document.body.append(d);d.showModal()})}
function askText(message,value=''){return localDialog(message,value,false)}
function askConfirm(message){return localDialog(message,'',true)}

function editorBlock(){
 commitEditorHistory();
 if(sourceMode){toast('Revino la editorul vizual.');return null;}
 restoreRange();const d=$('#editor').contentDocument,sel=d.getSelection(),node=sel.anchorNode;
 const el=node?.nodeType===1?node:node?.parentElement;
 return el?.closest('p,h1,h2,h3,h4,li,blockquote,figcaption,td,th')||el?.closest('.real-content');
}
function styleText(property,value){
 commitEditorHistory();
 if(sourceMode)return toast('Revino la editorul vizual.');
 restoreRange();const d=$('#editor').contentDocument,sel=d.getSelection();
 if(sel.isCollapsed){const block=editorBlock();if(block)block.style.setProperty(property,value);}
 else if(property==='color'){d.execCommand('styleWithCSS',false,true);d.execCommand('foreColor',false,value);}
 else {const range=sel.getRangeAt(0),span=d.createElement('span');span.style.setProperty(property,value);span.append(range.extractContents());range.insertNode(span);range.selectNodeContents(span);sel.removeAllRanges();sel.addRange(range);editorRange=range.cloneRange();}
 dirty=true;$('#save-state').textContent='Modificări nesalvate.';
}
function bindBlockControls(){
 $('#text-color').onchange=e=>styleText('color',e.target.value);
 $('#font-size').onchange=e=>{if(e.target.value)styleText('font-size',e.target.value);};
 $('#block-color').onchange=e=>{const b=editorBlock();if(b){b.style.backgroundImage='none';b.style.backgroundColor=e.target.value;dirty=true;}};
 $('#apply-gradient').onclick=()=>{const b=editorBlock();if(b){b.style.backgroundImage=`linear-gradient(${$('#gradient-angle').value}deg, ${$('#gradient-start').value}, ${$('#gradient-end').value})`;dirty=true;}};
 $('#clear-background').onclick=()=>{const b=editorBlock();if(b){b.style.removeProperty('background-image');b.style.removeProperty('background-color');dirty=true;}};
 $('#apply-attributes').onclick=()=>{const b=editorBlock();if(!b)return;const id=$('#block-id').value.trim(),classes=$('#block-class').value.trim();if(id&&!/^[A-Za-z][\w-]*$/.test(id))return toast('Ancora trebuie să înceapă cu o literă și să conțină doar litere, cifre, _ sau -.');if(classes&&!/^[A-Za-z0-9_ -]+$/.test(classes))return toast('Clase CSS invalide.');if(id)b.id=id;else b.removeAttribute('id');b.className=classes;dirty=true;};
}

let editorHistory=[],editorHistoryIndex=-1,editorHistoryTimer=null,editorHistoryObserver=null;
function historySnapshot(){const main=$('#editor')?.contentDocument?.querySelector('main');if(!main)return null;const clone=main.cloneNode(true);clone.querySelectorAll('.cms-placeholder-active').forEach(el=>{el.classList.remove('cms-placeholder-active');if(!el.className)el.removeAttribute('class');});clone.querySelectorAll('[data-cms-selected]').forEach(el=>el.removeAttribute('data-cms-selected'));return {html:clone.innerHTML,title:$('#title').value,slug:$('#slug').value};}
function commitEditorHistory(){clearTimeout(editorHistoryTimer);const state=historySnapshot();if(!state)return;if(editorHistoryIndex>=0&&JSON.stringify(editorHistory[editorHistoryIndex])===JSON.stringify(state))return;editorHistory.splice(editorHistoryIndex+1);editorHistory.push(state);if(editorHistory.length>150)editorHistory.shift();editorHistoryIndex=editorHistory.length-1;updateHistoryButtons();}
function updateHistoryButtons(){if($('#undo'))$('#undo').disabled=editorHistoryIndex<=0;if($('#redo'))$('#redo').disabled=editorHistoryIndex>=editorHistory.length-1;}
function initEditorHistory(main){clearTimeout(editorHistoryTimer);editorHistoryObserver?.disconnect();editorHistory=[];editorHistoryIndex=-1;commitEditorHistory();editorHistoryObserver=new MutationObserver(()=>{clearTimeout(editorHistoryTimer);editorHistoryTimer=setTimeout(commitEditorHistory,350);});editorHistoryObserver.observe(main,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['style','src','alt','id','data-placeholder']});}
function editorUndo(direction){
 if(sourceMode)return toast('Revino la editorul vizual pentru Undo / Redo.');
 commitEditorHistory();const next=editorHistoryIndex+direction;if(next<0||next>=editorHistory.length)return;
 const main=$('#editor').contentDocument.querySelector('main');editorHistoryObserver.disconnect();editorHistoryIndex=next;const state=editorHistory[next];main.innerHTML=state.html;prepareWritingAreas(main);$('#title').value=state.title;$('#slug').value=state.slug;editorRange=null;restoreRange();editorHistoryObserver.observe(main,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['style','src','alt','id','data-placeholder']});dirty=true;$('#save-state').textContent='Modificări nesalvate.';updateHistoryButtons();
}
function insertImageAtCursor(url){
 if(sourceMode)return toast('Revino la editorul vizual.');
 commitEditorHistory();restoreRange();const d=$('#editor').contentDocument,selection=d.getSelection(),range=selection.getRangeAt(0),main=d.querySelector('main');
 const node=range.startContainer.nodeType===1?range.startContainer:range.startContainer.parentElement;
 const block=node.closest('p,h1,h2,h3,h4,li,blockquote,figure');
 const figure=d.createElement('figure'),image=d.createElement('img');image.src=url;image.alt='';image.loading='lazy';figure.append(image);
 if(block&&main.contains(block))block.after(figure);else{range.collapse(false);range.insertNode(figure);}
 const paragraph=d.createElement('p');paragraph.append(d.createElement('br'));figure.after(paragraph);const cursor=d.createRange();cursor.setStart(paragraph,0);cursor.collapse(true);selection.removeAllRanges();selection.addRange(cursor);editorRange=cursor.cloneRange();dirty=true;commitEditorHistory();image.scrollIntoView({block:'nearest'});
}

const roleLabels={admin:'Administrator — acces complet',editor:'Editor — conținut și imagini',client:'Client — numai propriul cont'};
function roleOptions(selected){return Object.entries(roleLabels).map(([value,label])=>`<option value="${value}" ${selected===value?'selected':''}>${label}</option>`).join('');}
async function userManagementView(){
 const area=document.createElement('section');area.className='panel user-management';area.innerHTML=`<h2>Utilizatori și roluri</h2><p class="muted">Numai administratorii pot crea conturi, atribui roluri și gestiona backupurile sau setările.</p><form id="create-user-form"><div class="settings-grid"><label>Username<input name="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9_-]+" required autocomplete="off"></label><label>E-mail<input name="email" type="email" required autocomplete="off"></label>${passwordField('user-password','Parola utilizatorului','new-password') }<label>Rol<select name="role">${roleOptions('client')}</select></label></div><button type="submit">Creează utilizatorul</button><p class="error" id="create-user-error" role="alert"></p></form><hr><div class="table-wrap" id="all-users"></div>`;
 $('#content').append(area);
 const render=async()=>{const users=await api('users');$('#all-users').innerHTML=`<table><thead><tr><th>Utilizator</th><th>Rol</th><th>Stare</th><th>Acțiune</th></tr></thead><tbody>${users.map(u=>`<tr data-user-id="${u.id}"><td><strong>${esc(u.username)}</strong><small>${esc(u.email)}</small></td><td data-label="Rol"><select data-user-role aria-label="Rol pentru ${esc(u.username)}">${roleOptions(u.role)}</select></td><td data-label="Stare"><select data-user-status aria-label="Stare pentru ${esc(u.username)}">${Object.entries({active:'Activ',pending:'În așteptare',rejected:'Respins',disabled:'Dezactivat'}).map(([v,label])=>`<option value="${v}" ${u.status===v?'selected':''}>${label}</option>`).join('')}</select></td><td><button class="secondary" data-save-user>Salvează accesul</button></td></tr>`).join('')}</tbody></table>`;
 document.querySelectorAll('[data-save-user]').forEach(button=>button.onclick=async()=>{const row=button.closest('tr');button.disabled=true;try{await api('update-user',{id:Number(row.dataset.userId),role:row.querySelector('[data-user-role]').value,status:row.querySelector('[data-user-status]').value});toast('Acces actualizat.');await accountView();}catch(e){toast(e.message);button.disabled=false;}});};
 await render();$('#create-user-form').onsubmit=async event=>{event.preventDefault();const data=Object.fromEntries(new FormData(event.target));data.password=data['user-password'];const button=event.target.querySelector('[type="submit"]');button.disabled=true;try{await api('create-user',data);await accountView();toast('Utilizatorul a fost creat și se poate autentifica.');}catch(e){$('#create-user-error').textContent=e.message;button.disabled=false;}};
}
async function backupsView(){
 $('#content').innerHTML=heading('Backupurile site-ului.','Arhive ZIP cu fișierele site-ului și baza de date, păstrate în spațiul privat.')+'<section class="panel"><p>Interval automat: 48 de ore. Rularea automată necesită configurarea comenzii Cron din ghidul primit.</p><button id="backup-now">Creează backup acum</button><div id="backup-list"></div></section>';
 const render=async()=>{const state=await api('backups');$('#backup-list').innerHTML=`<p><strong>Ultimul backup:</strong> ${state.last_success?date(state.last_success):'Încă nu există un backup.'}</p><p class="muted">Folder privat: ${esc(state.directory)}</p>${!state.zip_available?'<p class="error">Activează extensia PHP zip în cPanel.</p>':''}${state.error?`<p class="error">Ultima eroare: ${esc(state.error)}</p>`:''}<div class="backup-files">${state.files.map(file=>`<p><a href="api.php?action=backup-download&amp;name=${encodeURIComponent(file.name)}">${esc(file.name)}</a> · ${(file.bytes/1048576).toFixed(1)} MB</p>`).join('')}</div>`;};
 try{await render();}catch(e){toast(e.message);}
 $('#backup-now').onclick=async()=>{const button=$('#backup-now');button.disabled=true;button.textContent='Se creează backupul…';try{await api('backup-create',{});await render();toast('Backup creat.');}catch(e){toast(e.message);}finally{button.disabled=false;button.textContent='Creează backup acum';}};
}

let activeAdminRoute='';
function allowedAdminView(next){if(currentUser?.role==='client')return 'account';if(['settings','backups'].includes(next)&&currentUser?.role!=='admin')return 'dashboard';return Object.hasOwn(names,next)?next:'dashboard';}
function readAdminRoute(){
 const parts=location.hash.replace(/^#\/?/,'').split('/');const section=Object.hasOwn(names,parts[0])?parts[0]:'dashboard';
 if(['posts','pages'].includes(section)&&parts[1]==='new'&&parts.length===2)return {view:section,mode:'new'};
 if(['posts','pages'].includes(section)&&parts[1]==='edit'&&parts.length===3){let slug='';try{slug=decodeURIComponent(parts[2]);}catch{}if(/^[a-z0-9][a-z0-9-]{0,100}$/.test(slug))return {view:section,mode:'edit',slug};}
 return {view:section};
}
function setAdminRoute(hash,replace=false){if(location.hash!==hash)window.history[replace?'replaceState':'pushState'](null,'',location.pathname+location.search+hash);activeAdminRoute=hash;}
function recoveryKey(route=activeAdminRoute){return 'bebegymapp-editor:'+currentUser?.id+':'+route;}
function clearRecovery(){try{sessionStorage.removeItem(recoveryKey());}catch{}}
function clearAllRecovery(){try{Object.keys(sessionStorage).filter(key=>key.startsWith('bebegymapp-editor:')).forEach(key=>sessionStorage.removeItem(key));}catch{}}
function persistRecovery(){
 if(!dirty||!current||!$('#editor')||!sourceMode&&$('#editor').dataset.ready!=='1')return;
 try{const draft={...current,title:$('#title').value,slug:$('#slug').value,description:$('#description').value,category:$('#category')?.value||'',cover:$('#cover')?.value||'',body:getBody(),_recovered:true};delete draft.syncHeading;sessionStorage.setItem(recoveryKey(),JSON.stringify(draft));}catch{}
}
function recoverEditor(page){try{const raw=sessionStorage.getItem(recoveryKey());if(!raw)return page;const saved=JSON.parse(raw);if(saved.type!==page.type)return page;if(Number(saved.version)!==Number(page.version)){toast('Există o copie temporară mai veche. Am încărcat ultima versiune salvată pe server.');return page;}return {...page,...saved,_recovered:true};}catch{return page;}}
async function openAdminRoute(route,initial=false){
 const previous=activeAdminRoute;
 if(!initial&&!(await discard())){setAdminRoute(previous||'#/dashboard',true);return;}
 const next=allowedAdminView(route.view);if(next!==route.view||!route.mode){await navigate(next,true,false);setAdminRoute('#/'+next,true);return;}
 setAdminRoute('#/'+next+(route.mode==='new'?'/new':'/edit/'+encodeURIComponent(route.slug)),true);
 try{const type=next==='posts'?'post':'page';const page=route.mode==='edit'?await api('page',undefined,'&slug='+encodeURIComponent(route.slug)):{slug:'',title:'',type,status:'draft',body:'',description:'',cover:'',category:'',version:0};
 if(page.type!==type){await navigate(page.type==='post'?'posts':'pages',true);return;}
 editObject(recoverEditor(page));if(current._recovered)toast('Conținutul nesalvat a fost recuperat în această filă. Salvează ciorna pentru păstrarea pe server.');
 }catch(e){await navigate(next,true);toast(e.message);}
}
window.addEventListener('popstate',()=>{if(currentUser&&$('#content'))openAdminRoute(readAdminRoute());});
window.addEventListener('pagehide',persistRecovery);
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='hidden')persistRecovery();});
setInterval(persistRecovery,1200);

const writingStyles=[
 {label:'Normal — BebeGymApp',font:'Arial, sans-serif',size:18},
 {label:'Arial — compact',font:'Arial, sans-serif',size:14},
 {label:'Arial — mare',font:'Arial, sans-serif',size:24},
 {label:'Arial — titlu',font:'Arial, sans-serif',size:32},
 {label:'Arial — îngroșat',font:'Arial, sans-serif',size:18,weight:'bold'},
 {label:'Arial — italic',font:'Arial, sans-serif',size:18,italic:true},
 {label:'Georgia — editorial',font:'Georgia, serif',size:18},
 {label:'Georgia — compact',font:'Georgia, serif',size:14},
 {label:'Georgia — mare',font:'Georgia, serif',size:24},
 {label:'Georgia — titlu',font:'Georgia, serif',size:32},
 {label:'Georgia — îngroșat',font:'Georgia, serif',size:18,weight:'bold'},
 {label:'Georgia — italic',font:'Georgia, serif',size:18,italic:true},
 {label:'Verdana — lizibil',font:'Verdana, sans-serif',size:18},
 {label:'Verdana — compact',font:'Verdana, sans-serif',size:14},
 {label:'Verdana — mare',font:'Verdana, sans-serif',size:24},
 {label:'Verdana — îngroșat',font:'Verdana, sans-serif',size:18,weight:'bold'},
 {label:'Tahoma — simplu',font:'Tahoma, sans-serif',size:18},
 {label:'Tahoma — compact',font:'Tahoma, sans-serif',size:14},
 {label:'Tahoma — mare',font:'Tahoma, sans-serif',size:24},
 {label:'Tahoma — îngroșat',font:'Tahoma, sans-serif',size:18,weight:'bold'},
 {label:'Trebuchet — modern',font:'"Trebuchet MS", sans-serif',size:18},
 {label:'Trebuchet — mare',font:'"Trebuchet MS", sans-serif',size:24},
 {label:'Trebuchet — titlu',font:'"Trebuchet MS", sans-serif',size:32},
 {label:'Trebuchet — italic',font:'"Trebuchet MS", sans-serif',size:18,italic:true},
 {label:'Times — clasic',font:'"Times New Roman", serif',size:18},
 {label:'Times — mare',font:'"Times New Roman", serif',size:24},
 {label:'Times — italic',font:'"Times New Roman", serif',size:18,italic:true},
 {label:'Courier — monospațiat',font:'"Courier New", monospace',size:18},
 {label:'Courier — compact',font:'"Courier New", monospace',size:14},
 {label:'Courier — îngroșat',font:'"Courier New", monospace',size:18,weight:'bold'}
];
function prepareWritingAreas(main){
 const d=main.ownerDocument;main.contentEditable='false';
 main.querySelectorAll('.real-content').forEach(article=>{
  article.contentEditable='true';
  if(!article.textContent.trim()&&!article.querySelector('img,figure,table,audio')){article.innerHTML='<p data-placeholder="Scrie aici conținutul tău."><br></p>';}
  const section=article.closest('section');
  // Repair loose text created by older versions of the editor outside the article shell.
  for(const parent of [main,section].filter(Boolean))for(const child of [...parent.childNodes]){
   if(child.nodeType===3&&child.textContent.trim()){const p=d.createElement('p');p.textContent=child.textContent;article.append(p);child.remove();}
  }
  if(article.textContent.trim())article.querySelectorAll('[data-placeholder]').forEach(el=>el.removeAttribute('data-placeholder'));
 });
 main.querySelectorAll('h1,h2,h3,h4,h5,h6,p,li,td,th,figcaption').forEach(el=>{if(!el.closest('.real-content'))el.contentEditable='true';});refreshEditorPlaceholders(main);
}
function applyWritingStyle(index){
 const style=writingStyles[index];if(!style||sourceMode)return;
 commitEditorHistory();restoreRange();const d=$('#editor').contentDocument,selection=d.getSelection();
 const properties={'font-family':style.font,'font-size':style.size+'px','font-weight':style.weight||'normal','font-style':style.italic?'italic':'normal'};
 if(selection.isCollapsed){const block=editorBlock();if(!block)return;for(const [key,value] of Object.entries(properties))block.style.setProperty(key,value);}
 else {const range=selection.getRangeAt(0),span=d.createElement('span');for(const [key,value] of Object.entries(properties))span.style.setProperty(key,value);span.append(range.extractContents());range.insertNode(span);range.selectNodeContents(span);selection.removeAllRanges();selection.addRange(range);editorRange=range.cloneRange();}
 dirty=true;$('#save-state').textContent='Modificări nesalvate.';commitEditorHistory();
}

function refreshEditorPlaceholders(main){
 const title=main.querySelector('h1');if(title&&!title.textContent.trim())title.dataset.placeholder='TITLUL';
 main.querySelectorAll('.real-content').forEach(article=>{
  if(article.textContent.trim()||article.querySelector('img,figure,table,audio')){article.querySelectorAll('[data-placeholder]').forEach(el=>{el.removeAttribute('data-placeholder');el.removeAttribute('data-cms-empty');el.classList.remove('cms-placeholder-active');});return;}
  const first=article.querySelector('p');if(first)first.dataset.placeholder='Scrie aici conținutul tău.';
 });
 main.querySelectorAll('[data-placeholder]').forEach(el=>{el.dataset.cmsEmpty=String(!el.textContent.trim()&&!el.querySelector('img,figure,table,audio'));});
}
function deleteSelectedImage(){
 if(sourceMode)return false;
 const d=$('#editor')?.contentDocument,main=d?.querySelector('main'),image=main?.querySelector('img[data-cms-selected]');
 if(!image)return false;
 commitEditorHistory();
 const figure=image.closest('figure'),range=d.createRange();range.setStartBefore(image);range.collapse(true);image.remove();
 if(figure&&!figure.textContent.trim()&&!figure.querySelector('img,audio,video,iframe')){range.setStartBefore(figure);range.collapse(true);figure.remove();}
 const article=range.startContainer.nodeType===1?range.startContainer.closest('.real-content'):range.startContainer.parentElement?.closest('.real-content');
 if(article&&!article.textContent.trim()&&!article.querySelector('img,figure,table,audio')){
  article.innerHTML='<p><br></p>';range.setStart(article.firstElementChild,0);range.collapse(true);
 }
 const selection=d.getSelection();selection.removeAllRanges();selection.addRange(range);editorRange=range.cloneRange();
 dirty=true;$('#save-state').textContent='Modificări nesalvate.';commitEditorHistory();return true;
}
function publishedPageButton(page){
 if(page.status!=='published'||!page.version||!page.slug)return '';
 return `<a class="published-page-link" href="../${encodeURIComponent(page.slug)}.html" target="_blank" rel="noopener noreferrer">Vezi pagina publicată ↗</a>`;
}
start();
