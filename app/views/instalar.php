<section class="caixa caixa--media">
  <h1>Instalar o acervo digital</h1>
  <p>Preencha uma vez. O sistema cria as tabelas no banco de dados e o seu acesso ao painel.</p>
  <?php foreach ($avisos as $a): ?><p class="aviso aviso--erro"><?= e($a) ?></p><?php endforeach; ?>
  <?php foreach ($erros as $er): ?><p class="aviso aviso--erro" role="alert"><?= e($er) ?></p><?php endforeach; ?>

  <?php if ($manual): ?>
    <p class="aviso">O banco foi preparado, mas o servidor não deixou gravar o arquivo de configuração. Crie o arquivo <code>config.php</code> na pasta principal do sistema com o conteúdo abaixo e recarregue esta página.</p>
    <textarea class="codigo" rows="14" readonly><?= e($manual) ?></textarea>
  <?php else: ?>
  <form method="post" action="<?= e(url('/')) ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Nome do jornal</span><input type="text" name="nome_site" value="<?= e($v['nome_site']) ?>" required></label>

    <h2>Banco de dados MySQL</h2>
    <p class="apoio">Crie um banco vazio no painel da hospedagem (o mesmo lugar onde fica o banco do WordPress) e informe os dados aqui. Não use o banco do WordPress.</p>
    <label class="campo"><span class="campo__nome">Servidor</span><input type="text" name="host" value="<?= e($v['host']) ?>" required></label>
    <label class="campo"><span class="campo__nome">Nome do banco</span><input type="text" name="nome" value="<?= e($v['nome']) ?>" required></label>
    <label class="campo"><span class="campo__nome">Usuário do banco</span><input type="text" name="usuario" value="<?= e($v['usuario']) ?>" required autocomplete="off"></label>
    <label class="campo"><span class="campo__nome">Senha do banco</span><input type="password" name="senha" autocomplete="off"></label>

    <h2>Seu acesso ao painel</h2>
    <label class="campo"><span class="campo__nome">Usuário</span><input type="text" name="admin" value="<?= e($v['admin']) ?>" required autocomplete="username"></label>
    <label class="campo"><span class="campo__nome">Senha <small>pelo menos 10 caracteres</small></span><input type="password" name="senha_admin" required minlength="10" autocomplete="new-password"></label>

    <h2>Privacidade</h2>
    <label class="campo"><span class="campo__nome">Contato para pedidos sobre dados pessoais <small>e-mail ou telefone, aparece na página de privacidade</small></span><input type="text" name="contato" value="<?= e($v['contato']) ?>"></label>

    <button type="submit" class="botao botao--largo">Instalar</button>
  </form>
  <?php endif; ?>
</section>
