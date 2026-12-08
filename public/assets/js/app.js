/* ============================================================
   app.js — Núcleo do frontend
   - API helper (fetch às rotas PHP)
   - Filtros globais (Jornada, Versão, Sprint) persistidos na URL
   - Utilitários compartilhados pelas views
   ============================================================ */

(function () {
  const BASE = window.APP_BASE || '';

  // ── Jornada persistente entre telas (v1.6) ───────────────────────────────
  // A jornada escolhida fica em sessionStorage['jca.jornada']. Fora do painel,
  // se a URL não traz 'jornada' e há valor guardado, recarrega a mesma tela com
  // ele (location.replace: sem nova entrada de histórico, antes de qualquer fetch).
  // Só a jornada persiste; time, versão e sprint resetam ao trocar de tela.
  const JORNADA_KEY = 'jca.jornada';
  function jornadaGuardada() {
    try { return sessionStorage.getItem(JORNADA_KEY) || ''; } catch (e) { return ''; }
  }
  if ((window.APP_SECTION || '') !== 'painel') {
    const guardada = jornadaGuardada();
    const q = new URLSearchParams(location.search);
    if (guardada && !q.has('jornada')) {
      q.set('jornada', guardada);
      location.replace(location.pathname + '?' + q.toString());
      return;
    }
  }

  // ── API helper (com cache em memória p/ GETs pesados como /extract) ──────
  const _cache = {};
  const Api = {
    async get(path, params) {
      const qs = params ? ('?' + new URLSearchParams(params)) : '';
      const key = path + qs;
      // Reusa a MESMA promise durante o carregamento da página (evita baixar
      // /extract 7MB duas vezes: uma nos filtros, outra na view).
      if (_cache[key]) return _cache[key];
      const p = fetch(`${BASE}${path}${qs}`, { headers: { 'Accept': 'application/json' } })
        .then(res => {
          if (!res.ok) throw new Error(`HTTP ${res.status} em ${path}`);
          return res.json();
        })
        .catch(err => { delete _cache[key]; throw err; }); // não cacheia erro
      _cache[key] = p;
      return p;
    },
    /** Invalida o cache de um GET (ex: após forçar reextração). */
    invalidate(path) {
      Object.keys(_cache).forEach(k => { if (k.startsWith(path)) delete _cache[k]; });
    },
    async post(path, body) {
      const res = await fetch(`${BASE}${path}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status} em ${path}`);
      return res.json();
    },
  };

  // ── Estado de filtros (lido/gravado na query string da própria página) ──
  const Filters = {
    read() {
      const u = new URLSearchParams(location.search);
      return {
        jornada: u.get('jornada') || '',
        time:    u.get('time')    || '',
        versao:  u.get('versao')  || '',
        sprint:  u.get('sprint')  || '',
      };
    },
    apply(partial) {
      const u = new URLSearchParams(location.search);
      Object.entries(partial).forEach(([k, v]) => {
        if (v) u.set(k, v); else u.delete(k);
      });
      if (Object.prototype.hasOwnProperty.call(partial, 'jornada')) {
        try {
          if (partial.jornada) sessionStorage.setItem(JORNADA_KEY, partial.jornada);
          else sessionStorage.removeItem(JORNADA_KEY);
        } catch (e) { /* sessionStorage indisponível: segue sem persistir */ }
      }
      // Recarrega a MESMA página com os novos filtros (páginas PHP tradicionais)
      location.search = u.toString();
    },
  };

  // ── Utilitários ──────────────────────────────────────────────────────────
  const Util = {
    fmt(v, d = 1) { return v == null ? '—' : (typeof v === 'number' ? v.toFixed(d) : v); },
    shortSprint(s) { return !s ? '—' : s.split(';')[0].replace(/\[.*?\]\s*/g, '').trim(); },
    shortTeam(p)   { return !p ? '—' : (p.replace(/\[.*?\]\s*/g, '').trim() || p); },
    loading(el, on = true) {
      if (!el) return;
      el.innerHTML = on ? '<div class="loading"><div class="spinner"></div> Carregando...</div>' : '';
    },
    error(el, msg) {
      if (el) el.innerHTML = `<div class="alert alert-error"><strong>Erro:</strong> ${msg}</div>`;
    },
    /** Jornada do item (prefixo "[Jornada] Time" do projeto). */
    jornadaOf(i) { const m = /^\[([^\]]+)\]/.exec(i.projeto || ''); return m ? m[1].trim() : ''; },
    /** Time do item (parte após "[Jornada] "). */
    teamOf(i) { const m = /^\[[^\]]+\]\s*(.*)$/.exec(i.projeto || ''); return m && m[1] ? m[1].trim() : ''; },
    /** projeto_key do item (prefixo da chave: "SGGU-123" → "SGGU"). */
    keyOf(i) { const m = /^([A-Za-z0-9]+)-\d+$/.exec(i.chave || ''); return m ? m[1].toUpperCase() : ''; },
    /**
     * Aplica os filtros globais (jornada/time/versão/sprint) a uma lista de
     * itens do /extract (páginas LEGADAS). Os filtros do header agora usam
     * nomes do CATÁLOGO do banco; aqui:
     *   - jornada/time: casam pelo projeto_key da chave do item, usando o
     *     catálogo de /filtros (App.catalog) quando já carregado; senão,
     *     melhor esforço pelo texto do Jira (jornada sem o prefixo "Jornada";
     *     time só casa se o nome for igual ao do Jira);
     *   - versão: "contém" em versoes_corrigidas (ex.: "[SGGU] PI 4/26" ∋ "PI 4/26");
     *   - sprint: "contém" em sprint (ex.: "[SGGU] SP 26.4.1;..." ∋ "SP 26.4.1").
     */
    applyFilters(items, filters) {
      const f = filters || Filters.read();
      const cat = window.App && window.App.catalog;
      const norm = s => (s || '').replace(/^Jornada\s+/i, '').trim().toLowerCase();
      const reSprint = f.sprint ? sprintRegex(f.sprint) : null;
      return items.filter(i => {
        if (f.jornada) {
          const keys = cat && cat.keysByJornada[f.jornada];
          const k = this.keyOf(i);
          const ok = keys && k ? keys.has(k) : norm(this.jornadaOf(i)) === norm(f.jornada);
          if (!ok) return false;
        }
        if (f.time) {
          const keys = cat && cat.keysByTime[f.time];
          const k = this.keyOf(i);
          const ok = keys && k ? keys.has(k) : this.teamOf(i) === f.time;
          if (!ok) return false;
        }
        if (f.versao && !(i.versoes_corrigidas || '').includes(f.versao)) return false;
        if (reSprint && !reSprint.test(i.sprint || '')) return false;
        return true;
      });
    },
    /** Tipos de entrega de valor (de window.VALUE_TYPES). */
    isValueType(i) {
      const vt = window.VALUE_TYPES || [];
      return vt.length ? vt.includes(i.tipo_item) : true;
    },
  };

  /** Regex que casa o número da sprint ("SP 26.4.1" → 26.4.1) sem confundir 26.4.1 com 26.4.10. */
  function sprintRegex(name) {
    const num = (/\d+\.\d+\.\d+/.exec(name) || [name])[0].replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp('(?<![\\d.])' + num + '(?![\\d.]*\\d)');
  }

  /**
   * Rótulo da opção vazia do select de sprint, por seção:
   *   - "overview" (Visão Geral): "PI inteira" se modo=pi na URL, senão
   *     "Sprint ativa" (modo=sprint ou vazio);
   *   - demais telas: "Todas as fechadas".
   */
  function rotuloSprintVazio() {
    if ((window.APP_SECTION || '') !== 'overview') return 'Todas as fechadas';
    const modo = (new URLSearchParams(location.search).get('modo') || '').toLowerCase().trim();
    return modo === 'pi' ? 'PI inteira' : 'Sprint ativa';
  }

  /** Índices do catálogo de /filtros usados pelo Util.applyFilters (legado). */
  function indexCatalog(cat) {
    const keysByJornada = {}, keysByTime = {};
    (cat.times || []).forEach(t => {
      (keysByJornada[t.jornada] = keysByJornada[t.jornada] || new Set()).add(t.projeto_key);
      (keysByTime[t.time] = keysByTime[t.time] || new Set()).add(t.projeto_key);
    });
    return { raw: cat, keysByJornada, keysByTime };
  }

  // ── Inicializa a barra de filtros (preenche selects, liga eventos) ───────
  // Fonte: GET /filtros (catálogo do BANCO). Cascata: Jornada → Time →
  // Versão Corrigida (PI) → Sprint. Parâmetros de URL: jornada, time, versao, sprint.
  async function initFilters() {
    const selJornada = document.getElementById('flt-jornada');
    const selTime    = document.getElementById('flt-time');
    const selVersao  = document.getElementById('flt-versao');
    const selSprint  = document.getElementById('flt-sprint');
    if (!selJornada) return; // páginas sem filtros (ex: painel)

    const cur = Filters.read();

    // Popula os selects a partir do catálogo do BANCO (GET /filtros), com CASCATA.
    const eff = Object.assign({}, cur); // filtros efetivos (versão padrão = PI corrente)
    try {
      const cat = await Api.get('/filtros');
      window.App.catalog = indexCatalog(cat);

      // Versão: sem valor na URL → PI corrente.
      eff.versao = cur.versao || cat.pi_corrente || '';

      const jornadas = (cat.jornadas || []).map(j => j.nome);
      // Jornada vinda só do valor guardado e que não existe mais no catálogo:
      // limpa e recarrega sem ela (evita "filtro inexistente" no backend).
      if (cur.jornada && cur.jornada === jornadaGuardada() && jornadas.indexOf(cur.jornada) < 0) {
        Filters.apply({ jornada: '' });
        return;
      }
      // Times: filtrados pela jornada escolhida (nome do catálogo).
      const times = [...new Set((cat.times || [])
        .filter(t => !cur.jornada || t.jornada === cur.jornada)
        .map(t => t.time))].sort((a, b) => a.localeCompare(b, 'pt-BR'));
      const versoes = (cat.pis || []).map(p => p.desc_pi);
      // Sprints da PI efetiva (nome 'SP 26.4.1'); vazio = "Todas as fechadas".
      const sprints = ((cat.sprints_por_pi || {})[eff.versao] || []).map(s => s.nome);

      fillSelect(selJornada, jornadas, cur.jornada);
      fillSelect(selTime,    times,    cur.time);
      fillSelect(selVersao,  versoes,  eff.versao, { semVazio: true });
      // Rótulo da opção vazia do select de sprint: na Visão Geral (seção
      // "overview") ela representa o escopo do seletor ("Sprint ativa" por
      // padrão, "PI inteira" quando modo=pi na URL); nas demais telas, as
      // sprints fechadas. O valor da opção continua vazio ("").
      const rotuloVazio = rotuloSprintVazio();
      fillSelect(selSprint,  sprints,  cur.sprint, { rotuloVazio });
    } catch (e) {
      console.warn('Falha ao popular filtros:', e.message);
    }

    // Cascata: mudar um nível superior reseta os inferiores.
    selJornada.addEventListener('change', () => Filters.apply({ jornada: selJornada.value, time: '', versao: '', sprint: '' }));
    selTime   .addEventListener('change', () => Filters.apply({ time:    selTime.value, versao: '', sprint: '' }));
    selVersao .addEventListener('change', () => Filters.apply({ versao:  selVersao.value, sprint: '' }));
    selSprint .addEventListener('change', () => Filters.apply({ sprint:  selSprint.value }));

    renderActiveFilters(eff);
  }

  // ── Labels destacados dos filtros ativos ─────────────────────────────────
  function renderActiveFilters(cur) {
    const box = document.getElementById('active-filters');
    if (!box) return;
    const chips = [
      { label: 'Jornada', value: cur.jornada, ac: 'var(--thc-primary)' },
      { label: 'Time',    value: cur.time,    ac: 'var(--thc-info)' },
      { label: 'Versão',  value: cur.versao,  ac: 'var(--thc-heat-mid)' },
      { label: 'Sprint',  value: cur.sprint,  ac: 'var(--thc-positive)' },
    ].filter(c => c.value);
    // DOM + textContent: o valor vem da URL (não confiável).
    box.textContent = '';
    chips.forEach(c => {
      const chip = document.createElement('span');
      chip.className = 'filter-chip';
      chip.style.setProperty('--ac', c.ac);
      const l = document.createElement('span'); l.className = 'chip-label'; l.textContent = c.label;
      const v = document.createElement('span'); v.className = 'chip-value'; v.textContent = c.value;
      chip.append(l, ' ', v);
      box.appendChild(chip);
    });
  }

  /**
   * Preenche um <select>. opts.semVazio remove a opção vazia ("Todas");
   * opts.rotuloVazio troca o texto dela.
   */
  function fillSelect(sel, options, current, opts = {}) {
    const first = sel.querySelector('option'); // opção vazia ("Todas")
    sel.innerHTML = '';
    if (!opts.semVazio) {
      if (opts.rotuloVazio) first.textContent = opts.rotuloVazio;
      sel.appendChild(first);
    }
    options.forEach(o => {
      const opt = document.createElement('option');
      opt.value = o; opt.textContent = o;
      if (o === current) opt.selected = true;
      sel.appendChild(opt);
    });
  }

  // ── Bootstrap da página ──────────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', () => {
    // Menu: leva a jornada guardada nos links (exceto /painel).
    const guardada = jornadaGuardada();
    if (guardada) {
      document.querySelectorAll('.sidebar .nav a').forEach(a => {
        const href = a.getAttribute('href') || '';
        if (/\/painel\/?(\?|$)/.test(href)) return;
        const u = new URL(href, location.href);
        u.searchParams.set('jornada', guardada);
        a.setAttribute('href', u.pathname + u.search);
      });
    }
    initFilters();
  });

  // ── Modal de detalhe (<dialog> nativo, um só, criado sob demanda) ────────
  // abrir({ titulo, subtitulo, construir(corpo), origem }): todo texto entra por
  // textContent (quem chama monta o corpo com DOM). Esc, botão Fechar e clique no
  // fundo fecham; o foco volta a 'origem' se ela ainda estiver no DOM.
  const Modal = (function () {
    let dlg = null, h3 = null, sub = null, corpo = null, origem = null;

    function criar() {
      dlg = document.createElement('dialog');
      dlg.id = 'dlg-detalhe';
      dlg.className = 'modal';
      dlg.setAttribute('aria-labelledby', 'dlg-detalhe-titulo');

      const head = document.createElement('header');
      head.className = 'modal-head';
      const tit = document.createElement('div');
      h3 = document.createElement('h3');
      h3.id = 'dlg-detalhe-titulo';
      h3.tabIndex = -1;
      sub = document.createElement('div');
      sub.className = 'pr-sub';
      tit.append(h3, sub);
      const x = document.createElement('button');
      x.type = 'button';
      x.className = 'btn btn-ghost modal-x';
      x.setAttribute('aria-label', 'Fechar');
      x.textContent = '✕';
      x.addEventListener('click', fechar);
      head.append(tit, x);

      corpo = document.createElement('div');
      corpo.className = 'modal-body';

      const foot = document.createElement('footer');
      foot.className = 'modal-foot';
      const f = document.createElement('button');
      f.type = 'button';
      f.className = 'btn';
      f.textContent = 'Fechar';
      f.addEventListener('click', fechar);
      foot.appendChild(f);

      dlg.append(head, corpo, foot);
      dlg.addEventListener('click', ev => { if (ev.target === dlg) fechar(); });
      dlg.addEventListener('close', () => {
        corpo.textContent = '';
        const o = origem; origem = null;
        if (o && document.body.contains(o) && typeof o.focus === 'function') o.focus();
      });
      document.body.appendChild(dlg);
    }

    function abrir(opts) {
      opts = opts || {};
      if (!dlg) criar();
      if (dlg.open) dlg.close();
      origem = opts.origem || document.activeElement;
      h3.textContent = opts.titulo || '';
      sub.textContent = opts.subtitulo || '';
      sub.hidden = !opts.subtitulo;
      corpo.textContent = '';
      if (typeof opts.construir === 'function') opts.construir(corpo);
      dlg.showModal();
      h3.focus();
    }

    function fechar() { if (dlg && dlg.open) dlg.close(); }

    return { abrir, fechar };
  })();

  // ── Legenda "Como é calculado" (usa Modal; textos de metodologia.blocos[chave]) ──
  // botao(chave, metodologia, { rotulo, mini }) → <button> real; abrir(chave, metodologia, origem, extras).
  // Sem metodologia ou sem bloco: legenda padrão, sem exceção. Tudo por textContent.
  const Legenda = (function () {
    const PADRAO = 'Legenda não disponível nesta resposta.';
    const mk = (tag, cls, txt) => {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (txt != null) n.textContent = txt;
      return n;
    };
    const bloco = (chave, met) => {
      const b = met && met.blocos && typeof met.blocos === 'object' ? met.blocos[chave] : null;
      return b && typeof b === 'object' && b.titulo ? b : null;
    };

    function abrir(chave, metodologia, origem, extras) {
      const b = bloco(chave, metodologia);
      Modal.abrir({
        titulo: 'Como é calculado' + (b ? ' · ' + b.titulo : ''),
        subtitulo: '',
        origem,
        construir: corpo => {
          if (!b) { corpo.appendChild(mk('p', null, PADRAO)); return; }
          const tem = v => v != null && v !== '';
          if (tem(b.selo)) {
            const h3 = corpo.parentNode && corpo.parentNode.querySelector('.modal-head h3');
            if (h3) h3.appendChild(mk('span', 'lg-selo', b.selo));
          }
          const kv = (tit, val) => {
            const r = mk('div', 'lg-kv');
            r.append(mk('strong', null, tit), mk('span', null, val));
            return r;
          };
          [['Fonte', b.fonte], ['Unidade', b.unidade]].forEach(([t, v]) => { if (tem(v)) corpo.appendChild(kv(t, v)); });
          if (tem(b.formula)) corpo.appendChild(mk('div', 'lg-formula', b.formula));

          const card = (tit, linhas) => {
            const c = mk('section', 'lg-card');
            c.appendChild(mk('h4', null, tit));
            linhas.forEach(([t, v]) => {
              const r = mk('div', 'lg-linha');
              r.append(mk('strong', null, t), mk('span', null, v));
              c.appendChild(r);
            });
            return c;
          };
          const comp = Array.isArray(b.componentes)
            ? b.componentes.filter(c => Array.isArray(c) && c.length >= 2 && tem(c[0]) && tem(c[1])) : [];
          const crit = [['Inclusão', b.entra], ['Exclusão', b.nao_entra], ['Regra de Done', b.done], ['Período', b.janela]]
            .filter(([, v]) => tem(v));
          if (comp.length || crit.length) {
            const grade = mk('div', 'lg-grid' + (comp.length ? '' : ' lg-solo'));
            if (comp.length) grade.appendChild(card(b.componentes_titulo || 'Como é calculado', comp));
            if (crit.length) grade.appendChild(card('Critérios de apuração', crit));
            corpo.appendChild(grade);
          }
          if (extras && extras.carga) corpo.appendChild(kv('Carga dos dados', extras.carga));

          const colapso = (tit, blocos) => {
            const d = mk('details', 'lg-det');
            d.appendChild(mk('summary', null, tit));
            blocos.forEach(([sub, itens]) => {
              if (sub) d.appendChild(mk('h4', null, sub));
              if (Array.isArray(itens)) {
                const ul = mk('ul');
                itens.forEach(o => ul.appendChild(mk('li', null, o)));
                d.appendChild(ul);
              } else {
                d.appendChild(mk('p', null, itens));
              }
            });
            corpo.appendChild(d);
          };
          const lim = Array.isArray(b.limitacoes) && b.limitacoes.length ? b.limitacoes : null;
          const dif = Array.isArray(b.diferencas_jira) && b.diferencas_jira.length ? b.diferencas_jira : null;
          if (lim || dif) {
            const partes = [];
            if (lim) partes.push([dif ? 'Limitações' : '', lim]);
            if (dif) partes.push(['Diferenças em relação ao Jira', dif]);
            colapso('Limitações e diferenças em relação ao Jira', partes);
          }
          if (tem(b.onde_no_codigo)) colapso('Referência técnica', [['', b.onde_no_codigo]]);
        },
      });
    }
    function botao(chave, metodologia, opts) {
      opts = opts || {};
      const b = bloco(chave, metodologia);
      const nome = b ? b.titulo : (opts.rotulo || chave);
      // Texto visível padronizado ("ⓘ Como é calculado"; a Visão Geral usa "ⓘ Como é calculado: <nome>").
      // Outro rotulo só nomeia o botão (aria-label) quando falta o bloco.
      const btn = mk('button', 'btn vg-ajuda' + (opts.mini ? ' vg-ajuda-mini' : ''),
        opts.mini ? 'ⓘ' : (/^ⓘ Como é calculado/.test(opts.rotulo || '') ? opts.rotulo : 'ⓘ Como é calculado'));
      btn.type = 'button';
      btn.setAttribute('aria-haspopup', 'dialog');
      btn.setAttribute('aria-label', 'Como é calculado: ' + nome);
      btn.addEventListener('click', () => abrir(chave, metodologia, btn, opts.extras));
      return btn;
    }

    return { botao, abrir };
  })();

  // Exporta para as views usarem
  window.App = { Api, Filters, Util, BASE, Modal, Legenda };
})();
