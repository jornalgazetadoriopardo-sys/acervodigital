<?php
/** Cartão de uma edição. Espera $ed; opcional $carregar ('eager'|'lazy'). */
$temCapa = !empty($ed['capa']);
?>
<a class="edicao" href="<?= e(url('edicao/' . $ed['slug'])) ?>">
  <span class="edicao__capa<?= $temCapa ? '' : ' edicao__capa--vazia' ?>">
    <?php if ($temCapa): ?>
      <img src="<?= e(url('capa/' . $ed['slug'] . '.jpg')) ?>" alt="Capa da edição de <?= e(data_extenso($ed['data_publicacao'], false)) ?>" loading="<?= e($carregar ?? 'lazy') ?>" width="300" height="400">
    <?php else: ?>
      <span aria-hidden="true"><?= (int) date('j', strtotime($ed['data_publicacao'])) ?></span>
    <?php endif; ?>
  </span>
  <span class="edicao__data"><?= e(data_curta($ed['data_publicacao'])) ?></span>
  <?php if ($ed['titulo'] || $ed['numero']): ?>
    <span class="edicao__extra"><?= e($ed['titulo'] ?: 'Edição nº ' . $ed['numero']) ?></span>
  <?php endif; ?>
</a>
