<?php
declare(strict_types=1);

const COOKIE_LEITOR = 'acervo_leitor';

// ---------- Leitor identificado ----------

function leitor_atual(): ?array
{
    static $leitor = false;
    if ($leitor !== false) {
        return $leitor;
    }
    $token = $_COOKIE[COOKIE_LEITOR] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) {
        return $leitor = null;
    }
    return $leitor = linha(
        'SELECT l.* FROM leitor_dispositivos d JOIN leitores l ON l.id = d.leitor_id WHERE d.token_hash = ?',
        [hash('sha256', $token)]
    );
}

function lembrar_leitor(int $leitorId): void
{
    $token = bin2hex(random_bytes(24));
    q('INSERT INTO leitor_dispositivos (token_hash, leitor_id, criado_em) VALUES (?, ?, ?)', [hash('sha256', $token), $leitorId, agora()]);
    setcookie(COOKIE_LEITOR, $token, [
        'expires' => time() + 400 * 86400,
        'path' => caminho_base() === '' ? '/' : caminho_base() . '/',
        'secure' => https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function chave_sessao(int $sessaoId): string
{
    return substr(hash_hmac('sha256', 'leitura:' . $sessaoId, (string) config('segredo')), 0, 32);
}

function edicao_por_slug(string $slug): ?array
{
    return linha('SELECT * FROM edicoes WHERE slug = ? AND publicada = 1', [$slug]);
}

function anos_do_acervo(): array
{
    return q('SELECT YEAR(data_publicacao) AS ano, COUNT(*) AS total FROM edicoes WHERE publicada = 1 GROUP BY ano ORDER BY ano DESC')->fetchAll();
}

// ---------- Páginas ----------

function pub_inicio(): void
{
    $recentes = q('SELECT * FROM edicoes WHERE publicada = 1 ORDER BY data_publicacao DESC, id DESC LIMIT 13')->fetchAll();
    view('inicio', [
        'tituloPagina' => null,
        'destaque' => $recentes[0] ?? null,
        'recentes' => array_slice($recentes, 1),
        'anos' => anos_do_acervo(),
        // Calendário: todas as datas com edição (a mais antiga de cada dia, como no atalho por data).
        'datas' => array_column(q('SELECT data_publicacao, MIN(slug) AS slug FROM edicoes WHERE publicada = 1 GROUP BY data_publicacao')->fetchAll(), 'slug', 'data_publicacao'),
        'semBuscaNoTopo' => true,
    ]);
}

function pub_ano(string $ano): void
{
    $edicoes = q(
        'SELECT * FROM edicoes WHERE publicada = 1 AND data_publicacao BETWEEN ? AND ? ORDER BY data_publicacao DESC, id DESC',
        ["$ano-01-01", "$ano-12-31"]
    )->fetchAll();
    $anos = anos_do_acervo();
    if (!$edicoes && !in_array((int) $ano, array_map('intval', array_column($anos, 'ano')), true)) {
        nao_encontrado();
    }
    $porMes = [];
    foreach ($edicoes as $ed) {
        $porMes[(int) substr($ed['data_publicacao'], 5, 2)][] = $ed;
    }
    view('ano', [
        'tituloPagina' => "Edições de $ano",
        'ano' => (int) $ano,
        'porMes' => $porMes,
        'anos' => $anos,
        'aviso' => isset($_GET['sem']) && data_valida((string) $_GET['sem']) ? (string) $_GET['sem'] : null,
    ]);
}

/** "Ir para uma data": abre a edição do dia ou mostra o mês correspondente. */
function pub_ir_data(): void
{
    $data = (string) ($_GET['data'] ?? '');
    if (!data_valida($data)) {
        redirecionar(url('/'));
    }
    $ed = linha('SELECT slug FROM edicoes WHERE publicada = 1 AND data_publicacao = ? ORDER BY id LIMIT 1', [$data]);
    if ($ed) {
        redirecionar(url('edicao/' . $ed['slug']));
    }
    redirecionar(url('acervo/' . substr($data, 0, 4), ['sem' => $data]) . '#mes-' . (int) substr($data, 5, 2));
}

function pub_edicao(string $slug): void
{
    $ed = edicao_por_slug($slug) ?? nao_encontrado();
    $leitor = leitor_atual();
    $origem = origem_limpa($_GET['o'] ?? null);

    if ($leitor && !empty($leitor['bloqueado'])) {
        http_response_code(403);
        view('erro', ['titulo' => 'Seu acesso está suspenso', 'mensagem' => 'Fale com a redação para voltar a ler as edições.']);
        return;
    }
    if (config('exigir_cadastro', true) && !$leitor) {
        view('cadastro', [
            'tituloPagina' => 'Edição de ' . data_extenso($ed['data_publicacao'], false),
            'ed' => $ed,
            'erros' => [],
            'valores' => [],
            'voltar' => $_SERVER['REQUEST_URI'] ?? url('edicao/' . $slug),
            'origem' => $origem,
        ]);
        return;
    }

    $ap = aparelho((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    q(
        'INSERT INTO sessoes_leitura (leitor_id, edicao_id, origem, celular, dispositivo, sistema, navegador, iniciada_em, ultima_atividade_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$leitor['id'] ?? null, $ed['id'], $origem ?? 'direto', (int) ($ap['dispositivo'] !== 'Computador'), $ap['dispositivo'], $ap['sistema'], $ap['navegador'], agora(), agora()]
    );
    $sessaoId = (int) db()->lastInsertId();
    if ($leitor) {
        q('UPDATE leitores SET ultimo_acesso_em = ? WHERE id = ?', [agora(), $leitor['id']]);
    }

    view('leitor', [
        'ed' => $ed,
        'dados' => [
            'pdf' => url("edicao/$slug/pdf"),
            'api' => url('api/leitura'),
            'sessao' => $sessaoId,
            'chave' => chave_sessao($sessaoId),
            'paginas' => (int) $ed['paginas'],
            'paginaInicial' => max(1, (int) ($_GET['p'] ?? 1)),
            'compartilhar' => url_completa("edicao/$slug", ['o' => 'compartilhado']),
            'titulo' => config('nome_site') . ' — ' . data_extenso($ed['data_publicacao'], false),
            'fontes' => url('assets/vendor/pdfjs/standard_fonts/'),
        ],
        'busca' => trim((string) ($_GET['q'] ?? '')),
    ], null);
}

function pub_pdf(string $slug): void
{
    $ed = edicao_por_slug($slug) ?? nao_encontrado();
    if ((config('exigir_cadastro', true) && !leitor_atual()) || !empty(leitor_atual()['bloqueado'])) {
        http_response_code(403);
        exit('Cadastre-se para ler esta edição.');
    }
    enviar_arquivo(ARMAZENAMENTO . '/pdfs/' . $ed['arquivo'], 'application/pdf');
}

function pub_capa(string $slug): void
{
    $ed = edicao_por_slug($slug) ?? nao_encontrado();
    if (!$ed['capa']) {
        nao_encontrado();
    }
    enviar_arquivo(ARMAZENAMENTO . '/capas/' . $ed['capa'], 'image/jpeg', 'public, max-age=2592000');
}

/** Nome do arquivo da imagem de prévia (recorte do alto da capa, feito no envio). */
function arquivo_previa(array $ed): ?string
{
    if (!$ed['capa']) {
        return null;
    }
    $nome = preg_replace('/\.jpg$/', '-previa.jpg', $ed['capa']);
    return is_file(ARMAZENAMENTO . '/capas/' . $nome) ? $nome : null;
}

/** Imagem que aparece na prévia do link (WhatsApp e redes). Aberta a todos, como a capa. */
function pub_previa(string $slug): void
{
    $ed = edicao_por_slug($slug) ?? nao_encontrado();
    $arquivo = arquivo_previa($ed) ?? $ed['capa'] ?? nao_encontrado();
    enviar_arquivo(ARMAZENAMENTO . '/capas/' . $arquivo, 'image/jpeg', 'public, max-age=2592000');
}

/** Título, descrição e imagem da prévia do link de uma edição. */
function previa_da_edicao(array $ed): array
{
    $data = data_extenso($ed['data_publicacao']);
    $previa = arquivo_previa($ed);
    $dim = [null, null];
    if ($previa) {
        $dim = [1200, 630];
    } elseif ($ed['capa'] && ($info = @getimagesize(ARMAZENAMENTO . '/capas/' . $ed['capa']))) {
        $dim = [$info[0], $info[1]];
    }
    return [
        'titulo' => $ed['titulo'] ?: config('nome_site') . ': edição de ' . data_extenso($ed['data_publicacao'], false),
        'descricao' => $ed['descricao'] ?: ($ed['titulo'] ? config('nome_site') . ', edição de ' . $data . '. Toque para ler.' : 'Edição de ' . $data . '. Toque para ler o jornal completo.'),
        'imagem' => $ed['capa'] ? url_completa('previa/' . $ed['slug'] . '.jpg') . '?v=' . substr(md5($ed['capa'] . ($previa ?? '')), 0, 6) : null,
        'largura' => $dim[0],
        'altura' => $dim[1],
        'url' => url_completa('edicao/' . $ed['slug']),
    ];
}

function pub_cadastro(): void
{
    $slug = (string) ($_POST['edicao'] ?? '');
    $ed = $slug !== '' ? edicao_por_slug($slug) : null;
    $voltar = (string) ($_POST['voltar'] ?? '');
    if (!preg_match('#^/(?!/)[^\\\\\r\n]*$#', $voltar)) {
        $voltar = $ed ? url('edicao/' . $ed['slug']) : url('/');
    }

    $nome = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['nome'] ?? '')));
    $whats = normalizar_whatsapp((string) ($_POST['whatsapp'] ?? ''));
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $origem = origem_limpa($_POST['origem'] ?? null);

    $erros = [];
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
        $erros['nome'] = 'Escreva seu nome.';
    }
    if ($whats === null) {
        $erros['whatsapp'] = 'Escreva o número com DDD, por exemplo (19) 99999-9999.';
    }
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160)) {
        $erros['email'] = 'Confira o e-mail ou deixe o campo em branco.';
    }
    if (empty($_POST['aceite'])) {
        $erros['aceite'] = 'Marque a caixa para autorizar o uso dos seus dados.';
    }
    // Campo invisível: pessoas deixam vazio, robôs costumam preencher.
    $robo = trim((string) ($_POST['site'] ?? '')) !== '';

    if ($erros || $robo) {
        http_response_code(422);
        view('cadastro', [
            'tituloPagina' => 'Cadastro',
            'ed' => $ed,
            'erros' => $erros ?: ['geral' => 'Não foi possível concluir o cadastro. Tente de novo.'],
            'valores' => ['nome' => $nome, 'whatsapp' => (string) ($_POST['whatsapp'] ?? ''), 'email' => $email],
            'voltar' => $voltar,
            'origem' => $origem,
        ]);
        return;
    }

    $existente = linha('SELECT id FROM leitores WHERE whatsapp = ?', [$whats]);
    if ($existente) {
        $id = (int) $existente['id'];
        q('UPDATE leitores SET nome = ?, email = COALESCE(?, email), ultimo_acesso_em = ? WHERE id = ?', [$nome, $email ?: null, agora(), $id]);
    } else {
        q(
            'INSERT INTO leitores (nome, whatsapp, email, origem, consentiu_em, criado_em, ultimo_acesso_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$nome, $whats, $email ?: null, $origem ?? 'direto', agora(), agora(), agora()]
        );
        $id = (int) db()->lastInsertId();
    }
    lembrar_leitor($id);
    redirecionar($voltar);
}

