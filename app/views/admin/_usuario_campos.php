<?php /** Campos de um usuário do painel. Espera $v (valores) e $novo (bool). */ ?>
<label class="campo"><span class="campo__nome">Nome da pessoa</span><input type="text" name="nome" maxlength="120" value="<?= e($v['nome'] ?? '') ?>"></label>
<label class="campo"><span class="campo__nome">Usuário <small>para entrar no painel; sem espaços</small></span><input type="text" name="usuario" value="<?= e($v['usuario'] ?? '') ?>" required autocomplete="off"></label>
<fieldset class="niveis">
  <legend class="campo__nome">Nível de acesso</legend>
  <?php foreach (PAPEIS as $chave => $p): ?>
    <label class="nivel"><input type="radio" name="papel" value="<?= e($chave) ?>" required<?= ($v['papel'] ?? '') === $chave ? ' checked' : '' ?>>
      <span><strong><?= e($p['nome']) ?></strong><br><?= e($p['descricao']) ?></span></label>
  <?php endforeach; ?>
</fieldset>
<label class="campo"><span class="campo__nome"><?= $novo ? 'Senha' : 'Nova senha' ?> <small><?= $novo ? 'pelo menos 10 caracteres' : 'deixe em branco para manter a atual' ?></small></span><input type="password" name="senha" autocomplete="new-password" minlength="10"<?= $novo ? ' required' : '' ?>></label>
