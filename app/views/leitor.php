<?php
$nomeSite = config('nome_site');
$dataTexto = data_extenso($ed['data_publicacao'], false);
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e("Edição de $dataTexto | $nomeSite") ?></title>
<meta name="robots" content="noindex">
<?php $og = previa_da_edicao($ed); require __DIR__ . '/_og.php'; ?>
<?php require __DIR__ . '/_app.php'; ?>
<link rel="stylesheet" href="<?= e(asset('css/acervo.css')) ?>">
</head>
<body class="leitor">
<header class="leitor__barra">
  <a class="leitor__voltar" href="<?= e(url('/')) ?>" aria-label="Voltar ao acervo">
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <span>Acervo</span>
  </a>
  <p class="leitor__titulo"><?= e(ucfirst($dataTexto)) ?></p>
  <div class="leitor__controles">
    <label class="leitor__pagina">
      <span class="so-leitor">Ir para a página</span>
      <select id="ir-pagina" disabled><option>1</option></select>
      <span aria-hidden="true">de <?= (int) $ed['paginas'] ?></span>
    </label>
    <button type="button" id="zoom-menos" aria-label="Diminuir" disabled>−</button>
    <button type="button" id="zoom-mais" aria-label="Aumentar">+</button>
    <button type="button" id="rolar" class="leitor__ouvir" aria-label="Rolagem automática" aria-pressed="false">
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 4v14m0 0l-5-5m5 5l5-5M6 21h12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>Rolar</span>
    </button>
    <button type="button" id="ouvir" class="leitor__ouvir" aria-label="Ouvir" aria-pressed="false" hidden>
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M16.5 8.5a5 5 0 010 7M19 6a8.5 8.5 0 010 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      <span>Ouvir</span>
    </button>
    <button type="button" id="abrir-dicas" aria-label="Dicas de uso">?</button>
    <button type="button" id="compartilhar" class="leitor__compartilhar" aria-label="Compartilhar">
      <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4l4 4M5 13v6h14v-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>Compartilhar</span>
    </button>
  </div>
</header>

<?php if ($busca !== ''): ?>
  <p class="leitor__aviso" id="aviso-busca">Sua busca por “<?= e($busca) ?>” aparece nesta página. <a href="<?= e(url('busca', ['q' => $busca])) ?>">Voltar aos resultados</a></p>
<?php endif; ?>

<main class="leitor__rolo" id="rolo">
  <p class="leitor__estado" id="estado" role="status">Abrindo a edição…</p>
  <div class="leitor__paginas" id="paginas"></div>
</main>

<nav class="passador" id="passador" aria-label="Passar as páginas" hidden>
  <button type="button" id="pagina-anterior" aria-label="Página anterior">
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
  </button>
  <span id="passador-texto" aria-live="polite">Página 1 de <?= (int) $ed['paginas'] ?></span>
  <button type="button" id="pagina-seguinte" aria-label="Próxima página">
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
  </button>
</nav>

<div class="narrador" id="narrador" role="region" aria-label="Narração" hidden>
  <p class="narrador__dica">Lendo em voz alta. Toque em outro texto para ouvir a partir dele.</p>
  <div class="narrador__botoes">
    <button type="button" id="narrador-pausa">Pausar</button>
    <button type="button" id="narrador-ritmo">Velocidade 1×</button>
    <button type="button" id="narrador-parar">Parar</button>
  </div>
</div>

<div class="narrador" id="rolagem" role="region" aria-label="Rolagem automática" hidden>
  <p class="narrador__dica">Rolagem automática. Segure a página para esperar; solte para continuar.</p>
  <div class="narrador__botoes">
    <button type="button" id="rolagem-pausa">Pausar</button>
    <span class="narrador__ritmo">
      <button type="button" id="rolagem-menos" aria-label="Mais devagar">−</button>
      <span id="rolagem-ritmo" aria-live="polite">Velocidade 3</span>
      <button type="button" id="rolagem-mais" aria-label="Mais rápido">+</button>
    </span>
    <button type="button" id="rolagem-parar">Parar</button>
  </div>
</div>

<dialog class="dicas" id="dicas" aria-labelledby="dicas-titulo">
  <h2 id="dicas-titulo">Como ler a edição</h2>
  <ul class="dicas__lista">
    <li><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M9 11V5a1.5 1.5 0 013 0v5m0-1.5a1.5 1.5 0 013 0V11m0-.5a1.5 1.5 0 013 0V15a6 6 0 01-6 6h-1a6 6 0 01-5-2.7L5 14a1.5 1.5 0 012.5-1.6L9 14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>Toque duas vezes num texto</strong> para aproximar a coluna. Toque duas vezes de novo para voltar à página inteira.</p></li>
    <li><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 4v14m0 0l-5-5m5 5l5-5M6 21h12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>Rolagem automática:</strong> a página desce sozinha, com pausa e ajuste de velocidade.</p></li>
    <li id="dica-ouvir"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4zM16.5 8.5a5 5 0 010 7M19 6a8.5 8.5 0 010 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>Ouvir:</strong> o aparelho lê o texto em voz alta. Toque em outro trecho para ouvir a partir dele.</p></li>
    <li><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 18v2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>QR codes viram botão:</strong> quando a página tem um código com link, toque no botão sobre ele para abrir.</p></li>
    <li><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M5 5h14v14H5zM9 9h6M9 13h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>Passar as páginas</strong> pelas setas no pé da tela, ou escolher o número no alto. Os botões <strong>+</strong> e <strong>−</strong> mudam o zoom.</p></li>
    <li><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4l4 4M5 13v6h14v-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><p><strong>Compartilhar</strong> envia o link desta edição para quem você quiser.</p></li>
  </ul>
  <form method="dialog"><button type="submit" class="botao botao--largo">Entendi</button></form>
  <?php require __DIR__ . '/_convite.php'; ?>
  <p class="dicas__rodape">Para rever estas dicas, toque no <strong>?</strong> no alto da tela.</p>
</dialog>

<p class="leitor__toast" id="toast" role="status" hidden></p>
<script type="application/json" id="dados-leitor"><?= json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(asset('js/leitor.js')) ?>"></script>
</body>
</html>
