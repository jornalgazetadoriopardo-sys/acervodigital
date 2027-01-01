<?php if (!$destaque): ?>
  <section class="miolo vazio">
    <h1>O acervo ainda está sendo montado</h1>
    <p>Nenhuma edição foi publicada por enquanto. Volte em breve.</p>
  </section>
<?php else:
  $ogImagem = $destaque['capa'] ? url_completa('previa/' . $destaque['slug'] . '.jpg') : null;
  $dataDestaque = ucfirst(data_extenso($destaque['data_publicacao']));
  $linkDestaque = url('edicao/' . $destaque['slug']);
?>
  <section class="vitrine">
    <div class="miolo">
      <form class="vitrine__busca" action="<?= e(url('busca')) ?>" method="get" role="search">
        <label class="so-leitor" for="busca-vitrine">Buscar uma matéria em todas as edições</label>
        <div class="campo-busca">
          <input id="busca-vitrine" type="search" name="q" placeholder="Busque um nome, um bairro, um assunto" required>
          <button type="submit">Buscar</button>
        </div>
      </form>

      <div class="vitrine__grade">
        <a class="vitrine__capa<?= $destaque['capa'] ? '' : ' vitrine__capa--vazia' ?>" href="<?= e($linkDestaque) ?>" aria-label="Ler a edição de <?= e(data_extenso($destaque['data_publicacao'], false)) ?>">
          <?php if ($destaque['capa']): ?>
            <img src="<?= e(url('capa/' . $destaque['slug'] . '.jpg')) ?>" alt="Capa da edição mais recente" width="640" height="832" fetchpriority="high">
          <?php else: ?>
            <?= e(data_curta($destaque['data_publicacao'])) ?>
          <?php endif; ?>
        </a>
        <div class="vitrine__texto">
          <p class="vitrine__rotulo">Edição mais recente</p>
          <?php if ($destaque['titulo']): ?>
            <p class="vitrine__data"><?= e($dataDestaque) ?></p>
            <h1 class="vitrine__titulo"><?php if ($destaque['pagina_manchete']): ?><a href="<?= e(url('edicao/' . $destaque['slug'], ['p' => $destaque['pagina_manchete']])) ?>"><?= e($destaque['titulo']) ?></a><?php else: ?><?= e($destaque['titulo']) ?><?php endif; ?></h1>
          <?php else: ?>
            <h1 class="vitrine__titulo"><?= e($dataDestaque) ?></h1>
          <?php endif; ?>
          <?php if ($destaque['descricao']): ?><p class="vitrine__descricao"><?= e($destaque['descricao']) ?></p><?php endif; ?>
          <p class="vitrine__meta"><?= $destaque['numero'] ? 'Edição nº ' . e($destaque['numero']) . ', ' : '' ?><?= (int) $destaque['paginas'] ?> páginas</p>
          <a class="botao botao--claro" href="<?= e($linkDestaque) ?>">Ler esta edição</a>
          <?php if ($chamadas = chamadas_da_edicao($destaque)): ?>
          <nav class="chamadas" aria-labelledby="chamadas-titulo">
            <h2 class="chamadas__titulo" id="chamadas-titulo">Também nesta edição</h2>
            <ul>
              <?php foreach ($chamadas as $c): ?>
              <li>
                <?php if ($c['p']): ?>
                  <a href="<?= e(url('edicao/' . $destaque['slug'], ['p' => $c['p']])) ?>"><span class="chamadas__texto"><?= e($c['t']) ?></span> <span class="chamadas__pagina">pág. <?= (int) $c['p'] ?></span></a>
                <?php else: ?>
                  <span class="chamadas__texto"><?= e($c['t']) ?></span>
                <?php endif; ?>
              </li>
              <?php endforeach; ?>
            </ul>
          </nav>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <div class="miolo">
    <?php require __DIR__ . '/_convite.php'; ?>
  </div>

  <?php if ($recentes): ?>
  <section class="miolo secao">
    <div class="secao__cabeca">
      <h2>Edições anteriores</h2>
      <a class="secao__mais" href="<?= e(url('acervo/' . substr($destaque['data_publicacao'], 0, 4))) ?>">Ver todas de <?= e(substr($destaque['data_publicacao'], 0, 4)) ?></a>
    </div>
    <div class="grade-edicoes">
      <?php foreach ($recentes as $ed) { require __DIR__ . '/_capa.php'; } ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="miolo secao">
    <h2>Encontre uma edição pela data</h2>
    <div class="achar">
      <div class="calendario" id="calendario">
        <noscript>
          <form class="ir-data" action="<?= e(url('ir')) ?>" method="get">
            <label for="ir-data">Ir para uma data</label>
            <input id="ir-data" type="date" name="data" required>
            <button type="submit" class="botao botao--contorno">Abrir</button>
          </form>
        </noscript>
      </div>
      <div>
        <h3 class="achar__titulo">Ou escolha o ano</h3>
        <?php require __DIR__ . '/_anos.php'; ?>
      </div>
    </div>
  </section>
  <script type="application/json" id="dados-calendario"><?= json_encode(['base' => url('edicao/'), 'datas' => $datas], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script type="module" src="<?= e(asset('js/calendario.js')) ?>"></script>
<?php endif; ?>
