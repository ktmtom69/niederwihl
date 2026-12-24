<?php
declare(strict_types=1);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Vorstand – Arbeitseinteilung</title><style>
:root{font-family:system-ui,-apple-system,sans-serif;color:#243126;background:#f3f5ef}body{max-width:1050px;margin:30px auto;padding:0 16px}h1,h2{color:#315b43}section,.panel{background:#fff;border:1px solid #dfe5dc;border-radius:14px;padding:20px;margin:16px 0;box-shadow:0 4px 18px #00000008}label{display:block;margin:10px 0;font-weight:600}input,select{font:inherit;padding:10px;border:1px solid #bbc6b8;border-radius:7px;box-sizing:border-box;max-width:100%;width:100%}button{font:inherit;padding:10px 14px;border:0;border-radius:8px;background:#315b43;color:white;cursor:pointer;margin:4px}button.secondary{background:#e8ede6;color:#243126}button.danger{background:#9b3939}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}.muted{color:#647064}.entry{padding:10px 0;border-top:1px solid #e6e9e3}.error{color:#a22}.hidden{display:none}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}button:disabled{opacity:.55;cursor:wait}#records:empty{display:none}
</style></head><body>
<div class="top"><div><h1>Arbeitseinteilung verwalten</h1><p class="muted">Dorfleben Niederwihl e.V.</p></div><a href="index.html">← Zur Homepage</a></div>
<section id="login"><h2>Vorstandszugang</h2><form id="loginForm"><label>Passwort<input type="password" name="password" required autocomplete="current-password"></label><button>Anmelden</button><p id="loginMsg" class="error" role="alert"></p></form><p class="muted">Noch kein Passwort eingerichtet? <a href="setup.php">Einrichtung öffnen</a></p></section>
<div id="app" class="hidden"><section><div class="top"><h2>Schicht anlegen / bearbeiten</h2><button id="logout" class="secondary" type="button">Abmelden</button></div><form id="shiftForm"><input type="hidden" name="id"><div class="grid"><label>Veranstaltung<select name="eventKey" required></select></label><label>Bezeichnung der Schicht<input name="title" required maxlength="100" placeholder="z. B. Aufbau"></label><label>Uhrzeit<input name="time" required maxlength="80" placeholder="z. B. 08:00–12:00 Uhr"></label><label>Max. Personen<input name="max" type="number" min="1" max="100" value="3" required></label><label>Status<select name="status"><option value="open">Offen</option><option value="closed">Geschlossen</option></select></label></div><button id="saveBtn">Schicht speichern</button><button type="button" class="secondary" id="reset">Eingaben zurücksetzen</button><p id="formMsg" class="muted" role="status" aria-live="polite"></p></form></section><section><div class="top"><h2>Vorhandene Schichten und Anmeldungen</h2><button type="button" class="secondary" id="refreshBtn">Liste aktualisieren</button></div><p id="listMsg" class="muted" role="status" aria-live="polite"></p><div id="records">Wird geladen …</div></section></div>
<script>
let csrf='';
const $=s=>document.querySelector(s);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function call(action,data={}){
  const isGet=action==='admin_data';
  const options={method:isGet?'GET':'POST',cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json','X-CSRF-Token':csrf}};
  if(!isGet){options.headers['Content-Type']='application/json';options.body=JSON.stringify(data)}
  const r=await fetch('api.php?action='+encodeURIComponent(action),options);
  let j;try{j=await r.json()}catch{throw new Error('Ungültige Serverantwort. Bitte Seite neu laden.')}
  if(!r.ok)throw new Error(j.error||'Fehler');
  if(j.csrf)csrf=j.csrf;
  return j;
}
function showAdmin(){ $('#login').classList.add('hidden');$('#app').classList.remove('hidden'); }
function showLogin(message=''){ $('#app').classList.add('hidden');$('#login').classList.remove('hidden');if(message)$('#loginMsg').textContent=message; }
$('#loginForm').onsubmit=async e=>{
  e.preventDefault();const btn=e.target.querySelector('button');btn.disabled=true;$('#loginMsg').textContent='';
  try{const j=await call('admin_login',{password:new FormData(e.target).get('password')});csrf=j.csrf||csrf;showAdmin();await refresh();e.target.reset();}
  catch(x){$('#loginMsg').textContent=x.message;}
  finally{btn.disabled=false;}
};
$('#logout').onclick=async()=>{try{await call('admin_logout')}catch{}showLogin('Du hast dich abgemeldet.');};
$('#reset').onclick=()=>{const f=$('#shiftForm');f.reset();f.elements.id.value='';f.elements.max.value=3;$('#formMsg').textContent='';};
$('#refreshBtn').onclick=()=>refresh(true);
$('#shiftForm').onsubmit=async e=>{
  e.preventDefault();const btn=$('#saveBtn');btn.disabled=true;$('#formMsg').textContent='Wird gespeichert …';
  const f=new FormData(e.target),d=Object.fromEntries(f.entries());d.max=Number(d.max);
  try{await call('save_shift',d);$('#formMsg').textContent='Gespeichert. Die Liste wurde aktualisiert.';e.target.reset();e.target.elements.id.value='';e.target.elements.max.value=3;await refresh();}
  catch(x){$('#formMsg').textContent=x.message;}
  finally{btn.disabled=false;}
};
async function refresh(showMessage=false){
  const host=$('#records');if(showMessage)$('#listMsg').textContent='Aktualisiere …';
  try{
    const d=await call('admin_data');
    const sel=$('#shiftForm select[name=eventKey]'),old=sel.value;
    sel.innerHTML=d.events.map(e=>`<option value="${esc(e.key)}">${esc(e.title)} – ${esc(e.dateText)}</option>`).join('');
    if(old&&d.events.some(e=>e.key===old))sel.value=old;
    host.innerHTML='';
    if(!d.shifts.length){host.textContent='Noch keine Schichten angelegt.';}
    for(const s of d.shifts){
      const ev=d.events.find(e=>e.key===s.eventKey),entries=d.signups.filter(x=>x.eventKey===s.eventKey&&x.shiftId===s.id);
      const box=document.createElement('div');box.className='entry';
      box.innerHTML=`<div class="top"><div><strong>${esc(ev?.title||'Veranstaltung')} – ${esc(s.title)}</strong><div class="muted">${esc(s.time)} · ${entries.length}/${s.max} · ${s.status==='closed'?'geschlossen':'offen'}</div></div><div><button type="button" class="secondary edit">Bearbeiten</button><button type="button" class="danger del">Schicht löschen</button></div></div>`;
      box.querySelector('.edit').onclick=()=>{const f=$('#shiftForm');f.elements.id.value=s.id;f.elements.eventKey.value=s.eventKey;f.elements.title.value=s.title;f.elements.time.value=s.time;f.elements.max.value=s.max;f.elements.status.value=s.status||'open';$('#formMsg').textContent='Schicht wird bearbeitet.';window.scrollTo({top:0,behavior:'smooth'});};
      box.querySelector('.del').onclick=async()=>{if(confirm('Schicht und alle zugehörigen Anmeldungen wirklich löschen?')){try{await call('delete_shift',{id:s.id});$('#listMsg').textContent='Schicht gelöscht.';await refresh();}catch(x){$('#listMsg').textContent=x.message;}}};
      entries.forEach(x=>{const row=document.createElement('div');row.className='entry';row.innerHTML=`${esc(x.name)} <span class="muted">${esc(x.note||'')}</span> <button type="button" class="danger">Anmeldung löschen</button>`;row.querySelector('button').onclick=async()=>{if(confirm('Anmeldung löschen?')){try{await call('delete_signup',{id:x.id});await refresh();}catch(err){$('#listMsg').textContent=err.message;}}};box.append(row);});
      host.append(box);
    }
    if(showMessage)$('#listMsg').textContent='Liste ist aktuell.';
  }catch(x){
    if(x.message==='Nicht angemeldet.')showLogin('Deine Sitzung ist abgelaufen. Bitte erneut anmelden.');
    else $('#listMsg').textContent='Liste konnte nicht aktualisiert werden: '+x.message;
  }
}
// Beim Öffnen automatisch prüfen, ob noch eine gültige Vorstandssitzung besteht.
// Dadurch bleibt der Zugang nach einem Neuladen und auch nach einem Browser-Neustart erhalten.
(async()=>{
  try{await call('public_data'); /* CSRF-Token für Login und Formularaktionen holen */
    const d=await call('admin_data');csrf=d.csrf||csrf;showAdmin();await refresh();}
  catch(x){if(x.message==='Nicht angemeldet.')showLogin();else showLogin('Verbindung zum Server konnte nicht hergestellt werden.');}
})();
</script></body></html>
