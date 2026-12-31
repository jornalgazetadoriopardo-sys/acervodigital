<div class="cabeca">
  <h1>Edição de <?= e(data_extenso($ed['data_publicacao'], false)) ?></h1>
  <a href="<?= e(url('admin/edicoes')) ?>">Voltar para a lista</a>
</div>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>
<?php if (!$ed['tem_texto']): ?><p class="aviso aviso--erro">Este PDF não tem texto legível (parece digitalizado como imagem). Ele pode ser lido normalmente, mas não aparece na busca.</p><?php endif; ?>

<section class="caixa compartilhar">
  <h2>Link para enviar no WhatsApp</h2>
  <div class="compartilhar__linha">
    <input type="text" id="link-whats" value="<?= e($linkWhats) ?>" readonly aria-label="Link da edição">
    <button type="button" class="botao" id="copiar-link">Copiar link</button>
    <a class="botao botao--contorno" href="https://wa.me/?text=<?= e(rawurlencode(config('nome_site') . ', edição de ' . data_extenso($ed['data_publicacao'], false) . ': ' . $linkWhats)) ?>" target="_blank" rel="noopener">Abrir no WhatsApp</a>
  </div>
  <p class="apoio">Use sempre este link: é por ele que o painel sabe que o leitor veio do WhatsApp. A capa aparece na prévia da mensagem.</p>
</section>

<dl class="numeros">
  <div><dt>Leitores</dt><dd><?= numero($resumo['leitores']) ?></dd></div>
  <div><dt>Aberturas</dt><dd><?= numero($resumo['aberturas']) ?></dd><dd class="numeros__nota"><?= numero($resumo['no_celular']) ?> pelo celular</dd></div>
  <div><dt>Tempo total de leitura</dt><dd><?= e(duracao($resumo['segundos'])) ?></dd></div>
  <div><dt>Tempo por leitor</dt><dd><?= e(duracao($resumo['leitores'] ? $resumo['segundos'] / $resumo['leitores'] : 0)) ?></dd></div>
</dl>

<section class="caixa">
  <h2>Tempo de leitura por página</h2>
  <?php if (!$resumo['segundos']): ?>
    <p class="apoio">Ninguém leu esta edição ainda. Os números aparecem aqui conforme os leitores abrem o link.</p>
  <?php endif; ?>
  <div class="tabela-rolagem"><table class="tabela paginas-lidas">
    <thead><tr><th>Página</th><th>Começa com</th><th class="num">Leitores</th><th class="num">Média por leitor</th><th>Tempo total</th></tr></thead>
    <tbody>
    <?php foreach ($paginas as $n => $p): ?>
      <tr>
        <th scope="row"><a href="<?= e(url('edicao/' . $ed['slug'], ['p' => $n])) ?>" target="_blank" rel="noopener"><?= $n ?></a></th>
        <td class="paginas-lidas__trecho"><?= e($p['trecho']) ?></td>
        <td class="num"><?= numero($p['leitores']) ?></td>
        <td class="num"><?= e(duracao($p['media'])) ?></td>
        <td class="paginas-lidas__barra"><span class="barra"><i style="width: <?= round($p['segundos'] / $maior * 100, 1) ?>%"></i></span><span><?= e(duracao($p['segundos'])) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="apoio">Conta como leitor da página quem ficou pelo menos 3 segundos nela. O tempo só corre com a aba visível e o leitor ativo.</p>
</section>

<?php if ($quemLeu): ?>
<section class="caixa">
  <h2>Quem abriu esta edição</h2>
  <div class="tabela-rolagem"><table class="tabela">
    <thead><tr><th>Leitor</th><th>Abriu em</th><th>Aparelho</th><th>Veio de</th><th class="num">Páginas lidas</th><th class="num">Tempo</th></tr></thead>
    <tbody>
    <?php foreach ($quemLeu as $s): ?>
      <tr>
        <td><?php if ($s['leitor_id']): ?><a href="<?= e(url('admin/leitores/' . $s['leitor_id'])) ?>"><?= e($s['nome']) ?></a><?php else: ?>Sem cadastro<?php endif; ?></td>
        <td><?= e(momento($s['iniciada_em'])) ?></td>
        <td><?= e(aparelho_texto($s)) ?></td>
        <td><?= e($s['origem'] ?? 'direto') ?></td>
        <td class="num"><?= (int) $s['paginas_lidas'] ?> de <?= (int) $ed['paginas'] ?></td>
        <td class="num"><?= e(duracao((int) $s['segundos'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (count($quemLeu) === 200): ?><p class="apoio">Mostrando as 200 aberturas mais recentes.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($origens): ?>
<section class="caixa">
  <h2>De onde vieram as aberturas</h2>
  <table class="tabela"><tbody>
    <?php foreach ($origens as $o): ?><tr><td><?= e($o['origem']) ?></td><td class="num"><?= numero($o['total']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>

<section class="caixa">
  <h2>Dados da edição</h2>
  <form method="post" action="<?= e(url('admin/edicoes/' . $ed['id'])) ?>" class="form-linha">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Data</span><input type="date" name="data" value="<?= e($ed['data_publicacao']) ?>" required></label>
    <label class="campo"><span class="campo__nome">Número</span><input type="number" name="numero" min="0" value="<?= e($ed['numero'] ?? '') ?>"></label>
    <label class="campo campo--cresce"><span class="campo__nome">Chamada de capa <small>opcional</small></span><input type="text" name="titulo" maxlength="200" value="<?= e($ed['titulo'] ?? '') ?>"></label>
    <label class="campo campo--caixa"><input type="checkbox" name="publicada" value="1"<?= $ed['publicada'] ? ' checked' : '' ?>><span>Visível no site</span></label>
    <button type="submit" class="botao">Salvar</button>
  </form>
  <p class="apoio"><?= (int) $ed['paginas'] ?> páginas, <?= e(tamanho_legivel((int) $ed['tamanho_bytes'])) ?>. Enviada em <?= e(date('d/m/Y H:i', strtotime($ed['criado_em']))) ?>.</p>
</section>

<section class="caixa caixa--perigo">
  <h2>Excluir esta edição</h2>
  <p>Apaga o PDF, o texto da busca e todo o histórico de leitura desta edição. Não dá para desfazer.</p>
  <form method="post" action="<?= e(url('admin/edicoes/' . $ed['id'] . '/excluir')) ?>" data-confirmar="Excluir a edição de <?= e(data_curta($ed['data_publicacao'])) ?> e todo o histórico de leitura dela?">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button type="submit" class="botao botao--perigo">Excluir edição</button>
  </form>
</section>
<script>
document.getElementById('copiar-link').addEventListener('click', async (ev) => {
  const campo = document.getElementById('link-whats');
  try { await navigator.clipboard.writeText(campo.value); } catch { campo.select(); document.execCommand('copy'); }
  ev.target.textContent = 'Link copiado';
  setTimeout(() => { ev.target.textContent = 'Copiar link'; }, 2500);
});
</script>
