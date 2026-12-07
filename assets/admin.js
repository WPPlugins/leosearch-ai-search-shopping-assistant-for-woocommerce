(() => {
  const paletteGroups = [
    ['search_button_bg', 'Buttons and prices', ['accent_color','search_price_color']],
    ['search_button_text', 'Button text', []],
    ['search_input_bg', 'Backgrounds', ['search_results_bg']],
    ['search_input_text', 'Text', ['search_title_color']],
    ['search_border', 'Borders', ['search_card_border']],
    ['search_icon_color', 'Secondary text and icons', ['search_status_color']],
    ['assistant_primary', 'Brand and customer messages', ['assistant_user_bg','assistant_close_text']],
    ['assistant_primary_text', 'Brand text and icons', ['assistant_user_text']],
    ['assistant_window_bg', 'Conversation background', []],
    ['assistant_message_bg', 'Cards, inputs and quick questions', ['assistant_input_bg','assistant_chip_bg','assistant_close_bg','assistant_close_border']],
    ['assistant_message_text', 'Text', ['assistant_input_text','assistant_chip_text']]
  ];
  const field = (key) => document.querySelector('[name="leosearch_settings[' + key + ']"]');
  paletteGroups.forEach(([key, title, linked]) => {
    const input = field(key);
    if (!input) return;
    input.closest('label').querySelector('span').textContent = title;
    linked.forEach((name) => { const target = field(name); if (target) target.closest('label').hidden = true; });
    input.addEventListener('input', () => {
      input.closest('label').querySelector('code').textContent = input.value;
      linked.forEach((name) => { const target = field(name); if (target) target.value = input.value; });
    });
  });
  const brand = document.querySelector('.leo-logo');
  if (brand) {
    brand.textContent = '';
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox','0 0 24 24');
    svg.innerHTML = '<g fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h12l1 12H4L5 8Z"/><path d="M8 8V6a3 3 0 0 1 6 0v2"/><path d="m19 3 .8 2.2L22 6l-2.2.8L19 9l-.8-2.2L16 6l2.2-.8L19 3Z"/><path d="m8 14 2 2 4-4"/></g>';
    brand.append(svg);
  }
  const tabs = document.querySelectorAll('.leo-tabs button');
  const panels = document.querySelectorAll('.leo-panel');
	const groups = { search: ['overview', 'index', 'merchandising', 'diagnostics'], assistant: ['assistant', 'assistant-prompts', 'assistant-branding'], analytics: ['analytics'], integrations: ['providers', 'api'], styling: ['appearance', 'colors'] };
	const openTab = (name) => { tabs.forEach((tab) => tab.classList.toggle('is-active', tab.dataset.tab === name)); panels.forEach((panel) => panel.classList.toggle('is-active', (groups[name] || []).includes(panel.dataset.panel))); window.location.hash = name; };
  tabs.forEach((tab) => tab.addEventListener('click', () => openTab(tab.dataset.tab)));
	const requested = window.location.hash.slice(1); openTab([...tabs].some((tab) => tab.dataset.tab === requested) ? requested : 'search');
	const settingsForm=document.getElementById('leosearch-settings');const saveStatus=document.querySelector('.leo-save-status');if(new URLSearchParams(window.location.search).get('settings-updated')==='true')saveStatus.textContent='All changes saved.';settingsForm?.addEventListener('input',()=>{saveStatus.textContent='Unsaved changes';});
  document.querySelectorAll('.leo-provider').forEach((card) => { const key=card.querySelector('input')?.value; const url=leoSearchAdmin.providerLinks?.[key]; if(url){const link=document.createElement('a');link.className='button leo-provider-connect';link.href=url;link.target='_blank';link.rel='noopener noreferrer';link.textContent='Connect';link.addEventListener('click',(event)=>event.stopPropagation());card.append(link);} card.addEventListener('click', () => { document.querySelectorAll('.leo-provider').forEach((item) => item.classList.remove('is-selected')); card.classList.add('is-selected'); }); });
  const appearance=document.querySelector('.leo-panel[data-panel="appearance"] .leo-card');if(appearance){const field=document.createElement('label');field.className='leo-field';field.innerHTML='<span>Native search width (px)</span><input type="number" min="220" max="800" step="10" name="leosearch_settings[search_width]" value="'+Number(leoSearchAdmin.searchWidth||360)+'"><small>Only applies to automatic theme-search replacement. Shortcode and block widths follow their Elementor or parent container.</small>';appearance.append(field);}
  const analytics=document.querySelector('.leo-panel[data-panel="analytics"]');if(analytics){const grid=document.createElement('div');grid.className='leo-grid leo-pro-analytics-grid';['Revenue attribution','Conversion funnel','Keyword opportunities','Product demand forecast'].forEach((title)=>{const card=document.createElement('article');card.className='leo-card leo-pro-locked';card.innerHTML='<h2>'+title+'</h2><p>Advanced reporting for Pro stores.</p><div class="leo-pro-overlay"><span class="dashicons dashicons-lock"></span><strong>Pro</strong><small>Coming soon</small></div>';grid.append(card);});analytics.append(grid);}
  document.querySelectorAll('.leo-secret button').forEach((button) => button.addEventListener('click', () => { const input = button.previousElementSibling; input.type = input.type === 'password' ? 'text' : 'password'; }));
  const headers = {'X-WP-Nonce': leoSearchAdmin.nonce, 'Content-Type': 'application/json'};
  const reindex = document.getElementById('leosearch-reindex');
  if (reindex) reindex.addEventListener('click', async () => { if (!window.confirm(leoSearchAdmin.confirmReindex)) return; const status = document.getElementById('leosearch-progress'); const count = document.getElementById('leosearch-count'); const bar = document.querySelector('.leo-progress'); reindex.disabled = true; bar.hidden = false; let page = 1; let processed = 0; try { while (true) { status.textContent = `Indexing batch ${page}…`; const response = await fetch(leoSearchAdmin.indexEndpoint,{method:'POST',headers,body:JSON.stringify({page})}); const type=response.headers.get('content-type')||'';if(!type.includes('application/json'))throw new Error('Indexing stopped because WordPress encountered a server error. Check the WooCommerce logs and try again.');const data = await response.json(); if(!response.ok) throw new Error(data.message||'Indexing failed'); processed += data.indexed; count.textContent=data.total; if(data.done) break; page++; } status.textContent=`Complete — ${processed} items processed.`; } catch(error){status.textContent=String(error.message||'Indexing failed').replace(/<[^>]+>/g,'').slice(0,220);} finally{reindex.disabled=false;bar.hidden=true;} });
  const test = document.querySelector('.leo-test-ai');
  if (test) test.addEventListener('click', async () => { const result=document.querySelector('.leo-test-result'); test.disabled=true; result.textContent='Testing saved connection…'; try{const response=await fetch(leoSearchAdmin.testEndpoint,{method:'POST',headers});const data=await response.json();if(!response.ok)throw new Error(data.message||'Connection failed');result.textContent=`✓ ${data.message}`;result.style.color='#15803d';}catch(error){result.textContent=error.message;result.style.color='#be123c';}finally{test.disabled=false;} });
})();