/** Recebe do leitor de PDF os segundos lidos em cada página. */
function pub_api_leitura(): void
{
    $dados = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
    $sessaoId = (int) ($dados['s'] ?? 0);
    if ($sessaoId < 1 || !is_array($dados['p'] ?? null) || !hash_equals(chave_sessao($sessaoId), (string) ($dados['k'] ?? ''))) {
        http_response_code(400);
        exit;
    }
    $sessao = linha('SELECT s.id, e.paginas FROM sessoes_leitura s JOIN edicoes e ON e.id = s.edicao_id WHERE s.id = ?', [$sessaoId]);
    if (!$sessao) {
        http_response_code(404);
        exit;
    }
    $st = db()->prepare(
        'INSERT INTO leituras_pagina (sessao_id, pagina, segundos) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE segundos = LEAST(segundos + VALUES(segundos), 7200)'
    );
    foreach (array_slice($dados['p'], 0, 200) as $item) {
        $pagina = (int) ($item[0] ?? 0);
        $segundos = min(90, (int) ($item[1] ?? 0));
        if ($pagina >= 1 && $pagina <= (int) $sessao['paginas'] && $segundos > 0) {
            $st->execute([$sessaoId, $pagina, $segundos]);
        }
    }
    q('UPDATE sessoes_leitura SET ultima_atividade_em = ? WHERE id = ?', [agora(), $sessaoId]);
    http_response_code(204);
}

