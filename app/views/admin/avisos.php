<h1>Avisos aos leitores</h1>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>
<?php if (!$disponivel): ?><p class="aviso aviso--erro">Esta hospedagem não tem os recursos necessários (OpenSSL com curvas elípticas e cURL) para enviar avisos.</p><?php endif; ?>
<p class="apoio">Avisos são notificações que chegam no celular ou no computador de quem instalou o aplicativo ou tocou em "Ativar avisos" no site.</p>

<dl class="numeros">
  <div><dt>Leitores cadastrados</dt><dd><?= numero($resumo['leitores']) ?></dd></div>
  <div><dt>Aparelhos que recebem avisos</dt><dd><?= numero($resumo['inscritos']) ?></dd></div>
  <div><dt>Leitores identificados entre eles</dt><dd><?= numero($resumo['identificados']) ?></dd></div>
  <div><dt>Com o aplicativo instalado</dt><dd><?= numero($resumo['instalados']) ?></dd></div>
  <div><dt>Novos nos últimos 7 dias</dt><dd><?= numero($resumo['novos7']) ?></dd></div>
  <div><dt>Desligaram ou desinstalaram</dt><dd><?= numero($resumo['desligados']) ?></dd></div>
</dl>
<?php if ($sistemas): ?>
<p class="apoio">Por sistema: <?= e(implode(', ', array_map(fn($s) => $s['sistema'] . ' ' . numero($s['total']), $sistemas))) ?>.</p>
<?php endif; ?>

<?php if (pode('avisos')): ?>
<section class="caixa caixa--formulario">
  <h2>Enviar um aviso personalizado</h2>
  <?php foreach ($erros as $er): ?><p class="aviso aviso--erro" role="alert"><?= e($er) ?></p><?php endforeach; ?>
  <form method="post" action="<?= e(url('admin/avisos')) ?>" data-confirmar="Enviar este aviso para <?= numero($resumo['inscritos']) ?> aparelho(s)? Depois de enviado não dá para cancelar.">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Título <small>até 80 caracteres</small></span><input type="text" name="titulo" maxlength="80" required value="<?= e($valores['titulo'] ?? config('nome_site')) ?>"></label>
    <label class="campo"><span class="campo__nome">Mensagem <small>até 240 caracteres; as primeiras palavras são as que mais aparecem</small></span><textarea name="texto" maxlength="240" rows="3" required><?= e($valores['texto'] ?? '') ?></textarea></label>
    <label class="campo"><span class="campo__nome">Link ao tocar <small>em branco, abre a página inicial do acervo</small></span><input type="text" name="link" inputmode="url" placeholder="https://" maxlength="500" value="<?= e($valores['link'] ?? '') ?>"></label>
    <button type="submit" class="botao"<?= $disponivel && $resumo['inscritos'] ? '' : ' disabled' ?>>Enviar para <?= numero($resumo['inscritos']) ?> aparelho<?= $resumo['inscritos'] === 1 ? '' : 's' ?></button>
  </form>
  <p class="apoio">Para avisar sobre uma edição nova, use o botão "Avisar os leitores" na página da edição: o texto e o link já vêm prontos.</p>
</section>
<?php endif; ?>

<section class="caixa">
  <h2>Avisos enviados</h2>
  <?php if (!$avisos): ?>
    <p>Nenhum aviso foi enviado ainda.</p>
  <?php else: ?>
  <div class="tabela-rolagem"><table class="tabela">
    <thead><tr><th>Quando</th><th>Aviso</th><th class="num">Destinatários</th><th class="num">Enviados</th><th class="num">Entregues</th><th class="num">Abertos</th><th class="num">Falhas</th></tr></thead>
    <tbody>
    <?php foreach ($avisos as $a): $base = max(1, (int) $a['enviadas']); ?>
      <tr>
        <td><a href="<?= e(url('admin/avisos/' . $a['id'])) ?>"><?= e(date('d/m/Y H:i', strtotime($a['criado_em']))) ?></a></td>
        <td class="celula-titulo"><strong><?= e($a['titulo']) ?></strong><br><?= e($a['texto']) ?><?= (int) $a['pendentes'] ? ' <span class="etiqueta etiqueta--alerta">Envio incompleto</span>' : '' ?></td>
        <td class="num"><?= numero($a['destinatarios']) ?></td>
        <td class="num"><?= numero($a['enviadas']) ?></td>
        <td class="num"><?= numero($a['entregues']) ?> <small>(<?= round(100 * $a['entregues'] / $base) ?>%)</small></td>
        <td class="num"><?= numero($a['abertas']) ?> <small>(<?= round(100 * $a['abertas'] / $base) ?>%)</small></td>
        <td class="num"><?= numero($a['falhas']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="caixa">
  <h2>O que cada número quer dizer</h2>
  <ul class="lista-simples">
    <li><strong>Destinatários:</strong> aparelhos inscritos no momento do envio.</li>
    <li><strong>Enviados:</strong> avisos que o serviço do navegador (Google, Apple, Mozilla) aceitou entregar.</li>
    <li><strong>Entregues:</strong> aparelhos que confirmaram ter mostrado o aviso. Celular desligado ou sem internet só confirma quando voltar.</li>
    <li><strong>Abertos:</strong> leitores que tocaram no aviso.</li>
    <li><strong>Falhas:</strong> aparelhos que desinstalaram o aplicativo ou desligaram os avisos (saem da lista) e envios que o serviço recusou.</li>
  </ul>
</section>
