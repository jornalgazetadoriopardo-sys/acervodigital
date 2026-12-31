<?php
// O instalador (aberto no navegador na primeira visita) cria o config.php sozinho.
// Use este modelo só se preferir criar o arquivo à mão: copie para config.php e preencha.
return [
    'nome_site' => 'Gazeta do Rio Pardo',
    'banco' => ['host' => 'localhost', 'nome' => 'acervo', 'usuario' => 'usuario', 'senha' => 'senha'],
    // Texto longo e aleatório; protege a contagem de leitura contra envios falsos.
    'segredo' => 'troque-por-64-caracteres-aleatorios',
    // true: pede nome e WhatsApp antes de abrir uma edição. false: leitura livre (ainda mede as páginas).
    'exigir_cadastro' => true,
    // E-mail ou telefone que aparece na página de privacidade para pedidos de exclusão de dados.
    'contato_privacidade' => '',
    // Opcional: fixe aqui a subpasta se a detecção automática errar, ex.: '/acervo'.
    // 'caminho_base' => '',
];
