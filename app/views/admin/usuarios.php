<h1>Usuários do painel</h1>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>

<div class="caixa tabela-rolagem"><table class="tabela">
  <thead><tr><th>Nome</th><th>Usuário</th><th>Nível de acesso</th><th>Situação</th><th>Último acesso</th></tr></thead>
  <tbody>
  <?php foreach ($usuarios as $u): ?>
    <tr>
      <td><a href="<?= e(url('admin/usuarios/' . $u['id'])) ?>"><?= e($u['nome'] ?: $u['usuario']) ?></a></td>
      <td><?= e($u['usuario']) ?></td>
      <td><?= e(PAPEIS[$u['papel']]['nome'] ?? $u['papel']) ?></td>
      <td><?= $u['ativo'] ? 'Ativo' : '<span class="etiqueta etiqueta--alerta">Desativado</span>' ?></td>
      <td><?= $u['ultimo_acesso_em'] ? e(date('d/m/Y H:i', strtotime($u['ultimo_acesso_em']))) : 'Nunca entrou' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<section class="caixa caixa--formulario">
  <h2>Criar usuário</h2>
  <?php foreach ($erros as $er): ?><p class="aviso aviso--erro" role="alert"><?= e($er) ?></p><?php endforeach; ?>
  <form method="post" action="<?= e(url('admin/usuarios')) ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <?php $v = $valores; $novo = true; require __DIR__ . '/_usuario_campos.php'; ?>
    <button type="submit" class="botao">Criar usuário</button>
  </form>
</section>

<section class="caixa">
  <h2>E os leitores?</h2>
  <p>Leitor é quem se cadastra no site para ler as edições. Ele não entra neste painel e não precisa de senha. Hoje são <?= numero($totalLeitores) ?>; para ver cada um, suspender o acesso ou excluir, use a lista de <a href="<?= e(url('admin/leitores')) ?>">Leitores</a>.</p>
</section>
