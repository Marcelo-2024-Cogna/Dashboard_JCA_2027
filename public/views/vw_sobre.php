<?php
/**
 * vw_sobre.php — Sobre
 * ────────────────────
 * Exibe o README.md da raiz do projeto (fonte em Markdown) convertido para
 * HTML simples: títulos (#, ##), listas (-), parágrafos, **negrito** e `código`.
 * Todo texto é escapado antes da conversão.
 */
$readme = BASE_DIR . '/README.md';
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
