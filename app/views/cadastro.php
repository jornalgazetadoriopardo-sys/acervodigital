<?php
if ($ed) {
    $ogImagem = $ed['capa'] ? url_completa('capa/' . $ed['slug'] . '.jpg') : null;
    $ogTitulo = config('nome_site') . ': edição de ' . data_extenso($ed['data_publicacao'], false);
    $descricao = $ed['titulo'] ?: 'Toque para ler a edição completa no acervo digital.';
}
$campoErro = fn(string $c) => isset($erros[$c]) ? '<span class="campo__erro" id="erro-' . $c . '">' . e($erros[$c]) . '</span>' : '';
?>
<section class="miolo portao">
  <?php if ($ed): ?>
  <div class="portao__capa">
    <?php if ($ed['capa']): ?>
      <img src="<?= e(url('capa/' . $ed['slug'] . '.jpg')) ?>" alt="Capa da edição de <?= e(data_extenso($ed['data_publicacao'], false)) ?>" width="600" height="800">
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="portao__form">
    <?php if ($ed): ?>
      <p class="portao__rotulo"><?= e(ucfirst(data_extenso($ed['data_publicacao']))) ?></p>
      <h1>Diga quem é você e leia a edição completa</h1>
      <p class="portao__apoio">O cadastro é gratuito e pedido uma única vez neste aparelho. <?= (int) $ed['paginas'] ?> páginas.</p>
    <?php else: ?>
      <h1>Cadastre-se para ler as edições</h1>
    <?php endif; ?>

    <?php if (isset($erros['geral'])): ?><p class="aviso aviso--erro" role="alert"><?= e($erros['geral']) ?></p><?php endif; ?>

    <form action="<?= e(url('cadastro')) ?>" method="post" novalidate>
      <input type="hidden" name="edicao" value="<?= e($ed['slug'] ?? '') ?>">
      <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
      <input type="hidden" name="origem" value="<?= e($origem ?? '') ?>">
      <p class="campo-armadilha" aria-hidden="true"><label>Não preencha este campo <input type="text" name="site" tabindex="-1" autocomplete="off"></label></p>

      <label class="campo">
        <span class="campo__nome">Nome</span>
        <input type="text" name="nome" value="<?= e($valores['nome'] ?? '') ?>" autocomplete="name" required <?= isset($erros['nome']) ? 'aria-invalid="true" aria-describedby="erro-nome"' : '' ?>>
        <?= $campoErro('nome') ?>
      </label>
      <label class="campo">
        <span class="campo__nome">WhatsApp com DDD</span>
        <input type="tel" name="whatsapp" value="<?= e($valores['whatsapp'] ?? '') ?>" autocomplete="tel-national" inputmode="tel" placeholder="(19) 99999-9999" required <?= isset($erros['whatsapp']) ? 'aria-invalid="true" aria-describedby="erro-whatsapp"' : '' ?>>
        <?= $campoErro('whatsapp') ?>
      </label>
      <label class="campo">
        <span class="campo__nome">E-mail <small>opcional</small></span>
        <input type="email" name="email" value="<?= e($valores['email'] ?? '') ?>" autocomplete="email" <?= isset($erros['email']) ? 'aria-invalid="true" aria-describedby="erro-email"' : '' ?>>
        <?= $campoErro('email') ?>
      </label>
      <label class="campo campo--caixa">
        <input type="checkbox" name="aceite" value="1" required <?= isset($erros['aceite']) ? 'aria-invalid="true" aria-describedby="erro-aceite"' : '' ?>>
        <span>Autorizo a <?= e(config('nome_site')) ?> a guardar estes dados e a me enviar as edições e avisos do jornal. <a href="<?= e(url('privacidade')) ?>" target="_blank" rel="noopener">Como usamos seus dados</a></span>
      </label>
      <?= $campoErro('aceite') ?>
      <button type="submit" class="botao botao--largo">Ler a edição</button>
    </form>
  </div>
</section>
