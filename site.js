'use strict';
const menuToggle=document.getElementById('menu-toggle');
const mobileMenu=document.getElementById('mobile-menu');
function setMenu(open){
 mobileMenu.classList.toggle('open',open);
 menuToggle.setAttribute('aria-expanded',String(open));
 menuToggle.setAttribute('aria-label',open?'Închide meniul':'Deschide meniul');
}
menuToggle.addEventListener('click',()=>setMenu(!mobileMenu.classList.contains('open')));
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&mobileMenu.classList.contains('open')){setMenu(false);menuToggle.focus();}});
document.addEventListener('click',event=>{if(mobileMenu.classList.contains('open')&&!event.target.closest('.site-header'))setMenu(false);});
mobileMenu.addEventListener('click',event=>{if(event.target.closest('a'))setMenu(false);});
function setSubmenu(button,open){button.setAttribute('aria-expanded',String(open));button.closest('.nav-group').classList.toggle('is-open',open);}
function closeSubmenus(except){document.querySelectorAll('[data-submenu]').forEach(button=>{if(button!==except)setSubmenu(button,false);});}
document.querySelectorAll('[data-submenu]').forEach(button=>button.addEventListener('click',()=>{const open=button.closest('.desktop-nav')&&matchMedia('(hover:hover)').matches?true:button.getAttribute('aria-expanded')!=='true';closeSubmenus(button);setSubmenu(button,open);}));
document.querySelectorAll('.desktop-nav .nav-group').forEach(group=>{const button=group.querySelector('[data-submenu]');let closeTimer;group.addEventListener('pointerenter',()=>{clearTimeout(closeTimer);if(matchMedia('(hover:hover)').matches){closeSubmenus(button);setSubmenu(button,true);}});group.addEventListener('pointerleave',()=>{closeTimer=setTimeout(()=>{if(!group.matches(':hover')&&!group.contains(document.activeElement))setSubmenu(button,false);},180);});group.addEventListener('focusout',()=>{setTimeout(()=>{if(!group.contains(document.activeElement)&&!group.matches(':hover'))setSubmenu(button,false);},0);});});
document.addEventListener('click',event=>{if(!event.target.closest('.nav-group'))closeSubmenus();});
document.addEventListener('keydown',event=>{if(event.key==='Escape'){const active=document.querySelector('[data-submenu][aria-expanded="true"]');closeSubmenus();if(active&&(active.closest('.desktop-nav')||mobileMenu.classList.contains('open')))active.focus();}});
const privacyNotice=document.getElementById('privacy-notice');
if(privacyNotice){let dismissed=false;try{dismissed=localStorage.getItem('bebegymapp-notice-v1')==='1';}catch{}
 if(!dismissed){privacyNotice.hidden=false;document.body.classList.add('has-privacy-notice');const fit=()=>document.body.style.setProperty('--privacy-notice-height',privacyNotice.offsetHeight+'px');fit();if(window.ResizeObserver)new ResizeObserver(fit).observe(privacyNotice);}
 document.getElementById('dismiss-privacy').addEventListener('click',()=>{privacyNotice.hidden=true;document.body.classList.remove('has-privacy-notice');try{localStorage.setItem('bebegymapp-notice-v1','1');}catch{}});
}
