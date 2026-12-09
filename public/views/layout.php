<?php
/**
 * layout.php — Shell comum de todas as páginas
 * ─────────────────────────────────────────────
 * Variáveis esperadas (injetadas pelo ViewController):
 *   $base          string  prefixo da app (ex: "/dashboard")
 *   $activeSection string  seção ativa (ex: "produtividade")
 *   $pageTitle     string  título da página
 *   $sections      array   mapa seção => [arquivo, título]
 *   $contentView   string  caminho absoluto da view a incluir
 *
 * Ícones por seção (emoji, sem dependência de icon-font).
 */
$icons = [
    'overview'      => '🛠',
    'velocidade'    => '🚀',
    'cycle-time'    => '⏱',
    'previsibilidade' => '🔮',
    'plan-real'     => '🎯',
    'produtividade' => '📈',
    'epicos'        => '🗂',
    'sustentacao'   => '<svg class="ico-gauge" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">'
        . '<path d="M12 4a8 8 0 0 0-6.93 12h2.3A6 6 0 0 1 12 6a6 6 0 0 1 5.2 3h-2.33l3.2 3.2 3.2-3.2h-2.34A8 8 0 0 0 12 4Z" fill="#e03131"/>'
        . '<path d="M12 6a6 6 0 0 1 3.46 1.09L13.1 9.45A2.98 2.98 0 0 0 12 9a3 3 0 0 0-2.6 1.5l-2.07-1.2A6 6 0 0 1 12 6Z" fill="#f08c00"/>'
        . '<path d="M9.4 10.5a3 3 0 0 0-.4 3.5l-2.07 1.2a6 6 0 0 1 .37-6.9l2.1 1.2Z" fill="#2f9e44"/>'
        . '<circle cx="12" cy="18" r="1.6" fill="#495057"/>'
        . '<line x1="12" y1="18" x2="15.2" y2="12.3" stroke="#495057" stroke-width="1.6" stroke-linecap="round"/>'
        . '</svg>',
    'painel'        => '⚙',
];
// Ordem do menu (painel separado por divisória)
$menuMain = ['overview','velocidade','cycle-time','previsibilidade','plan-real','produtividade','epicos','sustentacao'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitle) ?> · Métricas Ágeis · Jeito Cogna Ágil</title>
  <link rel="icon" type="image/png" href="<?= $base ?>/assets/img/favicon-cogna.png" />
  <link rel="apple-touch-icon" href="<?= $base ?>/assets/img/favicon-cogna.jpeg" />
  <script>try{if(localStorage.getItem("sidebarCollapsed")==="1")document.documentElement.classList.add("sb-collapsed");}catch(e){}</script>
  <link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/app.css') ?>" />
  <!-- Base URL + libs + núcleo JS carregados ANTES do conteúdo, para que os
       scripts inline das views já encontrem window.App e window.Charts. -->
  <script>
    window.APP_BASE = <?= json_encode($base) ?>;
    // Seção ativa (ex.: "overview"). A barra de filtros usa isto para decidir
    // o rótulo da opção vazia do select de sprint (Visão Geral: "Sprint ativa"/
    // "PI inteira"; demais telas: "Todas as fechadas").
    window.APP_SECTION = <?= json_encode($activeSection ?? '') ?>;
    // Tipos de "entrega de valor" (config/baseline.php). Usado pelas views
    // para filtrar métricas de valor (Lead Time, Produtividade).
    window.VALUE_TYPES = <?= json_encode($valueTypes ?? []) ?>;
    // Base do Jira (config/jira.php) para links /browse/CHAVE e critérios de
    // cor (config/sinalizadores.php).
    window.JIRA_BASE = <?= json_encode($jiraBase ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    window.SINAIS = <?= json_encode($sinais ?? new stdClass, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="<?= $base ?>/assets/vendor/chart.umd.min.js"></script>
  <script src="<?= $base ?>/assets/js/charts.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/charts.js') ?>"></script>
  <script src="<?= $base ?>/assets/js/app.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
  <script src="<?= $base ?>/assets/js/lista-itens.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/lista-itens.js') ?>"></script>
  <script src="<?= $base ?>/assets/js/sinal.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/sinal.js') ?>"></script>
  <script src="<?= $base ?>/assets/js/extracao.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/extracao.js') ?>"></script>
</head>
<body>
<div class="layout">
  <button type="button" class="sb-toggle" id="sb-toggle" aria-controls="sidebar" aria-expanded="true" aria-label="Recolher menu" title="Recolher menu"></button>

  <!-- ── Sidebar / Menu ── -->
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <img class="brand-logo brand-logo-full" src="<?= $base ?>/assets/img/logo-cogna.jpeg" alt="Cogna · Métricas Ágeis" width="1600" height="640" />
      <img class="brand-logo brand-logo-mini" src="<?= $base ?>/assets/img/favicon-cogna.png" alt="Cogna" width="1024" height="1024" />
    </div>
    <ul class="nav">
      <?php foreach ($menuMain as $sec): $url = $sec === 'overview' ? "$base/" : "$base/metricas/$sec"; ?>
        <li>
          <a href="<?= $url ?>" class="<?= $activeSection === $sec ? 'active' : '' ?>" title="<?= htmlspecialchars($sections[$sec][1]) ?>">
            <span class="ico"><?= $icons[$sec] ?? '•' ?></span>
            <span class="lbl"><?= htmlspecialchars($sections[$sec][1]) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
      <li class="divider"></li>
      <li>
        <a href="<?= $base ?>/painel" class="<?= $activeSection === 'painel' ? 'active' : '' ?>" title="<?= htmlspecialchars($sections['painel'][1]) ?>">
          <span class="ico"><?= $icons['painel'] ?></span>
          <span class="lbl"><?= htmlspecialchars($sections['painel'][1]) ?></span>
        </a>
      </li>
    </ul>
  </aside>

  <!-- ── Header + filtros globais ── -->
  <header class="header">
    <div class="header-title">
      <h2><?= htmlspecialchars($pageTitle) ?></h2>
    </div>
    <?php if ($activeSection !== 'painel' && $activeSection !== 'sobre'): ?>
    <div class="filters" id="global-filters">
      <label>Jornada
        <select id="flt-jornada"><option value="">Todas</option></select>
      </label>
      <label>Time
        <select id="flt-time"><option value="">Todos</option></select>
      </label>
      <label>Versão Corrigida
        <select id="flt-versao"><option value="">Todas</option></select>
      </label>
      <label>Sprint
        <select id="flt-sprint"><option value="">Todas</option></select>
      </label>
    </div>
    <?php endif; ?>
  </header>

  <!-- ── Conteúdo (view da seção) ── -->
  <main class="main" id="main-content">
    <?php if ($activeSection !== 'painel' && $activeSection !== 'sobre'): ?>
    <!-- Labels destacados dos filtros ativos -->
    <div id="active-filters" class="active-filters"></div>
    <?php endif; ?>
    <?php require $contentView; ?>
    <footer class="app-footer">
      <?php if (!empty($appVersion)): ?><span><?= htmlspecialchars($appVersion) ?> · <?= date('Y') ?></span> · <?php endif; ?>
      <a href="<?= $base ?>/sobre">Sobre</a>
    </footer>
  </main>

</div>
<script src="<?= $base ?>/assets/js/sidebar.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/sidebar.js') ?>"></script>
</body>
</html>
