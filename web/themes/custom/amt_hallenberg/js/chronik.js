// Der Suchindex ist unabhängig vom Betrachter. Erst beim Lesen PDF.js laden.
const book = document.querySelector('.kb[data-pdf]');
if (book) init(book);

function init(root) {
  const find = (selector) => root.querySelector(selector);
  const { pdf, index } = root.dataset;
  const dialog = find('dialog');
  const windowBox = find('.kb-window');
  const paper = find('.kb-paper');
  const textBox = find('.kb-text');
  const message = find('.kb-foot span');
  const pdfLink = find('.kb-direct');
  const pageInput = find('.kb-tools input');
  const control = (name) => find('[data-act="' + name + '"]');
  const query = find('input[type=search]');
  const results = find('.kb-results');
  const status = find('.kb-count');
  const tabs = root.querySelectorAll('[data-mode]');
  const labels = Array.from(root.querySelectorAll('.kb-entry > a'), a => [Number(a.dataset.page), a.firstChild.textContent.trim()]);
  labels.push([252, 'Kapitelübersicht']);
  labels.sort((a,b) => a[0]-b[0]);
  const chapter = n => labels.findLast(row => row[0] <= n)?.[1] || 'Buchanfang';
  let data, pdfDoc, renderTask, timer, lastSheet;
  let mode = 'pages', page = 1, zoom = 1, generation = 0, searchId = 0, reading = false;
  const normalize = s => s.toLowerCase().replaceAll('ß', 'ss').normalize('NFD').replace(/\p{M}/gu, '');

  function loadIndex() {
    data ??= fetch(index).then(r => {
      if (!r.ok) throw new Error('Suchdaten fehlen');
      return r.json();
    }).catch(error => { data = null; throw error; });
    return data;
  }

  function add(parent, tag, value = '') {
    const el = document.createElement(tag);
    el.textContent = value;
    parent.append(el);
    return el;
  }

  function link(parent, n, label) {
    const a = add(parent, 'a', label);
    a.href = pdf + '#page=' + n;
    a.dataset.page = n;
    a.title = 'Seite ' + n + ' öffnen';
    return a;
  }

  // Ein ß kann im Suchwort als ss erscheinen. Markierung am Original ausrichten.
  function excerpt(el, source, start, length) {
    let a = 0, b = 0, k = 0;
    while (k < start && a < source.length) k += normalize(source[a++]).length;
    b = a;
    while (k < start + length && b < source.length) k += normalize(source[b++]).length;
    el.append((a > 75 ? '… ' : '') + source.slice(Math.max(0, a - 75), a));
    add(el, 'mark', source.slice(a,b));
    el.append(source.slice(b, b + 110) + (b + 110 < source.length ? ' …' : ''));
  }

  async function search() {
    const id = ++searchId;
    const term = normalize(query.value.trim());
    results.replaceChildren();
    results.scrollTop = 0;
    status.textContent = '';
    if (!term && mode === 'pages') return;
    status.textContent = 'Suche läuft …';
    try {
      const records = (await loadIndex())[mode];
      if (id !== searchId) return;
      const list = document.createDocumentFragment();
      let count = 0;
      records.forEach((value,i) => {
        if (mode === 'pages') {
          const start = normalize(value).indexOf(term);
          if (start < 0) return;
          const row = add(list,'article');
          link(row, i+1, 'S. ' + (i+1) + ' · ' + chapter(i+1));
          excerpt(add(row,'p'),value,start,term.length);
        }
        else {
          const [name, refs] = value;
          if (!normalize(name).includes(term)) return;
          const row = add(list,'article');
          add(row,'strong',name);
          const links = add(row,'div');
          refs.forEach(n => link(links,n,String(n)));
        }
        count++;
      });
      results.append(list);
      status.textContent = !count ? 'Keine Treffer. Versuchen Sie eine andere Schreibweise.'
        : count + (mode === 'pages' ? (count === 1 ? ' Seite' : ' Seiten') + ' mit Fundstellen'
          : (count === 1 ? ' Eintrag' : ' Einträge') + ' · Seitenzahlen öffnen die Fundstellen');
    }
    catch {
      if (id === searchId) status.textContent = 'Suchdaten konnten nicht geladen werden. Bitte im PDF suchen.';
    }
  }

  function select(key, term) {
    mode = key;
    tabs.forEach(t => t.setAttribute('aria-pressed', String(t.dataset.mode === mode)));
    query.placeholder = { pages:'In der Chronik suchen …', names:'Namen eingeben …', places:'Ort eingeben …' }[mode];
    query.value = term;
    search();
  }
  tabs.forEach(t => t.onclick = () => select(t.dataset.mode, query.value));
  root.querySelectorAll('[data-example]').forEach(t => t.onclick = () => select(t.dataset.example,t.textContent));
  find('.kb-search form').onsubmit = e => { e.preventDefault(); search(); };
  query.oninput = () => { clearTimeout(timer); timer = setTimeout(search,120); };
  find('.kb-search').hidden = false;

  async function loadPdf() {
    const lib = await import('./pdfjs/pdf.min.mjs');
    lib.GlobalWorkerOptions.workerSrc = new URL('./pdfjs/pdf.worker.min.mjs', import.meta.url).href;
    return lib.getDocument({ url: pdf, wasmUrl: new URL('./pdfjs/', import.meta.url).href, disableAutoFetch: true, disableStream: true, rangeChunkSize: 262144 }).promise;
  }

  async function draw(reset = true) {
    const id = ++generation;
    renderTask?.cancel();
    if (!dialog.open) return;
    const n = page;
    const label = 'S. ' + n + ' · ' + chapter(n);
    const oldWidth = windowBox.scrollWidth, oldTop = windowBox.scrollTop, oldHeight = windowBox.scrollHeight;
    const oldLeft = windowBox.scrollLeft;
    message.textContent = 'Seite ' + n + ' wird geladen …';
    pageInput.value = n;
    pdfLink.href = pdf + '#page=' + n;
    control('prev').disabled = n === 1;
    control('next').disabled = n === 289;
    control('out').disabled = zoom <= .5;
    control('in').disabled = zoom >= 4;
    control('reset').textContent = Math.round(100 * zoom) + ' %';
    control('copy').textContent = 'Seitenlink kopieren';
    control('text').setAttribute('aria-pressed', String(reading));
    control('text').textContent = reading ? 'Seitenbild' : 'Lesetext';
    paper.hidden = reading;
    textBox.hidden = !reading;
    if (reset) {
      paper.style.visibility = 'hidden';
      textBox.replaceChildren();
      windowBox.scrollTo(0,0);
    }
    try {
      if (reading) {
        const content = (await loadIndex()).pages[n-1];
        if (id !== generation) return;
        textBox.style.fontSize = Math.max(.9, zoom*1.2) + 'rem';
        textBox.replaceChildren();
        add(textBox,'p','Suchtext der Digitalausgabe · Für Zitate bitte das Seitenbild prüfen.').className = 'kb-note';
        add(textBox,'p',content);
      }
      else {
        pdfDoc ??= loadPdf().catch(error => { pdfDoc = null; throw error; });
        const doc = await pdfDoc;
        if (id !== generation) return;
        const sheet = await doc.getPage(n);
        if (id !== generation) return;
        if (lastSheet && lastSheet !== sheet) lastSheet.cleanup();
        lastSheet = sheet;
        const width = Math.floor(Math.min(windowBox.clientWidth, n === 265 ? 1500 : 930) * zoom);
        const unit = sheet.getViewport({ scale: 1 });
        const scale = Math.min(width * Math.max(1.5,devicePixelRatio) / unit.width, Math.sqrt(14000000/(unit.width*unit.height)));
        const viewport = sheet.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        canvas.setAttribute('aria-label', label);
        renderTask = sheet.render({ canvas, viewport });
        await renderTask.promise;
        if (id !== generation) return;
        paper.style.width = width + 'px';
        paper.querySelector('canvas').replaceWith(canvas);
        const links = find('.kb-links');
        links.replaceChildren();
        paper.style.visibility = '';
        // Interne Sprünge der Übersicht und der Register über dem Seitenbild erhalten.
        if (n >= 252) {
          const annotations = await sheet.getAnnotations();
          const positions = await Promise.all(annotations.map(async a => {
            if (!Array.isArray(a.dest) || !a.rect) return null;
            const target = 1 + await doc.getPageIndex(a.dest[0]);
            const [x,y,u,v] = a.rect;
            return [target, [...viewport.convertToViewportPoint(x,y), ...viewport.convertToViewportPoint(u,v)]];
          }));
          if (id !== generation) return;
          for (const pos of positions) {
            if (!pos) continue;
            const [target,[x,y,u,v]] = pos;
            const a = link(links,target,'');
            a.setAttribute('aria-label',a.title);
            Object.assign(a.style, {
              left: Math.min(x,u)/viewport.width*100+'%', top: Math.min(y,v)/viewport.height*100+'%',
              width: Math.abs(x-u)/viewport.width*100+'%', height: Math.abs(y-v)/viewport.height*100+'%',
            });
          }
        }
      }
      if (!reset) {
        windowBox.scrollTop = oldTop * windowBox.scrollHeight / oldHeight;
        windowBox.scrollLeft = ((oldLeft + windowBox.clientWidth/2) * windowBox.scrollWidth / oldWidth) - windowBox.clientWidth/2;
      }
      message.textContent = label;
    }
    catch (error) {
      if (id === generation) {
        console.error(error);
        message.textContent = 'Seite nicht verfügbar. Bitte „Im PDF öffnen“ wählen.';
      }
    }
  }

  function openPage(n, update = true) {
    if (!Number.isInteger(n) || n < 1 || n > 289) return;
    if (update) {
      const method = dialog.open ? 'replaceState' : 'pushState';
      history[method](history.state, '', '#seite-' + n);
    }
    if (!dialog.open) {
      zoom = 1;
      reading = false;
      dialog.showModal();
    }
    page = n;
    draw();
  }

  function sync() {
    const match = location.hash.match(/^#seite[-=](\d{1,3})$/);
    if (match) {
      history.replaceState(history.state, '', '#seite-' + match[1]);
      openPage(Number(match[1]), false);
    }
    else if (dialog.open) dialog.close();
  }
  root.addEventListener('click', e => {
    const a = e.target.closest('a[data-page]');
    if (!a || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    e.stopPropagation();
    openPage(Number(a.dataset.page));
  });
  find('.kb-tools form').onsubmit = e => { e.preventDefault(); openPage(pageInput.valueAsNumber); };
  pageInput.onchange = () => { if (pageInput.checkValidity() && pageInput.valueAsNumber !== page) openPage(pageInput.valueAsNumber); };
  control('prev').onclick = () => openPage(page-1);
  control('next').onclick = () => openPage(page+1);
  control('in').onclick = () => { zoom = Math.min(4,zoom+.25); draw(false); };
  control('out').onclick = () => { zoom = Math.max(.5,zoom-.25); draw(false); };
  control('reset').onclick = () => { zoom = 1; draw(false); };
  control('text').onclick = () => { reading = !reading; draw(); };
  control('full').hidden = !document.fullscreenEnabled;
  control('full').onclick = async () => {
    const frame = dialog.parentElement;
    // Ein modales dialog kann selbst nicht in den Vollbildmodus wechseln.
    if (document.fullscreenElement) await document.exitFullscreen();
    else await frame.requestFullscreen();
  };
  document.addEventListener('fullscreenchange', () => {
    control('full').textContent = document.fullscreenElement ? 'Vollbild beenden' : 'Vollbild';
    if (document.fullscreenElement === root && dialog.open) {
      dialog.close();
      dialog.showModal();
    }
  });
  control('copy').onclick = async () => {
    try {
      await navigator.clipboard.writeText(location.href);
      control('copy').textContent = 'Link kopiert';
    }
    catch { message.textContent = 'Seitenlink in der Adresszeile kopieren.'; }
  };
  control('close').onclick = () => dialog.close();
  dialog.addEventListener('close', () => {
    if (dialog.open) return;
    generation++;
    renderTask?.cancel();
    lastSheet?.cleanup();
    if (document.fullscreenElement === root) document.exitFullscreen();
    if (location.hash.startsWith('#seite-')) history.replaceState(history.state,'',location.pathname+location.search);
  });
  dialog.addEventListener('keydown', e => {
    if (e.target === pageInput || e.ctrlKey || e.altKey || e.metaKey || zoom > 1) return;
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
      e.preventDefault();
      openPage(page + (e.key === 'ArrowLeft' ? -1 : 1));
    }
  });
  let resize;
  window.addEventListener('resize', () => {
    clearTimeout(resize);
    if (dialog.open) resize = setTimeout(() => draw(false), 180);
  });
  window.addEventListener('hashchange', sync);
  sync();
}
