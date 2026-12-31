<?php $nome = config('nome_site'); $contato = trim((string) config('contato_privacidade', '')); ?>
<section class="miolo secao secao--topo texto">
  <h1 class="titulo-pagina">Como usamos seus dados</h1>
  <p>Para ler as edições no acervo digital, a <?= e($nome) ?> pede seu nome e seu WhatsApp. O e-mail é opcional.</p>
  <h2>O que guardamos</h2>
  <ul>
    <li>Nome, WhatsApp e, se você informar, e-mail.</li>
    <li>Quais edições você abriu, em que dia e horário, e quanto tempo ficou em cada página.</li>
    <li>O tipo de aparelho, sistema e navegador usados na leitura.</li>
    <li>As palavras que você pesquisou no acervo.</li>
  </ul>
  <h2>Para que usamos</h2>
  <ul>
    <li>Enviar as edições e avisos do jornal pelo WhatsApp ou por e-mail.</li>
    <li>Saber quais páginas e assuntos são mais lidos, para melhorar o jornal.</li>
  </ul>
  <p>Não vendemos nem repassamos seus dados a outras empresas.</p>
  <h2>Neste aparelho</h2>
  <p>Depois do cadastro, o site grava um cookie para reconhecer você nas próximas visitas, sem pedir os dados de novo. Não usamos cookies de publicidade.</p>
  <h2>Seus direitos</h2>
  <p>Você pode pedir a qualquer momento para ver, corrigir ou apagar seus dados, como garante a Lei Geral de Proteção de Dados (Lei 13.709/2018).
  <?php if ($contato !== ''): ?>Fale com a gente: <strong><?= e($contato) ?></strong>.<?php else: ?>Fale com a redação da <?= e($nome) ?>.<?php endif; ?></p>
</section>
