<div class="cabeca">
  <h1>Edições</h1>
  <a class="botao" href="<?= e(url('admin/edicoes/enviar')) ?>">Enviar edições</a>
</div>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>

<?php if ($anos): ?>
<nav class="filtro-anos" aria-label="Filtrar por ano">
  <a href="<?= e(url('admin/edicoes')) ?>"<?= $ano ? '' : ' aria-current="page"' ?>>Últimas enviadas</a>
  <?php foreach ($anos as $a): ?>
    <a href="<?= e(url('admin/edicoes', ['ano' => $a['ano']])) ?>"<?= $ano === (int) $a['ano'] ? ' aria-current="page"' : '' ?>><?= (int) $a['ano'] ?> (<?= (int) $a['total'] ?>)</a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (!$edicoes): ?>
  <p class="caixa">Nenhuma edição aqui ainda.</p>
<?php else: ?>
<div class="caixa tabela-rolagem"><table class="tabela">
  <thead><tr><th>Data</th><th>Nº</th><th class="num">Páginas</th><th class="num">Leitores</th><th>Busca</th><th>Situação</th></tr></thead>
  <tbody>
  <?php foreach ($edicoes as $ed): ?>
    <tr>
      <td><a href="<?= e(url('admin/edicoes/' . $ed['id'])) ?>"><?= e(data_curta($ed['data_publicacao'])) ?></a></td>
      <td><?= e($ed['numero'] ?? '') ?></td>
      <td class="num"><?= (int) $ed['paginas'] ?></td>
      <td class="num"><?= numero($ed['leitores']) ?></td>
      <td><?= $ed['tem_texto'] ? 'Com texto' : '<span class="etiqueta etiqueta--alerta">Sem texto</span>' ?></td>
      <td><?= $ed['publicada'] ? 'No ar' : '<span class="etiqueta">Oculta</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
