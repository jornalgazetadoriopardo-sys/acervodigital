<section class="caixa caixa--estreita">
  <h1>Entrar no painel</h1>
  <?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <form method="post" action="<?= e(url('admin/entrar')) ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Usuário</span><input type="text" name="usuario" autocomplete="username" required autofocus></label>
    <label class="campo"><span class="campo__nome">Senha</span><input type="password" name="senha" autocomplete="current-password" required></label>
    <button type="submit" class="botao botao--largo">Entrar</button>
  </form>
</section>
