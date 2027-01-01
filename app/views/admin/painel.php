<?php $maxDia = max(1, max($cadastros)); ?>
<h1>Resumo</h1>

<?php if (!$resumo['edicoes']): ?>
  <div class="caixa">
    <h2>Comece enviando as edições</h2>
    <p>O acervo ainda está vazio. Você pode enviar vários PDFs de uma vez, inclusive as edições antigas.</p>
    <?php if (pode('edicoes')): ?><p><a class="botao" href="<?= e(url('admin/edicoes/enviar')) ?>">Enviar edições</a></p><?php endif; ?>
  </div>
<?php endif; ?>

<dl class="numeros">
  <div><dt>Leitores cadastrados</dt><dd><?= numero($resumo['leitores']) ?></dd><dd class="numeros__nota"><?= numero($resumo['leitores7']) ?> nos últimos 7 dias</dd></div>
  <div><dt>Aberturas de edição em 30 dias</dt><dd><?= numero($resumo['aberturas30']) ?></dd></div>
  <div><dt>Tempo de leitura em 30 dias</dt><dd><?= e(duracao($resumo['tempo30'])) ?></dd></div>
  <div><dt>Edições no acervo</dt><dd><?= numero($resumo['edicoes']) ?></dd></div>
</dl>

<section class="caixa">
  <h2>Novos cadastros por dia, últimos 30 dias</h2>
  <div class="colunas" role="img" aria-label="Cadastros por dia nos últimos 30 dias. Total: <?= array_sum($cadastros) ?>.">
    <?php foreach ($cadastros as $dia => $n): ?>
      <span class="colunas__item" title="<?= e(date('d/m', strtotime($dia)) . ': ' . $n) ?>"><i style="height: <?= round($n / $maxDia * 100) ?>%"></i></span>
    <?php endforeach; ?>
  </div>
  <p class="colunas__eixo"><span><?= e(date('d/m', strtotime(array_key_first($cadastros)))) ?></span><span>maior dia: <?= $maxDia === 1 && !array_sum($cadastros) ? 0 : $maxDia ?></span><span>hoje</span></p>
</section>

<section class="caixa">
  <h2>Edições mais lidas em 30 dias</h2>
  <?php if (!$maisLidas): ?><p class="apoio">Ainda não há leituras registradas. Compartilhe o link de uma edição para começar a medir.</p><?php else: ?>
  <div class="tabela-rolagem"><table class="tabela">
    <thead><tr><th>Edição</th><th class="num">Leitores</th><th class="num">Aberturas</th><th class="num">Tempo total</th><th class="num">Tempo por leitor</th></tr></thead>
    <tbody>
    <?php foreach ($maisLidas as $m): ?>
      <tr>
        <td><a href="<?= e(url('admin/edicoes/' . $m['id'])) ?>"><?= e(data_curta($m['data_publicacao'])) ?></a></td>
        <td class="num"><?= numero($m['leitores']) ?></td>
        <td class="num"><?= numero($m['aberturas']) ?></td>
        <td class="num"><?= e(duracao((int) $m['segundos'])) ?></td>
        <td class="num"><?= e(duracao($m['leitores'] ? $m['segundos'] / $m['leitores'] : 0)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<div class="duas-colunas">
  <section class="caixa">
    <h2>De onde vieram as aberturas</h2>
    <?php if (!$origens): ?><p class="apoio">Sem dados ainda.</p><?php else: ?>
    <table class="tabela"><tbody>
      <?php foreach ($origens as $o): ?><tr><td><?= e($o['origem']) ?></td><td class="num"><?= numero($o['total']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <p class="apoio">“whatsapp” é o link que o painel gera para você enviar. “compartilhado” é quando um leitor repassa a edição.</p>
    <?php endif; ?>
  </section>
  <section class="caixa">
    <h2>O que os leitores buscaram</h2>
    <?php if (!$buscas): ?><p class="apoio">Nenhuma busca nos últimos 30 dias.</p><?php else: ?>
    <table class="tabela">
      <thead><tr><th>Termo</th><th class="num">Buscas</th><th class="num">Páginas achadas</th></tr></thead>
      <tbody>
      <?php foreach ($buscas as $b): ?><tr><td><?= e($b['termo']) ?></td><td class="num"><?= numero($b['total']) ?></td><td class="num"><?= numero($b['resultados']) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>

<div class="duas-colunas">
  <section class="caixa">
    <h2>Em que horário as edições são abertas, 30 dias</h2>
    <?php require __DIR__ . '/_horas.php'; ?>
  </section>
  <section class="caixa">
    <h2>Aparelhos, 30 dias</h2>
    <?php if (!$aparelhos): ?><p class="apoio">Sem dados ainda.</p><?php else: ?>
    <table class="tabela"><tbody>
      <?php foreach ($aparelhos as $a): ?><tr><td><?= e($a['nome']) ?></td><td class="num"><?= numero($a['total']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </section>
</div>

<section class="caixa">
  <h2>Cadastros mais recentes</h2>
  <?php if (!$novos): ?><p class="apoio">Ninguém se cadastrou ainda.</p><?php else: ?>
  <table class="tabela"><tbody>
    <?php foreach ($novos as $l): ?>
      <tr><td><a href="<?= e(url('admin/leitores/' . $l['id'])) ?>"><?= e($l['nome']) ?></a></td><td><?= e(whatsapp_legivel($l['whatsapp'])) ?></td><td class="num"><?= e(date('d/m H:i', strtotime($l['criado_em']))) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <p><a href="<?= e(url('admin/leitores')) ?>">Ver todos os leitores</a></p>
  <?php endif; ?>
</section>
