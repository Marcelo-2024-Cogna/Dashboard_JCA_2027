/* Recolher/expandir a sidebar. Estado em localStorage (aplicado cedo no <head> do layout). */
(function () {
  var btn = document.getElementById('sb-toggle');
  if (!btn) return;
  var root = document.documentElement;

  function render() {
    var collapsed = root.classList.contains('sb-collapsed');
    var label = collapsed ? 'Expandir menu' : 'Recolher menu';
    btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    btn.setAttribute('aria-label', label);
    btn.title = label;
  }

  btn.addEventListener('click', function () {
    var collapsed = root.classList.toggle('sb-collapsed');
    try { localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0'); } catch (e) {}
    render();
    // Gráficos Chart.js precisam recalcular a largura após a transição.
    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 250);
  });

  render();
})();
