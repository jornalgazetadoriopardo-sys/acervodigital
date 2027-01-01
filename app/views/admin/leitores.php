<div class="cabeca">
  <h1>Leitores</h1>
  <?php if (pode('leitores')): ?><a class="botao botao--contorno" href="<?= e(url('admin/leitores.csv')) ?>">Baixar planilha (CSV)</a><?php endif; ?>
</div>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>

<form class="form-linha" method="get" action="<?= e(url('admin/leitores')) ?>" role="search">
  <label class="campo campo--cresce"><span class="so-leitor">Procurar leitor</span><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Nome, WhatsApp ou e-mail"></label>
  <button type="submit" class="botao botao--contorno">Procurar</button>
</form>

<p class="apoio">Clique no nome para ver o comportamento de cada leitor. <?= numero($total) ?> <?= $total === 1 ? 'leitor' : 'leitores' ?><?= $busca !== '' ? ' para “' . e($busca) . '”' : '' ?></p>

<?php if ($leitores): ?>
<div class="caixa tabela-rolagem"><table class="tabela">
  <?php $th = fn(string $rotulo, string $chave, string $classe = '') => th_ordenavel($rotulo, $chave, $ordem, COLUNAS_LEITORES, 'admin/leitores', ['q' => $busca], $classe); ?>
  <thead><tr>
    <?= $th('Nome', 'nome') ?><th>WhatsApp</th><?= $th('E-mail', 'email') ?><?= $th('Veio de', 'origem') ?><?= $th('Cadastro', 'cadastro') ?>
    <?= $th('Edições lidas', 'edicoes', 'num') ?><?= $th('Tempo de leitura', 'tempo', 'num') ?><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($leitores as $l): ?>
    <tr>
      <td><a href="<?= e(url('admin/leitores/' . $l['id'])) ?>"><?= e($l['nome']) ?></a><?= !empty($l['bloqueado']) ? ' <span class="etiqueta etiqueta--alerta">Suspenso</span>' : '' ?></td>
      <td><a href="https://wa.me/<?= e($l['whatsapp']) ?>" target="_blank" rel="noopener"><?= e(whatsapp_legivel($l['whatsapp'])) ?></a></td>
      <td><?= e($l['email'] ?? '') ?></td>
      <td><?= e($l['origem'] ?? '') ?></td>
      <td><?= e(date('d/m/Y', strtotime($l['criado_em']))) ?></td>
      <td class="num"><?= numero($l['edicoes_lidas']) ?></td>
      <td class="num"><?= e(duracao((int) $l['segundos'])) ?></td>
      <td><?php if (pode('leitores')): ?>
        <form method="post" action="<?= e(url('admin/leitores/' . $l['id'] . '/excluir')) ?>" data-confirmar="Excluir os dados e o histórico de leitura de <?= e($l['nome']) ?>?">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <button type="submit" class="link-perigo">Excluir</button>
        </form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if ($paginasTotais > 1): ?>
  <nav class="paginacao" aria-label="Páginas">
    <?php if ($pagina > 1): ?><a class="botao botao--contorno" href="<?= e(url('admin/leitores', ['q' => $busca, 'ordem' => $ordem[0], 'dir' => $ordem[1], 'pg' => $pagina - 1])) ?>">Anteriores</a><?php endif; ?>
    <span>Página <?= $pagina ?> de <?= $paginasTotais ?></span>
    <?php if ($pagina < $paginasTotais): ?><a class="botao botao--contorno" href="<?= e(url('admin/leitores', ['q' => $busca, 'ordem' => $ordem[0], 'dir' => $ordem[1], 'pg' => $pagina + 1])) ?>">Próximos</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php endif; ?>