function pub_privacidade(): void
{
    view('privacidade', ['tituloPagina' => 'Privacidade']);
}

// ---------- Busca ----------

/** Monta a consulta FULLTEXT: todas as palavras precisam aparecer; "entre aspas" busca a frase exata. */
function consulta_fulltext(string $q): string
{
    $partes = [];
    if (preg_match_all('/"([^"]+)"/u', $q, $m)) {
        foreach ($m[1] as $frase) {
            $frase = trim(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $frase));
            if ($frase !== '') {
                $partes[] = '+"' . $frase . '"';
            }
        }
        $q = preg_replace('/"[^"]*"/u', ' ', $q);
    }
    foreach (termos_da_busca($q) as $t) {
        if (mb_strlen($t) >= 3) {
            $partes[] = '+' . $t . '*';
        }
    }
    return implode(' ', $partes);
}

function pub_busca(): void
{
    $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 200));
    $ano = preg_match('/^\d{4}$/', (string) ($_GET['ano'] ?? '')) ? (int) $_GET['ano'] : null;
    $de = data_valida((string) ($_GET['de'] ?? '')) ? (string) $_GET['de'] : null;
    $ate = data_valida((string) ($_GET['ate'] ?? '')) ? (string) $_GET['ate'] : null;
    $ordem = in_array($_GET['ordem'] ?? '', ['recentes', 'antigas'], true) ? $_GET['ordem'] : 'relevancia';
    $pagina = max(1, (int) ($_GET['pg'] ?? 1));
    $porPagina = 20;

    $resultados = [];
    $total = 0;
    $termos = termos_da_busca($q);

    if ($termos) {
        $where = ['e.publicada = 1'];
        $params = [];
        $ft = consulta_fulltext($q);
        if ($ft !== '') {
            $where[] = 'MATCH(p.texto) AGAINST(? IN BOOLEAN MODE)';
            $params[] = $ft;
        } else {
            // Só palavras muito curtas: busca simples.
            foreach ($termos as $t) {
                $where[] = 'p.texto LIKE ?';
                $params[] = '%' . addcslashes($t, '%_\\') . '%';
            }
        }
        if ($ano) {
            $where[] = 'e.data_publicacao BETWEEN ? AND ?';
            array_push($params, "$ano-01-01", "$ano-12-31");
        }
        if ($de) {
            $where[] = 'e.data_publicacao >= ?';
            $params[] = $de;
        }
        if ($ate) {
            $where[] = 'e.data_publicacao <= ?';
            $params[] = $ate;
        }
        $cond = implode(' AND ', $where);
        $total = (int) valor("SELECT COUNT(*) FROM edicao_paginas p JOIN edicoes e ON e.id = p.edicao_id WHERE $cond", $params);

        $selRel = '0 AS rel';
        $paramsLista = $params;
        if ($ft !== '') {
            $selRel = 'MATCH(p.texto) AGAINST(? IN BOOLEAN MODE) AS rel';
            array_unshift($paramsLista, $ft);
        }
        $ordenar = match ($ordem) {
            'recentes' => 'e.data_publicacao DESC, p.pagina',
            'antigas' => 'e.data_publicacao ASC, p.pagina',
            default => 'rel DESC, e.data_publicacao DESC, p.pagina',
        };
        $offset = ($pagina - 1) * $porPagina;
        $linhas = q(
            "SELECT p.pagina, p.texto, e.slug, e.data_publicacao, e.numero, e.capa, $selRel
             FROM edicao_paginas p JOIN edicoes e ON e.id = p.edicao_id
             WHERE $cond ORDER BY $ordenar LIMIT $porPagina OFFSET $offset",
            $paramsLista
        )->fetchAll();
        foreach ($linhas as $l) {
            $l['trecho'] = trecho_destacado($l['texto'], $termos);
            unset($l['texto']);
            $resultados[] = $l;
        }
        if ($pagina === 1) {
            q('INSERT INTO buscas (termo, leitor_id, resultados, criado_em) VALUES (?, ?, ?, ?)', [mb_strtolower($q), leitor_atual()['id'] ?? null, $total, agora()]);
        }
    }

    view('busca', [
        'tituloPagina' => $q !== '' ? "Busca: $q" : 'Buscar no acervo',
        'q' => $q,
        'filtros' => ['ano' => $ano, 'de' => $de, 'ate' => $ate, 'ordem' => $ordem],
        'resultados' => $resultados,
        'total' => $total,
        'pagina' => $pagina,
        'paginasTotais' => (int) ceil($total / $porPagina),
        'anos' => anos_do_acervo(),
        'totalEdicoes' => (int) valor('SELECT COUNT(*) FROM edicoes WHERE publicada = 1'),
    ]);
}
