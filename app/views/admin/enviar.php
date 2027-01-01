<div class="cabeca">
  <h1>Enviar edições</h1>
  <a href="<?= e(url('admin/edicoes')) ?>">Voltar para a lista</a>
</div>

<section class="caixa">
  <p>Escolha um ou vários PDFs. O sistema lê a capa de cada um e sugere a manchete, o subtítulo, a data e o número da edição. Confira e corrija o que for preciso antes de publicar.</p>
  <div class="soltar" id="soltar">
    <input type="file" id="arquivos" accept="application/pdf,.pdf" multiple>
    <label for="arquivos" class="botao">Escolher PDFs</label>
    <span>ou arraste os arquivos para cá</span>
  </div>
  <label class="campo campo--caixa">
    <input type="checkbox" id="permitir-repetida">
    <span>Permitir mais de uma edição na mesma data (cadernos especiais, por exemplo)</span>
  </label>
</section>

<section class="caixa" id="fila-caixa" hidden>
  <div class="cabeca">
    <h2 id="fila-titulo">Arquivos</h2>
    <button type="button" class="botao" id="publicar">Publicar todas</button>
  </div>
  <p class="apoio" id="fila-resumo" role="status"></p>
  <div class="tabela-rolagem"><table class="tabela fila">
    <thead><tr><th>Arquivo</th><th>Data da edição</th><th>Nº</th><th>Título de destaque <small>opcional</small></th><th>Descrição breve <small>opcional</small></th><th>Situação</th><th></th></tr></thead>
    <tbody id="fila"></tbody>
  </table></div>
  <p class="apoio">Mantenha esta aba aberta até terminar. O texto de cada página é lido aqui no navegador para alimentar a busca; PDFs feitos de imagens digitalizadas entram no acervo, mas não aparecem na busca.</p>
</section>

<script type="application/json" id="dados-envio"><?= json_encode([
    'parte' => url('admin/envio/parte'),
    'concluir' => url('admin/envio/concluir'),
    'csrf' => $csrf,
    'podeAvisar' => pode('avisos'),
    'fontes' => url('assets/vendor/pdfjs/standard_fonts/'),
    'jornal' => config('nome_site'),
    'quadro' => quadro_padrao(),
], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/envio.js')) ?>"></script>
