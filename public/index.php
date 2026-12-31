<?php
declare(strict_types=1);

// Com o servidor embutido do PHP (desenvolvimento), arquivos estáticos são entregues direto.
if (PHP_SAPI === 'cli-server') {
    $arquivo = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($arquivo)) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    despachar();
} catch (Throwable $erro) {
    error_log('Acervo: ' . $erro->getMessage() . ' em ' . $erro->getFile() . ':' . $erro->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Erro</title><p style="font-family:sans-serif;padding:2rem">O acervo está com um problema temporário. Tente de novo em alguns minutos.</p>';
}
