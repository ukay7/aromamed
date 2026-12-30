/* Aroma clinic workspace. SmartAdmin 4.4.1 assets, Laravel session API. */
(() => {
    'use strict';
    const $ = s => document.querySelector(s);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const title = value => String(value ?? '').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    const icon = name => `<i class="fas fa-${esc(name)}" aria-hidden="true"></i>`;
    const initial = name => String(name || '').split(' ').map(n => n[0]).slice(0,2).join('');
    const dateOnly = d => { const x = d || new Date(); return `${x.getFullYear()}-${String(x.getMonth()+1).padStart(2,'0')}-${String(x.getDate()).padStart(2,'0')}`; };
    const dateTime = value => value ? String(value).replace(' ', 'T').slice(0,16) : `${dateOnly()}T09:00`;
    let boot, current = '', rows = [], page = 1, search = '', navigationId = 0, calendar = null, visitReload = null, bookingOptions;
    const csrf = $('meta[name="csrf-token"]').content;
    const money = cents => new Intl.NumberFormat('en-CA', {style:'currency',currency:boot?.settings.currency || 'CAD'}).format(Number(cents || 0)/100);
    const badge = status => `<span class="status-pill status-${esc(status)}">${esc(title(status))}</span>`;
    async function api(path, options = {}) {
        const form = options.body instanceof FormData;
        const response = await fetch('/api/' + path, {...options, headers: {'Accept':'application/json','X-CSRF-TOKEN':csrf,...(boot?.selected_branch?{'X-Clinic-Branch':String(boot.selected_branch)}:{}),...(!form && options.body ? {'Content-Type':'application/json'} : {}),...options.headers}});
        if (response.status === 401 || response.status === 419) { location.href = '/login'; throw new Error('Session expired. Please sign in again.'); }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) { const error = new Error(Object.values(data.errors || {}).flat().join('\n') || data.message || 'Unable to complete this request.'); error.details = data.errors; throw error; }
        return data;
    }
    function toast(message, error = false) { const el=document.createElement('div');el.className='toast-note'+(error?' error':'');el.textContent=message;$('#toast-region').append(el);setTimeout(()=>el.remove(),6000); }
    function empty(message = 'Your next record starts here.', detail = 'Add a record to keep your clinic connected.') { return `<div class="empty-state">${icon('seedling')}<h3>${esc(message)}</h3><p>${esc(detail)}</p></div>`; }
    function heading(name, description, button = '') { return `<div class="page-heading"><div><span class="eyebrow">${esc(boot.settings.clinic_name)} / WORKSPACE</span><h1>${esc(name)}</h1><p>${esc(description)}</p></div><div class="heading-actions">${button}</div></div>`; }
    function newButton(module, label = 'Add record') { return boot.modules[module]?.can_create ? `<button class="btn btn-primary" data-new="${esc(module)}">${icon('plus')} ${esc(label)}</button>` : ''; }
    function panel(name, sub, content, action = '') { return `<section class="panel"><div class="panel-heading"><div><h2>${esc(name)}</h2><p>${esc(sub)}</p></div>${action}</div>${content}</section>`; }
    function navHtml(items, depth = 0) {
        return items.map(item => {
            if (!item.module && depth === 0) return `<div class="nav-group"><div class="nav-heading">${esc(item.label)}</div>${navHtml(item.children,1)}</div>`;
            return `<div class="nav-item"><div class="nav-row" data-nav="${esc(item.module || '')}">${item.module ? `<a href="/admin/${esc(item.module)}" data-route="${esc(item.module)}">${icon(item.icon)}<span>${esc(item.label)}</span></a>` : `<button class="nav-parent" data-expand="nav-${item.id}">${icon(item.icon)}${esc(item.label)}</button>`}${item.children.length ? `<button class="nav-expand" aria-label="Expand ${esc(item.label)}" aria-expanded="false" data-expand="nav-${item.id}">${icon('angle-down')}</button>` : ''}</div>${item.children.length ? `<div id="nav-${item.id}" class="nav-children" hidden>${navHtml(item.children,depth+1)}</div>` : ''}</div>`;
        }).join('');
    }
    async function refreshBootstrap() {
        boot = await api('bootstrap');window.ClinicTheme.apply(boot.theme);document.querySelectorAll('.clinic-sidebar .brand-logo').forEach(img=>{if(img.getAttribute('src')!==boot.logo_url)img.src=boot.logo_url;});$('#navigation').innerHTML=navHtml(boot.menu);document.querySelectorAll('[data-nav]').forEach(el=>el.classList.toggle('active',!!current&&el.dataset.nav===current));$('#profile-name').textContent=boot.user.name;$('#profile-role').textContent=boot.user.role;
        document.querySelectorAll('.avatar:not(.client-avatar)').forEach(el=>el.textContent=initial(boot.user.name));
        $('#footer-timezone').textContent=boot.settings.timezone;
        $('#today-label').textContent=new Intl.DateTimeFormat('en-CA',{weekday:'short',month:'short',day:'numeric',timeZone:boot.settings.timezone}).format(new Date());
        $('#branch-selector').innerHTML=(boot.user.is_org_owner?'<option value="all">All branches</option>':'')+boot.branches.map(b=>`<option value="${b.id}">${esc(b.name)}</option>`).join('');
        $('#branch-selector').value=String(boot.selected_branch);
        document.querySelectorAll('a[href^="/book"]').forEach(link=>link.href=boot.booking_url);
    }
    /** Leaves the appointments page: its calendar is taken down and its table stops answering reloads. Without this, a page opened next (a client's file) would be refreshed through a calendar that is no longer on screen. */
    function leaveVisits(){visitReload=null;if(calendar){calendar.destroy();calendar=null;}}
    async function navigate(module, push = true) {
        const run=++navigationId;const profile=module==='clients'&&!push&&/^\/admin\/clients\/(\d+)$/.exec(location.pathname);if(profile&&window.ClinicPlus){current=module;return window.ClinicPlus.clientPage(Number(profile[1]),false);}current=module;page=1;search='';leaveVisits();
        if(push)history.pushState({module},'',`/admin/${module}`);
        document.body.classList.remove('sidebar-open');window.scrollTo(0,0);if($('#module-search').value){$('#module-search').value='';filterMenu('');}document.querySelectorAll('[data-nav]').forEach(el=>el.classList.toggle('active',el.dataset.nav===module));
        const active=document.querySelector(`[data-nav="${CSS.escape(module)}"]`);let parent=active?.closest('.nav-children');while(parent){parent.hidden=false;parent=parent.parentElement.closest('.nav-children');}active?.scrollIntoView({block:'nearest'});
        $('#breadcrumb').textContent=boot.modules[module]?.title || ({dashboard:'Overview',reports:'Reports & insights',settings:'Clinic settings',branches:'Organization & branches'}[module] || 'Workspace');
        $('#content').innerHTML='<div class="loading-state"><span class="spinner-border"></span><p>Loading your workspace…</p></div>';
        try {
            const importing=module==='clients'&&!push&&/^\/admin\/clients\/import(?:\/(\d+))?$/.exec(location.pathname);
            if(importing&&boot.modules.clients?.can_create) await window.ClientImport.page(run,importing[1]?Number(importing[1]):null);
            else if(module==='dashboard') await dashboard(run);
            else if(module==='appointments') await calendarPage(run);
            else if(module==='roles'&&boot.modules.roles) await rolesPage(run);
            else if(module==='reports') await reportsPage(run);
            else if(module==='settings') await settingsPage(run);
            else if(module==='branches'&&boot.user.is_org_owner) await branchesPage(run);
            else if(window.ClinicPlus?.pages[module]&&boot.modules[module]) await window.ClinicPlus.pages[module](run);
            else if(boot.modules[module]) await listPage(run);
            else $('#content').innerHTML=empty('This module is not available.','Your role may not have access. Choose a section from the sidebar.');
        }catch(error){if(run===navigationId)$('#content').innerHTML=empty('Unable to load this section.',error.message);}
    }
    const clock = value => { const [h,m]=String(value).slice(-8).match(/\d{2}:\d{2}/)[0].split(':').map(Number); return `${h%12||12}:${String(m).padStart(2,'0')} ${h<12?'AM':'PM'}`; };
    const minutes = value => { const [h,m]=String(value).split(/[ T]/).pop().split(':').map(Number); return h*60+m; };
    const clockFromMinutes = total => `${String(Math.floor(total/60)).padStart(2,'0')}:${String(total%60).padStart(2,'0')}`;
    let boardTimer;
    async function dashboard(run) {
        const d=await api('dashboard');if(run!==navigationId)return;
        clearInterval(boardTimer);
        if(d.aggregate){aggregateDashboard(d);return;}
        const visits=d.appointments.filter(a=>!['cancelled','no_show'].includes(a.status));
        const loadedAt=Date.now(), nowMinutes=()=>minutes(d.now)+Math.floor((Date.now()-loadedAt)/60000);
        const greeting=nowMinutes()<720?'Good morning':nowMinutes()<1020?'Good afternoon':'Good evening';
        const setupNeeded=d.setup&&(!d.setup.services||!d.setup.team||!d.setup.bookings);
        const next=visits.find(a=>a.status==='confirmed'&&minutes(a.starts_at)>=nowMinutes());
        const remaining=visits.filter(a=>a.status!=='completed').length;
        let summary='Here is how the clinic looks today.';
        if(setupNeeded&&!d.setup.bookings)summary='Finish these steps to start taking bookings.';
        else if(boot.modules.appointments){
            summary=!visits.length?'No visits are booked for today yet.':next?`${next.client} is next at ${clock(next.starts_at)} for ${next.service}.`:remaining?`${remaining} ${remaining===1?'visit is':'visits are'} still open for today.`:'All of today’s visits are complete.';
        }
        const day=new Intl.DateTimeFormat('en-CA',{weekday:'long',month:'long',day:'numeric'}).format(new Date(`${d.date}T12:00`));
        $('#content').innerHTML=`<div class="dash">
            <header class="dash-head"><div><p class="dash-day">${esc(day)}</p><h1>${greeting}</h1><p class="dash-summary">${esc(summary)}</p></div>${setupNeeded&&!d.setup.services?'':newButton('appointments','New appointment')}</header>
            ${setupNeeded?setupPanel(d.setup):''}
            ${setupNeeded&&!d.setup.bookings?'':dashMetrics(d)}
            ${d.team.length||visits.length?dayBoard(d,visits):''}
            <div class="dash-columns">${boot.modules.appointments&&!(setupNeeded&&!d.setup.bookings)?visitList(d):''}${dashSide(d,setupNeeded)}</div>
        </div>`;
        rows=d.appointments.map(({client,service,practitioner,color,...a})=>({...a,client_id_label:client,service_id_label:service,staff_id_label:practitioner||'At check-in'}));
        bindBoard(d,nowMinutes);
    }
    function setupPanel(setup) {
        const branch=boot.branches.find(b=>b.id===Number(boot.selected_branch));
        const steps=[
            [setup.services,'Add your treatments',setup.services?`${setup.services} treatments on the menu`:'Names, prices, session length and clean-up time',boot.user.is_org_owner?'<button class="btn btn-primary" data-load-prices>Load price list</button>':'<a class="btn btn-primary" href="/admin/services" data-route="services">Add treatments</a>'],
            [setup.team,'Add your team',setup.team?`${setup.team} ${setup.team===1?'practitioner':'practitioners'} ready to book`:'Add a user and tick “Clients can book this person”','<a class="btn btn-primary" href="/admin/users" data-route="users">Add team</a>'],
            [setup.bookings,'Take the first booking','Share the booking page, or book a client yourself',`<a class="btn btn-primary" href="${esc(boot.booking_url)}" target="_blank" rel="noopener">Open booking page</a>`],
        ];
        const current=steps.findIndex(([done])=>!done);
        return `<section class="setup"><div class="setup-copy"><h2>Get ${esc(branch?.name||'your clinic')} ready for its first client</h2></div><ol class="setup-steps">${steps.map(([done,name,detail,action],i)=>`<li class="${done?'is-done':i===current?'is-current':''}"><span class="setup-mark">${done?icon('check'):i+1}</span><div><strong>${name}</strong><small>${esc(detail)}</small></div>${i===current?action:''}</li>`).join('')}</ol></section>`;
    }
    function dashMetrics(d) {
        const cells=[], s=d.stats;
        if('appointments'in s)cells.push(`<div class="metric"><span>Visits today</span><strong>${s.appointments}</strong><div class="metric-bar" role="img" aria-label="${s.completed} of ${s.appointments} completed"><i style="width:${s.appointments?s.completed/s.appointments*100:0}%"></i></div><small>${s.completed} completed</small></div>`);
        if('collected_cents'in s)cells.push(`<div class="metric"><span>Collected today</span><strong>${money(s.collected_cents)}</strong><small>Cash taken today</small></div>`);
        if('outstanding_cents'in s)cells.push(`<a class="metric" href="/admin/invoices" data-route="invoices"><span>Waiting to be paid</span><strong>${money(s.outstanding_cents)}</strong><small>${s.outstanding_cents>0?'See open invoices':'Every invoice is paid'}</small></a>`);
        if('clients'in s)cells.push(`<a class="metric" href="/admin/clients" data-route="clients"><span>Active clients</span><strong>${s.clients}</strong><small>Open client list</small></a>`);
        return cells.length?`<section class="metrics" aria-label="Today in numbers">${cells.join('')}</section>`:'';
    }
    function dayBoard(d,visits) {
        const lanes=d.team.map(m=>({...m,visits:[]}));
        visits.forEach(v=>{const id=v.staff_id??null;let lane=lanes.find(l=>l.id===id);if(!lane){if(id===null)lanes.unshift(lane={id:null,name:'Not assigned yet',color:'#9a8a93',specialty:'Chosen at check-in',visits:[],unassigned:true});else lanes.push(lane={id,name:v.practitioner,color:v.color,specialty:'Not scheduled today',visits:[]});}lane.visits.push(v);});
        const starts=[...lanes.filter(l=>l.starts_at).map(l=>minutes(l.starts_at)),...visits.map(v=>minutes(v.starts_at))];
        const ends=[...lanes.filter(l=>l.ends_at).map(l=>minutes(l.ends_at)),...visits.map(v=>minutes(v.occupied_until||v.ends_at))];
        const from=Math.floor(Math.min(...starts)/60)*60, to=Math.ceil(Math.max(...ends)/60)*60, span=to-from;
        const at=m=>((m-from)/span*100).toFixed(3)+'%', size=m=>(m/span*100).toFixed(3)+'%';
        const hours=[];for(let h=from;h<to;h+=60)hours.push(`<span style="left:${at(h)}">${h/60%12||12}<small>${h<720?'am':'pm'}</small></span>`);
        const canBook=boot.modules.appointments.can_create;
        const block=v=>{const start=minutes(v.starts_at),buffer=Number(v.buffer)||0,total=Number(v.duration)+buffer;
            return `<button class="visit is-${esc(v.status)}" data-booking="${v.id}" style="left:${at(start)};width:${size(total)};--lane:${esc(v.color||'#9a8a93')};--clean:${buffer/total*100}%" title="${esc(`${clock(v.starts_at)} · ${v.client} · ${v.service}\n${v.duration} min${buffer?` + ${buffer} min clean-up`:''}`)}" aria-label="${esc(`${clock(v.starts_at)}, ${v.client}, ${v.service}, ${title(v.status)}`)}"><span class="visit-full"><b>${esc(v.client)}</b><em>${esc(v.service)}</em></span><span class="visit-short">${esc(initial(v.client))}</span></button>`;};
        return `<section class="board" aria-labelledby="board-title"><div class="board-head"><h2 id="board-title">Today by practitioner</h2><p class="board-key"><span><i class="key-clean"></i>Clean-up time</span><span><i class="key-break"></i>Break</span></p><a href="/admin/appointments" data-route="appointments">Open calendar</a></div>
            <div class="board-scroll" tabindex="0" role="group" aria-label="Today’s schedule by practitioner"><div class="board-grid" data-board data-from="${from}" data-to="${to}" style="--hours:${span/60}">
                <div class="board-hours"><span></span><div>${hours.join('')}</div></div>
                ${lanes.map(l=>`<div class="lane${l.unassigned?' is-unassigned':''}"><div class="lane-name"><i style="background:${esc(l.color)}"></i><span><strong>${esc(l.name)}</strong><small>${esc(l.specialty)}</small></span></div><div class="lane-track${canBook?' can-book':''}" data-lane="${l.id??''}">
                    ${l.starts_at&&minutes(l.starts_at)>from?`<span class="lane-off" style="left:0;width:${size(minutes(l.starts_at)-from)}"></span>`:''}${l.ends_at&&minutes(l.ends_at)<to?`<span class="lane-off" style="left:${at(minutes(l.ends_at))};right:0"></span>`:''}
                    ${l.break_start&&l.break_end?`<span class="lane-break" style="left:${at(minutes(l.break_start))};width:${size(minutes(l.break_end)-minutes(l.break_start))}">Break</span>`:''}
                    ${l.visits.map(block).join('')}${canBook?'<span class="lane-ghost" aria-hidden="true" hidden></span>':''}</div></div>`).join('')}
                <div class="board-now" data-now hidden><span></span></div>
            </div></div></section>`;
    }
    function bindBoard(d,nowMinutes) {
        const board=$('[data-board]');if(!board)return;
        const from=Number(board.dataset.from), to=Number(board.dataset.to), line=board.querySelector('[data-now]');
        const place=()=>{const m=nowMinutes();line.hidden=m<from||m>to;line.style.setProperty('--at',(m-from)/(to-from));line.firstElementChild.textContent=clock(clockFromMinutes(m));};
        place();boardTimer=setInterval(()=>{if(!board.isConnected)return clearInterval(boardTimer);place();},30000);
        const scroller=board.parentElement;
        if(!line.hidden&&scroller.scrollWidth>scroller.clientWidth)scroller.scrollLeft=Math.max(0,line.offsetLeft-scroller.clientWidth*.45);
        board.querySelectorAll('.can-book').forEach(track=>{
            const ghost=track.querySelector('.lane-ghost');
            const slot=event=>{const box=track.getBoundingClientRect();return from+Math.floor((event.clientX-box.left)/box.width*(to-from)/15)*15;};
            track.addEventListener('pointermove',event=>{const m=slot(event);ghost.hidden=event.pointerType==='touch'||event.target!==track||m<nowMinutes();ghost.style.left=(m-from)/(to-from)*100+'%';ghost.textContent='+ '+clock(clockFromMinutes(m));});
            track.addEventListener('pointerleave',()=>{ghost.hidden=true;});
            track.addEventListener('click',event=>{const m=slot(event);if(event.target!==track||m<nowMinutes())return;ghost.hidden=true;editRecord('appointments',{}, {staff_id:Number(track.dataset.lane)||null,starts_at:`${d.date}T${clockFromMinutes(m)}`}).catch(e=>toast(e.message,true));});
        });
    }
    function visitList(d) {
        const list=d.appointments.map(a=>`<li><button class="visit-row is-${esc(a.status)}" data-booking="${a.id}"><time>${clock(a.starts_at)}<small>${a.duration} min</small></time><span class="visit-who"><strong>${esc(a.client)}</strong><small>${esc(a.service)}${a.practitioner?` with ${esc(a.practitioner)}`:' · practitioner at check-in'}</small></span>${badge(a.status)}${icon('angle-right')}</button></li>`).join('');
        return `<section class="dash-panel"><div class="dash-panel-head"><h2>Today’s visits</h2></div>${list?`<ul class="visit-list">${list}</ul>`:`<div class="dash-empty"><strong>Nothing booked for today</strong><p>New bookings from the website and the front desk show up here.</p></div>`}</section>`;
    }
    function dashSide(d,setupNeeded) {
        const today=d.date;
        const due=t=>t.due_on?(t.due_on.slice(0,10)<today?'<span class="is-late">Overdue</span>':t.due_on.slice(0,10)===today?'Due today':'Due '+esc(new Intl.DateTimeFormat('en-CA',{month:'short',day:'numeric'}).format(new Date(`${t.due_on.slice(0,10)}T12:00`)))):'No due date';
        const tasks=d.low_stock.length?`<section class="dash-panel"><div class="dash-panel-head"><h2>Stock</h2><a href="/admin/products" data-route="products">Products</a></div><a class="stock-note" href="/admin/products" data-route="products">${icon('box-open')}<span>${d.low_stock.length===1?`${esc(d.low_stock[0].name)} is running low`:`${d.low_stock.length} products are running low`}</span></a></section>`:'';
        const max=Math.max(1,...d.week.map(x=>x.count)), total=d.week.reduce((sum,x)=>sum+x.count,0);
        const week=d.week.length&&total?`<section class="dash-panel"><div class="dash-panel-head"><h2>Last 7 days</h2><span>${total} visits</span></div><div class="week" role="img" aria-label="${esc(d.week.map(x=>`${x.day}: ${x.count}`).join(', '))}">${d.week.map(x=>`<div class="${x.date===today?'is-today':''}"><b>${x.count}</b><i style="height:${x.count/max*100}%"></i><span>${esc(x.day)}</span></div>`).join('')}</div></section>`:'';
        const calls=window.ClinicPlus&&d.follow_ups?window.ClinicPlus.dashCalls(d):'';
        return tasks||week||calls?`<div class="dash-side">${calls}${tasks}${week}</div>`:'';
    }
    function subnav(module) { return `<div class="subnav">${Object.entries(boot.modules).filter(([,d])=>d.parent===module).map(([k,d])=>`<a href="/admin/${k}" data-route="${k}">${esc(d.title)}</a>`).join('')}</div>`; }
    function display(row,key,definition={}) {
        if(key.endsWith('_cents'))return esc(new Intl.NumberFormat('en-CA',{style:'currency',currency:row.currency||boot.settings.currency}).format(Number(row[key]||0)/100));
        if(key==='status'||key==='priority')return badge(row[key]);
        if(key==='photo_url')return /^https?:\/\//i.test(row[key]||'')?`<a href="${esc(row[key])}" target="_blank" rel="noopener noreferrer">Open photo ↗</a>`:esc(row[key]||'—');
        if(key==='image_path')return row[key]?`<img class="thumb" src="/${esc(row[key])}" alt="">`:'<span class="thumb is-empty">'+icon('image')+'</span>';
        if(key==='photo')return `<a href="/api/photos/${row.id}/file" target="_blank" rel="noopener">Open private file ↗</a>`;
        if(key==='bookable')return row.takes_bookings?'Yes':'No';
        if(key==='contact')return [row.phone&&`<a href="tel:${esc(String(row.phone).replace(/[^\d+]/g,''))}">${esc(row.phone)}</a>`,row.email&&`<a href="mailto:${esc(row.email)}">${esc(row.email)}</a>`].filter(Boolean).join('<br>')||'—';
        if(key==='message'){const text=String(row[key]||'');return esc(text.length>90?text.slice(0,90).trimEnd()+'…':text||'—');}
        if(row[key+'_label'])return esc(row[key+'_label']);
        if(definition.fields?.[key]?.type==='checkbox'||typeof row[key]==='boolean')return row[key]?'Yes':'No';
        if(key==='working_days'&&Array.isArray(row[key]))return esc(row[key].map(day=>weekdays[day].slice(0,3)).join(', '));
        if(key==='done_by')return row.done_by?.length?esc(row.done_by.join(', ')):'<span class="nobody">No one yet</span>';
        if(Array.isArray(row[key]))return esc(row[key].join(', '));
        return esc(row[key]??'—');
    }
    /** Every column a contacts sheet brings, so what was imported can be checked in the table. */
    const clientColumns=['name','client_number','phone','phone_type','first_name','middle_name','last_name','phonetic_first_name','phonetic_middle_name','phonetic_last_name','name_prefix','name_suffix','nickname','file_as','organization_name','organization_title','organization_department','birth_date','notes','photo_url','labels','email','phone_2','phone_2_type','address','other_details','status'];
    function columns(module) {
        const custom={clients:clientColumns,invoices:['number','client_id','total_cents','paid_cents','balance_cents','status'],client_packages:['client_id','package_id','sessions_total','sessions_used','expires_on'],products:['image_path','name','sku','price_cents','stock','status'],service_categories:['image_path','name','color'],follow_ups:['due_on','client_id','service_id','reason','assigned_to','status'],gift_cards:['code','recipient_name','kind','balance_cents','expires_on','status'],orders:['number','client_id','total_cents','created_at','status'],appointments:['starts_at','client_id','service_id','staff_id','status'],treatment_records:['appointment_id','assessment','follow_up_on','status'],consents:['client_id','appointment_id','form_template_id','signed_name','signed_at'],stock_movements:['product_id','quantity','reason','batch','expires_on'],message_outbox:['client_id','channel','subject','status','created_at'],audit_logs:['user_id','action','entity','entity_id','created_at'],memberships:['client_id','membership_plan_id','starts_on','expires_on','status'],photos:['client_id','caption','stage','taken_on','photo'],campaigns:['name','channel','audience','scheduled_at','status'],services:['image_path','name','category_id','duration','price_cents','done_by','status'],users:['name','email','role_id','active','bookable'],website_messages:['created_at','name','contact','topic','message','status'],website_faqs:['sort_order','question','status']};
        return custom[module] || Object.keys(boot.modules[module].fields).filter(k=>!['password','content','body','notes','description','benefits'].includes(k)).slice(0,5);
    }
    function rowActions(module,row) {
        const d=boot.modules[module],actions=[];
        const add=(key,hint,glyph,state='')=>actions.push(`<button type="button" class="row-action ${state}" data-${key}="${row.id}" data-hint="${esc(hint)}" aria-label="${esc(row.name?`${hint}: ${row.name}`:hint)}">${icon(glyph)}</button>`);
        if(module==='invoices'){add('invoice','Open invoice','file-invoice-dollar');if(d.can_edit)add('payment','Take payment','cash-register');}
        else {
            if(module==='clients')add('client','Open profile','eye');else add('detail','View details','eye');
            if(d.can_edit&&!d.immutable&&!d.readonly&&!(module==='treatment_records'&&row.status==='finalized')&&!(module==='users'&&!row.can_change))add('edit','Edit','pen');
            if(module==='users'&&d.can_edit&&row.bookable)add('hours',row.has_profile?'Services & hours':'Add services & hours','clock',row.has_profile?'':'is-needed');
            if(module==='campaigns'&&d.can_edit&&row.status==='draft')add('prepare','Prepare messages','paper-plane');
            if(module==='leads'&&d.can_edit&&boot.modules.clients?.can_create&&!row.client_id)add('convert','Make this lead a client','user-plus');
            if(module==='waitlist'&&boot.modules.appointments?.can_create&&['waiting','contacted'].includes(row.status))add('waitlist','Book visit','calendar-plus');
            if(d.can_delete)add('delete','Delete','trash-alt','is-danger');
        }
        return `<div class="row-actions">${actions.join('')}</div>`;
    }
    async function listPage(run = navigationId) {
        const module=current,d=boot.modules[module];
        $('#content').innerHTML=heading(d.title,({clients:'One connected record for every client.',services:'Your treatments, timing, prices and who can do them.',products:'Know what’s in stock. Keep every movement accounted for.',invoices:'Connected invoices, payments and outstanding balances.',treatment_records:'Document care, preserve history, and follow through.',menu_items:'A permission-aware navigation tree, organized your way.',users:'Who can sign in, what they can open, and who clients can book.',website_messages:'Messages from the contact form on your website. Call or email back, then set the status to Answered.',website_faqs:'The questions and answers on your website. The lowest position shows first.'}[module] || 'Connected records. Clear history. Everything in its place.'),!d.readonly?(module==='clients'&&d.can_create?`<a class="btn btn-light" href="/admin/clients/import" data-import-open>${icon('file-upload')} Import clients</a>`:'')+newButton(module,module==='invoices'?'Create invoice':'Add '+(recordNames[module]||'record')):'')+subnav(module)+(module==='campaigns'||module==='message_outbox'?'<div class="note-banner">Messages are prepared locally. Email, SMS and WhatsApp delivery require a connected provider.</div>':'')+`<div class="toolbar"><input id="record-search" class="form-control toolbar-search" type="search" placeholder="Search ${esc(d.title.toLowerCase())}…" value="${esc(search)}" aria-label="Search records"><span class="muted" id="result-count"></span></div><section class="panel" id="record-list"><div class="loading-state">Loading records…</div></section>`;
        await loadRows(run);
        if(module==='clients'&&d.can_create)await window.ClientImport?.banner(run);
        if(module==='clients')await window.ClinicPlus?.waitingAccounts(run);
    }
    async function loadRows(run = navigationId) {
        const noEmailMark=`<span class="no-email" role="img" aria-label="No email" title="No email: this client cannot log in. Ask for their email.">${icon('envelope')}</span>`;
        const module=current;const result=await api(`modules/${module}?page=${page}&search=${encodeURIComponent(search)}`);if(run!==navigationId||module!==current)return;rows=result.rows;
        $('#unlinked')?.remove();if(result.unlinked?.length)$('.toolbar').insertAdjacentHTML('beforebegin',`<div class="note-banner" id="unlinked">Clients can book <strong>${esc(result.unlinked.join(', '))}</strong>, but there is no user with that name. Add a user with the same name to manage their services and hours.</div>`);
        $('#result-count').textContent=`${result.total} ${result.total===1?'record':'records'}`;const d=boot.modules[module], cols=columns(module);
        $('#record-list').innerHTML=(rows.length?`<div class="table-responsive${module==='clients'?' is-sheet has-actions':''}"><table class="table"><thead><tr>${cols.map(k=>`<th>${esc(({users:{role_id:'User type',bookable:'Clients can book'},website_messages:{created_at:'Received',contact:'Phone / email'}}[module]?.[k])||extraLabels[k]||d.fields[k]?.label||title(k.replace(/_cents$/,'').replace(/_id$/,'')))}</th>`).join('')}<th>Actions</th></tr></thead><tbody>${rows.map(r=>`<tr>${cols.map(k=>module==='clients'&&!['status','photo_url'].includes(k)?`<td><span class="cell" title="${esc(r[k]??'')}">${k==='name'&&!r.email?noEmailMark:''}${display(r,k,d)}</span></td>`:`<td>${display(r,k,d)}</td>`).join('')}<td>${rowActions(module,r)}</td></tr>`).join('')}</tbody></table></div>`:empty())+`<div class="table-footer"><span>Page ${result.page} of ${result.last_page}</span><div><button class="btn btn-light btn-sm" data-page="${page-1}" ${page<=1?'disabled':''}>← Previous</button> <button class="btn btn-light btn-sm" data-page="${page+1}" ${page>=result.last_page?'disabled':''}>Next →</button></div></div>`;
    }
    function openDialog(name,html) { $('#editor-title').textContent=name;$('#editor-body').innerHTML=html;if(!$('#editor').open)$('#editor').showModal();$('#editor-body').scrollTop=0; }
    function closeDialog() { $('#editor').close(); }
    const extraLabels={client_number:'Client no.',done_by:'Who does it',image_path:'Picture',stock:'In stock',number:'Order',created_at:'Placed',balance_cents:'Balance',recipient_name:'For',code:'Code'};
    const recordNames={clients:'client',users:'user',services:'treatment',service_categories:'category',form_templates:'consent form',consents:'signed consent',products:'product',suppliers:'supplier',packages:'package',rooms:'room',payment_methods:'payment method',staff:'practitioner',website_messages:'message',website_faqs:'question'};
    function formFooter(label='Save record') { return `<div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary" type="submit">${esc(label)} →</button></div>`; }
    function detailHtml(record, definition = {}) {
        return `<div class="detail-grid">${Object.entries(record).filter(([k])=>!k.endsWith('_label')&&!['path','request_id','password','remember_token','branch_id'].includes(k)).map(([k,v])=>`<div class="detail-item"><small>${esc(definition.fields?.[k]?.label||extraLabels[k]||title(k.replace(/_cents$/,'').replace(/_id$/,'')))}</small><span>${display(record,k,definition)}</span></div>`).join('')}</div>`;
    }
    const weekdays = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    function fieldHtml(key, field, value) {
        const required=field.rules.includes('required')||field.rules.includes('accepted'), type=field.type,note=field.hint?`<small class="field-note" id="note-${key}">${esc(field.hint)}</small>`:'';let input='',attributes=`name="${key}" id="field-${key}" ${required?'required':''} ${note?`aria-describedby="note-${key}"`:''}`;
        if(type==='checkbox'&&note)return `<label class="check-label full is-choice"><input type="checkbox" ${attributes} value="1" ${value?'checked':''}><span>${esc(field.label)}${note}</span></label>`;
        if(type==='checkbox')return `<label class="check-label"><input type="checkbox" ${attributes} value="1" ${value?'checked':''}>${esc(field.label)}</label>`;
        if(type==='image'){const current=value?'/'+String(value).replace(/^\//,''):'';return `<div class="full image-field"><span>${esc(field.label)}</span><div class="image-pick"><span class="image-now">${current?`<img src="${esc(current)}" alt="">`:icon('image')}</span><div><input class="form-control" type="file" name="${key}" id="field-${key}" accept="image/jpeg,image/png,image/webp" ${note?`aria-describedby="note-${key}"`:''}>${current?'<label class="check-line"><input type="checkbox" name="remove_image" value="1"> Remove this picture</label>':''}${note}</div></div></div>`;}
        if(type==='signature')return `<div class="full sign-field"><span>${esc(field.label)} <b class="muted">*</b></span><signature-pad name="${key}" signer="signed_name"></signature-pad></div>`;
        if(type==='textarea')input=`<textarea class="form-control" ${attributes}>${esc(value||'')}</textarea>`;
        else if(type==='reference'||type==='multireference')input=`<select class="form-control" data-remote ${attributes} ${type==='multireference'?'multiple size="4"':''}><option value="">Select…</option></select>`;
        else if(type==='select'||type==='multiselect')input=`<select class="form-control" ${attributes} ${type==='multiselect'?'multiple size="4"':''}>${field.options.map(entry=>{const [option,label]=Array.isArray(entry)?entry:[entry,key==='working_days'?weekdays[entry]:title(entry)];return `<option value="${esc(option)}" ${(Array.isArray(value)?value.map(String).includes(String(option)):String(value)===String(option))?'selected':''}>${esc(label)}</option>`;}).join('')}</select>`;
        else { if(type==='money'&&value!==undefined)value=Number(value)/100;if(type==='datetime-local')value=value?dateTime(value):(required?dateTime():'');if(type==='time'&&value)value=String(value).slice(0,5);if(type==='password')value='';input=`<input class="form-control" ${attributes} type="${type==='money'?'number':type}" ${type==='money'?'step="0.01" min="0"':''} ${type==='file'?'accept="image/jpeg,image/png,image/webp,application/pdf"':`value="${esc(value??(type==='color'?'#739d92':''))}"`}>`; }
        return `<label class="${type==='textarea'?'full':''}" for="field-${key}">${esc(field.label)}${required?' <span class="muted">*</span>':''}${input}${note}</label>`;
    }
    async function fillReference(module,key,value,term='') {
        const select=$(`#field-${key}`);if(!select)return;select.dataset.term=term;const client=key==='appointment_id'&&module!=='appointments'?($('#field-client_id')?.value||''):'';const choices=await api(`modules/${module}/lookup/${key}?search=${encodeURIComponent(term)}&ids=${encodeURIComponent([value].flat().filter(Boolean).join(','))}${client?`&client=${encodeURIComponent(client)}`:''}`);if(!select.isConnected||select.dataset.term!==term)return;
        const selected=Array.isArray(value)?value.map(String):[String(value??'')];select.innerHTML=(!select.multiple?'<option value="">Select…</option>':'')+choices.map(o=>`<option value="${o.id}" ${selected.includes(String(o.id))?'selected':''}>${esc(o.label)}</option>`).join('');
    }
    /** The fields marked "more", folded away. They open by themselves when one already holds something. */
    function moreFields(d,values) {
        const more=Object.entries(d.fields).filter(([,f])=>f.more);if(!more.length)return '';
        return `<details class="form-more" ${more.some(([key])=>values[key])?'open':''}><summary>More details</summary><div class="form-grid">${more.map(([key,f])=>fieldHtml(key,f,values[key])).join('')}</div></details>`;
    }
    /** Typing the first, middle or last name fills the full name, unless the full name was written differently. */
    function linkNameFields(form) {
        const parts=['first_name','middle_name','last_name'].map(name=>form.elements[name]),full=form.elements.name;
        const joined=()=>parts.map(input=>input.value.trim()).filter(Boolean).join(' ');
        let follows=!full.value||full.value===joined();
        full.addEventListener('input',()=>{follows=!full.value||full.value===joined();});
        parts.forEach(input=>input.addEventListener('input',()=>{if(follows)full.value=joined();}));
    }
    async function editRecord(module,record={},defaults={}) {
        if(module==='invoices')return invoiceForm();if(module==='roles')return roleForm();
        const d=boot.modules[module];if(!d)throw new Error('You do not have access to this module.');
        const values={status:'active',duration:60,buffer:10,online_booking:1,active:1,working_days:['1','2','3','4','5','6'],starts_on:dateOnly(),taken_on:dateOnly(),due_on:dateOnly(),...defaults,...record};
        if(module==='appointments'&&!record.id)values.status='confirmed';if(module==='tasks'&&!record.id)values.status='open';if(module==='treatment_records'&&!record.id)values.status='draft';if(module==='waitlist'&&!record.id)values.status='waiting';if(module==='website_messages'&&!record.id)values.status='new';if(module==='website_faqs'&&!record.id)values.sort_order=Math.max(0,...rows.map(row=>Number(row.sort_order)||0))+10;
        openDialog(`${record.id?'Edit':'New'} ${recordNames[module]||d.title.toLowerCase()}`,`<form id="record-form"><div class="form-error" role="alert"></div><div class="form-grid">${Object.entries(d.fields).filter(([,f])=>!f.more).map(([key,f])=>fieldHtml(key,module==='users'&&key==='password'&&!record.id?{...f,label:'Password (at least 12 characters)',rules:'required|string|min:12'}:f,values[key])).join('')}</div>${moreFields(d,values)}${module==='consents'?'<p class="form-hint">The exact form text and version are stored with this acknowledgement. Record only an acknowledgement actually given by the client.</p>':''}${module==='appointments'?'<p class="form-hint">Availability includes working hours, breaks, practitioner, client, room and device conflicts. Completing a visit requires a finalized treatment record and any required consent.</p>':''}${module==='appointments'&&!record.id?['waitlist_id','follow_up_id'].filter(k=>values[k]).map(k=>`<input type="hidden" name="${k}" value="${esc(values[k])}">`).join(''):''}${formFooter('Save '+(recordNames[module]||'record'))}</form>`);
        const form=$('#record-form'),requestId=crypto.randomUUID();form.querySelector('[type=submit]').disabled=true;
        await Promise.all(Object.entries(d.fields).filter(([,f])=>f.source).map(([key])=>fillReference(module,key,values[key])));
        const clientPick=form.querySelector('#field-client_id');if(module!=='appointments'&&clientPick&&form.querySelector('#field-appointment_id')){if(clientPick.value)await fillReference(module,'appointment_id',values.appointment_id);clientPick.addEventListener('change',()=>fillReference(module,'appointment_id',form.querySelector('#field-appointment_id').value).catch(error=>toast(error.message,true)));}
        form.querySelectorAll('select[data-remote]').forEach(select=>select.addEventListener('pick:search',e=>fillReference(module,select.name,Array.from(select.selectedOptions).map(o=>o.value),e.detail).catch(error=>toast(error.message,true))));
        if(module==='clients')linkNameFields(form);
        if(module==='appointments')await linkBookingForm(values);if(module==='users')linkUserForm(form,record);if(module==='services')await linkTreatmentForm(form,record);if(module==='consents')await linkConsentForm(form);
        form.addEventListener('submit',async event=>{
            event.preventDefault();const submit=form.querySelector('[type=submit]');submit.disabled=true;form.querySelector('.form-error').textContent='';
            try {
                const data=new FormData(form);Object.entries(d.fields).forEach(([key,f])=>{if(f.type==='checkbox')data.set(key,form.elements[key].checked?'1':'0');if(['multiselect','multireference'].includes(f.type)){const vals=Array.from(form.elements[key].selectedOptions).map(o=>o.value);data.delete(key);vals.forEach(v=>data.append(key+'[]',v));}});
                data.set('request_id',requestId);if(record.id)data.set('_method','PUT');
                const result=await api(`modules/${module}${record.id?'/'+record.id:''}`,{method:'POST',body:data});const person=module==='users'&&form.elements.bookable.checked&&!record.has_profile?result.id:null;
                if(!person)closeDialog();toast(result.message);bookingOptions=null;if(['menu_items','users'].includes(module))await refreshBootstrap();await reloadCurrent();if(person)await hoursForm(person);
            }catch(error){form.querySelector('.form-error').textContent=error.message;submit.disabled=false;}
        });
        form.dataset.ready='true';form.querySelector('[type=submit]').disabled=false;
    }
    function workingDays(days) {
        const list=[...days].sort((a,b)=>a-b),short=list.map(day=>weekdays[day].slice(0,3));
        if(list.length===7)return 'Every day';
        return list.length>2&&list.every((day,i)=>!i||day===list[i-1]+1)?`${short[0]} to ${short.at(-1)}`:short.join(', ');
    }
    async function userDetail(user) {
        const d=boot.modules.users,p=user.bookable&&user.has_profile?await api(`booking-profiles/${user.id}`):null;
        const facts=items=>`<dl class="booking-facts">${items.map(([name,value])=>`<div><dt>${name}</dt><dd>${esc(value)}</dd></div>`).join('')}</dl>`;
        const account=[['Email',user.email],['Phone',user.phone||'Not added'],['Active',user.active?'Yes':'No'],['Clients can book',user.takes_bookings?'Yes':'No'],['Organization',user.organization_id_label]];
        const work=p?`${facts([['Working days',workingDays(p.working_days)],['Working hours',`${clock(p.starts_at)} to ${clock(p.ends_at)}`],['Break',p.break_start?`${clock(p.break_start)} to ${clock(p.break_end)}`:'No break']])}
            <div class="user-does">${p.categories.filter(c=>c.selected).map(c=>`<section><h4><i style="background:${esc(c.color)}"></i>${esc(c.name)}</h4><ul>${c.services.filter(s=>s.selected).map(s=>`<li>${esc(s.name)}</li>`).join('')}</ul></section>`).join('')}</div>`
            :user.bookable?'<p class="list-note">Services and hours are not filled in yet, so clients cannot book this person.</p>':'';
        openDialog(user.name,`<p class="user-type">${esc(user.role_id_label)}</p>${facts(account)}${work}<div class="form-actions">${d.can_edit&&user.bookable?`<button type="button" class="btn btn-light" data-hours="${user.id}">Services & hours</button>`:''}${d.can_edit&&user.can_change?`<button type="button" class="btn btn-primary" data-edit="${user.id}">Edit user</button>`:'<button type="button" class="btn btn-light" data-close>Close</button>'}</div>`);
    }
    function linkUserForm(form,record) {
        const {bookable,role_id:type,active}=form.elements,label=bookable.closest('label'),submit=form.querySelector('[type=submit]'),upcoming=Number(record.upcoming_bookings||0);
        let chosen=!!record.id;
        label.classList.add('full','is-choice');label.insertAdjacentHTML('afterend','<p class="full choice-note" role="status"></p>');
        const note=form.querySelector('.choice-note');
        const update=()=>{
            const next=bookable.checked&&!record.has_profile,stops=upcoming&&!(bookable.checked&&active.checked);
            note.textContent=stops?`${upcoming} upcoming ${upcoming===1?'booking stays':'bookings stay'} on the calendar. No new ones will be taken.`:next?'Next, you choose their treatments and working hours.':'';
            note.classList.toggle('is-warning',!!stops);submit.textContent=next?'Save and continue →':'Save user →';
        };
        type.addEventListener('change',()=>{if(!chosen)bookable.checked=/doctor|practitioner/i.test(type.selectedOptions[0]?.textContent||'');update();});
        bookable.addEventListener('change',()=>{chosen=true;update();});active.addEventListener('change',update);update();
    }
    async function linkTreatmentForm(form,record) {
        const {category_id:category,duration,buffer,price_cents:price,requires_consent:consent,booking_consent_template_id:template}=form.elements;
        const noForms=template.options.length<2,hints=boot.modules.services.fields,people=record.done_by||[];
        const say=(key,text,warning=false)=>{const note=$(`#note-${key}`);note.innerHTML=text||esc(hints[key].hint);note.classList.toggle('is-warning',warning);};
        const showTime=()=>{const work=Number(duration.value),clean=Number(buffer.value);say('buffer',work&&clean?`The calendar is blocked for ${work+clean} minutes: ${work} treatment + ${clean} clean-up.`:'');};
        const showForms=()=>{
            say('requires_consent',noForms&&consent.checked?'You have no consent forms yet. Create one under Forms & consent first, or these visits cannot be completed.':'',noForms&&consent.checked);
            say('booking_consent_template_id',noForms?'You have no consent forms yet. Create one under Forms & consent and it will show here.':'');
        };
        const where=boot.modules.users?.can_edit?'<a href="/admin/users" target="_blank" rel="noopener">Users</a> → Services & hours':'Users → Services & hours (ask a manager)';
        const steps=people.length?`To change this, open ${where}.`:`${record.id?'Open':'After saving, open'} ${where} and tick it for each person who does it. Until then clients cannot book it.`;
        price.closest('label').insertAdjacentHTML('afterend',`<div class="people-line"><span>Who does it</span><p class="${people.length?'':'is-empty'}">${people.length?esc(people.join(', ')):'No one yet'}</p><small class="field-note">${steps}</small></div>`);
        [duration,buffer].forEach(input=>input.addEventListener('input',showTime));consent.addEventListener('change',showForms);
        showTime();showForms();scheduleEditor(form);
    }
    /**
     * Days and times a treatment is offered, kept as JSON in the hidden "hours" field. With none, it follows the
     * working hours of the people who do it. Shows the start times clients will see on the first day.
     */
    function scheduleEditor(form){
        const field=form.elements.hours,gap=form.elements.slot_minutes,{duration,buffer}=form.elements;if(!field)return;
        const order=[1,2,3,4,5,6,0],clinicGap=Number(boot.settings.booking_slot_minutes)||15;
        const every=m=>({60:'every hour',90:'every 1½ hours',120:'every 2 hours'})[m]||`every ${m} minutes`;
        if(gap)gap.options[0].textContent=`Clinic default (${every(clinicGap)})`;
        let saved=[];try{saved=JSON.parse(field.value||'[]');}catch{saved=[];}
        let mode=saved.length?'own':'team';
        field.closest('label').hidden=true;
        const box=document.createElement('div');box.className='full sched';
        box.innerHTML=`<div class="sched-head"><strong>Days and times</strong><small>When this treatment can be booked, online and by staff. The last visit must end by the closing time.</small></div>
            <div class="sched-mode" role="group" aria-label="Days and times"><button type="button" data-mode="team" title="Bookable whenever someone who does it is working">${icon('user-friends')} Team’s working hours</button><button type="button" data-mode="own" title="Choose the days and times yourself">${icon('calendar-alt')} Its own days and times</button></div>
            <div class="sched-days" data-days>${order.map(d=>`<div class="sched-day" data-day="${d}"><label class="sched-name"><input type="checkbox" data-on aria-label="Offer on ${weekdays[d]}">${weekdays[d].slice(0,3)}</label><div class="sched-ranges" data-ranges></div><button type="button" class="icon-button" data-add title="Add another time on ${weekdays[d]}" aria-label="Add another time on ${weekdays[d]}">${icon('plus')}</button></div>`).join('')}</div>
            <p class="sched-preview" data-preview aria-live="polite"></p>`;
        field.closest('label').after(box);
        const days=box.querySelector('[data-days]'),toMin=t=>minutes(t),later=(t,add)=>clockFromMinutes(Math.min(toMin(t)+add,23*60+45));
        const range=(from,to)=>`<span class="sched-range"><input type="time" data-from value="${esc(from)}" aria-label="From" step="900"><span>to</span><input type="time" data-to value="${esc(to)}" aria-label="Until" step="900"><button type="button" class="icon-button" data-remove title="Remove this time" aria-label="Remove this time">${icon('times')}</button></span>`;
        const dayBox=d=>days.querySelector(`[data-day="${d}"]`);
        const sync=day=>{const on=day.querySelector('[data-on]').checked,count=day.querySelectorAll('.sched-range').length;day.classList.toggle('is-on',on);day.querySelector('[data-add]').hidden=!on||count>=6;};
        const fill=list=>{days.querySelectorAll('[data-day]').forEach(day=>{const mine=list.filter(r=>r.day===Number(day.dataset.day));day.querySelector('[data-on]').checked=mine.length>0;day.querySelector('[data-ranges]').innerHTML=mine.map(r=>range(r.from,r.to)).join('');sync(day);});};
        const read=()=>[...days.querySelectorAll('[data-day]')].flatMap(day=>day.querySelector('[data-on]').checked?[...day.querySelectorAll('.sched-range')].map(r=>({day:Number(day.dataset.day),from:r.querySelector('[data-from]').value,to:r.querySelector('[data-to]').value})).filter(r=>r.from&&r.to):[]);
        const preview=list=>{
            const out=box.querySelector('[data-preview]'),step=Number(gap?.value)||clinicGap,need=(Number(duration.value)||0)+(Number(buffer.value)||0);
            if(mode==='team'){out.innerHTML=`Start times ${esc(every(step))}, while someone who does it is working.`;return;}
            if(!list.length){out.innerHTML='<span class="is-warning">No days chosen yet. Until you add one, it follows the team’s working hours.</span>';return;}
            const first=[...list].sort((a,b)=>order.indexOf(a.day)-order.indexOf(b.day))[0].day,times=[];
            list.filter(r=>r.day===first).forEach(r=>{for(let t=toMin(r.from);t+need<=toMin(r.to);t+=step)times.push(t);});
            out.innerHTML=times.length?`<strong>${weekdays[first]}</strong> start times: ${times.slice(0,10).map(t=>clock(clockFromMinutes(t))).join(' · ')}${times.length>10?' …':''}`:`<span class="is-warning">On ${weekdays[first]} no visit fits: one visit takes ${need} minutes with clean-up.</span>`;
        };
        const write=()=>{const list=mode==='own'?read():[];field.value=mode==='own'?JSON.stringify(list):'';preview(list);};
        const setMode=next=>{mode=next;box.querySelectorAll('[data-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.mode===mode)));days.hidden=mode!=='own';
            if(mode==='own'&&!read().length)fill([1,2,3,4,5].map(day=>({day,from:'10:00',to:'18:00'})));write();};
        fill(saved);setMode(mode);
        box.addEventListener('click',event=>{
            const t=event.target.closest('[data-mode],[data-add],[data-remove]');if(!t)return;
            if(t.dataset.mode!==undefined)return setMode(t.dataset.mode);
            const day=t.closest('[data-day]'),list=day.querySelector('[data-ranges]');
            if(t.dataset.add!==undefined){const last=[...list.querySelectorAll('[data-to]')].pop()?.value||'10:00';list.insertAdjacentHTML('beforeend',range(last,later(last,120)));}
            else{t.closest('.sched-range').remove();if(!list.children.length)day.querySelector('[data-on]').checked=false;}
            sync(day);write();
        });
        box.addEventListener('change',event=>{
            const on=event.target.closest('[data-on]');
            if(on){const day=on.closest('[data-day]'),list=day.querySelector('[data-ranges]');if(on.checked&&!list.children.length){const like=read()[0];list.innerHTML=range(like?.from||'10:00',like?.to||'18:00');}if(!on.checked)list.innerHTML='';sync(day);}
            write();
        });
        [duration,buffer,gap].forEach(input=>input?.addEventListener('input',write));gap?.addEventListener('change',write);
    }
    async function linkConsentForm(form) {
        const template=form.elements.form_template_id,{rows:forms}=await api('modules/form_templates?per_page=500');
        template.closest('label').insertAdjacentHTML('afterend','<div class="full consent-terms" tabindex="0" hidden></div>');
        const terms=form.querySelector('.consent-terms'),show=()=>{const chosen=forms.find(f=>String(f.id)===template.value);terms.hidden=!chosen;terms.textContent=chosen?.content||'';};
        if(!template.value&&template.options.length===2){template.selectedIndex=1;template.dispatchEvent(new Event('change',{bubbles:true}));}
        template.addEventListener('change',show);show();
    }
    function consentDetail(consent) {
        const signed=new Date(consent.signed_at.replace(' ','T')).toLocaleString('en-CA',{day:'numeric',month:'long',year:'numeric',hour:'numeric',minute:'2-digit'});
        const booking=consent.appointment_id?`AM-${String(consent.appointment_id).padStart(6,'0')}, ${(consent.appointment_id_label||'').split(' · ')[2]||''}`.replace(/, $/,''):'Not linked to a booking';
        const facts=[['Client',consent.client_id_label],['Booking',booking],['Signed',`${signed}, ${consent.recorded_by?'at the clinic':'online'}`],['Form version',consent.version]];
        openDialog(consent.form_template_id_label,`<dl class="booking-facts consent-facts">${facts.map(([name,value])=>`<div><dt>${name}</dt><dd>${esc(value)}</dd></div>`).join('')}</dl>
            <div class="consent-terms" tabindex="0">${esc(consent.template_snapshot)}</div>${consent.responses?`<div class="consent-answers"><h4>Client’s answers</h4><p>${esc(consent.responses)}</p></div>`:''}
            <div class="consent-sign">${consent.signature?`<signature-ink ink="${esc(consent.signature)}" label="Signature of ${esc(consent.signed_name)}"></signature-ink>`:'<p class="list-note">Signed with a typed name only. This consent was recorded before drawn signatures.</p>'}<strong>${esc(consent.signed_name)}</strong></div>
            <div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button></div>`);
    }
    async function hoursForm(id) {
        const p=await api(`booking-profiles/${id}`);
        if(!p.categories.length)return openDialog(`Services & hours for ${p.name}`,`<p class="list-intro">Treatments are grouped in categories, such as Skin or Laser. Add your first category, then come back to choose what <strong>${esc(p.name)}</strong> does.</p><div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button>${boot.modules.service_categories?.can_create?'<button type="button" class="btn btn-primary" data-route="service_categories">Open categories</button>':''}</div>`);
        const time=(key,label,required=true)=>`<label>${label}<input class="form-control" type="time" name="${key}" value="${esc(p[key])}" ${required?'required':''}></label>`;
        openDialog(`Services & hours for ${p.name}`,`<form id="hours-form"><div class="form-error" role="alert"></div>
            <fieldset class="hours-part"><legend>Specialty</legend><p>Tick a category to include all its treatments. Open it to remove any they do not do.</p>
                <ul class="does">${p.categories.map(c=>`<li data-group="${c.id}"><div class="does-row"><label class="check-line"><input type="checkbox" data-category value="${c.id}" ${c.selected?'checked':''}><i style="background:${esc(c.color)}"></i>${esc(c.name)}</label>${c.services.length?`<button type="button" class="does-more" aria-expanded="false" aria-controls="does-${c.id}"><span></span>${icon('angle-down')}</button>`:'<small>No treatments yet</small>'}</div>
                    ${c.services.length?`<div class="does-list" id="does-${c.id}" hidden>${c.services.map(s=>`<label class="check-line"><input type="checkbox" data-service value="${s.id}" ${s.selected?'checked':''}>${esc(s.name)}</label>`).join('')}</div>`:''}</li>`).join('')}</ul></fieldset>
            <fieldset class="hours-part"><legend>Working days</legend><div class="days">${weekdays.map((day,i)=>`<label><input type="checkbox" name="day" value="${i}" ${p.working_days.includes(i)?'checked':''} aria-label="${day}"><span aria-hidden="true">${day.slice(0,3)}</span></label>`).join('')}</div></fieldset>
            <div class="hours-times">${time('starts_at','Work starts')}${time('ends_at','Work ends')}${time('break_start','Break starts',false)}${time('break_end','Break ends',false)}<label>Calendar colour<input class="form-control" type="color" name="color" value="${esc(p.color)}"></label></div>
            ${formFooter('Save')}</form>`);
        const form=$('#hours-form'),picked=selector=>Array.from(form.querySelectorAll(selector+':checked')).map(el=>Number(el.value));
        const count=group=>{const all=group.querySelectorAll('[data-service]'),on=group.querySelectorAll('[data-service]:checked').length,label=group.querySelector('.does-more span');if(label)label.textContent=on?`${on} of ${all.length} treatments`:`${all.length} ${all.length===1?'treatment':'treatments'}`;};
        form.querySelectorAll('[data-group]').forEach(group=>{
            const category=group.querySelector('[data-category]'),services=Array.from(group.querySelectorAll('[data-service]')),more=group.querySelector('.does-more');
            category.addEventListener('change',()=>{services.forEach(s=>{s.checked=category.checked;});count(group);});
            services.forEach(s=>s.addEventListener('change',()=>{category.checked=services.some(x=>x.checked);count(group);}));
            more?.addEventListener('click',()=>{const list=group.querySelector('.does-list');list.hidden=!list.hidden;more.setAttribute('aria-expanded',String(!list.hidden));});count(group);
        });
        form.addEventListener('submit',async event=>{
            event.preventDefault();const submit=form.querySelector('[type=submit]'),error=form.querySelector('.form-error');submit.disabled=true;error.textContent='';
            const data={category_ids:picked('[data-category]'),service_ids:picked('[data-service]'),working_days:picked('[name=day]'),color:form.elements.color.value};
            ['starts_at','ends_at','break_start','break_end'].forEach(key=>{data[key]=form.elements[key].value||null;});
            try{const result=await api(`booking-profiles/${id}`,{method:'PUT',body:JSON.stringify(data)});closeDialog();toast(result.message);bookingOptions=null;await reloadCurrent();}
            catch(failure){error.textContent=failure.message;submit.disabled=false;$('#editor-body').scrollTop=0;}
        });
    }
    async function getBookingOptions(){return bookingOptions ||= await api('appointments/options');}
    async function linkBookingForm(values) {
        const options=await getBookingOptions(),service=$('#field-service_id'),staff=$('#field-staff_id'),client=$('#field-client_id'),packages=$('#field-client_package_id');
        const replace=(el,items,selected,blank=true,label=x=>x.name)=>{el.innerHTML=(blank?'<option value="">None</option>':'')+items.map(x=>`<option value="${x.id}" ${String(selected)===String(x.id)?'selected':''}>${esc(label(x))}</option>`).join('');};
        if(!values.service_id&&values.staff_id)values.service_id=options.services.find(s=>options.assignments.some(a=>a.service_id===s.id&&a.staff_id===Number(values.staff_id)))?.id;
        replace(service,options.services.filter(s=>s.id===Number(values.service_id)||options.assignments.some(a=>a.service_id===s.id&&options.staff.some(x=>x.id===a.staff_id))),values.service_id,false,s=>`${s.name} · ${s.duration} min · ${money(s.price_cents)}`);
        /* The practitioner list holds everyone who does the treatment; the time picker below shows who of them is free. */
        function update(serviceChanged=false){const s=options.services.find(x=>x.id===Number(service.value));if(!s)return;const keep=Number(values.staff_id)||null,previous=staff.value||keep||'';const team=options.staff.filter(x=>options.assignments.some(a=>a.service_id===s.id&&a.staff_id===x.id));if(values.id&&keep&&s.id===Number(values.service_id)&&!team.some(x=>x.id===keep))team.push({id:keep,name:values.staff_id_label||'Current practitioner'});staff.innerHTML='<option value="">Decide at check-in</option>'+team.map(x=>`<option value="${x.id}" ${String(previous)===String(x.id)?'selected':''}>${esc(x.name)}</option>`).join('');if(serviceChanged){$('#field-duration').value=s.duration;$('#field-buffer').value=s.buffer;if($('#field-room_id'))$('#field-room_id').value=s.required_room_id||'';if($('#field-device_id'))$('#field-device_id').value=s.required_device_id||'';}replace(packages,options.packages.filter(x=>x.client_id===Number(client.value)&&x.service_id===s.id).map(x=>({id:x.id,name:`${x.name} · ${x.sessions_total-x.sessions_used} left · expires ${x.expires_on}`})),packages.value||values.client_package_id);}
        if($('#field-room_id'))replace($('#field-room_id'),options.resources.filter(x=>x.type!=='device'),values.room_id);if($('#field-device_id'))replace($('#field-device_id'),options.resources.filter(x=>x.type==='device'),values.device_id);
        service.addEventListener('change',()=>update(true));client.addEventListener('change',()=>update());update(!values.id);
        [service,staff,packages,$('#field-room_id'),$('#field-device_id')].forEach(select=>select?.removeAttribute('data-remote'));
        bookingSlots(values,options);
    }
    /**
     * Free times in the booking form: a week of days with how many times are open, and the open start times
     * of the chosen day. The times are the ones the treatment runs at, with its gap and places, leaving out
     * the client's other visits and the room or device. Picking a time shows who is free to do it.
     */
    function bookingSlots(values,options){
        const form=$('#record-form'),input=$('#field-starts_at'),pick=id=>$(`#field-${id}`),staff=pick('staff_id');
        if(!form||!input)return;
        const label=input.closest('label'),lengthLabels=['duration','buffer'].map(k=>pick(k)?.closest('label')).filter(Boolean);
        const original=values.id?dateTime(values.starts_at):'';
        input.removeAttribute('required');label.hidden=true;lengthLabels.forEach(l=>l.hidden=true);if(staff)staff.closest('label').hidden=true;
        if(!values.id)input.value=values.starts_at?dateTime(values.starts_at):'';
        const wanted=input.value;
        const box=document.createElement('div');box.className='full slot-picker';box.id='slot-picker';
        box.innerHTML=`<div class="slot-head"><div><strong>Choose a time <span class="muted">*</span></strong><small id="slot-length"></small></div>
            <div class="slot-nav"><button type="button" class="icon-button" data-slot-move="-7" title="Previous week" aria-label="Previous week">${icon('chevron-left')}</button><input type="date" class="form-control" id="slot-date" aria-label="Show times from this day"><button type="button" class="icon-button" data-slot-move="7" title="Next week" aria-label="Next week">${icon('chevron-right')}</button></div></div>
            <div class="slot-days" id="slot-days"></div><div class="slot-grid" id="slot-grid"></div><p class="slot-chosen" id="slot-chosen" aria-live="polite"></p>
            <div class="slot-team" id="slot-team" hidden><strong>Who does it</strong><div class="slot-team-list" id="slot-team-list" role="radiogroup" aria-label="Practitioner"></div><small class="slot-team-note" id="slot-team-note"></small></div>`;
        label.after(box);
        const lengthToggle=document.createElement('button');lengthToggle.type='button';lengthToggle.className='link-button slot-change';lengthToggle.textContent='Change length';lengthToggle.title='Make this visit longer or shorter than the treatment usually takes';
        $('#slot-length').after(lengthToggle);
        lengthToggle.addEventListener('click',()=>{const show=lengthLabels[0]?.hidden;lengthLabels.forEach(l=>l.hidden=!show);lengthToggle.textContent=show?'Hide length':'Change length';});
        const day=d=>new Date(d+'T00:00'),iso=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
        const addDays=(d,n)=>{const x=day(d);x.setDate(x.getDate()+n);return iso(x);};
        const nice=v=>{const d=new Date(v);return `${d.toLocaleDateString([], {weekday:'short',month:'short',day:'numeric'})} · ${clock(v.slice(11,16))}`;};
        let from=(wanted||dateOnly()).slice(0,10),selectedDay=from,week=[],request=0;
        if(from<dateOnly()&&!values.id)from=selectedDay=dateOnly();
        const dateBox=$('#slot-date');dateBox.min=values.id?'':dateOnly();
        const chosen=()=>{const v=input.value;$('#slot-chosen').innerHTML=v?`${icon('check-circle')} ${esc(nice(v))}${values.id&&v===original?' · current time':''}`:'Pick a free time above.';};
        const length=()=>{const minutes=Number(pick('duration')?.value||0),buffer=Number(pick('buffer')?.value||0);$('#slot-length').textContent=minutes?`${minutes} min treatment + ${buffer} min clean-up`:'';};
        const later=!['checked_in','completed'].includes(values.status);
        const teamOf=()=>Array.from(staff?.options||[]).filter(o=>o.value).map(o=>({id:Number(o.value),name:o.textContent}));
        /* Who is free at the chosen time. Unknown for a time outside the list, such as a visit moved by hand. */
        function freeAt(v){const info=week.find(d=>d.date===v.slice(0,10));const ids=info?.team?.[v.slice(11,16)];return Array.isArray(ids)?ids:null;}
        function drawTeam(){
            const wrap=$('#slot-team');if(!staff)return;const v=input.value;if(!v){wrap.hidden=true;return;}
            const free=freeAt(v),team=teamOf(),current=staff.value;
            const people=free===null?team:team.filter(x=>free.includes(x.id));
            if(current&&!people.some(x=>String(x.id)===current)){const name=team.find(x=>String(x.id)===current)?.name;staff.value='';$('#slot-team-note').textContent=name?`${name} is not free at this time.`:'';}
            else $('#slot-team-note').textContent=free===null?'Check that the person you choose is free at this time.':people.length?'':'No one who does this treatment is free at this time. You can still book it and choose at check-in.';
            $('#slot-team-list').innerHTML=people.map(x=>`<button type="button" class="team-chip" data-team="${x.id}" aria-pressed="${String(staff.value===String(x.id))}">${icon('user-md')} ${esc(x.name)}</button>`).join('')+(later?`<button type="button" class="team-chip is-later" data-team="" aria-pressed="${String(!staff.value)}" title="The practitioner is chosen when the client checks in">${icon('clock')} Decide at check-in</button>`:'');
            wrap.hidden=false;
        }
        function drawDay(){
            const info=week.find(d=>d.date===selectedDay)||week[0];if(!info){$('#slot-grid').innerHTML='';return;}
            selectedDay=info.date;
            $('#slot-days').querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.slotDay===selectedDay)));
            const times=[...info.slots];if(values.id&&original.slice(0,10)===selectedDay&&!times.includes(original.slice(11,16)))times.push(original.slice(11,16));times.sort();
            const why={closed:'This treatment is not offered this day.',full:'Fully booked this day.',soon:'The times left today have passed.'}[info.reason]||'No free times this day.';
            $('#slot-grid').innerHTML=times.length?times.map(t=>{const v=`${selectedDay}T${t}`,free=info.team?.[t],n=Array.isArray(free)?free.length:null;return `<button type="button" class="slot-time" data-slot="${v}" aria-pressed="${input.value===v}" ${values.id&&v===original?'title="Current time of this visit"':''}>${clock(t)}${n===null?'':`<small class="${n?'':'is-none'}">${n?`${n} free`:'No one free'}</small>`}</button>`;}).join(''):`<p class="slot-empty">${esc(why)}${week.some(d=>d.slots.length)?' Choose another day.':' Try the next week.'}</p>`;
        }
        async function load(){
            length();chosen();
            const s=Number(pick('service_id').value),mine=++request;
            dateBox.value=from;
            if(!s){$('#slot-days').innerHTML='';$('#slot-grid').innerHTML='<p class="slot-empty">Choose the treatment to see its times.</p>';drawTeam();return;}
            $('#slot-grid').innerHTML='<p class="slot-empty">Finding free times…</p>';
            const q=new URLSearchParams({service_id:s,from,duration:pick('duration')?.value||'',buffer:pick('buffer')?.value||'',client_id:pick('client_id')?.value||'',room_id:pick('room_id')?.value||'',device_id:pick('device_id')?.value||''});
            if(values.id)q.set('ignore',values.id);
            [...q.keys()].forEach(k=>{if(q.get(k)==='')q.delete(k);});
            try{const r=await api('appointments/slots?'+q);if(mine!==request)return;week=r.days;}
            catch(error){if(mine!==request)return;week=[];$('#slot-days').innerHTML='';$('#slot-grid').innerHTML=`<p class="slot-empty">${esc(error.message)}</p>`;drawTeam();return;}
            if(input.value&&!(values.id&&input.value===original)&&!week.some(d=>d.slots.includes(input.value.slice(11,16))&&d.date===input.value.slice(0,10))&&week.some(d=>d.date===input.value.slice(0,10))){toast('That time is not free with these choices. Pick another time.',true);input.value='';chosen();}
            if(!week.some(d=>d.date===selectedDay&&(d.slots.length||(values.id&&original.slice(0,10)===d.date))))selectedDay=(week.find(d=>d.slots.length)||week[0]).date;
            $('#slot-days').innerHTML=week.map(d=>{const x=day(d.date),n=d.slots.length;return `<button type="button" class="slot-day ${n?'':'is-off'}" data-slot-day="${d.date}" title="${n?`${n} free ${n===1?'time':'times'}`:{closed:'Not offered this day',full:'Fully booked',soon:'No times left'}[d.reason]||'No free times'}"><small>${x.toLocaleDateString([], {weekday:'short'})}</small><b>${x.getDate()}</b><span>${n?`${n} free`:d.reason==='closed'?'Not offered':'Full'}</span></button>`;}).join('');
            drawDay();drawTeam();
        }
        box.addEventListener('click',e=>{
            const t=e.target.closest('[data-slot],[data-slot-day],[data-slot-move],[data-team]');if(!t)return;
            if(t.dataset.team!==undefined){staff.value=t.dataset.team;$('#slot-team-note').textContent='';box.querySelectorAll('[data-team]').forEach(b=>b.setAttribute('aria-pressed',String(b===t)));}
            else if(t.dataset.slot){input.value=t.dataset.slot;form.querySelector('.form-error').textContent='';drawDay();chosen();drawTeam();}
            else if(t.dataset.slotDay){selectedDay=t.dataset.slotDay;drawDay();}
            else{from=addDays(from,Number(t.dataset.slotMove));if(!values.id&&from<dateOnly())from=dateOnly();selectedDay=from;load();}
        });
        dateBox.addEventListener('change',()=>{if(!dateBox.value)return;from=selectedDay=dateBox.value;load();});
        ['service_id','client_id','room_id','device_id','duration','buffer'].forEach(k=>pick(k)?.addEventListener('change',()=>{if(k==='service_id')setTimeout(load);else load();}));
        form.addEventListener('submit',e=>{if(input.value)return;e.preventDefault();e.stopImmediatePropagation();form.querySelector('.form-error').textContent='Choose a free time for this visit.';box.scrollIntoView({block:'center',behavior:'smooth'});},true);
        load();
    }
    async function calendarPage(run) {
        const options=await getBookingOptions();if(run!==navigationId)return;
        const switcher=`<div class="seg-filter view-switch" role="group" aria-label="Show appointments as"><button type="button" data-visit-view="calendar" aria-pressed="true">${icon('calendar-alt')} Calendar</button><button type="button" data-visit-view="table" aria-pressed="false">${icon('table')} Table</button></div>`;
        const tools=`<span class="visit-tools" id="visit-tools" hidden><select class="form-control" id="visit-when" aria-label="Which days">${[['upcoming','Upcoming'],['today','Today'],['week','This week'],['month','This month'],['past','Past visits'],['all','All visits']].map(([value,label])=>`<option value="${value}">${label}</option>`).join('')}</select><input class="form-control" id="visit-search" type="search" placeholder="Search client, phone or treatment…" aria-label="Search appointments"></span>`;
        $('#content').innerHTML=heading('Make space for great care.','Every session with its clean-up buffer. A session stays at its time: open it to change it.',(boot.modules.appointments.can_create?'<a class="btn btn-light" id="visit-drafts" href="/admin/book" hidden></a>':'')+newButton('appointments','New appointment'))+subnav('appointments')+`<div class="calendar-filters">${switcher}<select class="form-control" id="calendar-staff" aria-label="Filter practitioner"><option value="">All practitioners</option><option value="none">Not assigned yet</option>${options.staff.map(s=>`<option value="${s.id}">${esc(s.name)}</option>`).join('')}</select><select class="form-control" id="calendar-status" aria-label="Filter status"><option value="">All statuses</option>${['confirmed','checked_in','completed','cancelled','no_show'].map(s=>`<option>${s}</option>`).join('')}</select>${tools}<span class="form-hint" id="calendar-hint">${esc(boot.settings.timezone)} · ${boot.modules.appointments.can_create?'Click a slot to book · ':''}Click a session to open it · <span class="buffer-key"></span> clean-up buffer</span></div><section class="panel calendar-panel" id="calendar-panel"><div id="calendar"></div></section><section class="panel" id="visit-table" hidden></section>`;
        /** The color of the words on a visit's block: white, or the page's ink where white would not show (a light color, or the washed-out block of a cancelled or missed visit). */
        const visitTextColor=(color,status)=>{if(['cancelled','no_show'].includes(status))return'var(--ink)';const hex=/^#([0-9a-f]{6})$/i.exec(color);if(!hex)return'#fff';const [red,green,blue]=[0,2,4].map(at=>{const part=parseInt(hex[1].slice(at,at+2),16)/255;return part<=.03928?part/12.92:((part+.055)/1.055)**2.4;});return 1.05/(.2126*red+.7152*green+.0722*blue+.05)>=3?'#fff':'var(--ink)';};
        /* A session stays at the time it was booked: nothing on the calendar can be dragged, dropped or stretched. A click on a free slot starts a booking, and the time of a session is changed from its own window. */
        const drawCalendar=()=>{calendar=new FullCalendar.Calendar($('#calendar'),{plugins:['dayGrid','timeGrid','list','interaction'],defaultView:innerWidth<760?'listWeek':'timeGridWeek',header:{left:'prev,next today',center:'title',right:'dayGridMonth,timeGridWeek,timeGridDay,listWeek'},height:'auto',minTime:'07:00:00',maxTime:'21:00:00',allDaySlot:!!boot.modules.follow_ups,allDayText:'Call',nowIndicator:true,firstDay:1,selectable:false,editable:false,eventStartEditable:false,eventDurationEditable:false,droppable:false,
            eventRender:info=>{const r=info.event.extendedProps.record;if(!r||!r.buffer)return;const total=Number(r.duration)+Number(r.buffer);info.el.classList.add('has-buffer');info.el.style.setProperty('--buffer',(r.buffer/total*100)+'%');info.el.title=`${r.client_id_label} · ${r.service_id_label}\n${r.duration} min session + ${r.buffer} min clean-up`;},
            events:async(info,success,failure)=>{try{const result=await api(`modules/appointments?per_page=500&from=${encodeURIComponent(info.startStr)}&to=${encodeURIComponent(info.endStr)}&staff_id=${$('#calendar-staff')?.value||''}&status=${$('#calendar-status')?.value||''}`);rows=result.rows;success(rows.map(a=>{const color=a.staff_id?(options.staff.find(s=>s.id===a.staff_id)?.color||'#739d92'):'#9a8a93';return{id:a.id,title:`${a.client_id_label} · ${a.service_id_label}`,start:a.starts_at.replace(' ','T'),end:(a.occupied_until||a.ends_at).replace(' ','T'),editable:false,classNames:['status-'+a.status,...(a.staff_id?[]:['is-unassigned'])],backgroundColor:color,textColor:visitTextColor(color,a.status),extendedProps:{record:a}};}));$('#calendar').dataset.ready='true';if(result.total>500)toast('More than 500 appointments: narrow the date range or practitioner filter.');}catch(e){failure(e);toast(e.message,true);}},
            eventSources:boot.modules.follow_ups?[{id:'follow-ups',events:async(info,success,failure)=>{try{const list=await api(`follow-ups/calendar?from=${encodeURIComponent(info.startStr.slice(0,10))}&to=${encodeURIComponent(info.endStr.slice(0,10))}`);success(list.map(f=>({id:'f'+f.id,title:`Call ${f.client}${f.service?' · '+f.service:''}`,start:f.due_on.slice(0,10),allDay:true,editable:false,classNames:['follow-up-mark',f.due_on.slice(0,10)<dateOnly()?'is-late':''],extendedProps:{followUp:f}})));}catch(e){failure(e);}}}]:[],
            dateClick:info=>{if(info.allDay||!boot.modules.appointments.can_create)return;editRecord('appointments',{}, {starts_at:info.dateStr.slice(0,16),staff_id:Number($('#calendar-staff')?.value)||null}).catch(e=>toast(e.message,true));},
            eventClick:info=>{const f=info.event.extendedProps.followUp;if(f){window.ClinicPlus?.followUp(f.id).catch(e=>toast(e.message,true));return;}const r=info.event.extendedProps.record;bookingDetail(r);}
        });calendar.render();};
        /* Bookings staff started at the desk and have not confirmed yet. */
        if($('#visit-drafts'))api('staff-booking/drafts').then(({drafts})=>{const link=$('#visit-drafts');if(!link||!drafts.length)return;link.innerHTML=`${icon('folder-open')} Drafts <span class="draft-count">${drafts.length}</span>`;link.title=drafts.map(d=>`${d.name} · ${d.count} ${d.count===1?'item':'items'} · ${d.total}`).join('\n');if(drafts.length===1)link.href=`/admin/book?client=${drafts[0].client_id}`;link.hidden=false;}).catch(()=>{});
        /* Table view: the same visits day by day, with the same practitioner and status filters. */
        const table=$('#visit-table'), when=$('#visit-when'), find=$('#visit-search');let visitPage=1, visitRows=[], findTimer;
        const dayRange=()=>{const today=dateOnly(), noon=new Date(`${today}T12:00`), shift=days=>{const d=new Date(noon);d.setDate(d.getDate()+days);return dateOnly(d);}, sinceMonday=(noon.getDay()+6)%7;
            return {upcoming:[today,'','asc'],today:[today,shift(1),'asc'],week:[shift(-sinceMonday),shift(7-sinceMonday),'asc'],month:[`${today.slice(0,8)}01`,dateOnly(new Date(noon.getFullYear(),noon.getMonth()+1,1,12)),'asc'],past:['2000-01-01',today,'desc'],all:['','','desc']}[when.value];};
        const dayText=value=>new Intl.DateTimeFormat('en-CA',{weekday:'short',month:'short',day:'numeric',...(value.slice(0,4)===dateOnly().slice(0,4)?{}:{year:'numeric'})}).format(new Date(`${value}T12:00`));
        const loadVisits=async()=>{
            const [from,to,order]=dayRange(), query=new URLSearchParams({page:visitPage,per_page:25,order,staff_id:$('#calendar-staff')?.value||'',status:$('#calendar-status')?.value||'',search:find.value.trim()});
            if(from)query.set('from',from);if(to)query.set('to',to);
            const result=await api(`modules/appointments?${query}`);if(run!==navigationId||!visitReload)return;
            visitRows=rows=result.rows;let last='';const today=dateOnly();
            table.innerHTML=(visitRows.length?`<div class="table-responsive"><table class="table visit-table"><thead><tr><th>Date</th><th>Time</th><th>Client</th><th>Treatment</th><th>Practitioner</th><th>Status</th><th>Actions</th></tr></thead><tbody>${visitRows.map(a=>{const day=a.starts_at.slice(0,10), first=day!==last;last=day;
                return `<tr class="${first?'is-new-day':''}"><td class="visit-day">${first?`<strong>${esc(dayText(day))}</strong>`:`<span class="muted">${esc(dayText(day))}</span>`}${first&&day===today?' <span class="visit-today">Today</span>':''}</td><td class="visit-time">${clock(a.starts_at)} – ${clock(a.ends_at)}</td><td>${boot.modules.clients?`<button class="link-button" data-client="${a.client_id}">${esc(a.client_id_label)}</button>`:esc(a.client_id_label)}</td><td>${esc(a.service_id_label)}</td><td>${a.staff_id?esc(a.staff_id_label):'<span class="muted">At check-in</span>'}</td><td>${badge(a.status)}</td><td><div class="row-actions"><button type="button" class="row-action" data-visit-open="${a.id}" data-hint="View details" aria-label="View details: ${esc(a.client_id_label)}">${icon('eye')}</button></div></td></tr>`;}).join('')}</tbody></table></div>`:empty('No appointments here.','Try another day range, practitioner or status.'))
                +`<div class="table-footer"><span>${result.total} ${result.total===1?'appointment':'appointments'} · Page ${result.page} of ${result.last_page}</span><div><button class="btn btn-light btn-sm" data-visit-page="${visitPage-1}" ${visitPage<=1?'disabled':''}>← Previous</button> <button class="btn btn-light btn-sm" data-visit-page="${visitPage+1}" ${visitPage>=result.last_page?'disabled':''}>Next →</button></div></div>`;
        };
        const refresh=()=>{if(calendar){calendar.refetchEvents();return;}visitPage=1;loadVisits().catch(e=>toast(e.message,true));};
        const show=view=>{
            const asTable=view==='table';localStorage.setItem('aroma.visits.view',view);
            document.querySelectorAll('[data-visit-view]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.visitView===view)));
            $('#calendar-panel').hidden=asTable;table.hidden=!asTable;$('#visit-tools').hidden=!asTable;$('#calendar-hint').hidden=asTable;
            if(asTable){if(calendar){calendar.destroy();calendar=null;}visitReload=()=>loadVisits();table.innerHTML='<div class="loading-state">Loading appointments…</div>';refresh();}
            else{visitReload=null;if(!calendar)drawCalendar();}
        };
        table.addEventListener('click',event=>{const target=event.target.closest('button');if(!target)return;
            if(target.dataset.visitOpen)bookingDetail(visitRows.find(row=>row.id===Number(target.dataset.visitOpen)));
            else if(target.dataset.visitPage){visitPage=Number(target.dataset.visitPage);loadVisits().catch(e=>toast(e.message,true));}});
        document.querySelectorAll('[data-visit-view]').forEach(button=>button.addEventListener('click',()=>show(button.dataset.visitView)));
        $('#calendar-staff').addEventListener('change',refresh);$('#calendar-status').addEventListener('change',refresh);when.addEventListener('change',refresh);
        find.addEventListener('input',()=>{clearTimeout(findTimer);findTimer=setTimeout(refresh,300);});
        show(localStorage.getItem('aroma.visits.view')==='table'?'table':'calendar');
    }
    function bookingSummary(record) {
        const fields=boot.modules.appointments.fields, day=new Intl.DateTimeFormat('en-CA',{weekday:'long',month:'long',day:'numeric'}).format(new Date(`${record.starts_at.slice(0,10)}T12:00`));
        const items=[['Practitioner',record.staff_id?esc(record.staff_id_label):'<span class="muted">Chosen at check-in</span>'],['Price',money(record.price_cents)],['Session',`${record.duration} min${Number(record.buffer)?` + ${record.buffer} min clean-up`:''}`],['Status',badge(record.status)]];
        if(record.client_package_id)items.push(['Package',esc(record.client_package_id_label||'Uses a package session')]);
        if(fields.room_id&&record.room_id_label)items.push(['Room',esc(record.room_id_label)]);
        if(fields.device_id&&record.device_id_label)items.push(['Device',esc(record.device_id_label)]);
        return `<div class="booking-lead"><h3>${esc(record.client_id_label)}</h3><p>${esc(record.service_id_label)}</p><p class="booking-when">${esc(day)}, ${clock(record.starts_at)} to ${clock(record.ends_at)}</p></div><dl class="booking-facts">${items.map(([k,v])=>`<div><dt>${k}</dt><dd>${v}</dd></div>`).join('')}</dl>${record.notes?`<p class="booking-notes"><strong>Notes</strong>${esc(record.notes)}</p>`:''}`;
    }
    /** One-click visit steps in the booking window: check the client in, then mark the visit done. */
    let shownBooking=null;
    const statusSteps={confirmed:[['checked_in','Check in','sign-in-alt'],['no_show','No show','user-times']],checked_in:[['completed','Mark done','check']]};
    async function setBookingStatus(id,status,staffId=null){const r=shownBooking;if(!r||r.id!==Number(id))return;if(status==='checked_in'&&!r.staff_id&&!staffId)return checkInPicker(r);const payload={};Object.keys(boot.modules.appointments.fields).forEach(k=>{payload[k]=r[k]??null;});payload.starts_at=String(r.starts_at).replace(' ','T').slice(0,16);payload.status=status;if(staffId)payload.staff_id=Number(staffId);
        const result=await api(`modules/appointments/${id}`,{method:'PUT',body:JSON.stringify(payload)});closeDialog();toast({checked_in:'Checked in.',completed:'Visit marked done.',no_show:'Marked as no show.'}[status]||result.message);bookingOptions=null;await reloadCurrent();}
    /** Online bookings come without a practitioner: check-in asks who of the team does the visit, free ones first. */
    async function checkInPicker(record){
        const {practitioners:people}=await api(`appointments/${record.id}/practitioners`),free=people.filter(p=>p.free);
        openDialog('Who does this treatment?',`<form id="check-in-form"><div class="form-error" role="alert"></div>
            <p class="list-intro">${esc(record.client_id_label)} · ${esc(record.service_id_label)} · ${clock(record.starts_at)}. Choose who does it, then check the client in.</p>
            ${people.length?`<div class="pick-staff" role="radiogroup" aria-label="Practitioner">${people.map(p=>`<label class="${p.free?'':'is-busy'}" title="${p.free?'Free for the whole visit':'Busy, on a break or not working at this time'}"><input type="radio" name="check_in_staff" value="${p.id}" ${p.free?'':'disabled'} ${p.id===free[0]?.id?'checked':''}>${icon('user-md')} ${esc(p.name)}<small>${p.free?'Free':'Not free at this time'}</small></label>`).join('')}</div>`:'<p class="slot-empty">No one is set up to do this treatment yet. Tick it for a practitioner under Users → Services & hours first.</p>'}
            ${people.length&&!free.length?'<p class="field-note is-warning">No one who does this treatment is free for this visit. Edit the appointment to move it, or change a practitioner’s hours.</p>':''}
            <div class="form-actions"><button type="button" class="btn btn-light" data-back>Back</button><button type="submit" class="btn btn-primary" ${free.length?'':'disabled'}>${icon('sign-in-alt')} Check in</button></div></form>`);
        const form=$('#check-in-form');
        form.querySelector('[data-back]').addEventListener('click',()=>bookingDetail(record));
        form.addEventListener('submit',async event=>{event.preventDefault();const chosen=form.querySelector('[name=check_in_staff]:checked')?.value,button=form.querySelector('[type=submit]');if(!chosen)return;button.disabled=true;
            try{await setBookingStatus(record.id,'checked_in',chosen);}catch(error){form.querySelector('.form-error').textContent=error.message;button.disabled=false;}});
    }
    async function bookingDetail(record){shownBooking=record;const ref='AM-'+String(record.id).padStart(6,'0');const steps=boot.modules.appointments.can_edit?(statusSteps[record.status]||[]).map(([status,label,glyph])=>`<button class="btn ${status==='no_show'?'btn-light':'btn-primary'}" data-set-status="${status}" data-booking-id="${record.id}">${icon(glyph)} ${label}</button>`).join(''):'';openDialog('Booking '+ref,`<div class="booking-docs" id="booking-docs"><span class="label-chip">Booking ${ref}</span><span class="muted">Loading invoice…</span></div>`+bookingSummary(record)+`<div class="form-actions"><a class="btn btn-light" target="_blank" rel="noopener" href="/api/appointments/${record.id}/pdf">Confirmation PDF</a>${boot.modules.treatment_records?.can_create?`<button class="btn btn-light" data-document="${record.id}">Treatment record</button>`:''}${boot.modules.form_templates?.can_create?`<button class="btn btn-light" data-consent="${record.id}" data-client-id="${record.client_id}">Consent</button>`:''}${boot.modules.appointments.can_edit&&!['completed','cancelled','no_show'].includes(record.status)?`<button class="btn btn-light" data-edit-booking="${record.id}">Edit appointment</button>`:''}${steps}</div>`);
        if(!boot.modules.invoices)return $('#booking-docs .muted').remove();try{const d=await api(`appointments/${record.id}/summary`);const box=$('#booking-docs');if(!box)return;box.querySelector('.muted').remove();
            if(d.invoice)box.insertAdjacentHTML('beforeend',`<button class="label-chip label-chip-link" data-invoice="${d.invoice.id}">Invoice ${esc(d.invoice.number)} · ${d.invoice.balance_cents>0?'balance '+money(d.invoice.balance_cents):'paid'}</button>`);
            else if(boot.modules.invoices.can_create&&!['cancelled','no_show'].includes(record.status))box.insertAdjacentHTML('beforeend',`<button class="label-chip label-chip-link" data-invoice-for="${record.id}" data-client-id="${record.client_id}">+ Create invoice · ${money(d.price_cents)}</button>`);
            else box.insertAdjacentHTML('beforeend','<span class="muted">Not invoiced yet</span>');}catch(e){$('#booking-docs .muted')?.remove();}}
    async function reloadCurrent(){if(calendar){calendar.refetchEvents();return;}if(visitReload)return visitReload();if(window.ClinicPlus?.reload?.())return;if(window.ClinicPlus?.pages[current])return window.ClinicPlus.pages[current](navigationId);if(current==='dashboard')return dashboard(navigationId);if(current==='roles')return rolesPage(navigationId);return listPage(navigationId);}
    async function rolesPage(run) {
        const data=await api('roles');if(run!==navigationId)return;rows=data.roles;
        const canEdit=boot.modules.roles.can_edit, shown=new Set(data.permissions.map(p=>p.module)), areas=r=>new Set(r.permissions.filter(p=>p.action==='view'&&shown.has(p.module)).map(p=>p.module)).size;
        const people=r=>r.members.length?esc(r.members.slice(0,3).join(', '))+(r.members.length>3?` and ${r.members.length-3} more`:''):'No users yet';
        $('#content').innerHTML=`<div class="dash"><header class="dash-head"><div><h1>User types</h1><p class="dash-summary">Edit a type to rename it or choose what it can see and change.</p></div>${newButton('roles','New user type')}</header>
            <div class="types">${data.roles.map(r=>{const fixed=r.is_owner||r.is_own||!canEdit;return `<article class="type ${r.active?'':'is-off'}">
                <header><h2>${esc(r.name)}</h2>${r.is_owner?'<span class="type-tag">Full access</span>':fixed?'':`<button type="button" class="switch" role="switch" aria-checked="${r.active}" data-role-status="${r.id}" aria-label="${esc(r.name)} active"><span>${r.active?'Active':'Inactive'}</span><i></i></button>`}</header>
                <p>${people(r)}</p><small>${r.is_owner?'Opens every module':`Opens ${areas(r)} ${areas(r)===1?'module':'modules'}`}</small>
                <footer><button type="button" class="btn btn-light btn-sm" data-role="${r.id}">${r.is_owner||!canEdit||r.is_own?'View':'Edit'}</button>${fixed?'':`<button type="button" class="type-delete" data-role-delete="${r.id}">Delete</button>`}</footer>
            </article>`;}).join('')}</div></div>`;
    }
    async function saveRoleChange(id,path,options,button) {
        button.disabled=true;
        try{const result=await api(`roles/${id}${path}`,options);closeDialog();toast(result.message);await rolesPage(navigationId);}
        catch(error){button.disabled=false;const box=$('#editor').open&&$('#editor .form-error');if(box)box.textContent=error.message;else toast(error.message,true);}
    }
    function askFirst(title,text,label,action,danger=false) {
        openDialog(title,`<div class="form-error" role="alert"></div><p class="list-intro">${text}</p><div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="button" class="btn ${danger?'btn-danger':'btn-primary'}" id="confirm-action">${esc(label)}</button></div>`);
        $('#confirm-action').addEventListener('click',e=>action(e.currentTarget));
    }
    async function deleteRecord(module,id) {
        const check=await api(`modules/${module}/${id}/deletion`),service=module==='services',name=esc(check.name);
        if(check.in_use.length){
            const one=check.in_use[0].startsWith('1 '),used=`<strong>${esc(new Intl.ListFormat('en').format(check.in_use))}</strong>`;
            openDialog(`${check.name} cannot be deleted`,`<p class="list-intro">${service?`It is used in ${used}, and those records need it. To stop new bookings, edit it and set the status to Inactive.`:`${used} ${one?'is':'are'} in this category. Move ${one?'it':'them'} to another category or delete ${one?'it':'them'} first.`}</p><div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button>${service?`<button type="button" class="btn btn-primary" data-edit="${id}">Edit treatment</button>`:'<button type="button" class="btn btn-primary" data-route="services">Open treatments</button>'}</div>`);
            return;
        }
        const also=check.also_deletes;
        askFirst(`Delete ${check.name}?`,`${also.length?`The ${also.length===1?'package':'packages'} <strong>${esc(new Intl.ListFormat('en').format(also))}</strong> ${also.length===1?'uses':'use'} this treatment and will be deleted too. No one has bought ${also.length===1?'it':'them'}. `:service?'No one has booked or bought it. ':module==='service_categories'?'No treatments are in this category. ':module==='website_faqs'?'It will no longer show on the website. ':''}This cannot be undone.`,'Delete',async button=>{
            button.disabled=true;
            try{const result=await api(`modules/${module}/${id}`,{method:'DELETE'});closeDialog();toast(result.message);bookingOptions=null;if(rows.length===1&&page>1)page--;await reloadCurrent();}
            catch(error){button.disabled=false;const box=$('#editor .form-error');if(box)box.textContent=error.message;else toast(error.message,true);}
        },true);
    }
    async function toggleRole(role,button) {
        const save=target=>saveRoleChange(role.id,'/status',{method:'PUT',body:JSON.stringify({active:!role.active})},target);
        if(!role.active||!role.members.length)return save(button);
        const one=role.members.length===1;
        askFirst(`Turn off ${role.name}?`,`<strong>${esc(role.members.join(', '))}</strong> will not be able to sign in, and clients cannot book them, until you turn this type back on. ${one?'The account is':'Their accounts are'} kept.`,'Turn off',save);
    }
    function deleteRole(role) {
        if(role.members.length){
            openDialog(`${role.name} is in use`,`<p class="list-intro"><strong>${esc(role.members.join(', '))}</strong> ${role.members.length===1?'has':'have'} this user type. Give ${role.members.length===1?'this user':'them'} another type first, then you can delete it. To only stop access, turn the type off instead.</p><div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button><button type="button" class="btn btn-primary" data-route="users">Open users</button></div>`);
            return;
        }
        askFirst(`Delete ${role.name}?`,'No one has this user type. Deleting it cannot be undone.','Delete',target=>saveRoleChange(role.id,'',{method:'DELETE'},target),true);
    }
    async function roleForm(role={}){const readOnly=!!role.is_owner||!!role.is_own||!(role.id?boot.modules.roles.can_edit:boot.modules.roles.can_create);const data=await api('roles'),selected=new Set((role.permissions||[]).map(x=>x.id));openDialog(role.id?(readOnly?role.name:'Edit '+role.name):'New user type',`<form id="role-form"><div class="form-error" role="alert"></div><div class="form-grid">${fieldHtml('name',{label:'Name',type:'text',rules:'required'},role.name)}${fieldHtml('description',{label:'Description',type:'text',rules:''},role.description)}</div><p class="form-hint">View shows the page in the menu. Create and Edit allow changes on it.</p><div class="table-responsive"><table class="table permission-table"><thead><tr><th>Module</th><th>View</th><th>Create</th><th>Edit</th></tr></thead><tbody>${[...new Set(data.permissions.map(p=>p.module))].map(m=>`<tr><td>${esc(boot.modules[m]?.title||{access:'Roles & activity log',dashboard:'Overview',staff:'Rooms & devices'}[m]||title(m))}</td>${['view','create','edit'].map(a=>{const p=data.permissions.find(p=>p.module===m&&p.action===a);return `<td><input type="checkbox" name="permissions" value="${p.id}" aria-label="${esc(a+' '+m)}" ${role.is_owner||selected.has(p.id)?'checked':''} ${readOnly?'disabled':''}></td>`;}).join('')}</tr>`).join('')}</tbody></table></div>${readOnly?'<div class="form-actions"><button type="button" class="btn btn-light" data-close>Close</button></div>':formFooter('Save user type')}</form>`);$('#role-form').addEventListener('submit',async e=>{e.preventDefault();if(readOnly)return;const f=e.currentTarget,button=f.querySelector('[type=submit]');button.disabled=true;try{const r=await api('roles'+(role.id?'/'+role.id:''),{method:role.id?'PUT':'POST',body:JSON.stringify({name:f.elements.name.value,description:f.elements.description.value,permissions:Array.from(f.querySelectorAll('[name=permissions]:checked')).map(x=>Number(x.value))})});closeDialog();toast(r.message);await refreshBootstrap();await rolesPage(navigationId);}catch(err){f.querySelector('.form-error').textContent=err.message;button.disabled=false;}});}
    const settingsSections=[
        ['business','Business','Your name as clients see it, and what goes on invoices.',{clinic_name:['Clinic name','text','Shown on the website, forms and invoices.',true],legal_name:['Legal business name','text','Printed on invoices and receipts. Leave empty to use the clinic name.'],tagline:['Tagline','text','Shown under the name on forms, for example “Laser Removal & Skin Care”.'],tax_number:['HST / GST number','text','Printed on invoices.'],currency:['Currency','select','',true,['CAD','USD','GBP','PKR','AED','EUR']],timezone:['Time zone','text','For example America/Toronto.',true],tax_percent:['Tax (%)','number','Added to every invoice.',true]}],
        ['contact','Address & contact','Printed on forms, invoices and the website footer.',{address_line:['Street address','text'],city_line:['City, province and postal code','text'],location:['Area shown on the booking page','text','For example “North York, Toronto”.',true],phone:['Phone','text'],email:['Email','email'],website:['Website','text'],map_link:['Google Maps link','text','Optional. In Google Maps open your clinic, press Share and paste the link here. Empty means “Get directions” searches for your address.']}],
        ['social','Social links','Paste the full link or just the @handle. Empty ones are hidden.',{instagram:['Instagram','text'],facebook:['Facebook','text'],tiktok:['TikTok','text'],youtube:['YouTube','text'],whatsapp:['WhatsApp number or link','text'],google_reviews:['Google reviews link','text']}],
        ['logos','Logos','The website logo shows on every page. Invoices can use a different one.',{}],
        ['website','Website','Opening hours and the words on your About page. Questions and answers are in Website FAQs.',{opening_hours:['Opening hours','textarea',data=>`One line per row, for example “Monday – Saturday: 10:00 AM – 7:00 PM”. Leave empty to follow your team’s working hours${data.team_hours?', now: '+data.team_hours.split('\n').join('; '):''}.`],about_intro:['About: line under the page title','text'],about_title:['About: heading','text'],about_text:['About: our story','textarea','Leave an empty line between paragraphs. {clinic} shows your clinic name.'],about_points:['About: highlights','textarea','One per line, up to four.'],about_promises_title:['Promises: heading','text'],about_promises:['Promises','textarea','One per line, written as “Title: sentence”.'],about_team_title:['Team: heading','text'],about_team_text:['Team: text','textarea'],about_team_points:['Team: highlights','textarea','One per line, written as “Title: sentence”.']}],
        ['rules','Booking rules','When clients can book and cancel online.',{booking_notice_hours:['Book at least … hours ahead','number','Online bookings must start at least this many hours from now. Example: 6.',true],booking_slot_minutes:['Start times every','select','Default gap between start times, online and for staff. Every 2 hours gives 10:00, 12:00, 2:00, 4:00. A treatment can set its own gap and days.',true,[['15','Every 15 minutes'],['30','Every 30 minutes'],['45','Every 45 minutes'],['60','Every hour'],['90','Every 1½ hours'],['120','Every 2 hours']]],cancellation_notice_hours:['Cancel online until … hours before','number','After this, clients must call to cancel. 0 means they can cancel any time before the visit.',true],reminder_hours:['Send reminders … hours before','number','',true]}],
        ['documents','Forms & invoices','Short notes printed at the bottom.',{form_footer:['Note at the bottom of every form','textarea','For example “All sales are final, no refunds.”'],invoice_footer:['Note at the bottom of invoices','textarea']}],
    ];
    function logoCard(kind,label,detail,data){
        const has=data[`has_${kind}`];
        return `<div class="logo-card" data-logo="${kind}"><div class="logo-preview"><img src="${esc(data[`${kind}_url`])}" alt="${esc(label)}"></div><div><strong>${esc(label)}</strong><p>${esc(detail)}</p><small data-logo-note>${has?'Your uploaded logo':'Using the Aroma logo'}</small><div class="logo-actions"><label class="btn btn-light btn-sm">${icon('upload')} ${has?'Replace':'Upload'}<input type="file" accept="image/png,image/jpeg,image/webp" hidden data-logo-file></label>${has?`<button type="button" class="btn btn-link btn-sm" data-logo-remove>Remove</button>`:''}</div></div></div>`;
    }
    async function settingsPage(run){
        const data=await api('settings');if(run!==navigationId)return;const canEdit=boot.permissions.settings_edit;
        const field=(key,[label,type,hint='',required=false,options])=>fieldHtml(key,{label,type,hint:typeof hint==='function'?hint(data):hint,options,rules:required?'required':''},data[key]);
        const known=Object.keys(data.defaults||{}).length;
        $('#content').innerHTML=`<div class="dash"><header class="dash-head"><div><h1>Clinic settings</h1><p class="dash-summary">Your details, logos, website words and booking rules. Clients see these on the website, forms and invoices.</p></div>${canEdit&&known?'<button type="button" class="btn btn-light" id="use-defaults">'+icon('magic')+' Use details from aromamedspa.ca</button>':''}</header>
            <form id="settings-form" class="settings"><div class="form-error" role="alert"></div>
            ${settingsSections.map(([id,name,detail,fields])=>`<section class="settings-part" id="settings-${id}"><header><h2>${esc(name)}</h2><p>${esc(detail)}</p></header>${id==='logos'?`<div class="logo-cards">${logoCard('logo','Website logo','Shows in the workspace, the booking website and on forms.',data)}${logoCard('invoice_logo','Invoice logo','Printed on invoices and receipts. Empty means the website logo is used.',data)}</div><p class="form-hint">PNG with a clear background works best, at least 400 pixels tall.</p>`:`<div class="form-grid">${Object.entries(fields).map(([key,f])=>field(key,f)).join('')}</div>`}</section>`).join('')}
            <div class="form-actions settings-save"><button class="btn btn-primary">Save settings →</button></div></form></div>`;
        const form=$('#settings-form');window.ClinicTheme.mount(form,data,boot);form.querySelector('.theme-section')?.classList.add('settings-part');
        if(!canEdit){form.querySelectorAll('input,select,textarea,button').forEach(el=>el.disabled=true);form.querySelector('.settings-save').innerHTML='<span class="muted">Your role can only view settings.</span>';return;}
        $('#use-defaults')?.addEventListener('click',()=>{let filled=0;Object.entries(data.defaults).forEach(([key,value])=>{const input=form.elements[key];if(input&&value&&input.value!==value){input.value=value;input.classList.add('is-filled');filled++;}});toast(filled?`${filled} ${filled===1?'detail':'details'} filled in. Check them, then save.`:'Your details already match aromamedspa.ca.');});
        form.querySelectorAll('[data-logo]').forEach(card=>{
            const kind=card.dataset.logo;
            const send=async(method,body)=>{try{const r=await api(`settings/images/${kind}`,{method,body});toast(r.message);if(kind==='logo')document.querySelectorAll('.clinic-sidebar .brand-logo').forEach(img=>img.src=r.url);await settingsPage(navigationId);}catch(err){toast(err.message,true);}};
            card.querySelector('[data-logo-file]').addEventListener('change',e=>{const file=e.target.files[0];if(!file)return;const body=new FormData();body.append('image',file);card.querySelector('[data-logo-note]').textContent='Uploading…';send('POST',body);});
            card.querySelector('[data-logo-remove]')?.addEventListener('click',()=>send('DELETE'));
        });
        form.addEventListener('submit',async e=>{e.preventDefault();const button=form.querySelector('.settings-save button');button.disabled=true;form.querySelector('.form-error').textContent='';
            try{const r=await api('settings',{method:'PUT',body:JSON.stringify(Object.fromEntries(new FormData(form)))});await refreshBootstrap();toast(r.message);form.querySelectorAll('.is-filled').forEach(el=>el.classList.remove('is-filled'));}
            catch(err){form.querySelector('.form-error').textContent=err.message;form.scrollIntoView({behavior:'smooth'});}finally{button.disabled=false;}});
    }
    async function reportsPage(run){$('#content').innerHTML=heading('A clearer view of your business.','Live results from appointments, invoices, payments and inventory.')+`<form id="report-filter" class="toolbar"><div class="calendar-filters"><label>From <input class="form-control" type="date" name="from" value="${dateOnly(new Date(new Date().getFullYear(),new Date().getMonth(),1))}" required></label><label>To <input class="form-control" type="date" name="to" value="${dateOnly()}" required></label><button class="btn btn-primary" type="submit">Update report</button></div><a id="report-export" class="btn btn-light" href="#">${icon('download')} Export CSV</a></form><div id="report-content"></div>`;const load=async()=>{const params=new URLSearchParams(new FormData($('#report-filter')));const d=await api('reports?'+params);if(run!==navigationId)return;$('#report-export').href='/api/reports?'+params+'&export=1';let html='<div class="stats-grid">';for(const key of ['invoiced_cents','collected_cents','outstanding_cents','package_redemptions']){if(key in d)html+=`<article class="stat-card"><div class="stat-top">${esc(title(key.replace('_cents','')))}</div><div class="stat-value">${key.endsWith('_cents')?money(d[key]):d[key]}</div><div class="stat-foot">${key==='outstanding_cents'?'Current balance across all dates':key==='collected_cents'&&d.gift_card_cents?`Cash taken · ${money(d.gift_card_cents)} paid by gift card not counted`:'Selected reporting period'}</div></article>`;}html+='</div><div class="report-grid">';for(const key of ['currency_totals','branches','statuses','practitioners','services','payment_methods','stock']){if(d[key])html+=panel(title(key),'From your connected clinic records.',simpleTable(key==='branches'?d[key].map(({branch_id,timezone,...row})=>row):d[key]));}$('#report-content').innerHTML=html+'</div>';};$('#report-filter').addEventListener('submit',e=>{e.preventDefault();load().catch(err=>toast(err.message,true));});await load();}
    function simpleTable(data){if(!data.length)return empty('Nothing to report yet.','Records appear here as your team works.');const keys=Object.keys(data[0]);return `<div class="table-responsive"><table class="table"><thead><tr>${keys.map(k=>`<th>${esc(title(k.replace('_cents','')))}</th>`).join('')}</tr></thead><tbody>${data.map(row=>`<tr>${keys.map(k=>`<td>${display(row,k)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;}
    function aggregateDashboard(d){
        const card=(label,value,note)=>`<article class="stat-card"><div class="stat-top">${esc(label)}</div><div class="stat-value">${esc(value)}</div><div class="stat-foot">${esc(note)}</div></article>`;
        $('#content').innerHTML=heading('Every branch. One clear view.','Organization-wide totals with each branch’s data kept separate.',`<button class="btn btn-primary" data-route="branches">${icon('building')} Manage branches</button>`)+`<div class="stats-grid">${card('Active branches',d.branches.length,'Within your organization')}${card('Appointments today',d.stats.appointments,'Using each branch’s local day')}${card('Active clients',d.stats.clients,'Branch profiles, not deduplicated people')}${card('Completed visits',d.stats.completed,'Across all active branches')}</div>`+panel('Financial overview','Currencies are reported separately; no exchange-rate assumptions.',simpleTable(d.currency_totals))+panel('Branch performance','Choose a branch in the sidebar to work with its records.',simpleTable(d.branches.map(({branch_id,timezone,...row})=>row)));
    }
    let organizationData;
    async function branchesPage(run){
        organizationData=await api('organization');if(run!==navigationId)return;
        $('#content').innerHTML=heading('Your organization, connected.',organizationData.organization.name+' · Independent branches with shared oversight.',`<button class="btn btn-light" id="rename-organization">Rename organization</button>${boot.features?.add_branches?'<button class="btn btn-primary" id="add-branch">+ Add branch</button>':''}`)+`<div class="role-grid">${organizationData.branches.map(b=>`<article class="panel role-card"><span class="stat-icon">${icon('building')}</span><h3>${esc(b.name)}</h3><p>${esc(b.location)}<br>${esc(b.currency)} · ${esc(b.timezone)}</p><span class="role-count">${b.users} users · ${b.clients} clients · ${b.appointments} appointments</span>${badge(b.active?'active':'inactive')}<div class="heading-actions" style="margin-top:16px"><button class="btn btn-light" data-edit-branch="${b.id}">Edit</button><button class="btn btn-light" data-price-list="${b.id}">Load price list</button>${b.active?`<button class="btn btn-primary" data-switch-branch="${b.id}">Open branch →</button>`:''}</div><p class="form-hint" style="margin-top:15px"><a target="_blank" rel="noopener" href="/book/${esc(b.slug)}">Branch booking page ↗</a></p></article>`).join('')}</div>`+panel('Branch memberships','An account can hold a different role at each assigned branch.',simpleTable(organizationData.memberships.map(m=>({user:m.user,email:m.email,branch:m.branch,role:m.role,status:m.active?'active':'inactive'}))),'<button class="btn btn-light btn-sm" id="assign-membership">Assign / change access</button>');
        $('#add-branch')?.addEventListener('click',()=>branchForm());$('#assign-membership').onclick=()=>membershipForm();$('#rename-organization').onclick=()=>organizationForm();
    }
    async function switchBranch(id){closeDialog();await api('branch-selection',{method:'POST',body:JSON.stringify({branch_id:id})});bookingOptions=null;await refreshBootstrap();await navigate(boot.permissions.dashboard?'dashboard':(Object.keys(boot.modules)[0]||'unavailable'));toast('Branch workspace switched.');}
    function branchForm(branch={}){
        const fields={name:{label:'Branch name',type:'text',rules:'required'},slug:{label:'Unique booking URL slug',type:'text',rules:'required'},location:{label:'Location',type:'text',rules:'required'},currency:{label:'Currency',type:'select',options:['CAD','USD','GBP','PKR','AED','EUR'],rules:'required'},timezone:{label:'Timezone (IANA)',type:'text',rules:'required'},active:{label:'Active branch',type:'checkbox',rules:'boolean'}};
        const values={currency:boot.organization.currency,timezone:boot.organization.timezone,active:true,...branch};
        openDialog(branch.id?'Edit branch':'Create a branch',`<form id="branch-form"><div class="form-error" role="alert"></div><div class="form-grid">${Object.entries(fields).map(([k,f])=>fieldHtml(k,f,values[k])).join('')}</div><p class="form-hint">${branch.id?'The booking URL slug is the last part of your booking link: /book/<b>slug</b>. The short link /book always opens it, so share that one.':'A new branch starts with its own roles, sidebar and payment methods. Add its team, services and clients after switching to it.'}</p>${formFooter('Save branch')}</form>`);
        $('#branch-form').onsubmit=async e=>{e.preventDefault();const f=e.currentTarget,b=f.querySelector('[type=submit]');b.disabled=true;try{const data=Object.fromEntries(new FormData(f));data.active=f.elements.active.checked;const r=await api('organization/branches'+(branch.id?'/'+branch.id:''),{method:branch.id?'PUT':'POST',body:JSON.stringify(data)});closeDialog();toast(r.message);await refreshBootstrap();await branchesPage(navigationId);}catch(err){f.querySelector('.form-error').textContent=err.message;b.disabled=false;}};
    }
    /* Hover, focus or tap panels. A trigger has data-tip="panel id"; the panel sits in the same dialog. */
    const tipButton = (id,label) => `<button type="button" class="tip-button" data-tip="${id}" aria-label="${esc(label)}">i</button>`;
    function bindTips(root) {
        root.querySelectorAll('[data-tip]').forEach(trigger=>{
            const panel=document.getElementById(trigger.dataset.tip);let timer,wasOpen=false;
            const isOpen=()=>panel.matches(':popover-open');
            const open=()=>{clearTimeout(timer);if(isOpen())return;panel.showPopover();const t=trigger.getBoundingClientRect(),w=panel.offsetWidth,h=panel.offsetHeight,below=innerHeight-t.bottom-16;panel.style.left=Math.max(12,Math.min(t.left,innerWidth-w-12))+'px';panel.style.top=Math.max(12,below>=h||below>=t.top?Math.min(t.bottom+8,innerHeight-h-12):t.top-h-8)+'px';};
            const close=(wait=180)=>{clearTimeout(timer);timer=setTimeout(()=>{if(panel.isConnected&&isOpen())panel.hidePopover();},wait);};
            trigger.addEventListener('pointerenter',e=>{if(e.pointerType==='mouse'){clearTimeout(timer);timer=setTimeout(open,90);}});
            trigger.addEventListener('pointerleave',e=>{if(e.pointerType==='mouse')close();});
            panel.addEventListener('pointerenter',()=>clearTimeout(timer));
            panel.addEventListener('pointerleave',e=>{if(e.pointerType==='mouse')close();});
            trigger.addEventListener('pointerdown',()=>{wasOpen=isOpen();});
            trigger.addEventListener('click',e=>{e.preventDefault();if(e.pointerType==='touch'&&wasOpen)close(0);else open();});
            trigger.addEventListener('focus',()=>{if(trigger.matches(':focus-visible'))open();});
            trigger.addEventListener('blur',()=>close());
        });
    }
    async function priceListForm(branch){
        const p=await api(`organization/branches/${branch.id}/price-list`);
        const cash=cents=>new Intl.NumberFormat('en-CA',{style:'currency',currency:p.currency,minimumFractionDigits:0}).format(cents/100);
        const short=(name,category)=>name.startsWith(category+' – ')?name.slice(category.length+3):name;
        const total=p.categories.reduce((sum,c)=>sum+c.services.length,0);
        const count=(id,number,label)=>`<button type="button" class="list-count" data-tip="${id}"><strong>${number}</strong><span>${label}</span></button>`;
        const tip=(id,name,body,kind='')=>`<div class="tip ${kind}" id="${id}" popover role="group" aria-label="${esc(name)}">${body}</div>`;
        const categoryTip=`<h3>Categories</h3><ul>${p.categories.map(c=>`<li><span><i style="background:${esc(c.color)}"></i>${esc(c.name)}</span><small>${c.services.length} services, ${c.buffer} min clean-up</small></li>`).join('')}</ul>`;
        const serviceTip=p.categories.map(c=>`<h3>${esc(c.name)}</h3><ul>${c.services.map(s=>`<li><span>${esc(short(s.name,c.name))}</span><small>${s.duration} min</small><b>${cash(s.price_cents)}</b></li>`).join('')}</ul>`).join('');
        const packageTip=p.categories.map(c=>[c,p.packages.filter(x=>x.category===c.name)]).filter(([,list])=>list.length).map(([c,list])=>`<h3>${esc(c.name)}</h3><ul>${list.map(x=>`<li><span>${esc(short(x.name,c.name))}</span><small>${x.sessions} sessions${x.saving_cents?`, save ${cash(x.saving_cents)}`:''}</small><b>${cash(x.price_cents)}</b></li>`).join('')}</ul>`).join('');
        const practitioners=p.team.filter(m=>m.categories.length).map(m=>esc(m.name)).join(' and ');
        const teamTip=`<p>Three practice logins, so you can try the system as a doctor, a practitioner and the front desk. You can rename or switch them off later.</p><p>New passwords are shown once, right after loading. Copy them then.</p>${p.has_staff?'':`<p>If you untick this, ${practitioners} are still added without logins, because every treatment needs someone to perform it.</p>`}`;
        const others=p.others.length, otherLabel=`Hide ${others} older ${others===1?'treatment':'treatments'}`;
        const otherTip=`<p>${others===1?'This treatment is':'These treatments are'} in ${esc(p.branch)} but not on the price list:</p><ul>${p.others.map(name=>`<li><span>${esc(name)}</span></li>`).join('')}</ul><p>Ticked, clients no longer see ${others===1?'it':'them'} on the booking page. Nothing is deleted, and you can switch ${others===1?'it':'them'} back on under Services & pricing.</p>`;
        openDialog('Load the price list',`<form id="price-list-form"><div class="form-error" role="alert"></div>
            <p class="list-intro">This adds your clinic’s treatments and prices to <strong>${esc(p.branch)}</strong>. Point at or tap a number to see what is inside.</p>
            <div class="list-counts">${count('tip-categories',p.categories.length,'categories')}${count('tip-services',total,'services')}${count('tip-packages',p.packages.length,'packages')}</div>
            ${p.already_loaded?'<p class="list-note">This list is already loaded here. Loading it again puts its prices and session lengths back to the values shown above.</p>':''}
            <div class="list-option"><label class="check-line"><input type="checkbox" name="with_team" checked> Create a test team</label>${tipButton('tip-team','About the test team')}</div>
            <ul class="list-team">${p.team.map(m=>`<li><span class="avatar">${esc(initial(m.name.replace(/^Dr\. /,'')))}</span><div><strong>${esc(m.name)}</strong><small>${esc(m.role)}${m.exists?', already here':''}</small></div><p>${m.categories.length?esc(m.categories.join(' and ')):'Bookings and payments'}<small>${esc(m.email)}</small></p></li>`).join('')}</ul>
            ${others?`<div class="list-option"><label class="check-line"><input type="checkbox" name="hide_others"> ${otherLabel}</label>${tipButton('tip-others','About older treatments')}</div>`:''}
            ${formFooter('Load price list')}
            ${tip('tip-categories','Categories',categoryTip)}${tip('tip-services','Services',serviceTip)}${tip('tip-packages','Packages',packageTip)}${tip('tip-team','About the test team',teamTip,'is-note')}${others?tip('tip-others','About older treatments',otherTip,'is-note'):''}</form>`);
        const f=$('#price-list-form');bindTips(f);
        f.elements.with_team.addEventListener('change',e=>f.querySelector('.list-team').classList.toggle('is-off',!e.target.checked));
        f.onsubmit=async e=>{e.preventDefault();const b=f.querySelector('[type=submit]');b.disabled=true;b.textContent='Loading…';try{
            const r=await api(`organization/branches/${branch.id}/price-list`,{method:'POST',body:JSON.stringify({with_team:f.elements.with_team.checked,hide_others:!!f.elements.hide_others?.checked})});
            const fresh=r.accounts.filter(a=>a.password);
            const accounts=r.accounts.length?`<h3 class="section-label">${fresh.length?'Test logins. Copy these now, they are not shown again.':'Test logins'}</h3>${simpleTable(r.accounts.map(a=>({name:a.name,role:a.role,email:a.email,password:a.password||'Unchanged'})))}${fresh.length?'<button type="button" class="btn btn-light" id="copy-logins">Copy logins</button>':''}`:'';
            openDialog('Price list loaded',`<p class="list-intro">${esc(r.message)}${r.practitioners.length?` ${r.practitioners.map(esc).join(' and ')} can be booked Monday to Saturday, 10:00 AM to 7:00 PM.`:''}</p>${accounts}<div class="form-actions"><a class="btn btn-light" target="_blank" rel="noopener" href="/book/${esc(branch.slug)}">Open booking page</a><button class="btn btn-primary" data-switch-branch="${branch.id}">Go to ${esc(p.branch)}</button></div>`);
            $('#copy-logins')?.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(fresh.map(a=>`${a.name} (${a.role})\n${a.email}\n${a.password}`).join('\n\n'));toast('Logins copied.');}catch{toast('Copying is blocked here. Select the table and copy it.',true);}});
            bookingOptions=null;await refreshBootstrap();if(current==='dashboard')await dashboard(navigationId);
        }catch(err){if(!f.isConnected)return toast(err.message,true);f.querySelector('.form-error').textContent=err.message;b.disabled=false;b.textContent='Load price list →';}};
    }
    function organizationForm(){openDialog('Organization details',`<form id="organization-form"><div class="form-error" role="alert"></div>${fieldHtml('name',{label:'Organization name',type:'text',rules:'required'},organizationData.organization.name)}${formFooter('Save name')}</form>`);$('#organization-form').onsubmit=async e=>{e.preventDefault();const f=e.currentTarget;try{const r=await api('organization',{method:'PUT',body:JSON.stringify({name:f.elements.name.value})});closeDialog();toast(r.message);await refreshBootstrap();await branchesPage(navigationId);}catch(err){f.querySelector('.form-error').textContent=err.message;}};}
    async function membershipForm(){
        const users=organizationData.users.filter(u=>!u.is_org_owner);
        openDialog('Assign branch access',`<form id="membership-form"><div class="form-error" role="alert"></div><div class="form-grid"><label>User<select name="user_id" class="form-control" required>${users.map(u=>`<option value="${u.id}">${esc(u.name)} · ${esc(u.email)}</option>`).join('')}</select></label><label>Branch<select name="branch_id" class="form-control">${organizationData.branches.map(b=>`<option value="${b.id}">${esc(b.name)}</option>`).join('')}</select></label><label>Role in this branch<select name="role_id" class="form-control" required></select></label><label class="check-label"><input type="checkbox" name="active" checked> Active membership</label></div><p class="form-hint">Create new accounts from Users inside a branch. Use this form to grant an existing account access to another branch, or update its branch role.</p>${formFooter('Save membership')}</form>`);
        const f=$('#membership-form');const load=async()=>{const roles=await api(`organization/branches/${f.elements.branch_id.value}/roles`);f.elements.role_id.innerHTML=roles.map(r=>`<option value="${r.id}">${esc(r.name)}</option>`).join('');const existing=organizationData.memberships.find(m=>m.branch_id===Number(f.elements.branch_id.value)&&m.user_id===Number(f.elements.user_id.value));if(existing){f.elements.role_id.value=existing.role_id;f.elements.active.checked=!!existing.active;}else f.elements.active.checked=true;};f.elements.branch_id.onchange=()=>load().catch(e=>toast(e.message,true));f.elements.user_id.onchange=f.elements.branch_id.onchange;await load();
        f.onsubmit=async e=>{e.preventDefault();const button=f.querySelector('[type=submit]');button.disabled=true;try{const data=Object.fromEntries(new FormData(f));data.active=f.elements.active.checked;const r=await api('organization/memberships',{method:'POST',body:JSON.stringify(data)});closeDialog();toast(r.message);await branchesPage(navigationId);}catch(err){f.querySelector('.form-error').textContent=err.message;button.disabled=false;}};
    }
    async function clientProfile(id){const data=await api(`clients/${id}/profile`);let html=detailHtml(data.client,boot.modules.clients);if('reward_points'in data)html+=`<div class="note-banner">${data.reward_points} available reward points</div>`;for(const [k,v]of Object.entries(data)){if(!Array.isArray(v))continue;const keys=({appointments:['id','starts_at','status'],invoices:['id','number','total_cents'],client_packages:['id','sessions_total','sessions_used','expires_on'],memberships:['id','expires_on','status'],tasks:['title','due_on','status'],photos:['id','caption','stage'],consents:['id','signed_name','signed_at'],treatment_records:['id','assessment','status']}[k]||[]);html+=`<h3 class="section-label">${esc(title(k))}</h3>`+simpleTable(v.map(r=>Object.fromEntries(keys.map(key=>[key,r[key]]))));}openDialog(data.client.name,html);}
    async function invoiceForm(preset={}){const o=await api('billing/options');openDialog('Create an invoice',`<form id="invoice-form"><div class="form-error" role="alert"></div><div class="form-grid"><label>Client<select name="client_id" class="form-control" required>${o.clients.map(c=>`<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select></label><label>Due date<input name="due_on" class="form-control" type="date" value="${dateOnly()}" required></label><fieldset class="full visit-picks"><legend>Visits on this invoice <small>(tick one or more)</small></legend><div id="invoice-visits"></div></fieldset></div><h3 class="section-label">Invoice items</h3><div id="invoice-lines"></div><button class="btn btn-light btn-sm" type="button" id="add-invoice-line">+ Add item</button><div class="form-grid" style="margin-top:20px"><label>Discount<input class="form-control" name="discount" type="number" step=".01" min="0" value="0"></label><label>Notes<input class="form-control" name="notes"></label></div><div id="invoice-total" class="invoice-summary"></div><p class="form-hint">Invoices are immutable once issued. Product stock is deducted and package/membership entitlements are created when the invoice is issued; payment balances are tracked separately.</p>${formFooter('Issue invoice')}</form>`);
        const form=$('#invoice-form'),requestId=crypto.randomUUID();const catalogs={service:o.services,product:o.products,package:o.packages,membership:o.membership_plans};
        function picked(){return Array.from(form.querySelectorAll('[name="appointment_ids[]"]:checked')).map(x=>Number(x.value));}
        function total(){let cents=picked().reduce((sum,id)=>sum+Number(o.appointments.find(a=>a.id===id)?.price_cents||0),0);form.querySelectorAll('.invoice-line').forEach(line=>{const type=line.querySelector('.item-type').value;const item=catalogs[type].find(x=>x.id===Number(line.querySelector('.item-id').value));cents+=(item?.price_cents||0)*Number(line.querySelector('.item-quantity').value||0);});const discounted=Math.max(0,cents-Math.round(Number(form.elements.discount.value||0)*100));$('#invoice-total').textContent=`Subtotal ${money(cents)} · Tax ${boot.settings.tax_percent}% · Total ${money(discounted+Math.round(discounted*Number(boot.settings.tax_percent)/100))}`;}
        function appointmentOptions(){const visits=o.appointments.filter(a=>a.client_id===Number(form.elements.client_id.value)).sort((a,b)=>String(b.starts_at).localeCompare(String(a.starts_at)));const names=Object.fromEntries(o.services.map(x=>[x.id,x.name]));$('#invoice-visits').innerHTML=visits.length?visits.map(a=>`<label class="visit-pick"><input type="checkbox" name="appointment_ids[]" value="${a.id}"><span><strong>AM-${String(a.id).padStart(6,'0')} · ${esc(names[a.service_id]||'Visit')}</strong><small>${esc(new Date(String(a.starts_at).replace(" ","T")).toLocaleString(undefined,{weekday:"short",month:"short",day:"numeric",hour:"numeric",minute:"2-digit"}))} · ${money(a.price_cents)}</small></span></label>`).join(''):'<p class="muted">No open visits for this client. Add items below.</p>';total();}
        function addLine(){const line=document.createElement('div');line.className='invoice-line';line.innerHTML=`<select class="form-control item-type" aria-label="Item type">${Object.keys(catalogs).map(k=>`<option value="${k}">${title(k)}</option>`).join('')}</select><select class="form-control item-id" aria-label="Item" required></select><input class="form-control item-quantity" type="number" min="1" max="100" value="1" aria-label="Quantity" required><button class="icon-button" type="button" aria-label="Remove item">×</button>`;const populate=()=>{line.querySelector('.item-id').innerHTML=catalogs[line.querySelector('.item-type').value].map(i=>`<option value="${i.id}">${esc(i.name)} · ${money(i.price_cents)}</option>`).join('');total();};line.querySelector('.item-type').addEventListener('change',populate);line.querySelector('.icon-button').onclick=()=>{line.remove();total();};$('#invoice-lines').append(line);populate();}
        $('#add-invoice-line').onclick=addLine;form.elements.client_id.onchange=appointmentOptions;form.addEventListener('input',total);form.addEventListener('change',total);if(preset.client_id)form.elements.client_id.value=preset.client_id;appointmentOptions();if(preset.appointment_id){const box=form.querySelector(`[name="appointment_ids[]"][value="${preset.appointment_id}"]`);if(box)box.checked=true;total();}
        form.onsubmit=async e=>{e.preventDefault();const button=form.querySelector('[type=submit]');button.disabled=true;try{const payload=Object.fromEntries(new FormData(form));delete payload['appointment_ids[]'];payload.appointment_id=null;payload.appointment_ids=picked();payload.lines=Array.from(form.querySelectorAll('.invoice-line')).map(l=>({type:l.querySelector('.item-type').value,item_id:Number(l.querySelector('.item-id').value),quantity:Number(l.querySelector('.item-quantity').value)}));payload.request_id=requestId;const r=await api('billing/invoices',{method:'POST',body:JSON.stringify(payload)});closeDialog();toast(r.message);await reloadCurrent();if(preset.appointment_id)await invoiceDetail(r.id);}catch(err){form.querySelector('.form-error').textContent=err.message;button.disabled=false;}};
    }
    async function invoiceDetail(id){const d=await api(`billing/invoices/${id}`);const paid=d.payments.reduce((s,p)=>s+p.amount_cents,0);openDialog(d.invoice.number,`<h3>${esc(boot.settings.clinic_name)}</h3><p class="muted">${esc(d.client.name)} · Due ${esc(d.invoice.due_on)}</p>${simpleTable(d.lines.map(l=>({description:l.description,quantity:l.quantity,unit_price_cents:l.unit_price_cents,total_cents:l.total_cents})))}<div class="invoice-summary">Subtotal ${money(d.invoice.subtotal_cents)}<br>Discount ${money(d.invoice.discount_cents)} · Tax ${money(d.invoice.tax_cents)}<br><strong>Total ${money(d.invoice.total_cents)} · Balance ${money(d.invoice.total_cents-paid)}</strong></div><h3 class="section-label">Payment history</h3>${simpleTable(d.payments.map(p=>({id:p.id,method:p.method,amount_cents:p.amount_cents,reference:p.reference,created_at:p.created_at})))}<div class="form-actions"><a class="btn btn-light" target="_blank" rel="noopener" href="/api/billing/invoices/${id}/pdf">Download PDF</a><button class="btn btn-light" id="print-invoice">Print invoice</button>${boot.modules.invoices.can_edit?`<button class="btn btn-primary" data-payment="${id}">Record payment / refund</button>`:''}</div>`);$('#print-invoice').onclick=()=>window.print();}
    async function paymentForm(id){const [o,d]=await Promise.all([api('billing/options'),api(`billing/invoices/${id}`)]);const balance=d.invoice.total_cents-d.payments.reduce((s,p)=>s+p.amount_cents,0),requestId=crypto.randomUUID();openDialog('Record payment · '+d.invoice.number,`<form id="payment-form"><div class="form-error" role="alert"></div><div class="note-banner">Balance ${money(balance)}. Take cash, or a gift card code. Cash refunds go against the original receipt.</div><div class="form-grid"><label>Amount<input class="form-control" name="amount" type="number" min=".01" step=".01" value="${Math.max(0,balance)/100}" required></label><label>Payment method<select class="form-control" name="payment_method_id">${o.payment_methods.map(m=>`<option value="${m.id}">${esc(m.name)}</option>`).join('')}</select></label><label class="gift-code" hidden>Gift card code<input name="gift_card_code" class="form-control" placeholder="AROMA-XXXX-XXXX" autocomplete="off"><small class="muted">If the card holds less than the amount, only its balance is taken.</small></label><label>Reference<input name="reference" class="form-control"></label><label>Transaction<select name="refund_of" class="form-control"><option value="">Receive payment</option>${d.payments.filter(p=>p.amount_cents>0).map(p=>`<option value="${p.id}">Refund payment #${p.id} · ${money(p.amount_cents)}</option>`).join('')}</select></label></div>${formFooter('Record transaction')}</form>`);{const pf=$('#payment-form'),gift=pf.querySelector('.gift-code'),sync=()=>{const isGift=pf.elements.payment_method_id.selectedOptions[0]?.textContent==='Gift card';gift.hidden=!isGift;pf.elements.gift_card_code.required=isGift;pf.elements.reference.closest('label').hidden=isGift;};pf.elements.payment_method_id.onchange=sync;sync();}$('#payment-form').onsubmit=async e=>{e.preventDefault();const f=e.currentTarget,button=f.querySelector('[type=submit]');button.disabled=true;try{const payload=Object.fromEntries(new FormData(f));payload.refund_of=payload.refund_of||null;payload.request_id=requestId;const r=await api(`billing/invoices/${id}/payments`,{method:'POST',body:JSON.stringify(payload)});closeDialog();toast(r.message);await reloadCurrent();}catch(err){f.querySelector('.form-error').textContent=err.message;button.disabled=false;}};}
    document.addEventListener('click',async event=>{
        const target=event.target.closest('button,a');if(!target)return;
        try {
            if(window.ClientImport?.handles(target)){event.preventDefault();await window.ClientImport.click(target);return;}
            if(window.ClinicPlus&&await window.ClinicPlus.click(target,event))return;
            if(target.dataset.route){event.preventDefault();closeDialog();await navigate(target.dataset.route);}
            else if(target.dataset.expand){const el=document.getElementById(target.dataset.expand);el.hidden=!el.hidden;target.setAttribute('aria-expanded',String(!el.hidden));}
            else if(target.hasAttribute('data-close'))closeDialog();
            else if(target.dataset.new==='appointments')location.assign('/admin/book');
            else if(target.dataset.new)await editRecord(target.dataset.new);
            else if(target.dataset.edit)await editRecord(current,rows.find(r=>r.id===Number(target.dataset.edit)));
            else if(target.dataset.detail&&current==='users')await userDetail(rows.find(r=>r.id===Number(target.dataset.detail)));
            else if(target.dataset.detail&&current==='consents')consentDetail(rows.find(r=>r.id===Number(target.dataset.detail)));
            else if(target.dataset.detail){const r=rows.find(r=>r.id===Number(target.dataset.detail));openDialog(boot.modules[current].title,detailHtml(r,boot.modules[current])+(current==='photos'?`<a class="btn btn-light" href="/api/photos/${r.id}/file" target="_blank" rel="noopener">Open private file ↗</a>`:''));}
            else if(target.dataset.delete)await deleteRecord(current,Number(target.dataset.delete));
            else if(target.dataset.hours)await hoursForm(Number(target.dataset.hours));
            else if(target.dataset.page){page=Number(target.dataset.page);await loadRows();}
            else if(target.dataset.roleStatus)await toggleRole(rows.find(r=>r.id===Number(target.dataset.roleStatus)),target);
            else if(target.dataset.roleDelete)deleteRole(rows.find(r=>r.id===Number(target.dataset.roleDelete)));
            else if(target.dataset.role)await roleForm(rows.find(r=>r.id===Number(target.dataset.role)));
            else if(target.dataset.booking)bookingDetail(rows.find(r=>r.id===Number(target.dataset.booking)));
            else if(target.dataset.editBooking)await editRecord('appointments',rows.find(r=>r.id===Number(target.dataset.editBooking))||(shownBooking?.id===Number(target.dataset.editBooking)?shownBooking:null));
            else if(target.dataset.setStatus)await setBookingStatus(target.dataset.bookingId,target.dataset.setStatus);
            else if(target.dataset.document)await editRecord('treatment_records',{}, {appointment_id:target.dataset.document});
            else if(target.dataset.consent)await editRecord('consents',{}, {appointment_id:target.dataset.consent,client_id:target.dataset.clientId});
            else if(target.dataset.invoice)await invoiceDetail(target.dataset.invoice);
            else if(target.dataset.invoiceFor)await invoiceForm({appointment_id:Number(target.dataset.invoiceFor),client_id:Number(target.dataset.clientId)});
            else if(target.dataset.payment)await paymentForm(target.dataset.payment);
            else if(target.dataset.client)await clientProfile(target.dataset.client);
            else if(target.dataset.prepare){const r=await api(`campaigns/${target.dataset.prepare}/prepare`,{method:'POST'});toast(r.message);await reloadCurrent();}
            else if(target.dataset.convert){const r=await api(`leads/${target.dataset.convert}/convert`,{method:'POST'});toast(r.message);await reloadCurrent();}
            else if(target.dataset.waitlist){const r=rows.find(x=>x.id===Number(target.dataset.waitlist));await editRecord('appointments',{}, {client_id:r.client_id,service_id:r.service_id,waitlist_id:r.id,starts_at:r.preferred_date+'T09:00',notes:r.notes});}
            else if(target.hasAttribute('data-load-prices'))await priceListForm(boot.branches.find(b=>b.id===Number(boot.selected_branch)));
            else if(target.dataset.priceList)await priceListForm(organizationData.branches.find(b=>b.id===Number(target.dataset.priceList)));
            else if(target.dataset.editBranch)branchForm(organizationData.branches.find(b=>b.id===Number(target.dataset.editBranch)));
            else if(target.dataset.switchBranch)await switchBranch(target.dataset.switchBranch);
        }catch(error){toast(error.message,true);}
    });
    const hint=document.createElement('div');let hinted=null;
    hint.className='hint';hint.setAttribute('popover','manual');hint.setAttribute('aria-hidden','true');document.body.append(hint);
    function showHint(target) {
        if(target===hinted)return;hideHint();if(!target||!hint.showPopover)return;
        hinted=target;hint.textContent=target.dataset.hint;hint.showPopover();
        const t=target.getBoundingClientRect(),above=t.top-hint.offsetHeight-8;
        hint.style.left=Math.max(8,Math.min(t.left+t.width/2-hint.offsetWidth/2,innerWidth-hint.offsetWidth-8))+'px';hint.style.top=(above<8?t.bottom+8:above)+'px';
    }
    function hideHint() { hinted=null;if(hint.matches(':popover-open'))hint.hidePopover(); }
    document.addEventListener('pointerover',e=>{if(e.pointerType==='mouse')showHint(e.target.closest?.('[data-hint]'));});
    document.addEventListener('focusin',e=>showHint(e.target.matches(':focus-visible')?e.target.closest('[data-hint]'):null));
    document.addEventListener('click',hideHint,true);document.addEventListener('scroll',hideHint,true);document.addEventListener('keydown',e=>{if(e.key==='Escape')hideHint();});
    let searchTimer;document.addEventListener('input',event=>{if(event.target.id==='record-search'){clearTimeout(searchTimer);search=event.target.value;page=1;searchTimer=setTimeout(()=>loadRows().catch(e=>toast(e.message,true)),300);}});
    $('#close-editor').onclick=closeDialog;$('#menu-toggle').onclick=()=>document.body.classList.toggle('sidebar-open');$('#sidebar-scrim').onclick=()=>document.body.classList.remove('sidebar-open');
    $('#branch-selector').addEventListener('change',e=>switchBranch(e.target.value).catch(err=>{toast(err.message,true);$('#branch-selector').value=String(boot.selected_branch);}));
    function filterMenu(value) {
        const term=value.trim().toLowerCase(), nav=$('#navigation'), label=item=>item.querySelector(':scope > .nav-row').textContent.toLowerCase();
        if(term&&!nav.dataset.searching){nav.dataset.searching='true';nav.querySelectorAll('.nav-children').forEach(el=>{el.dataset.wasHidden=el.hidden;});}
        nav.querySelectorAll('.nav-item').forEach(item=>{
            const parent=item.parentElement.closest('.nav-item');
            item.hidden=!!term&&!item.textContent.toLowerCase().includes(term)&&!(parent&&label(parent).includes(term));
            item.classList.toggle('is-match',!!term&&label(item).includes(term));
        });
        nav.querySelectorAll('.nav-group').forEach(group=>{group.hidden=!!term&&!group.querySelector('.nav-item:not([hidden])');});
        nav.querySelectorAll('.nav-children').forEach(el=>{if(term)el.hidden=false;else if(el.dataset.wasHidden)el.hidden=el.dataset.wasHidden==='true';});
        if(!term)delete nav.dataset.searching;
        const none=!!term&&!nav.querySelector('.nav-item:not([hidden])');
        $('#menu-none').hidden=!none;$('#menu-none').textContent=none?`Nothing in the menu matches “${value.trim()}”.`:'';
    }
    $('#module-search').addEventListener('input',e=>filterMenu(e.target.value));
    $('#module-search').addEventListener('keydown',e=>{
        if(e.key==='Escape'){e.target.value='';filterMenu('');}
        if(e.key==='Enter'){const link=$('#navigation .is-match > .nav-row a')||$('#navigation .nav-item:not([hidden]) a');if(e.target.value.trim()&&link){e.preventDefault();link.click();e.target.blur();}}
    });
    document.addEventListener('keydown',e=>{if(e.key==='/'&&!['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)){e.preventDefault();if(innerWidth<=760)document.body.classList.add('sidebar-open');$('#module-search').focus();}});
    window.addEventListener('popstate',()=>navigate(location.pathname.split('/')[2]||'dashboard',false));
    window.ClinicPlus?.init({api,esc,icon,title,money,badge,toast,openDialog,closeDialog,heading,panel,empty,navigate,reloadCurrent,editRecord,clock,dateOnly,bookingDetail,invoiceDetail,invoiceForm,paymentForm,simpleTable,newButton,subnav,refreshBootstrap,
        boot:()=>boot,current:()=>current,run:()=>navigationId,setRows:list=>{rows=list;},rows:()=>rows,setCurrent:module=>{leaveVisits();current=module;navigationId++;return navigationId;}});
    window.ClientImport?.init(window.ClinicPlus.kit());
    refreshBootstrap().then(()=>{const first=items=>{for(const item of items){if(item.module)return item.module;const nested=first(item.children);if(nested)return nested;}};const requested=location.pathname.split('/')[2];return navigate(requested||(boot.permissions.dashboard?'dashboard':first(boot.menu)||'unavailable'),false);}).catch(e=>{$('#content').innerHTML=empty('Workspace unavailable',e.message);});
})();
