<?php /** Marcações para o site poder ser instalado como aplicativo (tela inicial do celular). */ ?>
<link rel="manifest" crossorigin="use-credentials" href="<?= e(url('manifest.json')) ?>">
<meta name="theme-color" content="#1c2452">
<link rel="icon" href="<?= e(asset('img/icone-192.png')) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(asset('img/icone-180.png')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e(config('nome_app', 'Gazeta')) ?>">
