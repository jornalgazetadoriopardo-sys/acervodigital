<h1>Minha conta</h1>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>
<section class="caixa caixa--formulario">
  <p><strong><?= e($eu['nome'] ?: $eu['usuario']) ?></strong> (usuário <?= e($eu['usuario']) ?>)<br>
  Nível de acesso: <?= e(PAPEIS[$eu['papel']]['nome']) ?>. <?= e(PAPEIS[$eu['papel']]['descricao']) ?></p>
  <h2>Trocar a senha</h2>
  <?php foreach ($erros as $er): ?><p class="aviso aviso--erro" role="alert"><?= e($er) ?></p><?php endforeach; ?>
  <form method="post" action="<?= e(url('admin/conta')) ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Senha atual</span><input type="password" name="senha_atual" autocomplete="current-password" required></label>
    <label class="campo"><span class="campo__nome">Senha nova <small>pelo menos 10 caracteres</small></span><input type="password" name="senha_nova" autocomplete="new-password" minlength="10" required></label>
    <button type="submit" class="botao">Trocar a senha</button>
  </form>
</section>
