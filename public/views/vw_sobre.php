<?php
/**
 * vw_sobre.php — Sobre
 * ────────────────────
 * Exibe config/sobre.md (fonte em Markdown) convertido para HTML simples:
 * títulos (#, ##), listas (-), parágrafos, **negrito** e `código`.
 * Todo texto é escapado antes da conversão.
 *
 * Por que config/ e não a raiz do projeto: o deploy (deploy/remoto/aplicar_release.sh)
 * só publica os arquivos dentro de app/ bin/ config/ public/ deploy/ db/; qualquer
 * arquivo na raiz (como README.md) é ignorado silenciosamente e nunca chega ao
 * servidor. O README.md da raiz continua existindo só para quem olha o
 * repositório (preview do GitHub); mantenha os dois em sincronia manualmente.
 */
$readme = BASE_DIR . '/config/sobre.md';
$md = is_file($readme) ? (string) file_get_contents($readme) : '';

$inline = static function (string $t): string {
    $t = htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
    $t = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $t);
    return preg_replace('/`(.+?)`/u', '<code>$1</code>', $t);
};

$html = '';
$emLista = false;
$par = [];
$fechaPar = static function () use (&$par, &$html, $inline): void {
    if ($par) { $html .= '<p>' . $inline(implode(' ', $par)) . "</p>\n"; $par = []; }
};
foreach (preg_split('/\R/u', $md) as $linha) {
    $linha = rtrim($linha);
    if (preg_match('/^(#{1,3})\s+(.+)$/u', $linha, $m)) {
        $fechaPar();
        if ($emLista) { $html .= "</ul>\n"; $emLista = false; }
        $n = strlen($m[1]) + 1; // # → h2 (o h2 do cabeçalho já traz o título da página)
        $html .= "<h$n class=\"sobre-h\">" . $inline($m[2]) . "</h$n>\n";
    } elseif (preg_match('/^[-*]\s+(.+)$/u', $linha, $m)) {
        $fechaPar();
        if (!$emLista) { $html .= "<ul>\n"; $emLista = true; }
        $html .= '<li>' . $inline($m[1]) . "</li>\n";
    } elseif ($linha === '') {
        $fechaPar();
        if ($emLista) { $html .= "</ul>\n"; $emLista = false; }
    } else {
        if ($emLista) { $html .= "</ul>\n"; $emLista = false; }
        $par[] = $linha;
    }
}
$fechaPar();
if ($emLista) { $html .= "</ul>\n"; }
?>
<div class="ccard sobre">
  <?= $html !== '' ? $html : '<p>Conteúdo indisponível.</p>' ?>
</div>
