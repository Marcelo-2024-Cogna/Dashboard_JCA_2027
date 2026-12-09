/* ============================================================
   charts.js — Helpers Chart.js (paleta, defaults, factory)
   Compartilhado por todas as views.
   ============================================================ */

(function () {
  // Paleta do tema claro (THC / Cogna). Sempre #RRGGBB: fill() concatena alfa.
  const P = ['#461F84','#3182CE','#38A169','#F7BB84','#E53E3E',
             '#805AD5','#A876E8','#74BF9B','#8B49D8','#718096'];

  // Cores semanticas para as views (valores do THC-Tokens.css)
  const cores = {
    primary:   '#461F84',
    purple:    '#805AD5',
    info:      '#3182CE',
    positive:  '#38A169',
    warn:      '#FFDF84',
    attention: '#E53E3E',
    text:      '#171923',
    muted:     '#718096',
    grid:      '#E2E8F0',
    track:     '#EDF2F7',
    mean:      '#1A202C',
    surface:   '#FFFFFF',
    warnLow:   '#F7BB84',
    lilac:     '#A876E8',
    warnText:  '#8A6A00',
    positiveText: '#276749',
    attentionText: '#C53030',
    mutedText: '#4A5568',   // texto/rotulo pequeno (7,53:1 sobre branco)
    infoText:  '#2B6CB0',   // fundo de barra com texto branco (5,42:1)
  };

  // Defaults globais do Chart.js
  if (window.Chart) {
    Chart.defaults.color       = cores.mutedText;
    Chart.defaults.borderColor = cores.grid;
    Chart.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif';
    Chart.defaults.font.size   = 12;
    Chart.defaults.plugins.legend.labels.boxWidth = 11;
    Chart.defaults.plugins.legend.labels.padding  = 14;
    Chart.defaults.plugins.tooltip.backgroundColor = cores.surface;
    Chart.defaults.plugins.tooltip.borderColor     = cores.grid;
    Chart.defaults.plugins.tooltip.titleColor      = cores.text;
    Chart.defaults.plugins.tooltip.bodyColor       = cores.text;
    Chart.defaults.plugins.tooltip.borderWidth     = 1;
    Chart.defaults.plugins.tooltip.padding         = 10;
  }

  // Registro de instâncias (para destruir/recriar sem vazar)
  const registry = {};

  const Charts = {
    palette: P,
    cores,
    color: (i) => P[i % P.length],
    fill:  (i, a = 0.18) => P[i % P.length] + Math.round(a * 255).toString(16).padStart(2, '0'),

    /** Cria (ou recria) um chart no canvas por id. */
    make(canvasId, config) {
      const el = document.getElementById(canvasId);
      if (!el) return null;
      if (registry[canvasId]) registry[canvasId].destroy();
      registry[canvasId] = new Chart(el, config);
      return registry[canvasId];
    },

    get(canvasId) { return registry[canvasId] || null; },

    destroyAll() {
      Object.keys(registry).forEach(id => { registry[id].destroy(); delete registry[id]; });
    },
  };

  window.Charts = Charts;
})();
