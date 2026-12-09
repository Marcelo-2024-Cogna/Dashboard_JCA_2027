<?php
/**
 * public/index.php — Front Controller
 * ─────────────────────────────────────
 * Único ponto de entrada HTTP do dashboard.
 * Roteia as requisições para os controllers apropriados.
 *
 * Rotas:
 *   GET  /          → serve public/index.html (SPA)
 *   GET  /extract   → ExtractorController::handle()
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Polyfills PHP 8.x (inertes no PHP 8); antes de qualquer uso.
require_once __DIR__ . '/../app/compat.php';

define('BASE_DIR', dirname(__DIR__));
define('DATA_DIR', BASE_DIR . '/data');

// Fuso único da aplicação (config/app.php); Database::pdo() alinha o MySQL.
date_default_timezone_set((require BASE_DIR . '/config/app.php')['timezone'] ?? 'America/Sao_Paulo');

// ── Autoload simples (sem Composer) ────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    // Converte "App\Controllers\Foo" → "BASE_DIR/app/Controllers/Foo.php"
    $relative = str_replace(['App\\', '\\'], ['app/', '/'], $class) . '.php';
    $file = BASE_DIR . '/' . $relative;
    if (file_exists($file)) {
        require_once $file;
    }
});

// ── Carrega configs PHP (seed + partes não-editáveis) ───────────────────────
$config         = require BASE_DIR . '/config/jira.php';
$phpBaseline    = require BASE_DIR . '/config/baseline.php';
$phpCapacity    = require BASE_DIR . '/config/capacity.php';
$phpPi          = require BASE_DIR . '/config/pi.php';
$phpVersion     = require BASE_DIR . '/config/version.php';

// ── ConfigRepository: parâmetros EDITÁVEIS (JSON em data/config/ com
//    fallback para os config/*.php). É a fonte de verdade operacional. ───────
$configRepo = new \App\Repositories\ConfigRepository(
    DATA_DIR . '/config', $phpPi, $phpCapacity
);

// Parâmetros EFETIVOS (JSON se salvo pelo Painel; senão, seed dos PHP).
// baselineConfig = regras de negócio (PHP) + PI efetiva (JSON/seed).
$effectivePi    = $configRepo->getPi();
$baselineConfig = array_merge($phpBaseline, $effectivePi);

// ── JqlBuilder: fonte única de montagem de JQL ──────────────────────────────
// Usa a PI EFETIVA (pode ter sido editada pelo Painel).
$jqlBuilder = new \App\Services\JqlBuilder($baselineConfig);

// ── Roteamento ───────────────────────────────────────────────────────────────
// Prefixo da app no servidor, detectado a partir de SCRIPT_NAME (sem literais):
//   "/index.php"                  → ""           (DocumentRoot = public/, app na raiz do domínio)
//   "/dashboard/public/index.php" → "/dashboard" (XAMPP, via .htaccess raiz → public/)
//   "/dashboard/index.php"        → "/dashboard"
//   "/public/index.php"           → ""           (DocumentRoot = raiz do projeto)
// $basePath é usado nas views para montar URLs ("$base/assets/...") e pode ser vazio.
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$basePath   = '';
$stripPrefixes = [];            // prefixos a remover da URI, do mais específico ao menos
if (preg_match('#^(.*)/public/index\.php$#', $scriptName, $m)) {
    $basePath = $m[1];
    $stripPrefixes = [$basePath . '/public', $basePath];
} elseif (preg_match('#^(.*)/index\.php$#', $scriptName, $m)) {
    $basePath = $m[1];
    $stripPrefixes = [$basePath];
}

// A URL chega como {base}/extract, {base}/public/extract, {base}/ etc.
// Normalizamos removendo o prefixo detectado para obter a rota "limpa"
// (ex: /extract, /). O prefixo só é removido se for um segmento INTEIRO
// (nunca corta parte do nome de uma rota real).
$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

foreach ($stripPrefixes as $prefix) {
    if ($prefix === '') {
        continue;
    }
    if ($uri === $prefix || str_starts_with($uri, $prefix . '/')) {
        $uri = substr($uri, strlen($prefix));
        break;
    }
}

// Normaliza: garante uma barra inicial e remove barra final redundante
$uri = '/' . trim($uri, '/');

// Factory do controller de views (páginas PHP tradicionais)
$makeViewController = function () use ($basePath, $baselineConfig, $phpVersion, $config) {
    return new \App\Controllers\ViewController(__DIR__ . '/views', $basePath, [
        'value_types' => $baselineConfig['value_delivery_types'] ?? [],
        'version'     => $phpVersion['label'] ?? '',
        'jira_base'   => rtrim((string)($config['host'] ?? ''), '/'),
        'sinais'      => require BASE_DIR . '/config/sinalizadores.php',
    ]);
};

switch (true) {

    // ── Extração Jira → JSON ─────────────────────────────────────────────
    case $uri === '/extract':
        $controller = new \App\Controllers\ExtractorController($config, DATA_DIR, $jqlBuilder);
        $controller->handle();
        break;

    // ── Painel de Controle: parâmetros editáveis (PI + Capacidade) ───────
    // Rota /settings (não /config) para não colidir com a pasta física
    // config/ na raiz do projeto, que faz o Apache redirecionar (301).
    case $uri === '/settings':
        (new \App\Controllers\ConfigController($configRepo))->show();
        break;

    case $uri === '/settings/pi':
        (new \App\Controllers\ConfigController($configRepo))->savePi();
        break;

    case $uri === '/settings/capacity':
        (new \App\Controllers\ConfigController($configRepo))->saveCapacity();
        break;

    // ── Fila de extração (v1.5 / 6b-1): catálogo, agendar, fila ──────────
    case $uri === '/extracao/catalogo':
    case $uri === '/extracao/agendar':
    case $uri === '/extracao/fila':
        $extracaoCtl = new \App\Controllers\ExtractionController(
            new \App\Repositories\CatalogRepository(),
            new \App\Repositories\ExtractionQueueRepository(),
            require BASE_DIR . '/config/extracao.php',
            BASE_DIR
        );
        switch ($uri) {
            case '/extracao/catalogo':
                $extracaoCtl->catalogo();
                break;
            case '/extracao/agendar':
                $extracaoCtl->agendar();
                break;
            case '/extracao/fila':
                $extracaoCtl->fila();
                break;
        }
        break;

    // ── Filtros do header (catálogo lido do banco) ───────────────────────
    case $uri === '/filtros':
        (new \App\Controllers\FiltrosController(new \App\Repositories\CatalogRepository()))->listar();
        break;

    // ── Gráficos (v1.5) ──────────────────────────────────────────────────
    case $uri === '/graficos/previsibilidade':
        (new \App\Controllers\GraficosController(new \App\Repositories\PrevisibilidadeRepository()))->previsibilidade();
        break;

    case $uri === '/graficos/plan-real':
        (new \App\Controllers\GraficosController(new \App\Repositories\PrevisibilidadeRepository()))->planReal();
        break;

    case $uri === '/graficos/lead-time':
        (new \App\Controllers\GraficosController(new \App\Repositories\PrevisibilidadeRepository()))->leadTime();
        break;

    case $uri === '/graficos/velocidade':
        (new \App\Controllers\GraficosController(new \App\Repositories\PrevisibilidadeRepository()))->velocidade();
        break;

    case $uri === '/graficos/produtividade':
        (new \App\Controllers\GraficosController(new \App\Repositories\PrevisibilidadeRepository()))->produtividade();
        break;

    case $uri === '/graficos/visao-geral':
        $vgBase = new \App\Repositories\PrevisibilidadeRepository();
        (new \App\Controllers\GraficosController(
            $vgBase, null, null, null, null,
            new \App\Repositories\VisaoGeralRepository($vgBase)
        ))->visaoGeral();
        break;

    // ── Home → Visão Geral ───────────────────────────────────────────────
    case $uri === '/' || $uri === '/index.html':
        $makeViewController()->render('overview');
        break;

    // ── Páginas de métricas: /metricas/{secao} ───────────────────────────
    case preg_match('#^/metricas/([a-z0-9\-]+)$#', $uri, $mv) === 1:
        $makeViewController()->render($mv[1]);
        break;

    // ── Painel de Controle ────────────────────────────────────────────────
    case $uri === '/painel':
        $makeViewController()->render('painel');
        break;

    // ── Sobre (README.md) ─────────────────────────────────────────────────
    case $uri === '/sobre':
        $makeViewController()->render('sobre');
        break;

    // ── 404 ──────────────────────────────────────────────────────────────
    default:
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not found', 'uri' => $uri]);
        break;
}
