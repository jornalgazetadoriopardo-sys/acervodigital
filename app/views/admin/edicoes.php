<div class="cabeca">
  <h1>Edições</h1>
  <?php if (pode('edicoes')): ?><a class="botao" href="<?= e(url('admin/edicoes/enviar')) ?>">Enviar edições</a><?php endif; ?>
</div>
<?php if ($mensagem): ?><p class="aviso" role="status"><?= e($mensagem) ?></p><?php endif; ?>

<?php if (!empty($semImagem)): ?>
<p class="aviso"><?= count($semImagem) === 1 ? 'Uma edição está' : count($semImagem) . ' edições estão' ?> sem a imagem larga que aparece no link do WhatsApp.
  <button type="button" class="botao botao--contorno" id="refazer-todas">Gerar as imagens que faltam</button>
  <span id="estado-todas" role="status"></span></p>
<?php endif; ?>
<?php if (!empty($todas)): ?>
<details class="caixa manutencao">
  <summary>Atualizar edições já cadastradas</summary>
  <p>O sistema abre o PDF de cada edição, uma por vez, neste navegador. Com muitas edições demora: deixe esta página aberta até terminar.</p>
  <p class="botoes-linha">
    <button type="button" class="botao botao--contorno" id="chamadas-faltam"<?= $semChamadas ? '' : ' disabled' ?>>Preencher as chamadas da capa que faltam (<?= count($semChamadas) ?>)</button>
    <button type="button" class="botao botao--contorno" id="imagens-de-novo">Gerar de novo a imagem do link de todas (<?= count($todas) ?>)</button>
  </p>
  <p class="apoio">A imagem do link é refeita com o <?= quadro_padrao() ? 'enquadramento padrão gravado' : 'alto da capa (nenhum enquadramento padrão foi gravado ainda)' ?>; enquadramentos feitos à mão em cada edição são substituídos. As chamadas já preenchidas não são alteradas.</p>
  <p id="estado-manutencao" role="status"></p>
</details>
<script type="application/json" id="dados-edicao"><?= json_encode([
    'base' => url('admin/edicoes'),
    'parte' => url('admin/envio/parte'),
    'csrf' => $csrf,
    'fontes' => asset('vendor/pdfjs/standard_fonts/'),
    'jornal' => config('nome_site'),
    'quadro' => quadro_padrao(),
    'semImagem' => $semImagem,
    'todas' => $todas,
    'semChamadas' => $semChamadas,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/edicao.js')) ?>"></script>
<?php endif; ?>

<?php if ($anos): ?>
<nav class="filtro-anos" aria-label="Filtrar por ano">
  <a href="<?= e(url('admin/edicoes')) ?>"<?= $ano ? '' : ' aria-current="page"' ?>>Todos os anos</a>
  <?php foreach ($anos as $a): ?>
    <a href="<?= e(url('admin/edicoes', ['ano' => $a['ano']])) ?>"<?= $ano === (int) $a['ano'] ? ' aria-current="page"' : '' ?>><?= (int) $a['ano'] ?> (<?= (int) $a['total'] ?>)</a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (!$edicoes): ?>
  <p class="caixa">Nenhuma edição aqui ainda.</p>
<?php else: ?>
<div class="caixa tabela-rolagem"><table class="tabela">
  <?php $th = fn(string $rotulo, string $chave, string $classe = '') => th_ordenavel($rotulo, $chave, $ordem, COLUNAS_EDICOES, 'admin/edicoes', ['ano' => $ano], $classe); ?>
  <thead><tr>
    <?= $th('Data', 'data') ?><?= $th('Nº', 'numero') ?><?= $th('Título de destaque', 'titulo') ?>
    <?= $th('Páginas', 'paginas', 'num') ?><?= $th('Leitores', 'leitores', 'num') ?><?= $th('Tempo de leitura', 'tempo', 'num') ?>
    <?= $th('Busca', 'busca') ?><?= $th('Situação', 'situacao') ?>
  </tr></thead>
  <tbody>
  <?php foreach ($edicoes as $ed): ?>
    <tr>
      <td><a href="<?= e(url('admin/edicoes/' . $ed['id'])) ?>"><?= e(data_curta($ed['data_publicacao'])) ?></a></td>
      <td><?= e($ed['numero'] ?? '') ?></td>
      <td class="celula-titulo"><?= e($ed['titulo'] ?? '') ?></td>
      <td class="num"><?= (int) $ed['paginas'] ?></td>
      <td class="num"><?= numero($ed['leitores']) ?></td>
      <td class="num"><?= e(duracao((int) $ed['segundos'])) ?></td>
      <td><?= $ed['tem_texto'] ? 'Com texto' : '<span class="etiqueta etiqueta--alerta">Sem texto</span>' ?></td>
      <td><?= $ed['publicada'] ? 'No ar' : '<span class="etiqueta">Oculta</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="apoio">Clique no título de uma coluna para ordenar; clique de novo para inverter.<?php if (!$ano && $totalEdicoes > count($edicoes)): ?> Mostrando <?= count($edicoes) ?> de <?= numero($totalEdicoes) ?> edições: escolha um ano para ver todas as daquele ano.<?php endif; ?></p>
<?php endif; ?>
