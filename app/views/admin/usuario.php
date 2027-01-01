<div class="cabeca">
  <h1><?= e($u['nome'] ?: $u['usuario']) ?></h1>
  <a href="<?= e(url('admin/usuarios')) ?>">Voltar para a lista</a>
</div>
<?php foreach ($erros as $er): ?><p class="aviso aviso--erro" role="alert"><?= e($er) ?></p><?php endforeach; ?>

<section class="caixa caixa--formulario">
  <h2>Dados e nível de acesso</h2>
  <form method="post" action="<?= e(url('admin/usuarios/' . $u['id'])) ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <?php $v = $u; $novo = false; require __DIR__ . '/_usuario_campos.php'; ?>
    <label class="campo campo--caixa"><input type="checkbox" name="ativo" value="1"<?= $u['ativo'] ? ' checked' : '' ?>><span>Pode entrar no painel (desmarque para desativar sem excluir)</span></label>
    <button type="submit" class="botao">Salvar</button>
  </form>
  <p class="apoio">Criado em <?= e(date('d/m/Y', strtotime($u['criado_em']))) ?>. <?= $u['ultimo_acesso_em'] ? 'Último acesso em ' . e(date('d/m/Y H:i', strtotime($u['ultimo_acesso_em']))) . '.' : 'Nunca entrou.' ?></p>
</section>

<?php if (!$souEu): ?>
<section class="caixa caixa--perigo">
  <h2>Excluir este usuário</h2>
  <p>A pessoa perde o acesso ao painel. As edições e os leitores não são afetados.</p>
  <form method="post" action="<?= e(url('admin/usuarios/' . $u['id'] . '/excluir')) ?>" data-confirmar="Excluir o usuário <?= e($u['usuario']) ?>?">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button type="submit" class="botao botao--perigo">Excluir usuário</button>
  </form>
</section>
<?php endif; ?>
