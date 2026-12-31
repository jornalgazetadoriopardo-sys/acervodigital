<section class="miolo secao secao--topo">
  <h1 class="titulo-pagina">Edições de <?= (int) $ano ?></h1>
  <?php $anoAtual = $ano; require __DIR__ . '/_anos.php'; ?>

  <?php if ($aviso): ?>
    <p class="aviso">Não há edição em <?= e(data_extenso($aviso, false)) ?>. Veja as edições mais próximas dessa data.</p>
  <?php endif; ?>

  <?php if (!$porMes): ?>
    <p class="vazio">Nenhuma edição de <?= (int) $ano ?> foi publicada no acervo ainda.</p>
  <?php endif; ?>

  <?php if (count($porMes) > 1): ?>
  <nav class="meses" aria-label="Meses de <?= (int) $ano ?>">
    <?php foreach (array_keys($porMes) as $m): ?>
      <a href="#mes-<?= $m ?>"><?= e(ucfirst(MESES[$m])) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php foreach ($porMes as $m => $edicoes): ?>
    <section class="mes" id="mes-<?= $m ?>">
      <h2><?= e(ucfirst(MESES[$m])) ?> <span><?= count($edicoes) ?> <?= count($edicoes) === 1 ? 'edição' : 'edições' ?></span></h2>
      <div class="grade-edicoes">
        <?php foreach ($edicoes as $ed) { require __DIR__ . '/_capa.php'; } ?>
      </div>
    </section>
  <?php endforeach; ?>
</section>
