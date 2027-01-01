<?php
$nomeSite = config('nome_site', 'Acervo');
$titulo = ($tituloPagina ?? null) ? $tituloPagina . ' | ' . $nomeSite : $nomeSite . ' | Acervo digital';
$descricao = $descricao ?? 'Leia as edições da ' . $nomeSite . ' e pesquise matérias publicadas desde 2017.';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($og['descricao'] ?? $descricao) ?>">
<?php
$og = $og ?? ['titulo' => $titulo, 'descricao' => $descricao, 'imagem' => $ogImagem ?? null, 'largura' => null, 'altura' => null, 'url' => url_completa(caminho_pedido())];
require __DIR__ . '/_og.php';
?>
<link rel="preload" href="<?= e(url('assets/fontes/instrument-sans-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<?php require __DIR__ . '/_app.php'; ?>
<link rel="stylesheet" href="<?= e(asset('css/acervo.css')) ?>">
</head>
<body>
<a class="pular" href="#conteudo">Ir para o conteúdo</a>
<header class="topo">
  <div class="miolo topo__linha">
    <a class="marca" href="<?= e(url('/')) ?>">
      <?php if (is_file(RAIZ . '/public/assets/img/logo.png')): ?>
        <img class="marca__logo" src="<?= e(asset('img/logo.png')) ?>" alt="<?= e($nomeSite) ?>" width="285" height="40">
      <?php else: ?>
        <span class="marca__nome"><?= e($nomeSite) ?></span>
      <?php endif; ?>
      <span class="marca__sub">Acervo digital</span>
    </a>
    <?php if (empty($semBuscaNoTopo)): ?>
    <form class="topo__busca" action="<?= e(url('busca')) ?>" method="get" role="search">
      <label class="so-leitor" for="busca-topo">Buscar nas edições</label>
      <input id="busca-topo" type="search" name="q" placeholder="Buscar nas edições" value="<?= e($q ?? '') ?>">
      <button type="submit">Buscar</button>
    </form>
    <?php endif; ?>
  </div>
</header>
<main id="conteudo">
<?= $conteudo ?>
</main>
<footer class="rodape">
  <div class="miolo rodape__linha">
    <p><?= e($nomeSite) ?>. Acervo de edições desde 2017.</p>
    <p><a href="<?= e(url('privacidade')) ?>">Como usamos seus dados</a></p>
  </div>
</footer>
</body>
</html>
