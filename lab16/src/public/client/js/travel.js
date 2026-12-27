'use strict';
const $ = id => document.getElementById(id);
let user = null, offers = [], editing = null, jobId = null, jobTimer = null, messageTimer = null;
let bookingOffset=0;
const bookingLimit=100;
const statuses = {pending:'Ожидает обработки', confirmed:'Подтверждено', cancelled:'Отменено'};
const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = x => Number(x).toLocaleString('ru-RU', {style:'currency',currency:'RUB',maximumFractionDigits:2});
const date = x => String(x).split('-').reverse().join('.');
const isManager = () => user?.role === 'manager';
function notice(text, error=false) {
  $('message').textContent=text; $('message').className=error?'error':''; $('message').hidden=false;
  clearTimeout(messageTimer); messageTimer=setTimeout(()=>{$('message').hidden=true;},6500);
}
function loggedOut() {
  user=null; bookingOffset=0; clearTimeout(jobTimer); jobId=null; editing=null; offers=[];
  localStorage.removeItem('token'); localStorage.removeItem('user');
  $('workspace').hidden=true; $('login-screen').hidden=false; $('logout').hidden=true; $('identity').textContent='';
  $('ai-result').hidden=true; $('job-panel').hidden=true; $('booking-editor').hidden=true;
  $('ai-text').textContent=''; $('ai-sources').textContent=''; $('job-result').textContent=''; $('offers').innerHTML=''; $('bookings').innerHTML='';
  $('offer-form').reset(); $('booking-form').reset(); $('ask-form').reset();
}
async function request(path, method='GET', data=undefined) {
  const token=localStorage.getItem('token');
  const response=await fetch(path,{method,headers:{'Content-Type':'application/json',...(token?{Authorization:'Bearer '+token}:{})},...(data===undefined?{}:{body:JSON.stringify(data)})});
  const body=await response.json().catch(()=>({}));
  if (!response.ok) {
    if(response.status===401 && path!=='/api/auth/login') loggedOut();
    const details=body.errors?Object.values(body.errors).join('; '):'';
    throw new Error((body.error||'Ошибка '+response.status)+(details?' · '+details:''));
  }
  return {...body, _array:Array.isArray(body)?body:undefined, _cache:response.headers.get('X-AI-Cache'), _total:response.headers.get('X-Total-Count')};
}
function aiBox(title, text, data={}) {
  $('ai-result').hidden=false; $('ai-title').textContent=title; $('ai-text').textContent=text;
  $('ai-meta').textContent=[data.model,data._cache || (data.cached?'HIT':'')].filter(Boolean).join(' · ');
  $('ai-sources').replaceChildren();
  for(const source of data.sources||[]) {
    const li=document.createElement('li'); li.textContent='#'+source.id+' '+source.title; $('ai-sources').append(li);
  }
  $('ai-result').scrollIntoView({behavior:'smooth',block:'nearest'});
}
async function busy(button, fn) {
  if(button.disabled)return;
  button.disabled=true;
  const previous=button.textContent;
  button.textContent='Подождите…';
  try { await fn(); } catch(err) { notice(err.message,true); } finally { button.disabled=false; button.textContent=previous; }
}
async function enter() {
  const me=await request('/api/auth/me'); user=me;
  localStorage.setItem('user',JSON.stringify(user));
  $('login-screen').hidden=true; $('workspace').hidden=false; $('logout').hidden=false;
  $('identity').textContent=user.name+' · '+(isManager()?'Менеджер':'Клиент');
  $('page-title').textContent=isManager()?'Управление бронированиями':'Путешествия';
  $('page-subtitle').textContent=isManager()?'Управляйте предложениями и обрабатывайте заявки клиентов.':'Выберите предложение и оформите заявку.';
  $('manager-editor').hidden=!isManager(); $('client-col').hidden=!isManager();
  $('bookings-title').textContent=isManager()?'Заявки клиентов':'Мои бронирования';
  if(isManager()) { try { const s=await request('/api/ai/status'); $('ai-mode').textContent=s.mode+' · '+s.model; } catch(e) { $('ai-mode').textContent='AI'; } }
  else $('ai-mode').textContent='AI-консультант';
  await reload();
}
async function reload() {
  offers=(await request('/api/travel/offers'))._array||[]; renderOffers();
  await loadBookings();
}
async function loadBookings() {
  const r=await request('/api/travel/bookings?limit='+bookingLimit+'&offset='+bookingOffset);
  const rows=r._array||[], total=Number(r._total||rows.length);
  renderBookings(rows);
  $('booking-page').textContent=total?(bookingOffset+1)+'–'+Math.min(bookingOffset+rows.length,total)+' из '+total:'Нет заявок';
  $('booking-prev').disabled=bookingOffset===0;
  $('booking-next').disabled=bookingOffset+rows.length>=total||rows.length===0;
}
async function goPage(delta) {
  const previous=bookingOffset;
  $('booking-prev').disabled=true; $('booking-next').disabled=true;
  bookingOffset=Math.max(0,bookingOffset+delta);
  try { await loadBookings(); }
  catch(e) { bookingOffset=previous; notice(e.message,true); await loadBookings().catch(()=>{}); }
}
$('booking-prev').addEventListener('click',()=>goPage(-bookingLimit));
$('booking-next').addEventListener('click',()=>goPage(bookingLimit));

