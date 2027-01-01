<div class="cabeca">
  <h1>Aviso de <?= e(date('d/m/Y H:i', strtotime($aviso['criado_em']))) ?></h1>
  <a href="<?= e(url('admin/avisos')) ?>">Voltar para os avisos</a>
</div>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>

<section class="caixa">
  <div class="previa-aviso">
    <img src="<?= e(asset('img/icone-192.png')) ?>" alt="" width="44" height="44">
    <p><strong><?= e($aviso['titulo']) ?></strong><br><?= e($aviso['texto']) ?></p>
  </div>
  <p class="apoio">Ao tocar, abre <a href="<?= e($aviso['link']) ?>" target="_blank" rel="noopener"><?= e($aviso['link']) ?></a>.<?= $aviso['autor'] ? ' Enviado por ' . e($aviso['autor']) . '.' : '' ?></p>
  <p id="andamento" class="aviso" role="status"<?= $numeros['pendentes'] ? '' : ' hidden' ?>><?= $numeros['pendentes'] ? 'Envio incompleto: faltam ' . numero($numeros['pendentes']) . ' aparelho(s).' : '' ?></p>
  <?php if ($numeros['pendentes'] && pode('avisos')): ?><p><button type="button" class="botao" id="continuar-envio">Continuar o envio</button></p><?php endif; ?>
</section>

<dl class="numeros" id="numeros-aviso">
  <div><dt>Destinatários</dt><dd data-n="destinatarios"><?= numero($numeros['destinatarios']) ?></dd></div>
  <div><dt>Enviados</dt><dd data-n="enviadas"><?= numero($numeros['enviadas']) ?></dd></div>
  <div><dt>Entregues</dt><dd data-n="entregues"><?= numero($numeros['entregues']) ?></dd></div>
  <div><dt>Abertos</dt><dd data-n="abertas"><?= numero($numeros['abertas']) ?></dd></div>
  <div><dt>Falhas</dt><dd data-n="falhas"><?= numero($numeros['falhas']) ?></dd></div>
</dl>
<p class="apoio">Entregues e abertos continuam subindo nas horas seguintes, conforme os aparelhos ligam e os leitores tocam no aviso. Recarregue a página para atualizar.</p>

<?php if ($porSistema): ?>
<section class="caixa">
  <h2>Por sistema do aparelho</h2>
  <div class="tabela-rolagem"><table class="tabela">
    <thead><tr><th>Sistema</th><th class="num">Destinatários</th><th class="num">Enviados</th><th class="num">Entregues</th><th class="num">Abertos</th></tr></thead>
    <tbody>
    <?php foreach ($porSistema as $s): ?>
      <tr><td><?= e($s['sistema']) ?></td><td class="num"><?= numero($s['total']) ?></td><td class="num"><?= numero($s['enviadas']) ?></td><td class="num"><?= numero($s['entregues']) ?></td><td class="num"><?= numero($s['abertas']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>

<?php if ($quemAbriu): ?>
<section class="caixa">
  <h2>Leitores que abriram</h2>
  <ul class="lista-simples">
    <?php foreach ($quemAbriu as $l): ?>
      <li><a href="<?= e(url('admin/leitores/' . $l['id'])) ?>"><?= e($l['nome']) ?></a>, <?= e(date('d/m/Y H:i', strtotime($l['aberta_em']))) ?></li>
    <?php endforeach; ?>
  </ul>
  <p class="apoio">Só aparecem aqui os aparelhos de leitores cadastrados. Quem ativou os avisos sem se cadastrar entra apenas nos totais.</p>
</section>
<?php endif; ?>

<?php if (pode('avisos')): ?>
<script type="application/json" id="dados-aviso"><?= json_encode(['enviar' => url('admin/avisos/' . $aviso['id'] . '/enviar'), 'csrf' => $csrf, 'pendentes' => $numeros['pendentes'], 'automatico' => $numeros['enviadas'] + $numeros['falhas'] === 0]) ?></script>
<script type="module" src="<?= e(asset('js/aviso.js')) ?>"></script>
<?php endif; ?>
