<?php if (!$destaque): ?>
  <section class="miolo vazio">
    <h1>O acervo ainda está sendo montado</h1>
    <p>Nenhuma edição foi publicada por enquanto. Volte em breve.</p>
  </section>
<?php else:
  $ogImagem = $destaque['capa'] ? url_completa('previa/' . $destaque['slug'] . '.jpg') : null;
  $pilha = array_slice($recentes, 0, 2);
?>
  <section class="vitrine">
    <div class="miolo vitrine__grade">
      <div class="vitrine__texto">
        <p class="vitrine__rotulo">Edição mais recente</p>
        <h1 class="vitrine__data"><?= e(ucfirst(data_extenso($destaque['data_publicacao']))) ?></h1>
        <?php if ($destaque['titulo']): ?><p class="vitrine__titulo"><?= e($destaque['titulo']) ?></p><?php endif; ?>
        <p class="vitrine__meta">
          <?= $destaque['numero'] ? 'Edição nº ' . e($destaque['numero']) . ', ' : '' ?><?= (int) $destaque['paginas'] ?> páginas
        </p>
        <a class="botao botao--claro" href="<?= e(url('edicao/' . $destaque['slug'])) ?>">Ler esta edição</a>

        <form class="vitrine__busca" action="<?= e(url('busca')) ?>" method="get" role="search">
          <label for="busca-vitrine">Procure uma matéria em todas as edições</label>
          <div class="campo-busca">
            <input id="busca-vitrine" type="search" name="q" placeholder="Um nome, um bairro, um assunto" required>
            <button type="submit">Buscar</button>
          </div>
        </form>
      </div>
      <a class="vitrine__pilha" href="<?= e(url('edicao/' . $destaque['slug'])) ?>" aria-label="Ler a edição de <?= e(data_extenso($destaque['data_publicacao'], false)) ?>">
        <?php foreach (array_reverse($pilha) as $i => $atras): if ($atras['capa']): ?>
          <img class="vitrine__atras vitrine__atras--<?= count($pilha) - $i ?>" src="<?= e(url('capa/' . $atras['slug'] . '.jpg')) ?>" alt="" width="300" height="400">
        <?php endif; endforeach; ?>
        <?php if ($destaque['capa']): ?>
          <img class="vitrine__capa" src="<?= e(url('capa/' . $destaque['slug'] . '.jpg')) ?>" alt="Capa da edição mais recente" width="600" height="800">
        <?php else: ?>
          <span class="vitrine__capa vitrine__capa--vazia"><?= e(data_curta($destaque['data_publicacao'])) ?></span>
        <?php endif; ?>
      </a>
    </div>
  </section>

  <?php if ($recentes): ?>
  <section class="miolo secao">
    <h2>Edições anteriores</h2>
    <div class="grade-edicoes">
      <?php foreach ($recentes as $ed) { require __DIR__ . '/_capa.php'; } ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="miolo secao">
    <div class="secao__cabeca">
      <h2>Todo o acervo, ano a ano</h2>
      <form class="ir-data" action="<?= e(url('ir')) ?>" method="get">
        <label for="ir-data">Ir para uma data</label>
        <input id="ir-data" type="date" name="data" required>
        <button type="submit" class="botao botao--contorno">Abrir</button>
      </form>
    </div>
    <?php require __DIR__ . '/_anos.php'; ?>
  </section>
<?php endif; ?>
