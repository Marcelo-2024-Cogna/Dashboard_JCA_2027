<?php
/**
 * vw_cycle_time.php — Lead Time (cycle time médio por etapas)
 * ────────────────────────────────────────────────────────────
 * Colunas verticais empilhadas, uma por time (+ coluna destacada "Média da jornada"):
 *   Desenvolvimento (base) · Homologação · Implantação (topo). Ideação fora da conta.
 * Cada segmento = CONTRIBUIÇÃO da etapa ao lead time médio (Σ etapa ÷ nº de itens),
 * de modo que Dev + Hom + Impl = lead time médio. Itens: entrega de valor ENTREGUE
 * com sprint na janela. Dados: GET /graficos/lead-time (lê as views do banco).
 * Os filtros do header (jornada/time/versao/sprint) controlam a página; a janela
 * de sprints é a mesma da Previsibilidade e do Planejado x Realizado.
 *
 * Todo texto vindo do servidor entra no DOM via textContent (sem innerHTML).
 */
?>
<div id="lt-root">
  <div class="loading"><div class="spinner"></div> Carregando lead time...</div>
</div>

<script>
(function () {
  const root = document.getElementById('lt-root');
  const BASE = window.APP_BASE || '';
  let MET = null; // d.metodologia da última resposta (legendas Como é calculado)

  // ── helpers de DOM (sempre textContent) ───────────────────────────────
  function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  const nf1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const nf0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
  const f1 = v => (v == null ? '—' : nf1.format(v));
  const COR_ALERTA = Charts.cores.warn;   // âmbar: sempre acompanhado de ⚠ + texto
  // Resumo da implantação (entregues x concluídas x pendentes) de uma linha de dados
  const resumoDe = l => (l && l.implantacao_resumo) || { entregues: 0, concluidas: 0, pendentes_producao: 0, sem_fim_outros: 0, pct_concluidas: null };
  const textoPendentes = r => r.pendentes_producao + ' pendentes de produção: contados como entregues, mas ainda sem implantação concluída';
  const marcaImplantacao = l => { const r = resumoDe(l); return r.pct_concluidas != null && r.pct_concluidas < 50; };

  // Etapas na ordem de empilhamento (a primeira fica na base da coluna)
  const ETAPAS = [
    { k: 'desenvolvimento', nome: 'Desenvolvimento', cor: Charts.cores.purple, txt: Charts.cores.surface },
    { k: 'homologacao',     nome: 'Homologação',     cor: Charts.cores.lilac, txt: Charts.cores.text },
    { k: 'implantacao',     nome: 'Implantação',     cor: Charts.palette[7], txt: Charts.cores.text },
  ];
  const COR_MEDIA = Charts.cores.warn;

  function mensagem(tipo, titulo, texto) {
    root.textContent = '';
    const a = el('div', 'alert alert-' + tipo);
    a.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
    a.appendChild(el('strong', null, titulo));
    if (texto) { a.appendChild(document.createElement('br')); a.appendChild(el('span', null, texto)); }
    root.appendChild(a);
  }

  async function buscar() {
    const f = window.App.Filters.read();
    const qs = new URLSearchParams();
    ['jornada', 'time', 'versao', 'sprint'].forEach(k => { if (f[k]) qs.set(k, f[k]); });
    let res;
    try {
      res = await fetch(BASE + '/graficos/lead-time' + (qs.toString() ? '?' + qs : ''), { headers: { Accept: 'application/json' } });
    } catch (e) {
      throw new Error('Não foi possível contatar o servidor. Verifique a conexão e tente novamente.');
    }
    let json = null;
    try { json = await res.json(); } catch (e) { /* corpo não-JSON */ }
    if (!res.ok) {
      if (res.status === 400) throw new Error((json && json.erro) || 'Filtros inválidos para esta consulta.');
      throw new Error('Não foi possível calcular o lead time agora (erro ' + res.status + '). Tente novamente; se persistir, consulte o log do dashboard.');
    }
    if (!json || json.success !== true) throw new Error('Resposta inesperada do servidor.');
    return json;
  }

  function faixaJanela(d) {
    const j = d.janela || {};
    const box = el('div', 'alert alert-info prev-janela');
    box.setAttribute('role', 'status');
    box.appendChild(el('strong', null, 'Sprints consideradas: '));
    if (!j.sprints || !j.sprints.length) {
      box.appendChild(document.createTextNode('nenhuma'));
    } else {
      const det = {}; (j.detalhe || []).forEach(s => { det[s.nome] = s; });
      box.appendChild(document.createTextNode(j.sprints.join(', ')));
      const abertas = j.sprints.filter(n => det[n] && !det[n].fechada);
      const rotulo = j.origem === 'filtro'
        ? (abertas.length ? ' — escolhida no filtro (sprint em andamento ou futura)' : ' — escolhida no filtro (fechada)')
        : ' — fechadas';
      box.appendChild(document.createTextNode(rotulo));
    }
    const fa = d.filtros || {};
    const partes = [];
    if (j.pi) partes.push(j.pi + (fa.versao_padrao ? ' (PI corrente)' : ''));
    if (fa.jornada) partes.push('Jornada: ' + fa.jornada);
    if (fa.time) partes.push('Time: ' + fa.time);
    if (partes.length) box.appendChild(el('div', 'kpi-sub', partes.join(' · ')));
    return box;
  }

  // Modal de listagem: entregues sem implantação concluída (C1)
  function abrirPendentes(p, rs, origem) {
    const media = p.media_implantacao_dias;
    const S = window.App.Sinal;
    const notas = [
      rs.pendentes_producao + ' pendentes de produção e ' + rs.sem_fim_outros + ' em outros status.',
      'Dias aguardando = dias úteis desde o início da implantação (ou, sem ele, desde o fim do desenvolvimento) até hoje.',
    ];
    if (S && media != null) notas.push('Cor da linha: ' + S.legenda('lead_time_pendente') + ' Referência: média de Implantação (' + f1(media) + ' d).');
    const comTitulo = p.itens.length - (p.sem_titulo || 0);
    notas.push('Título vem da baseline da PI: ' + comTitulo + ' de ' + p.itens.length + ' itens com título.');
    if (p.truncado) notas.push('Lista limitada a ' + p.itens.length + ' de ' + p.total + ' itens (os de maior espera primeiro).');
    window.App.ListaItens.abrir({
      titulo: 'Entregues sem implantação concluída',
      subtitulo: p.total + ' itens · contados como entregues, sem fim de implantação',
      origem,
      colunas: [
        { k: 'chave', rotulo: 'Chave', tipo: 'chave' },
        { k: 'titulo', rotulo: 'Título', tipo: 'texto' },
        { k: 'tipo', rotulo: 'Tipo', tipo: 'texto' },
        { k: 'status', rotulo: 'Status', tipo: 'status' },
        { k: 'sp', rotulo: 'SP', tipo: 'num', casas: 1 },
        { k: 'data_entrega', rotulo: 'Data de entrega', tipo: 'data' },
        { k: 'dias_aguardando', rotulo: 'Dias aguardando (úteis)', tipo: 'dias', casas: 0 },
      ],
      linhas: p.itens,
      notas,
      vazio: 'Nenhum item pendente.',
      sinal: l => (S && l.dias_aguardando != null ? S.classificar('lead_time_pendente', l.dias_aguardando, media).nivel : null),
    });
  }

  function kpis(d) {
    const t = d.total;
    // etapa que mais pesa = maior contribuição ao lead time médio da seleção
    let top = null;
    ETAPAS.forEach(e => { const c = t[e.k].contribuicao; if (c != null && (top === null || c > top.c)) top = { nome: e.nome, c }; });
    const cards = [
      { ajuda: () => window.App.Legenda.botao('lt_medio', MET, { rotulo: 'Lead time médio', mini: true }), label: 'Lead time médio', val: t.lead_time_medio == null ? '—' : f1(t.lead_time_medio) + ' d',
        sub: 'dias úteis · Dev + Hom + Impl por item', ac: Charts.cores.purple },
      { ajuda: () => window.App.Legenda.botao('lt_itens', MET, { rotulo: 'Itens considerados', mini: true }), label: 'Itens considerados', val: nf0.format(t.itens),
        sub: 'valor entregue na janela' + (t.itens_sem_etapa ? ' · ' + t.itens_sem_etapa + ' sem etapa (fora da média)' : ''), ac: Charts.cores.lilac },
      { ajuda: () => window.App.Legenda.botao('lt_etapa', MET, { rotulo: 'Etapa que mais pesa', mini: true }), label: 'Etapa que mais pesa', val: top ? top.nome : '—',
        sub: top && t.lead_time_medio ? f1(top.c) + ' d de ' + f1(t.lead_time_medio) + ' d (' + nf0.format(top.c / t.lead_time_medio * 100) + '%)' : 'sem dados', ac: Charts.cores.lilac },
    ];
    // Entregues sem implantação concluída (sinalização; não altera o lead time)
    const rs = resumoDe(t);
    const semImpl = rs.entregues - rs.concluidas;
    cards.push({
      ajuda: () => window.App.Legenda.botao('lt_sem_implantacao', MET, { rotulo: 'Entregues sem implantação concluída', mini: true }),
      label: '⚠ Entregues sem implantação concluída',
      val: nf0.format(semImpl) + ' de ' + nf0.format(rs.entregues) + (rs.pct_concluidas == null ? '' : ' (' + nf0.format(100 - rs.pct_concluidas) + '%)'),
      sub: rs.pendentes_producao + ' pendentes de produção · ' + rs.sem_fim_outros + ' em outros status · contados como entregues',
      ac: semImpl > 0 ? COR_ALERTA : Charts.cores.positive, title: textoPendentes(rs),
      lista: d.pendentes_implantacao && d.pendentes_implantacao.total > 0 ? d.pendentes_implantacao : null,
      resumo: rs,
    });
    const grid = el('div', 'kpi-grid');
    cards.forEach(c => {
      const k = el('div', 'kpi'); k.style.setProperty('--ac', c.ac);
      const v = el('div', 'kpi-val', c.val);
      if (c.val.length > 8) v.style.fontSize = '1.1rem';   // valor textual (nome da etapa) não pode estourar o card
      if (c.title) k.title = c.title;
      const lb = el('div', 'kpi-label', c.label);
      lb.appendChild(document.createTextNode(' '));
      lb.appendChild(c.ajuda());
      k.append(lb, v, el('div', 'kpi-sub', c.sub));
      if (c.lista) {
        // Clique no cartão = atalho; o botão "Ver itens" é o caminho por teclado.
        k.classList.add('vg-clicavel');
        k.style.cursor = 'pointer';
        const abre = origem => abrirPendentes(c.lista, c.resumo, origem);
        const bt = window.App.ListaItens.botao('Ver itens', abre);
        bt.addEventListener('click', ev => ev.stopPropagation());
        k.appendChild(bt);
        k.addEventListener('click', ev => { if (!ev.target.closest('button, a')) abre(bt); });
      }
      grid.appendChild(k);
    });
    return grid;
  }

  // Quebra o nome em linhas curtas para o eixo X
  function quebra(s, max) {
    const linhas = []; let cur = '';
    String(s).split(/\s+/).forEach(w => {
      if (cur && (cur + ' ' + w).length > max) { linhas.push(cur); cur = w; } else { cur = cur ? cur + ' ' + w : w; }
    });
    if (cur) linhas.push(cur);
    return linhas;
  }

  // Colunas do gráfico: times de cada jornada + "Média da jornada" (destacada)
  function colunas(d) {
    const cols = [];
    const varias = (d.por_jornada || []).length > 1;
    (d.por_jornada || []).forEach(j => {
      j.times.forEach(t => cols.push({ rotulo: t.time, linha: t, media: false, jornada: j.jornada }));
      cols.push({ rotulo: varias ? 'Média · ' + j.jornada : 'Média da jornada', linha: j.media_jornada, media: true, jornada: j.jornada });
    });
    return cols;
  }

  function grafico(d) {
    const cols = colunas(d);
    const card = el('div', 'ccard');
    const h = el('h3', null, 'Cycle time médio por etapas ');
    h.appendChild(el('span', 'badge', 'dias úteis · contribuição de cada etapa ao lead time médio'));
    h.appendChild(document.createTextNode(' '));
    h.appendChild(window.App.Legenda.botao('lt_grafico', MET, { rotulo: 'Cycle time médio por etapas' }));
    card.appendChild(h);

    const scroll = el('div', 'twrap');
    const wrap = el('div', 'cwrap');
    wrap.style.height = '400px';
    wrap.style.minWidth = Math.max(480, cols.length * 96) + 'px';
    const cv = document.createElement('canvas');
    cv.id = 'lt-chart';
    cv.setAttribute('role', 'img');
    cv.setAttribute('aria-label', 'Colunas empilhadas do lead time médio por etapa: '
      + cols.map(c => c.rotulo + ' ' + (c.linha.lead_time_medio == null ? 'sem dados' : f1(c.linha.lead_time_medio) + ' dias')).join('; ')
      + '. Detalhes na tabela abaixo.');
    wrap.appendChild(cv);
    scroll.appendChild(wrap);
    card.appendChild(scroll);

    const leg = el('div', 'prev-legenda');
    leg.style.justifyContent = 'center';
    ETAPAS.forEach(s => { const sp = el('span'); const i = el('i'); i.style.background = s.cor; sp.append(i, s.nome); leg.appendChild(sp); });
    const spM = el('span'); const iM = el('i'); iM.style.cssText = 'background:transparent;border:2px solid ' + COR_MEDIA; spM.append(iM, 'Média da jornada (todos os itens da jornada)');
    leg.appendChild(spM);
    card.appendChild(leg);

    const datasets = ETAPAS.map(s => ({
      label: s.nome, backgroundColor: s.cor, barPercentage: 0.62, categoryPercentage: 0.9,
      borderWidth: c => (cols[c.dataIndex] && cols[c.dataIndex].media ? 2 : 1),
      borderColor: c => (cols[c.dataIndex] && cols[c.dataIndex].media ? COR_MEDIA : Charts.cores.surface),
      data: cols.map(c => c.linha[s.k].contribuicao || 0),
    }));

    // faixa de fundo nas colunas de média, valores nos segmentos e total acima da coluna
    const plugin = {
      id: 'ltRotulos',
      beforeDatasetsDraw(chart) {
        const { ctx, chartArea, scales } = chart;
        const w = chartArea.width / cols.length;
        ctx.save();
        ctx.fillStyle = Charts.cores.warn + '33';
        cols.forEach((c, i) => { if (c.media) ctx.fillRect(scales.x.getPixelForValue(i) - w / 2, chartArea.top, w, chartArea.height); });
        ctx.restore();
      },
      afterDatasetsDraw(chart) {
        const { ctx, scales } = chart;
        ctx.save();
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        chart.data.datasets.forEach((ds, di) => {
          chart.getDatasetMeta(di).data.forEach((bar, i) => {
            const v = ds.data[i];
            if (!v) return;
            const alt = Math.abs(bar.base - bar.y);
            if (alt < 16) return;                 // segmento estreito: sem rótulo (vale o tooltip)
            ctx.font = '700 12px Segoe UI, sans-serif';
            ctx.fillStyle = ETAPAS[di].txt;
            ctx.fillText(nf1.format(v), bar.x, (bar.base + bar.y) / 2);
          });
        });
        cols.forEach((c, i) => {
          const x = scales.x.getPixelForValue(i);
          const tot = c.linha.lead_time_medio;
          ctx.font = '700 14px Segoe UI, sans-serif';
          if (tot == null) {
            ctx.fillStyle = Charts.cores.mutedText; ctx.fillText('sem itens', x, scales.y.getPixelForValue(0) - 12);
          } else {
            ctx.fillStyle = c.media ? Charts.cores.warnText : Charts.cores.text;
            ctx.fillText(nf1.format(tot), x, scales.y.getPixelForValue(tot) - 11);
          }
        });
        ctx.restore();
      },
    };

    card._draw = () => window.Charts.make('lt-chart', {
      type: 'bar',
      data: { labels: cols.map(c => { const q = quebra(c.rotulo, 14); if (marcaImplantacao(c.linha)) q.push('⚠ impl. pendente'); return q; }), datasets },
      options: {
        responsive: true, maintainAspectRatio: false,
        layout: { padding: { top: 26 } },
        plugins: {
          legend: { display: false },
          tooltip: {
            filter: it => it.raw > 0 || cols[it.dataIndex].linha[ETAPAS[it.datasetIndex].k].n > 0,
            callbacks: {
              title: items => cols[items[0].dataIndex].rotulo,
              label: ctx => {
                const k = ETAPAS[ctx.datasetIndex].k;
                const e = cols[ctx.dataIndex].linha[k];
                const linha = ctx.dataset.label + ': ' + f1(e.contribuicao) + ' d'
                  + (e.n > 0 ? ' · média nos itens que têm a etapa: ' + f1(e.media_nos_itens) + ' d (n=' + e.n + ')' : ' · nenhum item tem esta etapa');
                if (k !== 'implantacao') return linha;
                const r = resumoDe(cols[ctx.dataIndex].linha);
                return [linha, 'concluída em ' + r.concluidas + ' de ' + r.entregues + ' itens (' + r.pendentes_producao + ' pendentes)'];
              },
              footer: items => {
                const l = cols[items[0].dataIndex].linha;
                return 'Lead time médio: ' + f1(l.lead_time_medio) + ' d · ' + l.itens + ' itens · P50 ' + f1(l.p50) + ' · máx ' + (l.max == null ? '—' : l.max);
              },
            },
          },
        },
        scales: {
          x: { stacked: true, grid: { display: false }, ticks: { color: Charts.cores.text, font: { size: 12 }, maxRotation: 0, autoSkip: false } },
          y: { stacked: true, beginAtZero: true, grace: '8%', title: { display: true, text: 'dias úteis' }, grid: { color: Charts.cores.grid } },
        },
      },
      plugins: [plugin],
    });
    return card;
  }

  // ── Tabelas ───────────────────────────────────────────────────────────
  function tabelaBase(titulo, legenda, minW, ajuda) {
    const card = el('div', 'ccard');
    card.style.marginTop = '18px';
    const h3 = el('h3', null, titulo);
    if (ajuda) {
      h3.appendChild(document.createTextNode(' '));
      h3.appendChild(ajuda());
    }
    card.appendChild(h3);
    const w = el('div', 'twrap');
    const tb = el('table', 'prev-tbl');
    tb.style.minWidth = minW + 'px';
    const cap = el('caption', null, legenda);
    cap.style.cssText = 'position:absolute;left:-9999px';
    tb.appendChild(cap);
    w.appendChild(tb); card.appendChild(w);
    return { card, tb };
  }
  function cabecalho(tb, cols) {
    const thead = el('thead'); const trh = el('tr');
    cols.forEach(([t, c]) => { const th = el('th', c, t); th.scope = 'col'; trh.appendChild(th); });
    thead.appendChild(trh); tb.appendChild(thead);
  }
  const linhasDaTabela = d => {
    const out = [];
    const varias = (d.por_jornada || []).length > 1;
    (d.por_jornada || []).forEach(j => {
      if (varias) out.push({ grupo: j.jornada });
      j.times.forEach(t => out.push({ nome: t.time, l: t }));
      out.push({ nome: 'MÉDIA DA JORNADA', l: j.media_jornada, media: true });
    });
    if (varias) out.push({ nome: 'TOTAL DA SELEÇÃO', l: d.total, media: true });
    return out;
  };
  function linhaGrupo(tbody, texto, colspan) {
    const tr = el('tr', 'lt-grupo'); const td = el('td', null, texto); td.colSpan = colspan;
    tr.appendChild(td); tbody.appendChild(tr);
  }

  function tabelaPrincipal(d) {
    const { card, tb } = tabelaBase('Cycle time médio por etapas (dias úteis)',
      'Contribuição de cada etapa ao lead time médio por time, com lead time médio e número de itens', 640,
      () => window.App.Legenda.botao('lt_tabela', MET, { rotulo: 'Cycle time médio por etapas (tabela)' }));
    cabecalho(tb, [['Time', ''], ['Desenvolvimento', 'num'], ['Homologação', 'num'], ['Implantação', 'num'], ['Lead time médio', 'num'], ['Itens', 'num'], ['Implantação concluída', 'num']]);
    tb.style.minWidth = '860px';
    const tbody = el('tbody');
    linhasDaTabela(d).forEach(r => {
      if (r.grupo) { linhaGrupo(tbody, r.grupo, 7); return; }
      const tr = el('tr', r.media ? 'lt-media' : null);
      tr.appendChild(el('td', null, r.nome));
      ETAPAS.forEach(e => tr.appendChild(el('td', 'num', f1(r.l[e.k].contribuicao))));
      tr.appendChild(el('td', 'num lt-total', f1(r.l.lead_time_medio)));
      tr.appendChild(el('td', 'num', nf0.format(r.l.itens)));
      const rs = resumoDe(r.l);
      const td = el('td', 'num', rs.concluidas + ' de ' + rs.entregues);
      if (rs.pendentes_producao > 0) {
        const aviso = el('span', null, ' ⚠ ' + rs.pendentes_producao + ' pend.');
        aviso.style.cssText = 'color:var(--amber-text);font-weight:700;white-space:nowrap';
        td.appendChild(aviso);
        td.title = textoPendentes(rs);
      }
      tr.appendChild(td);
      tbody.appendChild(tr);
    });
    tb.appendChild(tbody);
    const nota = el('div', 'pr-sub', 'Cada etapa mostra a contribuição ao lead time médio (Σ dias da etapa ÷ itens do time); a soma das três etapas é o lead time médio. '
      + 'Ideação fora da conta. A média da jornada é a média de todos os itens da jornada, não a média dos times. '
      + '⚠ Implantação concluída: itens "Pendente de Produção" contam como entregues, mas ainda não têm fim de implantação; '
      + 'a Implantação só soma as etapas que o item tem, então times com muitos pendentes aparecem com implantação subestimada e não são diretamente comparáveis '
      + '(⚠ no eixo do gráfico = menos de 50% dos itens com implantação concluída).');
    nota.style.margin = '8px 4px 0';
    card.appendChild(nota);
    return card;
  }

  function tabelaSecundaria(d) {
    const det = el('details', 'pr-diag');
    det.style.marginTop = '18px';
    det.appendChild(el('summary', null, 'Detalhes: média apenas dos itens que passaram por cada etapa, mais o valor típico (mediana) e o maior valor observado (para identificar casos fora do padrão)'));
    const { card, tb } = tabelaBase('', 'Média de cada etapa apenas nos itens que a possuem, com o n, e mediana e máximo do lead time por item', 760);
    card.style.marginTop = '10px';
    card.removeChild(card.firstChild);   // sem título (o summary já descreve)
    cabecalho(tb, [['Time', ''], ['Desenvolvimento (n)', 'num'], ['Homologação (n)', 'num'], ['Implantação (n)', 'num'],
                   ['Valor típico (mediana)', 'num'], ['Máx.', 'num'], ['Sem etapa', 'num']]);
    const tbody = el('tbody');
    linhasDaTabela(d).forEach(r => {
      if (r.grupo) { linhaGrupo(tbody, r.grupo, 7); return; }
      const tr = el('tr', r.media ? 'lt-media' : null);
      tr.appendChild(el('td', null, r.nome));
      ETAPAS.forEach(e => {
        const x = r.l[e.k];
        const td = el('td', 'num', f1(x.media_nos_itens));
        td.appendChild(el('span', 'pr-sub', ' (' + x.n + ')'));
        tr.appendChild(td);
      });
      tr.appendChild(el('td', 'num', f1(r.l.p50)));
      tr.appendChild(el('td', 'num', r.l.max == null ? '—' : nf0.format(r.l.max)));
      tr.appendChild(el('td', 'num', nf0.format(r.l.itens_sem_etapa)));
      tbody.appendChild(tr);
    });
    tb.appendChild(tbody);
    det.appendChild(card);
    const box = el('div');
    box.style.marginTop = '18px';
    box.appendChild(window.App.Legenda.botao('lt_tabela_secundaria', MET, { rotulo: 'Detalhes: média por etapa, mediana e máximo' }));
    det.style.marginTop = '8px';
    box.appendChild(det);
    return box;
  }

  function diagnosticos(d) {
    const g = d.diagnosticos || {};
    const det = el('details', 'pr-diag');
    det.style.marginTop = '18px';
    det.appendChild(el('summary', null, 'Diagnósticos dos dados'));
    const ul = el('ul');
    const fora = g.itens_fora_por_tipo || [];
    ul.appendChild(el('li', null, 'Itens da janela fora do lead time (tipo que não é entrega de valor): '
      + (fora.length ? fora.map(f => f.tipo_item + ' (' + f.itens + ')').join('; ') : 'nenhum') + '.'));
    const ne = g.valor_nao_entregue_por_status || [];
    ul.appendChild(el('li', null, 'Itens de entrega de valor na janela ainda não entregues: '
      + (ne.length ? ne.map(f => f.status + ' (' + f.itens + ')').join('; ') : 'nenhum') + '.'));
    const se = (g.itens_sem_etapa_por_time || []).filter(x => x.itens > 0);
    ul.appendChild(el('li', null, 'Itens entregues sem nenhuma etapa (fora da média): '
      + (se.length ? se.map(x => x.time + ' (' + x.itens + ')').join('; ') : 'nenhum') + '.'));
    det.appendChild(ul);
    const box = el('div');
    box.style.marginTop = '18px';
    det.style.marginTop = '8px';
    box.appendChild(window.App.Legenda.botao('lt_diagnosticos', MET, { rotulo: 'Diagnósticos dos dados' }));
    box.appendChild(det);
    return box;
  }

  // Bloco informativo recolhível (mesmo padrão details/summary dos demais blocos da tela)
  function comoLer() {
    const det = el('details', 'pr-diag');
    det.style.marginTop = '18px';
    det.appendChild(el('summary', null, 'Como ler esta tela'));
    const ul = el('ul');
    [
      'Lead time médio: média, em dias úteis, de Desenvolvimento + Homologação + Implantação por item de valor entregue nas sprints da janela. A Ideação fica fora da conta. Itens sem nenhuma etapa não entram na média e aparecem como "sem etapa".',
      'Itens considerados: quantos itens de valor entregues (Aceito, Pendente de Produção, Em produção) entraram na janela de sprints mostrada no topo.',
      'Etapa que mais pesa: a etapa com maior contribuição ao lead time médio da seleção, com os dias dela sobre o total.',
      '⚠ Entregues sem implantação concluída: itens entregues que ainda não têm fim de implantação, entre eles os "Pendente de Produção". Eles contam como entregues e não alteram o lead time; "Ver itens" abre a lista, com os de maior espera primeiro.',
      'Gráfico "Cycle time médio por etapas": cada coluna é um time, empilhada por etapa. O número dentro do segmento é a contribuição da etapa (Σ dias da etapa ÷ itens do time), e o número acima da coluna é o lead time médio, a soma das três etapas. A coluna destacada "Média da jornada" é a média de todos os itens da jornada, e não a média dos times.',
      '⚠ impl. pendente no eixo: menos de 50% dos itens do time têm implantação concluída. Nesse caso a Implantação aparece subestimada e o time não é diretamente comparável aos demais.',
      'Ao passar o mouse sobre um segmento: a média nos itens que têm a etapa (com o n), o lead time médio, o P50 e o máximo.',
      'Tabela "Cycle time médio por etapas (dias úteis)": os mesmos valores do gráfico em números, com o total de itens e "Implantação concluída" (X de Y itens, com o ⚠ dos pendentes).',
      'Detalhes: média apenas nos itens que têm a etapa, mediana (P50: metade dos itens fica abaixo desse valor) e máximo. Serve para avaliar itens fora da curva (outliers).',
    ].forEach(t => ul.appendChild(el('li', null, t)));
    det.appendChild(ul);
    return det;
  }

  function render(d) {
    MET = d.metodologia || null;
    root.textContent = '';
    root.appendChild(faixaJanela(d));

    if (d.avisos && d.avisos.length) {
      const ul = el('ul', 'prev-avisos');
      d.avisos.forEach(a => ul.appendChild(el('li', null, a)));
      root.appendChild(ul);
    }

    const temDados = d.total && d.total.itens > 0 && d.janela && d.janela.sprints && d.janela.sprints.length > 0;
    if (!temDados) {
      const a = el('div', 'alert alert-info');
      a.setAttribute('role', 'status');
      a.appendChild(el('strong', null, 'Sem dados para a seleção.'));
      a.appendChild(document.createElement('br'));
      a.appendChild(el('span', null, 'Não há itens de entrega de valor entregues na janela para os filtros escolhidos. '
        + 'Ajuste jornada, time, versão ou sprint no cabeçalho.'));
      root.appendChild(a);
      return;
    }

    root.appendChild(kpis(d));
    root.appendChild(el('div', 'stitle', 'Lead Time'));
    const g = grafico(d);
    root.appendChild(g);
    g._draw();
    root.appendChild(tabelaPrincipal(d));
    root.appendChild(tabelaSecundaria(d));
    root.appendChild(diagnosticos(d));
    root.appendChild(comoLer());
  }

  async function load() {
    try {
      render(await buscar());
    } catch (e) {
      mensagem('error', 'Não foi possível exibir o lead time.', e.message);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load);
  else load();
})();
</script>
