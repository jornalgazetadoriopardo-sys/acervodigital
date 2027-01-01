<div class="cabeca">
  <h1><?= e($leitor['nome']) ?></h1>
  <a href="<?= e(url('admin/leitores')) ?>">Voltar para a lista</a>
</div>
<p class="contato">
  <a href="https://wa.me/<?= e($leitor['whatsapp']) ?>" target="_blank" rel="noopener"><?= e(whatsapp_legivel($leitor['whatsapp'])) ?></a>
  <?php if ($leitor['email']): ?><span><?= e($leitor['email']) ?></span><?php endif; ?>
  <span>Cadastro em <?= e(momento($leitor['criado_em'])) ?>, vindo de “<?= e($leitor['origem'] ?? 'direto') ?>”</span>
</p>

<?php if (!empty($mensagem)): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>
<?php if ($leitor['bloqueado']): ?><p class="aviso aviso--erro">O acesso deste leitor está suspenso: ele não consegue abrir as edições.</p><?php endif; ?>
<?php if (pode('leitores')): ?>
<form class="acao-leitor" method="post" action="<?= e(url('admin/leitores/' . $leitor['id'] . '/bloquear')) ?>">
  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <button type="submit" class="botao botao--contorno"><?= $leitor['bloqueado'] ? 'Liberar o acesso' : 'Suspender o acesso' ?></button>
</form>
<?php endif; ?>

<dl class="numeros">
  <div><dt>Aberturas de edição</dt><dd><?= numero($resumo['aberturas']) ?></dd><dd class="numeros__nota"><?= numero($resumo['edicoes']) ?> <?= (int) $resumo['edicoes'] === 1 ? 'edição diferente' : 'edições diferentes' ?></dd></div>
  <div><dt>Dias em que voltou</dt><dd><?= numero(max(0, (int) $resumo['dias'] - 1)) ?></dd><dd class="numeros__nota">leu em <?= numero($resumo['dias']) ?> <?= (int) $resumo['dias'] === 1 ? 'dia' : 'dias' ?> no total</dd></div>
  <div><dt>Tempo de leitura</dt><dd><?= e(duracao($resumo['segundos'])) ?></dd><dd class="numeros__nota"><?= e(duracao($resumo['aberturas'] ? $resumo['segundos'] / $resumo['aberturas'] : 0)) ?> por abertura</dd></div>
  <div><dt>Última abertura</dt><dd class="numeros__texto"><?= $resumo['ultima'] ? e(momento($resumo['ultima'])) : 'Nunca abriu' ?></dd></div>
</dl>

<?php if (!$sessoes): ?>
  <p class="caixa">Este leitor se cadastrou, mas ainda não abriu nenhuma edição.</p>
<?php else: ?>
<div class="duas-colunas">
  <section class="caixa">
    <h2>Em que horário abre</h2>
    <?php require __DIR__ . '/_horas.php'; ?>
  </section>
  <section class="caixa">
    <h2>Aparelhos que usa</h2>
    <table class="tabela"><tbody>
      <?php foreach ($aparelhos as $a): ?><tr><td><?= e(aparelho_texto($a)) ?></td><td class="num"><?= numero($a['total']) ?> <?= (int) $a['total'] === 1 ? 'abertura' : 'aberturas' ?></td></tr><?php endforeach; ?>
    </tbody></table>
  </section>
</div>

<section class="caixa">
  <h2>Histórico de leitura</h2>
  <ol class="historico">
    <?php foreach ($sessoes as $s): $maior = max(1, $s['paginas_tempo'] ? max($s['paginas_tempo']) : 1); ?>
    <li>
      <details>
        <summary>
          <span class="historico__quando"><?= e(momento($s['iniciada_em'])) ?></span>
          <span class="historico__edicao">Edição de <?= e(data_curta($s['data_publicacao'])) ?></span>
          <span class="historico__meta"><?= e(aparelho_texto($s)) ?>, veio de “<?= e($s['origem'] ?? 'direto') ?>”</span>
          <span class="historico__tempo"><?= $s['segundos'] ? e(duracao($s['segundos'])) . ' em ' . count($s['paginas_tempo']) . ' de ' . (int) $s['paginas'] . ' páginas' : 'Abriu e não leu' ?></span>
        </summary>
        <?php if ($s['paginas_tempo']): ?>
        <table class="tabela paginas-lidas">
          <thead><tr><th>Página</th><th>Tempo nesta abertura</th></tr></thead>
          <tbody>
          <?php foreach ($s['paginas_tempo'] as $n => $seg): ?>
            <tr><th scope="row"><a href="<?= e(url('edicao/' . $s['slug'], ['p' => $n])) ?>" target="_blank" rel="noopener"><?= $n ?></a></th>
            <td class="paginas-lidas__barra"><span class="barra"><i style="width: <?= round($seg / $maior * 100, 1) ?>%"></i></span><span><?= e(duracao($seg)) ?></span></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php else: ?><p class="apoio">Nenhum tempo de leitura registrado nesta abertura.</p><?php endif; ?>
        <p class="apoio"><a href="<?= e(url('admin/edicoes/' . $s['edicao_id'])) ?>">Ver os números desta edição</a></p>
      </details>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php if (count($sessoes) === 100): ?><p class="apoio">Mostrando as 100 aberturas mais recentes.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($buscas): ?>
<section class="caixa">
  <h2>O que buscou no acervo</h2>
  <table class="tabela">
    <thead><tr><th>Termo</th><th class="num">Páginas achadas</th><th class="num">Quando</th></tr></thead>
    <tbody><?php foreach ($buscas as $b): ?><tr><td><?= e($b['termo']) ?></td><td class="num"><?= numero($b['resultados']) ?></td><td class="num"><?= e(date('d/m/Y H:i', strtotime($b['criado_em']))) ?></td></tr><?php endforeach; ?></tbody>
  </table>
</section>
<?php endif; ?>
