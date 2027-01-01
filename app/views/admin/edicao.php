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
    <a class="botao botao--contorno" href="https://wa.me/?text=<?= e(rawurlencode(($ed['titulo'] ? '*' . $ed['titulo'] . "*\n" : '') . config('nome_site') . ', edição de ' . data_extenso($ed['data_publicacao'], false) . "\n" . $linkWhats)) ?>" target="_blank" rel="noopener">Abrir no WhatsApp</a>
  </div>
  <p class="apoio">Use sempre este link: é por ele que o painel sabe que o leitor veio do WhatsApp.</p>

  <h3>Como o link aparece na conversa</h3>
  <div class="previa-zap">
    <?php if ($previa['imagem']): ?><img src="<?= e($previa['imagem']) ?>" alt="Imagem da prévia" width="<?= (int) $previa['largura'] ?>" height="<?= (int) $previa['altura'] ?>"><?php endif; ?>
    <div class="previa-zap__texto">
      <strong><?= e($previa['titulo']) ?></strong>
      <span><?= e($previa['descricao']) ?></span>
      <small><?= e($_SERVER['HTTP_HOST'] ?? '') ?></small>
    </div>
  </div>
  <p class="apoio">O título e a descrição vêm dos campos “Título de destaque” e “Descrição breve”, mais abaixo. O WhatsApp guarda a prévia por um tempo: se você mudar o texto depois de já ter colado o link em alguma conversa, a prévia antiga pode continuar aparecendo.</p>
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

<?php if (pode('avisos')): $jaAvisada = avisos_da_edicao((int) $ed['id']); $inscritos = inscritos_ativos(); ?>
<section class="caixa" id="avisar">
  <h2>Avisar os leitores</h2>
  <div class="previa-aviso">
    <img src="<?= e(asset('img/icone-192.png')) ?>" alt="" width="44" height="44">
    <p><strong><?= e(config('nome_site')) ?></strong><br><?= e(texto_de_edicao_nova($ed)) ?></p>
  </div>
  <?php if ($jaAvisada): ?>
    <p class="aviso">Os leitores já foram avisados desta edição em <?= e(date('d/m/Y H:i', strtotime($jaAvisada[0]['criado_em']))) ?>. <a href="<?= e(url('admin/avisos/' . $jaAvisada[0]['id'])) ?>">Ver os números do aviso</a></p>
  <?php endif; ?>
  <form method="post" action="<?= e(url('admin/avisos')) ?>" data-confirmar="<?= $jaAvisada ? 'Os leitores já foram avisados desta edição. Enviar de novo' : 'Enviar o aviso' ?> para <?= numero($inscritos) ?> aparelho(s)?">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="edicao_id" value="<?= (int) $ed['id'] ?>">
    <button type="submit" class="botao<?= $jaAvisada ? ' botao--contorno' : '' ?>"<?= $inscritos && $ed['publicada'] ? '' : ' disabled' ?>><?= $jaAvisada ? 'Avisar de novo' : 'Avisar os leitores' ?> (<?= numero($inscritos) ?> aparelho<?= $inscritos === 1 ? '' : 's' ?>)</button>
  </form>
  <?php if (!$inscritos): ?><p class="apoio">Ainda não há aparelhos inscritos. O botão libera quando o primeiro leitor ativar os avisos.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if (pode('edicoes')): ?>
<section class="caixa">
  <h2>Dados da edição</h2>
  <form method="post" action="<?= e(url('admin/edicoes/' . $ed['id'])) ?>" class="form-linha">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label class="campo"><span class="campo__nome">Data</span><input type="date" name="data" value="<?= e($ed['data_publicacao']) ?>" required></label>
    <label class="campo"><span class="campo__nome">Número</span><input type="number" name="numero" min="0" value="<?= e($ed['numero'] ?? '') ?>"></label>
    <label class="campo campo--cresce"><span class="campo__nome">Título de destaque <small>a manchete; aparece no link do WhatsApp</small></span><input type="text" name="titulo" maxlength="200" value="<?= e($ed['titulo'] ?? '') ?>"></label>
    <label class="campo campo--inteira"><span class="campo__nome">Descrição breve <small>uma ou duas frases sobre a edição; aparece abaixo do título no link</small></span><textarea name="descricao" maxlength="300" rows="2"><?= e($ed['descricao'] ?? '') ?></textarea></label>
    <label class="campo"><span class="campo__nome">Página da manchete <small>em branco, o título abre a edição na capa</small></span><input type="number" name="pagina_manchete" min="1" max="<?= (int) $ed['paginas'] ?>" value="<?= e((string) ($ed['pagina_manchete'] ?? '')) ?>"></label>
    <label class="campo campo--inteira"><span class="campo__nome">Outras chamadas da capa <small>uma por linha, no formato "Título | página"; aparecem na página inicial com o link para a matéria</small></span><textarea name="chamadas" rows="5"><?= e(implode("\n", array_map(fn($c) => $c['t'] . ($c['p'] ? ' | ' . $c['p'] : ''), chamadas_da_edicao($ed)))) ?></textarea></label>
    <label class="campo campo--caixa"><input type="checkbox" name="publicada" value="1"<?= $ed['publicada'] ? ' checked' : '' ?>><span>Visível no site</span></label>
    <button type="submit" class="botao">Salvar</button>
  </form>
  <p class="apoio"><?= (int) $ed['paginas'] ?> páginas, <?= e(tamanho_legivel((int) $ed['tamanho_bytes'])) ?>. Enviada em <?= e(date('d/m/Y H:i', strtotime($ed['criado_em']))) ?>.</p>
