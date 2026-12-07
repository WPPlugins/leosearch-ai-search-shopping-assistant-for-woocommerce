(() => {
  const create = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  };
	const track = (endpoint, payload) => { if (!endpoint) return; fetch(endpoint,{method:'POST',credentials:'same-origin',keepalive:true,headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)}).catch(()=>{}); };

	  document.querySelectorAll('.leosearch').forEach((root) => {
    if (root.dataset.ready) return;
    root.dataset.ready = '1';
    const form = root.querySelector('.leosearch__form');
    const input = form.querySelector('input');
    const panel = root.querySelector('.leosearch__panel');
    const status = root.querySelector('.leosearch__status');
    const results = root.querySelector('.leosearch__results');
    let timer;
    let controller;

    const search = async () => {
      const query = input.value.trim();
      if (query.length < 2) { panel.hidden = true; return; }
      if (controller) controller.abort();
      controller = new AbortController();
      panel.hidden = false;
      status.textContent = 'Searching…';
      results.replaceChildren();
      try {
        const url = new URL(root.dataset.endpoint);
        url.searchParams.set('q', query);
        url.searchParams.set('limit', '12');
        const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Search failed');
        status.textContent = data.products.length ? `${data.products.length} products found` : 'No matching products found';
        data.products.forEach((product) => {
          const link = create('a', 'leosearch__card');
          link.href = product.url;
		  link.addEventListener('click',()=>track(root.dataset.eventEndpoint,{type:'product_click',product_id:product.id,query,source:'search'}));
          const image = create('img');
          image.src = product.image;
          image.alt = '';
          image.loading = 'lazy';
          const body = create('span', 'leosearch__card-body');
          body.append(create('strong', '', product.title), create('span', 'leosearch__price', product.price));
          link.append(image, body);
          results.append(link);
        });
      } catch (error) {
        if (error.name !== 'AbortError') status.textContent = error.message;
      }
    };

    form.addEventListener('submit', (event) => { event.preventDefault(); search(); });
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 350); });
    document.addEventListener('click', (event) => { if (!root.contains(event.target)) panel.hidden = true; });
    input.addEventListener('focus', () => { if (results.children.length) panel.hidden = false; });
	  });

	  document.querySelectorAll('.leo-assistant').forEach((root) => {
	    root.querySelectorAll('.leo-assistant__launcher-open, .leo-assistant__avatar svg').forEach((svg) => {
	      svg.innerHTML = '<path d="M5 8h12l1 12H4L5 8Z"/><path d="M8 8V6a3 3 0 0 1 6 0v2"/><path d="m19 3 .8 2.2L22 6l-2.2.8L19 9l-.8-2.2L16 6l2.2-.8L19 3Z"/><path d="m8 14 2 2 4-4"/>';
	      svg.style.strokeWidth = '1.6';
	      svg.style.strokeLinejoin = 'round';
	    });
	    const launcher = root.querySelector('.leo-assistant__launcher');
	    const windowEl = root.querySelector('.leo-assistant__window');
	    const close = root.querySelector('.leo-assistant__close');
	    const reset = root.querySelector('.leo-assistant__reset');
	    const messages = root.querySelector('.leo-assistant__messages');
	    const form = root.querySelector('.leo-assistant__form');
	    const input = form.querySelector('input');
	    const welcome = messages.querySelector('.leo-message--assistant')?.textContent || '';
	    let closingTimer;
	    let busy = false;
	    let turn = 0;
	    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	    const typeReply = async (node, text, currentTurn) => {
	      node.classList.remove('is-loading');
	      node.removeAttribute('aria-label');
	      node.setAttribute('aria-live', 'off');
	      const value = String(text || '');
	      for (let end = reducedMotion.matches ? value.length : 0; end < value.length; end += 3) {
	        if (currentTurn !== turn || !node.isConnected) return false;
	        formatReply(node, value.slice(0, end));
	        await new Promise(resolve => setTimeout(resolve, 20));
	      }
	      if (currentTurn !== turn || !node.isConnected) return false;
	      formatReply(node, value);
	      node.setAttribute('aria-live', 'polite');
	      return true;
	    };
	    let history = [];
	    try { history = JSON.parse(sessionStorage.getItem('leosearch_history') || '[]').slice(-6); } catch (_) {}

	    const formatReply = (node, text) => {
	      const clean = String(text || '').replace(/\(\s*ID\s*:\s*\d+\s*\)/gi, '').replace(/\*\*/g, '').replace(/\s+(\d+[.)])\s+/g, '\n$1 ').replace(/\s+[-\u2022]\s+/g, '\n- ');
	      node.replaceChildren();
	      let list;
	      clean.split(/\n+/).forEach((line) => {
	        line = line.trim();
	        if (!line) return;
	        if (/^(?:[-*\u2022]|\d+[.)])\s+/.test(line)) {
	          if (!list) { list = create('ul', 'leo-message__list'); node.append(list); }
	          list.append(create('li', '', line.replace(/^(?:[-*\u2022]|\d+[.)])\s+/, '')));
	        } else {
	          list = null;
	          node.append(create('p', '', line));
	        }
	      });
	    };
	    const addMessage = (text, role) => { const bubble=create('div',`leo-message leo-message--${role}`); if(role==='assistant') formatReply(bubble,text); else bubble.textContent=text; messages.append(bubble); messages.scrollTop=messages.scrollHeight; return bubble; };
	    const save = () => { try { sessionStorage.setItem('leosearch_history',JSON.stringify(history.slice(-6))); } catch (_) {} };
	    const openAssistant = () => { clearTimeout(closingTimer); windowEl.hidden=false; root.classList.remove('is-closing'); root.classList.add('is-open'); launcher.setAttribute('aria-expanded','true'); launcher.setAttribute('aria-label','Close shopping assistant'); window.setTimeout(()=>input.focus(),120); };
	    const closeAssistant = () => { root.classList.remove('is-open'); root.classList.add('is-closing'); launcher.setAttribute('aria-expanded','false'); launcher.setAttribute('aria-label','Open shopping assistant'); closingTimer=setTimeout(()=>{windowEl.hidden=true;root.classList.remove('is-closing');launcher.focus();},220); };
	    const clearChat = () => { turn++; busy=false; form.querySelector('button').disabled=false; history=[]; save(); messages.replaceChildren(); addMessage(welcome,'assistant'); input.focus({preventScroll:true}); };
	    history.forEach((item) => addMessage(item.content,item.role));
	    launcher.addEventListener('click',()=>{root.classList.contains('is-open') ? closeAssistant() : openAssistant();});
	    close.addEventListener('click',closeAssistant);
	    reset?.addEventListener('click',clearChat);
	    document.addEventListener('keydown',(event)=>{if(event.key==='Escape'&&root.classList.contains('is-open'))closeAssistant();});
	    root.querySelectorAll('.leo-assistant__suggestions button').forEach((button)=>button.addEventListener('click',()=>{input.value=button.textContent;form.requestSubmit();}));

	    const showProducts = (products, comparisons={}) => {
	      products = products.slice(0, 4);
	      if (!products.length) return;
	      const tray=create('div','leo-assistant__products');
	      products.forEach((product)=>{const card=create('article','leo-assistant__product');const image=create('img');image.src=product.image;image.alt='';const info=create('div');const link=create('a','',product.title);link.href=product.url;link.addEventListener('click',()=>track(root.dataset.eventEndpoint,{type:'product_click',product_id:product.id,query:'',source:'assistant'}));info.append(link,create('strong','',product.price));if(comparisons[product.id])info.append(create('small','',comparisons[product.id]));const action=create('button','',product.can_add_to_cart?'Add to cart':'View product');action.type='button';action.addEventListener('click',async()=>{if(!product.can_add_to_cart){track(root.dataset.eventEndpoint,{type:'product_click',product_id:product.id,query:'',source:'assistant'});window.location.href=product.url;return;}action.disabled=true;action.textContent='Adding…';try{const body=new URLSearchParams({product_id:String(product.id),quantity:'1'});const response=await fetch(product.add_to_cart_endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});const data=await response.json();if(data.error)throw new Error('Could not add this product');Object.entries(data.fragments||{}).forEach(([selector,html])=>document.querySelectorAll(selector).forEach((node)=>node.outerHTML=html));action.textContent='Added ✓';track(root.dataset.eventEndpoint,{type:'add_to_cart',product_id:product.id,query:'',source:'assistant'});document.body.dispatchEvent(new CustomEvent('added_to_cart',{detail:data}));}catch(error){action.textContent=error.message;}finally{action.disabled=false;}});card.append(image,info,action);tray.append(card);});messages.append(tray);messages.scrollTop=messages.scrollHeight;
	    };

	    form.addEventListener('submit', async (event) => {
	      event.preventDefault();
	      const message = input.value.trim();
	      if (message.length < 2 || busy) return;
	      busy = true;
	      const currentTurn = ++turn;
	      input.value = '';
	      addMessage(message, 'user');
	      const prior = history.slice(-6);
	      history.push({role:'user', content:message});
	      save();
	      const loading = addMessage('', 'assistant');
	      loading.classList.add('is-loading');
	      loading.setAttribute('aria-label', 'Preparing your recommendations');
	      for (let i=0; i<3; i++) loading.append(create('span', 'leo-typing-dot'));
	      form.querySelector('button').disabled = true;
	      try {
	        const response = await fetch(root.dataset.endpoint, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json'}, body:JSON.stringify({message,history:prior})});
	        const data = await response.json();
	        if (currentTurn !== turn) return;
	        if (!response.ok) throw new Error(data.message || 'Assistant unavailable');
	        messages.scrollTop = Math.max(0, loading.offsetTop - messages.offsetTop - 12);
	        if (!await typeReply(loading, data.message, currentTurn)) return;
	        history.push({role:'assistant',content:data.message});
	        save();
	        const position = messages.scrollTop;
	        showProducts(data.products || [], data.comparisons || {});
	        messages.scrollTop = position;
	      } catch (error) {
	        if (currentTurn === turn) {
	          loading.classList.remove('is-loading');
	          loading.removeAttribute('aria-label');
	          formatReply(loading, error.message);
	        }
	      } finally {
	        if (currentTurn === turn) {
	          busy = false;
	          form.querySelector('button').disabled = false;
	        }
	      }
	    });
	  });
})();
