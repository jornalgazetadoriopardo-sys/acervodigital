<?php
$nomeSite = config('nome_site');
$dataTexto = data_extenso($ed['data_publicacao'], false);
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e("Edição de $dataTexto | $nomeSite") ?></title>
<meta name="robots" content="noindex">
<?php $og = previa_da_edicao($ed); require __DIR__ . '/_og.php'; ?>
<link rel="stylesheet" href="<?= e(asset('css/acervo.css')) ?>">
</head>
<body class="leitor">
<header class="leitor__barra">
  <a class="leitor__voltar" href="<?= e(url('/')) ?>" aria-label="Voltar ao acervo">
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <span>Acervo</span>
  </a>
  <p class="leitor__titulo"><?= e(ucfirst($dataTexto)) ?></p>
  <div class="leitor__controles">
    <label class="leitor__pagina">
      <span class="so-leitor">Ir para a página</span>
      <select id="ir-pagina" disabled><option>1</option></select>
      <span aria-hidden="true">de <?= (int) $ed['paginas'] ?></span>
    </label>
    <button type="button" id="zoom-menos" aria-label="Diminuir" disabled>−</button>
    <button type="button" id="zoom-mais" aria-label="Aumentar">+</button>
    <button type="button" id="ouvir" class="leitor__ouvir" aria-label="Ouvir" aria-pressed="false" hidden>
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M16.5 8.5a5 5 0 010 7M19 6a8.5 8.5 0 010 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      <span>Ouvir</span>
    </button>
    <button type="button" id="compartilhar" class="leitor__compartilhar" aria-label="Compartilhar">
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4l4 4M5 13v6h14v-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>Compartilhar</span>
    </button>
  </div>
</header>

<?php if ($busca !== ''): ?>
  <p class="leitor__aviso" id="aviso-busca">Sua busca por “<?= e($busca) ?>” aparece nesta página. <a href="<?= e(url('busca', ['q' => $busca])) ?>">Voltar aos resultados</a></p>
<?php endif; ?>

<main class="leitor__rolo" id="rolo">
  <p class="leitor__estado" id="estado" role="status">Abrindo a edição…</p>
  <div class="leitor__paginas" id="paginas"></div>
</main>

<div class="narrador" id="narrador" role="region" aria-label="Narração" hidden>
  <p class="narrador__dica">Lendo em voz alta. Toque em outro texto para ouvir a partir dele.</p>
  <div class="narrador__botoes">
    <button type="button" id="narrador-pausa">Pausar</button>
    <button type="button" id="narrador-ritmo">Velocidade 1×</button>
    <button type="button" id="narrador-parar">Parar</button>
  </div>
</div>

<p class="leitor__toast" id="toast" role="status" hidden></p>
<script type="application/json" id="dados-leitor"><?= json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/leitor.js')) ?>"></script>
</body>
</html>
