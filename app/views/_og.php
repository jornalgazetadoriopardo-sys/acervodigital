<?php /** Dados da prévia do link. Espera $og (titulo, descricao, imagem, largura, altura, url). */ ?>
<meta property="og:type" content="article">
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="<?= e(config('nome_site')) ?>">
<meta property="og:url" content="<?= e($og['url']) ?>">
<meta property="og:title" content="<?= e($og['titulo']) ?>">
<meta property="og:description" content="<?= e($og['descricao']) ?>">
<meta name="twitter:title" content="<?= e($og['titulo']) ?>">
<meta name="twitter:description" content="<?= e($og['descricao']) ?>">
<?php if ($og['imagem']): ?>
<meta property="og:image" content="<?= e($og['imagem']) ?>">
<meta property="og:image:type" content="image/jpeg">
<?php if ($og['largura']): ?>
<meta property="og:image:width" content="<?= (int) $og['largura'] ?>">
<meta property="og:image:height" content="<?= (int) $og['altura'] ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= e($og['imagem']) ?>">
<?php endif; ?>
