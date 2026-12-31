<?php
$link = fn(array $mais) => url('busca', array_merge(['q' => $q] + $filtros, $mais));
?>
<section class="miolo secao secao--topo busca">
  <h1 class="titulo-pagina">Buscar no acervo</h1>
  <form class="busca__form" action="<?= e(url('busca')) ?>" method="get" role="search">
    <div class="campo-busca campo-busca--grande">
      <label class="so-leitor" for="busca-q">O que você procura</label>
      <input id="busca-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Um nome, um bairro, um assunto" required autofocus>
      <button type="submit">Buscar</button>
    </div>
    <div class="busca__filtros">
      <label>Ano
        <select name="ano">
          <option value="">Todos</option>
          <?php foreach ($anos as $a): ?>
            <option value="<?= (int) $a['ano'] ?>"<?= $filtros['ano'] === (int) $a['ano'] ? ' selected' : '' ?>><?= (int) $a['ano'] ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>De <input type="date" name="de" value="<?= e($filtros['de']) ?>"></label>
      <label>Até <input type="date" name="ate" value="<?= e($filtros['ate']) ?>"></label>
      <label>Ordenar por
        <select name="ordem">
          <option value="relevancia"<?= $filtros['ordem'] === 'relevancia' ? ' selected' : '' ?>>Mais relevantes</option>
          <option value="recentes"<?= $filtros['ordem'] === 'recentes' ? ' selected' : '' ?>>Mais recentes</option>
          <option value="antigas"<?= $filtros['ordem'] === 'antigas' ? ' selected' : '' ?>>Mais antigas</option>
        </select>
      </label>
    </div>
    <p class="busca__dica">Use aspas para buscar uma expressão exata, como "festa de agosto".</p>
  </form>

  <?php if ($q === ''): ?>
    <p class="busca__estado">A busca lê o texto de <?= numero($totalEdicoes) ?> <?= $totalEdicoes === 1 ? 'edição' : 'edições' ?> e mostra a página onde o assunto aparece.</p>
  <?php elseif (!$resultados): ?>
    <div class="busca__estado">
      <p><strong>Nada encontrado para “<?= e($q) ?>”.</strong></p>
      <p>Confira a grafia, use menos palavras ou retire os filtros de data. Edições antigas digitalizadas como imagem não têm texto pesquisável.</p>
    </div>
  <?php else: ?>
    <p class="busca__total"><?= numero($total) ?> <?= $total === 1 ? 'página encontrada' : 'páginas encontradas' ?> para “<?= e($q) ?>”</p>
    <ol class="resultados">
      <?php foreach ($resultados as $r): ?>
        <li class="resultado">
          <a class="resultado__link" href="<?= e(url('edicao/' . $r['slug'], ['p' => $r['pagina'], 'q' => $q])) ?>">
            <?php if ($r['capa']): ?>
              <img class="resultado__capa" src="<?= e(url('capa/' . $r['slug'] . '.jpg')) ?>" alt="" loading="lazy" width="72" height="96">
            <?php else: ?>
              <span class="resultado__capa resultado__capa--vazia" aria-hidden="true"></span>
            <?php endif; ?>
            <span class="resultado__corpo">
              <span class="resultado__onde"><?= e(ucfirst(data_extenso($r['data_publicacao']))) ?>, página <?= (int) $r['pagina'] ?></span>
              <span class="resultado__trecho"><?= $r['trecho'] /* já escapado em trecho_destacado() */ ?></span>
            </span>
          </a>
        </li>
      <?php endforeach; ?>
    </ol>
    <?php if ($paginasTotais > 1): ?>
      <nav class="paginacao" aria-label="Páginas de resultados">
        <?php if ($pagina > 1): ?><a class="botao botao--contorno" href="<?= e($link(['pg' => $pagina - 1])) ?>">Anteriores</a><?php endif; ?>
        <span>Página <?= $pagina ?> de <?= $paginasTotais ?></span>
        <?php if ($pagina < $paginasTotais): ?><a class="botao botao--contorno" href="<?= e($link(['pg' => $pagina + 1])) ?>">Próximos</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
