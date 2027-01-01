<?php
/** Convite para instalar o site como aplicativo e receber avisos de novas edições. O texto e os botões são ajustados por app.js. */
$chavesPush = push_chaves();
?>
<aside class="convite" data-convite hidden aria-label="Aplicativo e avisos">
  <img class="convite__icone" src="<?= e(asset('img/icone-192.png')) ?>" alt="" width="48" height="48">
  <p class="convite__texto"><strong data-convite-titulo></strong><span data-convite-apoio></span></p>
  <div class="convite__botoes">
    <button type="button" class="botao" data-convite-acao></button>
    <button type="button" class="convite__fechar" data-convite-fechar>Agora não</button>
  </div>
  <ol class="convite__passos" data-convite-passos hidden>
    <li>Toque no botão <strong>Compartilhar</strong> do Safari (o quadrado com a seta para cima).</li>
    <li>Escolha <strong>Adicionar à Tela de Início</strong>.</li>
    <li>Abra o aplicativo pelo ícone novo e toque em <strong>Ativar avisos</strong>.</li>
  </ol>
  <ol class="convite__passos" data-convite-passos-android hidden>
    <li>Toque nos <strong>três pontinhos</strong> do navegador, no canto de cima da tela.</li>
    <li>Escolha <strong>Adicionar à tela inicial</strong> (ou <strong>Instalar aplicativo</strong>).</li>
    <li>Confirme em <strong>Instalar</strong>. O ícone da Gazeta aparece junto dos outros aplicativos.</li>
  </ol>
  <p class="convite__estado" data-convite-estado role="status"></p>
</aside>
<script type="application/json" id="dados-app"><?= json_encode([
    'sw' => url('sw.js'),
    'escopo' => url('/'),
    'inscrever' => url('api/push/inscrever'),
    'chave' => $chavesPush['publica'] ?? null,
    'nome' => config('nome_app', 'Gazeta'),
], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