function renderOffers() {
  const q=$('filter').value.toLowerCase().trim();
  const visible=offers.filter(o=>(o.title+' '+o.destination+' '+o.description).toLowerCase().includes(q));
  $('offers').innerHTML=visible.map(o=>`<article class="offer-card"><span class="destination">${esc(o.destination)}</span><h3>${esc(o.title)}</h3><p>${esc(o.description)}</p><span class="date">${esc(date(o.start_date))} — ${esc(date(o.end_date))}</span><span class="price">${esc(money(o.price))}</span><div class="actions">${isManager()?`<button data-action="edit" data-id="${o.id}">Редактировать</button><button class="secondary" data-action="offer-summary" data-id="${o.id}">AI-резюме заявок</button>`:`<button class="primary" data-action="book" data-id="${o.id}">Забронировать</button>`}</div></article>`).join('') || '<p class="empty">Предложения не найдены.</p>';
}
function renderBookings(rows) {
  $('bookings').innerHTML=rows.map(b=>`<tr><td>#${b.id}</td><td><strong>${esc(b.title)}</strong><br><span class="date">${esc(date(b.start_date))} — ${esc(date(b.end_date))}</span></td>${isManager()?`<td>${esc(b.client_name)}</td>`:''}<td>${b.people}</td><td><span class="status ${esc(b.status)}">${esc(statuses[b.status]||b.status)}</span></td><td><div class="buttons"><button class="secondary" data-action="summary" data-id="${b.id}">Резюме</button>${isManager()?`<button data-action="classify" data-id="${b.id}">AI-приоритет</button>${b.status==='pending'?`<button data-action="confirmed" data-id="${b.id}">Подтвердить</button><button data-action="cancelled" data-id="${b.id}">Отклонить</button>`:''}`:''}</div></td></tr>`).join('') || `<tr><td colspan="${isManager()?6:5}">Заявок пока нет.</td></tr>`;
}
function clearEditor() { editing=null; $('offer-form').reset(); $('editor-title').textContent='Новое предложение'; }
async function checkJob() {
  clearTimeout(jobTimer);
  if(!jobId||!user)return;
  const id=jobId;
  const data=await request('/api/ai/jobs/'+id);
  if (id!==jobId||!user) return;
  $('job-info').textContent='Заявка #'+id+' · '+data.status;
  $('job-result').textContent=data.result || data.error || 'Ожидание обработки воркером.';
  if(['queued','processing'].includes(data.status))jobTimer=setTimeout(()=>checkJob().catch(e=>notice(e.message,true)),2000);
}
$('login-form').addEventListener('submit',e=>{e.preventDefault();busy(e.submitter,async()=>{
  const result=await request('/api/auth/login','POST',Object.fromEntries(new FormData(e.target)));
  localStorage.setItem('token',result.token); await enter();
});});
$('logout').addEventListener('click',()=>busy($('logout'),async()=>{try{await request('/api/auth/logout','POST');}finally{loggedOut();}}));
$('filter').addEventListener('input',renderOffers);
$('refresh').addEventListener('click',()=>busy($('refresh'),reload));
$('cancel-edit').addEventListener('click',clearEditor);
$('cancel-booking').addEventListener('click',()=>{$('booking-editor').hidden=true;});
$('offers').addEventListener('click',e=>{
  const button=e.target.closest('button[data-action]'); if(!button)return;
  const id=Number(button.dataset.id);
  busy(button,async()=>{
    if(button.dataset.action==='book') {
      const offer=await request('/api/travel/offers/'+id);
      $('booking-form').reset(); $('booking-form').elements.offer_id.value=id;
      $('booking-title').textContent='Бронирование: '+offer.title; $('booking-editor').hidden=false;
      $('booking-editor').scrollIntoView({behavior:'smooth'});
    } else if(button.dataset.action==='edit') {
      const offer=await request('/api/travel/offers/'+id);
      editing=id; $('editor-title').textContent='Редактирование предложения #'+id;
      for(const field of ['title','destination','description','start_date','end_date','price']) $('offer-form').elements[field].value=offer[field];
      $('manager-editor').scrollIntoView({behavior:'smooth'});
    } else {
      const result=await request('/api/travel/offers/'+id+'/ai/summary','POST');
      jobId=result.id; $('job-panel').hidden=false; $('job-info').textContent='Заявка #'+jobId+' · '+result.status;
      $('job-result').textContent='Ожидание обработки воркером.'; $('job-panel').scrollIntoView({behavior:'smooth'});
      await checkJob();
    }
  });
});
$('bookings').addEventListener('click',e=>{
  const button=e.target.closest('button[data-action]');if(!button)return;
  busy(button,async()=>{
    const id=button.dataset.id, action=button.dataset.action, base='/api/travel/bookings/'+id;
    if(action==='summary') {
      const data=await request(base+'/ai/summary','POST'); aiBox('Резюме бронирования #'+id,data.summary,data);
    } else if(action==='classify') {
      const data=await request(base+'/ai/classify','POST'); aiBox('Рекомендация AI по заявке #'+id,'Приоритет: '+data.priority+'\nТеги: '+data.tags.join(', ')+'\n'+data.reason+'\nСтатус заявки не изменён.',data);
    } else { await request(base,'PATCH',{status:action});await reload();notice('Статус обновлён'); }
  });
});
$('ask-form').addEventListener('submit',e=>{e.preventDefault();busy(e.submitter,async()=>{
  const data=await request('/api/travel/ai/ask','POST',Object.fromEntries(new FormData(e.target)));aiBox('Ответ помощника',data.answer,data);
});});
$('generate').addEventListener('click',()=>busy($('generate'),async()=>{
  const fields=$('offer-form').elements;
  const data=await request('/api/travel/ai/describe','POST',{title:fields.title.value,destination:fields.destination.value});
  fields.description.value=data.description;aiBox('Черновик описания',data.description,data);
  notice('Проверьте описание перед сохранением.');
}));
$('offer-form').addEventListener('submit',e=>{e.preventDefault();busy(e.submitter,async()=>{
  const payload=Object.fromEntries(new FormData(e.target)); await request('/api/travel/offers'+(editing?'/'+editing:''),editing?'PUT':'POST',payload);
  clearEditor();await reload();notice('Предложение сохранено');
});});
$('booking-form').addEventListener('submit',e=>{e.preventDefault();busy(e.submitter,async()=>{
  const data=Object.fromEntries(new FormData(e.target));data.offer_id=Number(data.offer_id);data.people=Number(data.people);
  await request('/api/travel/bookings','POST',data);$('booking-editor').hidden=true;await reload();notice('Бронирование оформлено');
});});
$('poll-job').addEventListener('click',()=>busy($('poll-job'),checkJob));
if(localStorage.getItem('token'))enter().catch(e=>{loggedOut();notice(e.message,true);});
