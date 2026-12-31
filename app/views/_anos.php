<?php /** Trilho de anos. Espera $anos e opcional $anoAtual. */ ?>
<nav class="anos" aria-label="Edições por ano">
  <?php foreach ($anos as $a): ?>
    <a class="anos__item<?= ($anoAtual ?? null) === (int) $a['ano'] ? ' anos__item--atual' : '' ?>" href="<?= e(url('acervo/' . $a['ano'])) ?>"<?= ($anoAtual ?? null) === (int) $a['ano'] ? ' aria-current="page"' : '' ?>>
      <span class="anos__ano"><?= (int) $a['ano'] ?></span>
      <span class="anos__total"><?= numero($a['total']) ?> <?= (int) $a['total'] === 1 ? 'edição' : 'edições' ?></span>
    </a>
  <?php endforeach; ?>
</nav>