</section>

<section class="caixa">
  <h2>Arquivo e imagens</h2>
  <h3>Capa e imagem do link</h3>
  <p>A imagem larga é a que aparece quando o link é enviado no WhatsApp. Você pode escolher qual trecho da capa entra nela ou deixar o sistema pegar o alto da página.<?= arquivo_previa($ed) ? '' : ' <strong>Esta edição ainda não tem a imagem larga.</strong>' ?> Se o título, a descrição ou o número estiverem em branco, são preenchidos com a leitura da capa. "Ler as chamadas da capa" relê o PDF e troca as chamadas gravadas, sem mexer nas imagens.</p>
  <p class="botoes-linha">
    <button type="button" class="botao botao--contorno" id="abrir-enquadre">Escolher o enquadramento</button>
    <button type="button" class="botao botao--contorno" id="refazer-imagens">Gerar automaticamente</button>
    <button type="button" class="botao botao--contorno" id="ler-chamadas">Ler as chamadas da capa</button>
    <span class="apoio" id="estado-imagens" role="status"></span>
  </p>
  <div class="enquadre" id="enquadre" hidden>
    <p>Arraste o quadro amarelo para o trecho da capa que deve aparecer no link. Use os controles de largura e altura para pegar mais ou menos da página: o trecho escolhido aparece sempre inteiro.</p>
    <div class="enquadre__palco" id="enquadre-palco">
      <canvas id="enquadre-capa"></canvas>
      <div class="enquadre__quadro" id="enquadre-quadro" tabindex="0" role="group" aria-label="Quadro da imagem do link. Use as setas do teclado para mover."></div>
    </div>
    <label class="campo enquadre__tamanho"><span class="campo__nome">Largura do quadro</span><input type="range" id="enquadre-tamanho" min="20" max="100" value="100"></label>
    <label class="campo enquadre__tamanho"><span class="campo__nome">Altura do quadro <small>se o trecho ficar mais alto que a imagem do link, ele aparece inteiro, com faixas brancas nas laterais</small></span><input type="range" id="enquadre-altura" min="8" max="100" value="30"></label>
    <label class="opcao enquadre__padrao"><input type="checkbox" id="enquadre-padrao"> Usar este enquadramento como padrão no corte automático das próximas edições</label>
    <p class="botoes-linha">
      <button type="button" class="botao" id="enquadre-salvar">Salvar este enquadramento</button>
      <button type="button" class="botao botao--contorno" id="enquadre-cancelar">Cancelar</button>
    </p>
  </div>

  <h3>Trocar o arquivo PDF</h3>
  <p>Use quando a edição foi enviada com o arquivo errado ou saiu uma versão corrigida. O link, a data, o título e o histórico de leitura continuam os mesmos; o texto da busca e as imagens são refeitos com o arquivo novo.</p>
  <form id="trocar-pdf" class="form-linha">
    <label class="campo campo--cresce"><span class="campo__nome">Arquivo PDF novo</span><input type="file" id="novo-pdf" accept="application/pdf,.pdf" required></label>
    <button type="submit" class="botao botao--contorno">Trocar o PDF</button>
  </form>
  <p class="apoio" id="estado-troca" role="status"></p>
</section>

<section class="caixa caixa--perigo">
  <h2>Excluir esta edição</h2>
  <p>Apaga o PDF, o texto da busca e todo o histórico de leitura desta edição. Não dá para desfazer.</p>
  <form method="post" action="<?= e(url('admin/edicoes/' . $ed['id'] . '/excluir')) ?>" data-confirmar="Excluir a edição de <?= e(data_curta($ed['data_publicacao'])) ?> e todo o histórico de leitura dela?">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button type="submit" class="botao botao--perigo">Excluir edição</button>
  </form>
</section>
<script type="application/json" id="dados-edicao"><?= json_encode([
    'base' => url('admin/edicoes'),
    'parte' => url('admin/envio/parte'),
    'csrf' => $csrf,
    'fontes' => asset('vendor/pdfjs/standard_fonts/'),
    'jornal' => config('nome_site'),
    'quadro' => quadro_padrao(),
    'id' => (int) $ed['id'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/edicao.js')) ?>"></script>
<?php endif; ?>
<script>
document.getElementById('copiar-link').addEventListener('click', async (ev) => {
  const campo = document.getElementById('link-whats');
  try { await navigator.clipboard.writeText(campo.value); } catch { campo.select(); document.execCommand('copy'); }
  ev.target.textContent = 'Link copiado';
  setTimeout(() => { ev.target.textContent = 'Copiar link'; }, 2500);
});
</script>
