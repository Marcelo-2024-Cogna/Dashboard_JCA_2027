<?php
/**
 * vw_previsibilidade.php — Previsibilidade por times
 * ───────────────────────────────────────────────────
 * Previsibilidade = SP atuais entregues do planejado / escopo inicial (SPE da baseline) × 100,
 * por time, na janela de sprints (fechadas, ou a sprint escolhida no filtro).
 * Meta: 80%. Dados: GET /graficos/previsibilidade (lê as views do banco).
 * Filtros do header (jornada/time/versao/sprint) controlam a página.
 *
 * Todo texto vindo do servidor entra no DOM via textContent (sem innerHTML).
 */
?>
<div id="prev-root">
  <div class="loading"><div class="spinner"></div> Carregando previsibilidade...</div>
</div>

<script>
(function () {
  const root = document.getElementById('prev-root');
  const BASE = window.APP_BASE || '';
  const META_PADRAO = 80;
  let MET = null; // d.metodologia da última resposta (legendas Como é calculado)

  // ── helpers de DOM (sempre textContent) ───────────────────────────────
  function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  const nf1 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const nf0 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
  const fmtSp  = v => (v == null ? '—' : nf0.format(v));
  const fmtPct = v => (v == null ? '—' : nf1.format(v) + '%');

  // faixa: >=80 verde, >=60 âmbar, senão vermelho
  function faixa(v, meta) {
    if (v == null) return { cor: Charts.cores.muted, cls: 'prev-pct-na' };
    if (v >= meta) return { cor: Charts.cores.positive, cls: 'prev-pct-ok' };
    if (v >= 60)   return { cor: Charts.cores.warn, cls: 'prev-pct-warn' };
    return { cor: Charts.cores.attention, cls: 'prev-pct-bad' };
  }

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
      res = await fetch(BASE + '/graficos/previsibilidade' + (qs.toString() ? '?' + qs : ''), { headers: { Accept: 'application/json' } });
    } catch (e) {
      throw new Error('Não foi possível contatar o servidor. Verifique a conexão e tente novamente.');
    }
    let json = null;
    try { json = await res.json(); } catch (e) { /* corpo não-JSON */ }
    if (!res.ok) {
      if (res.status === 400) throw new Error((json && json.erro) || 'Filtros inválidos para esta consulta.');
      throw new Error('Não foi possível calcular a previsibilidade agora (erro ' + res.status + '). Tente novamente; se persistir, consulte o log do dashboard.');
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

  // Destino do escopo inicial: ordem, rótulo e cor (distintas sobre fundo escuro).
  const BALDES = [
    ['entregue_na_janela',     'Entregue na janela',      Charts.cores.positive],
    ['entregue_apos_janela',   'Entregue após a janela',  Charts.cores.info],
    ['transbordo_aberto',      'Transbordo aberto',       Charts.cores.warn],
    ['nao_concluido_na_janela','Não concluído na janela', Charts.cores.attention],
    ['devolvido_backlog',      'Devolvido ao backlog',    Charts.cores.purple],
    ['cancelado',              'Cancelado',               Charts.cores.muted],
    ['fora_da_extracao',       'Fora da extração',        Charts.cores.primary],
  ];
  const fmtVar = v => (v == null ? '—' : (v > 0 ? '+' : '') + nf0.format(v));
  const bal = (t, k) => ((t.baldes || {})[k]) || { sp_baseline: 0, itens: 0 };

  function kpis(d) {
    const meta = d.meta || META_PADRAO, t = d.total || {};
    const fx = faixa(t.previsibilidade_pct, meta);
    const tr = t.transbordo || {}, ea = t.escopo_adicionado || {};
    const cards = [
      { ajuda: () => window.App.Legenda.botao('prev_previsibilidade', MET, { rotulo: 'Previsibilidade', mini: true }), label: 'Previsibilidade', val: fmtPct(t.previsibilidade_pct), sub: 'meta ' + meta + '% · entregue do planejado / escopo inicial', ac: fx.cor },
      { ajuda: () => window.App.Legenda.botao('prev_committed', MET, { rotulo: 'Escopo Inicial', mini: true }), label: 'Escopo Inicial (SPE da baseline)', val: fmtSp(t.committed), sub: 'SPE planejado para a janela (' + ((t.itens || {}).committed || 0) + ' itens)', ac: Charts.cores.primary },
      { ajuda: () => window.App.Legenda.botao('prev_entregue', MET, { rotulo: 'Entregue do planejado', mini: true }), label: 'Entregue do planejado (SP atuais)', val: fmtSp(t.delivered_planned), sub: 'SP atuais dos itens planejados hoje entregues (' + ((t.itens || {}).delivered_planned || 0) + ' itens)', ac: Charts.cores.positive },
      { ajuda: () => window.App.Legenda.botao('prev_transbordo', MET, { rotulo: 'Transbordo', mini: true }), label: 'Transbordo', val: fmtSp(tr.sp_baseline) + (tr.pct == null ? '' : ' · ' + fmtPct(tr.pct)), sub: 'SPE replanejado para sprint futura: entregue após a janela + aberto (' + (tr.itens || 0) + ' itens)', ac: Charts.cores.warn },
      { ajuda: () => window.App.Legenda.botao('prev_variacao', MET, { rotulo: 'Variação de estimativa', mini: true }), label: 'Variação de estimativa', val: fmtVar(t.variacao_estimativa), sub: 'SP atuais − SPE da baseline nos itens entregues do planejado', ac: Charts.cores.purple },
      { ajuda: () => window.App.Legenda.botao('prev_escopo_adicionado', MET, { rotulo: 'Escopo adicionado', mini: true }), label: 'Escopo adicionado', val: fmtSp(ea.sp), sub: 'SP atuais na janela fora da baseline janelada (' + (ea.itens || 0) + ' itens)', ac: Charts.cores.info },
    ];
    const grid = el('div', 'kpi-grid');
    cards.forEach(c => {
      const k = el('div', 'kpi'); k.style.setProperty('--ac', c.ac);
      const lb = el('div', 'kpi-label', c.label);
      lb.appendChild(document.createTextNode(' '));
      lb.appendChild(c.ajuda());
      k.append(lb, el('div', 'kpi-val', c.val), el('div', 'kpi-sub', c.sub));
      grid.appendChild(k);
    });
    return grid;
  }

  // Plugins locais: linha da meta e rótulos de valor (sem lib extra).
  function pluginMeta(meta) {
    return {
      id: 'metaLine',
      afterDatasetsDraw(chart) {
        const { ctx, chartArea, scales } = chart;
        const x = scales.x.getPixelForValue(meta);
        ctx.save();
        ctx.strokeStyle = Charts.cores.text; ctx.lineWidth = 1.5; ctx.setLineDash([6, 4]);
        ctx.beginPath(); ctx.moveTo(x, chartArea.top); ctx.lineTo(x, chartArea.bottom); ctx.stroke();
        ctx.setLineDash([]); ctx.fillStyle = Charts.cores.text; ctx.font = '11px Segoe UI, sans-serif'; ctx.textAlign = 'center';
        ctx.fillText('Meta ' + meta + '%', x, chartArea.top - 6);
        ctx.restore();
      },
    };
  }
  function pluginValores(valores) {
    return {
      id: 'valores',
      afterDatasetsDraw(chart) {
        const { ctx, scales } = chart;
        const meta = chart.getDatasetMeta(0);
        ctx.save();
        ctx.font = '600 12px Segoe UI, sans-serif'; ctx.textBaseline = 'middle'; ctx.textAlign = 'left'; ctx.fillStyle = Charts.cores.text;
        meta.data.forEach((bar, i) => {
          const v = valores[i];
          const xBase = v == null ? scales.x.getPixelForValue(0) : bar.x;
          const txt = v == null ? 'sem escopo inicial' : nf1.format(v) + '%';
          // Caixa com fundo da superfície: a linha tracejada da meta não corta o rótulo.
          const w = ctx.measureText(txt).width;
          ctx.fillStyle = Charts.cores.surface;
          ctx.fillRect(xBase + 4, bar.y - 9, w + 8, 18);
          ctx.fillStyle = Charts.cores.text;
          ctx.fillText(txt, xBase + 8, bar.y);
        });
        ctx.restore();
      },
    };
  }

  function grafico(d) {
    const meta = d.meta || META_PADRAO;
    const times = d.por_time || [];
    const card = el('div', 'ccard');
    const h = el('h3', null, 'Previsibilidade por time ');
    h.appendChild(el('span', 'badge', '% entregue do planejado'));
    h.appendChild(document.createTextNode(' '));
    h.appendChild(window.App.Legenda.botao('prev_grafico_time', MET, { rotulo: 'Previsibilidade por time' }));
    card.appendChild(h);
    const wrap = el('div', 'cwrap');
    wrap.style.height = Math.max(260, 42 * times.length + 90) + 'px';
    const cv = document.createElement('canvas');
    cv.id = 'prev-chart';
    cv.setAttribute('role', 'img');
    cv.setAttribute('aria-label', 'Barras horizontais com a previsibilidade percentual de cada time e a meta de ' + meta + '%.');
    wrap.appendChild(cv);
    card.appendChild(wrap);

    const leg = el('div', 'prev-legenda');
    [[Charts.cores.positive, '≥ ' + meta + '%'], [Charts.cores.warn, '≥ 60%'], [Charts.cores.attention, '< 60%']].forEach(([c, t]) => {
      const s = el('span'); const i = el('i'); i.style.background = c; s.append(i, t); leg.appendChild(s);
    });
    card.appendChild(leg);

    const valores = times.map(t => t.previsibilidade_pct);
    const maxV = Math.max(meta, ...valores.filter(v => v != null));
    const xMax = Math.ceil((maxV + 15) / 10) * 10;
    // O Chart.js precisa do canvas no DOM: cria depois do append (feito pelo chamador).
    card._draw = () => window.Charts.make('prev-chart', {
      type: 'bar',
      data: {
        labels: times.map(t => t.time),
        datasets: [{
          label: 'Previsibilidade (%)',
          data: valores.map(v => (v == null ? 0 : v)),
          backgroundColor: valores.map(v => faixa(v, meta).cor),
          borderRadius: 4, barThickness: 22,
        }],
      },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        layout: { padding: { top: 18, right: 90 } },
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: ctx => {
            const t = times[ctx.dataIndex];
            return t.previsibilidade_pct == null
              ? 'Sem escopo inicial na janela'
              : [fmtPct(t.previsibilidade_pct), 'Entregue do planejado: ' + fmtSp(t.delivered_planned) + ' SP', 'Escopo Inicial: ' + fmtSp(t.committed) + ' SP'];
          } } },
        },
        scales: {
          x: { min: 0, max: xMax, ticks: { callback: v => v + '%' }, title: { display: true, text: 'Previsibilidade (%)' } },
          y: { grid: { display: false } },
        },
      },
      plugins: [pluginMeta(meta), pluginValores(valores)],
    });
    return card;
  }

  // Barras empilhadas: destino do escopo inicial (SPE da baseline) por time.
  function graficoTransbordo(d) {
    const times = d.por_time || [];
    const card = el('div', 'ccard');
    card.style.marginTop = '18px';
    const h = el('h3', null, 'Destino do escopo inicial (transbordo) ');
    h.appendChild(el('span', 'badge', 'SPE da baseline por situação atual'));
    h.appendChild(document.createTextNode(' '));
    h.appendChild(window.App.Legenda.botao('prev_grafico_transbordo', MET, { rotulo: 'Destino do escopo inicial' }));
    card.appendChild(h);
    const wrap = el('div', 'cwrap');
    wrap.style.height = Math.max(260, 46 * times.length + 110) + 'px';
    const cv = document.createElement('canvas');
    cv.id = 'prev-destino';
    cv.setAttribute('role', 'img');
    cv.setAttribute('aria-label', 'Barras horizontais empilhadas com o destino do escopo inicial de cada time: entregue na janela, entregue após a janela, transbordo aberto, não concluído, backlog, cancelado e fora da extração.');
    wrap.appendChild(cv);
    card.appendChild(wrap);

    const leg = el('div', 'prev-legenda');
    BALDES.forEach(([, nome, cor]) => {
      const s = el('span'); const i = el('i'); i.style.background = cor; s.append(i, nome); leg.appendChild(s);
    });
    card.appendChild(leg);

    const totais = times.map(t => t.committed || 0);
    const pluginTotal = {
      id: 'totalCommitted',
      afterDatasetsDraw(chart) {
        const { ctx, scales } = chart, m = chart.getDatasetMeta(chart.data.datasets.length - 1);
        ctx.save();
        ctx.font = '600 12px Segoe UI, sans-serif'; ctx.textBaseline = 'middle'; ctx.fillStyle = Charts.cores.text;
        m.data.forEach((bar, i) => ctx.fillText(fmtSp(totais[i]) + ' SPE', scales.x.getPixelForValue(totais[i]) + 8, bar.y));
        ctx.restore();
      },
    };
    card._draw = () => window.Charts.make('prev-destino', {
      type: 'bar',
      data: {
        labels: times.map(t => t.time),
        datasets: BALDES.map(([k, nome, cor]) => ({
          label: nome, data: times.map(t => bal(t, k).sp_baseline),
          backgroundColor: cor, borderColor: Charts.cores.surface, borderWidth: 1, barThickness: 24,
        })),
      },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        layout: { padding: { right: 80 } },
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: {
            label: ctx => {
              const t = times[ctx.dataIndex], k = BALDES[ctx.datasetIndex][0], b = bal(t, k);
              let s = ctx.dataset.label + ': ' + fmtSp(b.sp_baseline) + ' SPE · ' + b.itens + ' itens';
              if (b.sp_atual != null) s += ' · ' + fmtSp(b.sp_atual) + ' SP atuais';
              return s;
            },
            footer: items => { const t = times[items[0].dataIndex]; return 'Escopo Inicial: ' + fmtSp(t.committed) + ' SPE · ' + ((t.itens || {}).committed || 0) + ' itens'; },
          } },
        },
        scales: {
          x: { stacked: true, min: 0, ticks: { precision: 0 }, title: { display: true, text: 'SPE da baseline (escopo inicial)' } },
          y: { stacked: true, grid: { display: false } },
        },
      },
      plugins: [pluginTotal],
    });
    return card;
  }

  function tabela(d) {
    const meta = d.meta || META_PADRAO;
    const card = el('div', 'ccard');
    card.style.marginTop = '18px';
    const ht = el('h3', null, 'Números por time');
    ht.appendChild(document.createTextNode(' '));
    ht.appendChild(window.App.Legenda.botao('prev_tabela', MET, { rotulo: 'Números por time' }));
    card.appendChild(ht);
    const w = el('div', 'twrap');
    const tb = el('table', 'prev-tbl');
    const cap = el('caption', null, 'Escopo Inicial em SPE da baseline, entregue do planejado em SP atuais, previsibilidade, variação de estimativa, transbordo, escopo adicionado e entregue total por time');
    cap.style.cssText = 'position:absolute;left:-9999px';
    tb.appendChild(cap);
    const thead = el('thead'); const trh = el('tr');
    [['Time', ''], ['Jornada', ''], ['Escopo Inicial (SPE)', 'num'], ['Entregue do planejado (SP atuais)', 'num'], ['Previsibilidade', 'num'],
     ['Variação de estimativa (SP)', 'num'], ['Transbordo (SPE)', 'num'],
     ['Escopo adicionado (SP)', 'num'], ['Entregue total (SP)', 'num']].forEach(([t, c]) => {
      const th = el('th', c, t); th.scope = 'col'; trh.appendChild(th);
    });
    thead.appendChild(trh); tb.appendChild(thead);

    const celulas = (tr, t) => {
      tr.appendChild(el('td', 'num', fmtSp(t.committed)));
      tr.appendChild(el('td', 'num', fmtSp(t.delivered_planned)));
      tr.appendChild(el('td', 'num ' + faixa(t.previsibilidade_pct, meta).cls, fmtPct(t.previsibilidade_pct)));
      tr.appendChild(el('td', 'num', fmtVar(t.variacao_estimativa)));
      const tt = t.transbordo || {};
      tr.appendChild(el('td', 'num', fmtSp(tt.sp_baseline) + (tt.pct == null ? '' : ' (' + fmtPct(tt.pct) + ')')));
      tr.appendChild(el('td', 'num', fmtSp((t.escopo_adicionado || {}).sp)));
      tr.appendChild(el('td', 'num', fmtSp(t.delivered_total)));
    };

    const tbody = el('tbody');
    (d.por_time || []).forEach(t => {
      const tr = el('tr');
      const tdT = el('td', null, t.time);
      if (!t.tem_baseline) tdT.title = 'Sem baseline importada para este time';
      tr.appendChild(tdT);
      tr.appendChild(el('td', null, t.jornada));
      celulas(tr, t);
      tbody.appendChild(tr);
    });
    tb.appendChild(tbody);

    const tf = el('tfoot'); const trf = el('tr');
    trf.appendChild(el('td', null, 'Total da seleção'));
    trf.appendChild(el('td', null, ''));
    celulas(trf, d.total || {});
    tf.appendChild(trf); tb.appendChild(tf);

    w.appendChild(tb); card.appendChild(w);
    return card;
  }

  // Bloco informativo recolhível (mesmo padrão details/summary dos demais blocos da tela)
  function comoLer() {
    const det = el('details', 'pr-diag');
    det.style.marginTop = '18px';
    det.appendChild(el('summary', null, 'Como ler esta tela'));
    const ul = el('ul');
    [
      'Faixa do topo: as sprints consideradas. Por padrão são as sprints fechadas da PI; se uma sprint for escolhida no filtro, vale só ela.',
      'Previsibilidade = Entregue do planejado ÷ Escopo Inicial × 100, com meta de 80%. Verde a partir da meta, âmbar a partir de 60% e vermelho abaixo de 60%.',
      'Escopo Inicial (SPE da baseline): o que foi planejado para a janela no PI Planning, medido em Story Point Estimate. É o mesmo conceito do Escopo Inicial da tela Velocidade.',
      'Entregue do planejado (SP atuais): SP de hoje dos itens do Escopo Inicial que já estão entregues, mesmo que a entrega tenha ocorrido depois da janela.',
      'Transbordo: SPE do Escopo Inicial replanejado para uma sprint posterior à janela, somando os que já foram entregues depois e os que continuam abertos.',
      'Variação de estimativa: SP atuais menos SPE da baseline nos itens entregues do planejado. Positivo significa que os itens valem hoje mais pontos que no PI Planning.',
      'Escopo adicionado: SP atuais dos itens com sprint na janela que não estavam na baseline da janela. Eles não entram no Escopo Inicial, e por isso não entram no cálculo da Previsibilidade.',
      'Gráfico "Previsibilidade por time": uma barra por time com o percentual de Previsibilidade e uma linha tracejada na meta de 80%. Ao passar o mouse aparecem o entregue e o Escopo Inicial em SP. Time sem Escopo Inicial mostra "sem escopo inicial".',
      'Gráfico "Destino do escopo inicial (transbordo)": barras empilhadas com o SPE da baseline de cada time dividido pela situação atual dos itens (entregue na janela, entregue após a janela, transbordo aberto, não concluído na janela, devolvido ao backlog, cancelado e fora da extração). A soma das partes é o Escopo Inicial do time, mostrado no fim da barra.',
      'Tabela "Números por time": os mesmos valores dos cartões e dos gráficos por time. "Entregue total" inclui itens que não estavam no Escopo Inicial e por isso não é o numerador da Previsibilidade.',
      'Cancelados: o total de itens cancelados da PI fica na Visão Geral (card "Cancelados na PI", com a lista dos itens). Aqui o cancelado aparece só como um dos destinos do Escopo Inicial, no gráfico de destino.',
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

    const temDados = (d.por_time || []).length > 0 && d.janela && d.janela.sprints && d.janela.sprints.length > 0;
    if (!temDados) {
      const a = el('div', 'alert alert-info');
      a.setAttribute('role', 'status');
      a.appendChild(el('strong', null, 'Sem dados para a seleção.'));
      a.appendChild(document.createElement('br'));
      a.appendChild(el('span', null, 'Não há baseline e extração do Jira para os filtros e a janela escolhidos. '
        + 'Ajuste jornada, time, versão ou sprint no cabeçalho.'));
      root.appendChild(a);
      return;
    }
    if (d.total && d.total.committed === 0) {
      const a = el('div', 'alert alert-info');
      a.setAttribute('role', 'status');
      a.appendChild(el('strong', null, 'Sem baseline na janela.'));
      a.appendChild(document.createElement('br'));
      a.appendChild(el('span', null, 'Nenhum item comprometido na baseline para estas sprints; a previsibilidade não pode ser calculada.'));
      root.appendChild(a);
    }

    root.appendChild(kpis(d));
    root.appendChild(el('div', 'stitle', 'Previsibilidade por time'));
    const g = grafico(d);
    root.appendChild(g);
    g._draw();
    const g2 = graficoTransbordo(d);
    root.appendChild(g2);
    g2._draw();
    root.appendChild(tabela(d));
    root.appendChild(comoLer());
  }

  async function load() {
    try {
      render(await buscar());
    } catch (e) {
      mensagem('error', 'Não foi possível exibir a previsibilidade.', e.message);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load);
  else load();
})();
</script>
