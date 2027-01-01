<?php $eu = config() ? usuario_painel() : null; $logado = $eu !== null; $nomeSite = config() ? config('nome_site') : 'Acervo digital'; ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($tituloPagina ?? 'Painel') . ' | Painel do acervo') ?></title>
<link rel="stylesheet" href="<?= e(asset('css/acervo.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/painel.css')) ?>">
</head>
<body class="painel">
<header class="painel__topo">
  <div class="miolo painel__linha">
    <a class="marca" href="<?= e(url($logado ? 'admin' : '/')) ?>">
      <?php if (is_file(RAIZ . '/public/assets/img/logo.png')): ?>
        <img class="marca__logo" src="<?= e(asset('img/logo.png')) ?>" alt="<?= e($nomeSite) ?>" width="285" height="40">
      <?php else: ?>
        <span class="marca__nome"><?= e($nomeSite) ?></span>
      <?php endif; ?>
      <span class="marca__sub">Painel do acervo</span>
    </a>
    <?php if ($logado): ?>
    <nav class="painel__nav" aria-label="Painel">
      <a href="<?= e(url('admin')) ?>"<?= ($aba ?? '') === 'painel' ? ' aria-current="page"' : '' ?>>Resumo</a>
      <a href="<?= e(url('admin/edicoes')) ?>"<?= ($aba ?? '') === 'edicoes' ? ' aria-current="page"' : '' ?>>Edições</a>
      <a href="<?= e(url('admin/leitores')) ?>"<?= ($aba ?? '') === 'leitores' ? ' aria-current="page"' : '' ?>>Leitores</a>
      <a href="<?= e(url('admin/avisos')) ?>"<?= ($aba ?? '') === 'avisos' ? ' aria-current="page"' : '' ?>>Avisos</a>
      <?php if (pode('usuarios')): ?><a href="<?= e(url('admin/usuarios')) ?>"<?= ($aba ?? '') === 'usuarios' ? ' aria-current="page"' : '' ?>>Usuários</a><?php endif; ?>
      <a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">Ver o site</a>
      <a class="painel__conta" href="<?= e(url('admin/conta')) ?>"<?= ($aba ?? '') === 'conta' ? ' aria-current="page"' : '' ?> title="Minha conta"><?= e($eu['nome'] ?: $eu['usuario']) ?> <small><?= e(PAPEIS[$eu['papel']]['nome']) ?></small></a>
      <form action="<?= e(url('admin/sair')) ?>" method="post"><input type="hidden" name="csrf" value="<?= e($csrf ?? csrf()) ?>"><button type="submit">Sair</button></form>
    </nav>
    <?php endif; ?>
  </div>
</header>
<main class="miolo painel__conteudo">
<?= $conteudo ?>
</main>
<script>
document.addEventListener('submit', (ev) => {
  const pergunta = ev.target.dataset.confirmar;
  if (pergunta && !confirm(pergunta)) ev.preventDefault();
});
</script>
</body>
</html>
