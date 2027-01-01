<?php
declare(strict_types=1);

// ---------- Sessão e proteção ----------

function sessao_admin(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('acervo_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => caminho_base() === '' ? '/' : caminho_base() . '/',
        'secure' => https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf(): string
{
    sessao_admin();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function conferir_csrf(): void
{
    $enviado = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($enviado) || !hash_equals(csrf(), $enviado)) {
        http_response_code(403);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

/** Níveis de acesso ao painel e o que cada um pode fazer. */
const PAPEIS = [
    'administrador' => ['nome' => 'Administrador geral', 'descricao' => 'Faz tudo: edições, avisos, leitores, usuários do painel e exclusões.', 'pode' => ['ver', 'edicoes', 'leitores', 'usuarios', 'avisos']],
    'editor' => ['nome' => 'Editor', 'descricao' => 'Envia, edita e exclui edições, manda avisos aos leitores e vê todos os números. Não mexe em leitores nem em usuários.', 'pode' => ['ver', 'edicoes', 'avisos']],
    'acompanhamento' => ['nome' => 'Acompanhamento', 'descricao' => 'Só consulta: vê o resumo, as edições e os leitores, sem alterar nem baixar nada.', 'pode' => ['ver']],
];

/** Usuário do painel que está logado (lido do banco a cada página, para valer na hora uma troca de nível). */
function usuario_painel(): ?array
{
    static $usuario = false;
    if ($usuario !== false) {
        return $usuario;
    }
    sessao_admin();
    $id = (int) ($_SESSION['admin']['id'] ?? 0);
    if (!$id) {
        return $usuario = null;
    }
    // Banco instalado numa versão anterior: acrescenta as colunas novas antes de ler.
    if (($_SESSION['esquema'] ?? 0) !== VERSAO_ESQUEMA) {
        atualizar_esquema(db());
        $_SESSION['esquema'] = VERSAO_ESQUEMA;
    }
    $u = linha('SELECT id, usuario, nome, papel, ativo FROM admins WHERE id = ?', [$id]);
    if (!$u || !$u['ativo'] || !isset(PAPEIS[$u['papel']])) {
        $_SESSION = [];
        return $usuario = null;
    }
    return $usuario = $u;
}

function pode(string $acao): bool
{
    $u = usuario_painel();
    return $u !== null && in_array($acao, PAPEIS[$u['papel']]['pode'], true);
}

/** Exige login no painel e, se informada, a permissão para a ação. */
function exigir_admin(bool $json = false, string $permissao = 'ver'): array
{
    $u = usuario_painel();
    if (!$u) {
        if ($json) {
            json_resposta(['erro' => 'Sua sessão terminou. Entre de novo.'], 401);
        }
        redirecionar(url('admin/entrar'));
    }
    if (!pode($permissao)) {
        if ($json) {
            json_resposta(['erro' => 'Seu nível de acesso não permite esta ação.'], 403);
        }
        http_response_code(403);
        adm_view('negado', ['tituloPagina' => 'Sem permissão']);
        exit;
    }
    return $u;
}

function adm_view(string $nome, array $dados = []): void
{
    view('admin/' . $nome, $dados + ['csrf' => csrf()], 'admin/layout');
}

function mensagem(?string $texto = null): ?string
{
    sessao_admin();
    if ($texto !== null) {
        $_SESSION['mensagem'] = $texto;
        return null;
    }
    $m = $_SESSION['mensagem'] ?? null;
    unset($_SESSION['mensagem']);
    return $m;
}

// ---------- Entrar / sair ----------

function adm_entrar(array $erro = []): void
{
    if (usuario_painel()) {
        redirecionar(url('admin'));
    }
    view('admin/entrar', ['erro' => $erro['erro'] ?? null, 'csrf' => csrf(), 'tituloPagina' => 'Entrar'], 'admin/layout');
}

function adm_entrar_post(): void
{
    conferir_csrf();
    $ip = ip_cliente();
    $limite = date('Y-m-d H:i:s', time() - 900);
    q('DELETE FROM login_tentativas WHERE criado_em < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    if ((int) valor('SELECT COUNT(*) FROM login_tentativas WHERE ip = ? AND criado_em > ?', [$ip, $limite]) >= 8) {
        http_response_code(429);
        adm_entrar(['erro' => 'Muitas tentativas. Aguarde 15 minutos e tente de novo.']);
        return;
    }
    $admin = linha('SELECT * FROM admins WHERE usuario = ?', [trim((string) ($_POST['usuario'] ?? ''))]);
    if (!$admin || !password_verify((string) ($_POST['senha'] ?? ''), $admin['senha_hash'])) {
        q('INSERT INTO login_tentativas (ip, criado_em) VALUES (?, ?)', [$ip, agora()]);
        http_response_code(401);
        adm_entrar(['erro' => 'Usuário ou senha incorretos.']);
        return;
    }
    atualizar_esquema(db());
    $admin = linha('SELECT * FROM admins WHERE id = ?', [$admin['id']]);
    if (!$admin['ativo']) {
        http_response_code(403);
        adm_entrar(['erro' => 'Este usuário está desativado. Fale com o administrador.']);
        return;
    }
    q('UPDATE admins SET ultimo_acesso_em = ? WHERE id = ?', [agora(), $admin['id']]);
    session_regenerate_id(true);
    $_SESSION['esquema'] = VERSAO_ESQUEMA;
    $_SESSION['admin'] = ['id' => (int) $admin['id'], 'usuario' => $admin['usuario']];
    redirecionar(url('admin'));
}

function adm_sair(): void
{
    conferir_csrf();
    $_SESSION = [];
    session_destroy();
    redirecionar(url('admin/entrar'));
}

// ---------- Painel ----------

function adm_painel(): void
{
    exigir_admin();
    $d30 = date('Y-m-d H:i:s', time() - 30 * 86400);
    $d7 = date('Y-m-d H:i:s', time() - 7 * 86400);

    $resumo = [
        'leitores' => (int) valor('SELECT COUNT(*) FROM leitores'),
        'leitores7' => (int) valor('SELECT COUNT(*) FROM leitores WHERE criado_em > ?', [$d7]),
        'aberturas30' => (int) valor('SELECT COUNT(*) FROM sessoes_leitura WHERE iniciada_em > ?', [$d30]),
        'tempo30' => (int) valor('SELECT COALESCE(SUM(lp.segundos),0) FROM leituras_pagina lp JOIN sessoes_leitura s ON s.id = lp.sessao_id WHERE s.iniciada_em > ?', [$d30]),
        'edicoes' => (int) valor('SELECT COUNT(*) FROM edicoes'),
    ];

    $porDia = q('SELECT DATE(criado_em) AS dia, COUNT(*) AS total FROM leitores WHERE criado_em > ? GROUP BY dia', [$d30])->fetchAll(PDO::FETCH_KEY_PAIR);
    $cadastros = [];
    for ($i = 29; $i >= 0; $i--) {
        $dia = date('Y-m-d', time() - $i * 86400);
        $cadastros[$dia] = (int) ($porDia[$dia] ?? 0);
    }

    $maisLidas = q(
        'SELECT e.id, e.slug, e.data_publicacao, e.numero,
                COUNT(DISTINCT s.id) AS aberturas,
                COUNT(DISTINCT s.leitor_id) AS leitores,
                COALESCE(SUM(lp.segundos),0) AS segundos
         FROM sessoes_leitura s
         JOIN edicoes e ON e.id = s.edicao_id
         LEFT JOIN leituras_pagina lp ON lp.sessao_id = s.id
         WHERE s.iniciada_em > ?
         GROUP BY e.id ORDER BY leitores DESC, segundos DESC LIMIT 10',
        [$d30]
    )->fetchAll();

    $origens = q('SELECT COALESCE(origem, "direto") AS origem, COUNT(*) AS total FROM sessoes_leitura WHERE iniciada_em > ? GROUP BY origem ORDER BY total DESC LIMIT 8', [$d30])->fetchAll();
    $buscas = q('SELECT termo, COUNT(*) AS total, MAX(resultados) AS resultados FROM buscas WHERE criado_em > ? GROUP BY termo ORDER BY total DESC, termo LIMIT 12', [$d30])->fetchAll();
    $novos = q('SELECT * FROM leitores ORDER BY criado_em DESC LIMIT 6')->fetchAll();
    $horas = horas_de_abertura('s.iniciada_em > ?', [$d30]);
    $aparelhos = q('SELECT COALESCE(dispositivo, IF(celular, "Celular", "Computador")) AS nome, COUNT(*) AS total FROM sessoes_leitura WHERE iniciada_em > ? GROUP BY nome ORDER BY total DESC', [$d30])->fetchAll();

    adm_view('painel', compact('resumo', 'cadastros', 'maisLidas', 'origens', 'buscas', 'novos', 'horas', 'aparelhos') + ['tituloPagina' => 'Painel', 'aba' => 'painel']);
}

// ---------- Listas que podem ser ordenadas clicando no cabeçalho ----------

/**
 * Lê ?ordem= e ?dir= e devolve [chave, direção, "ORDER BY" seguro].
 * $colunas: chave => [expressão SQL, direção do primeiro clique ('asc' ou 'desc')].
 */
function ordenacao(array $colunas, string $padrao, string $desempate): array
{
    $chave = (string) ($_GET['ordem'] ?? '');
    if (!isset($colunas[$chave])) {
        $chave = $padrao;
        $dir = $colunas[$chave][1];
    } else {
        $dir = in_array($_GET['dir'] ?? '', ['asc', 'desc'], true) ? $_GET['dir'] : $colunas[$chave][1];
    }
    return [$chave, $dir, $colunas[$chave][0] . ' ' . strtoupper($dir) . ', ' . $desempate];
}

/** Cabeçalho de coluna clicável: o primeiro clique ordena, o segundo inverte. */
function th_ordenavel(string $rotulo, string $chave, array $ordem, array $colunas, string $caminho, array $params = [], string $classe = ''): string
{
    [$atual, $dir] = $ordem;
    $ativa = $atual === $chave;
    $proxima = $ativa ? ($dir === 'asc' ? 'desc' : 'asc') : $colunas[$chave][1];
    $link = url($caminho, $params + ['ordem' => $chave, 'dir' => $proxima]);
    $seta = $ativa ? '<span aria-hidden="true">' . ($dir === 'asc' ? '▲' : '▼') . '</span>' : '';
    $sort = $ativa ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '';
    return '<th class="ordenavel ' . e($classe) . '"' . $sort . '><a href="' . e($link) . '">' . e($rotulo) . $seta . '</a></th>';
}

const COLUNAS_EDICOES = [
    'data' => ['e.data_publicacao', 'desc'],
    'numero' => ['e.numero', 'desc'],
    'titulo' => ['e.titulo', 'asc'],
    'paginas' => ['e.paginas', 'desc'],
    'leitores' => ['leitores', 'desc'],
    'tempo' => ['segundos', 'desc'],
    'busca' => ['e.tem_texto', 'asc'],
    'situacao' => ['e.publicada', 'asc'],
];

const COLUNAS_LEITORES = [
    'nome' => ['l.nome', 'asc'],
    'email' => ['l.email', 'asc'],
    'origem' => ['l.origem', 'asc'],
    'cadastro' => ['l.criado_em', 'desc'],
    'acesso' => ['l.ultimo_acesso_em', 'desc'],
    'edicoes' => ['edicoes_lidas', 'desc'],
    'tempo' => ['segundos', 'desc'],
];

// ---------- Edições ----------

function adm_edicoes(): void
{
    exigir_admin();
    $ano = preg_match('/^\d{4}$/', (string) ($_GET['ano'] ?? '')) ? (int) $_GET['ano'] : null;
    $where = $ano ? 'WHERE e.data_publicacao BETWEEN ? AND ?' : '';
    $params = $ano ? ["$ano-01-01", "$ano-12-31"] : [];
    $limite = $ano ? '' : 'LIMIT 100';
    $ordem = ordenacao(COLUNAS_EDICOES, 'data', 'e.data_publicacao DESC, e.id DESC');
    $edicoes = q(
        "SELECT e.*,
                (SELECT COUNT(DISTINCT s.leitor_id) FROM sessoes_leitura s WHERE s.edicao_id = e.id) AS leitores,
                (SELECT COALESCE(SUM(lp.segundos),0) FROM leituras_pagina lp JOIN sessoes_leitura s2 ON s2.id = lp.sessao_id WHERE s2.edicao_id = e.id) AS segundos
         FROM edicoes e $where ORDER BY {$ordem[2]} $limite",
        $params
    )->fetchAll();
    $totalEdicoes = (int) valor('SELECT COUNT(*) FROM edicoes');
    $semImagem = $todas = $semChamadas = [];
    if (pode('edicoes')) {
        foreach (q('SELECT id, slug, capa, data_publicacao, chamadas FROM edicoes ORDER BY data_publicacao DESC')->fetchAll() as $e) {
            $item = ['id' => (int) $e['id'], 'data' => data_curta($e['data_publicacao'])];
            $todas[] = $item;
            if (arquivo_previa($e) === null) {
                $semImagem[] = $item;
            }
            if ($e['chamadas'] === null) {
                $semChamadas[] = $item;
            }
        }
    }
    $anos = q('SELECT YEAR(data_publicacao) AS ano, COUNT(*) AS total FROM edicoes GROUP BY ano ORDER BY ano DESC')->fetchAll();
    adm_view('edicoes', compact('edicoes', 'anos', 'ano', 'ordem', 'totalEdicoes', 'semImagem', 'todas', 'semChamadas') + ['tituloPagina' => 'Edições', 'aba' => 'edicoes', 'mensagem' => mensagem()]);
}

function adm_enviar(): void
{
    exigir_admin(false, 'edicoes');
    adm_view('enviar', ['tituloPagina' => 'Enviar edições', 'aba' => 'edicoes']);
}

function caminho_parte(string $id): string
{
    return ARMAZENAMENTO . '/tmp/' . $id . '.parte';
}

/** Recebe um pedaço do PDF. O arquivo vai em pedaços para não esbarrar no limite de upload da hospedagem. */
function adm_envio_parte(): void
{
    exigir_admin(true, 'edicoes');
    conferir_csrf();
    $id = (string) ($_GET['id'] ?? '');
    $i = (int) ($_GET['i'] ?? -1);
    if (!preg_match('/^[a-f0-9]{32}$/', $id) || $i < 0) {
        json_resposta(['erro' => 'Envio inválido.'], 400);
    }
    if (!is_dir(ARMAZENAMENTO . '/tmp') && !@mkdir(ARMAZENAMENTO . '/tmp', 0775, true)) {
        json_resposta(['erro' => 'A pasta storage/ não tem permissão de escrita.'], 500);
    }
    $arquivo = caminho_parte($id);
    if ($i === 0) {
        // Aproveita para limpar envios abandonados há mais de um dia.
        foreach (glob(ARMAZENAMENTO . '/tmp/*.parte') ?: [] as $velho) {
            if (filemtime($velho) < time() - 86400) {
                @unlink($velho);
            }
        }
        @unlink($arquivo);
    }
    $bloco = file_get_contents('php://input');
    if ($bloco === false || $bloco === '') {
        json_resposta(['erro' => 'O pedaço chegou vazio. O servidor pode estar limitando o tamanho do envio.'], 400);
    }
    if (file_put_contents($arquivo, $bloco, FILE_APPEND | LOCK_EX) === false) {
        json_resposta(['erro' => 'Não foi possível gravar em storage/tmp.'], 500);
    }
    clearstatcache();
    json_resposta(['recebido' => filesize($arquivo)]);
}

function slug_livre(string $data, ?int $ignorarId = null): string
{
    $slug = $data;
    $n = 1;
    while (($achado = valor('SELECT id FROM edicoes WHERE slug = ?', [$slug])) && (int) $achado !== $ignorarId) {
        $slug = $data . '-' . (++$n);
    }
    return $slug;
}

/** Junta os pedaços, confere o PDF e cadastra a edição com o texto de cada página. */
function adm_envio_concluir(): void
{
    exigir_admin(true, 'edicoes');
    conferir_csrf();
    $id = (string) ($_POST['id'] ?? '');
    $data = (string) ($_POST['data'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $id) || !is_file(caminho_parte($id))) {
        json_resposta(['erro' => 'O arquivo não chegou ao servidor. Envie de novo.'], 400);
    }
    $temp = caminho_parte($id);
    $falhar = function (string $msg, int $status = 422) use ($temp): never {
        @unlink($temp);
        json_resposta(['erro' => $msg], $status);
    };
    if (!data_valida($data) || $data < '1900-01-01' || $data > date('Y-m-d', time() + 370 * 86400)) {
        $falhar('Data da edição inválida.');
    }
    if ((int) ($_POST['tamanho'] ?? 0) !== filesize($temp)) {
        $falhar('O arquivo chegou incompleto. Envie de novo.');
    }
    if (file_get_contents($temp, false, null, 0, 5) !== '%PDF-') {
        $falhar('O arquivo não é um PDF.');
    }
    if (empty($_POST['permitir_repetida']) && valor('SELECT id FROM edicoes WHERE data_publicacao = ?', [$data])) {
        $falhar('Já existe uma edição com esta data.', 409);
    }

    $textos = json_decode((string) ($_POST['textos'] ?? '[]'), true);
    if (!is_array($textos) || count($textos) > 600) {
        $falhar('Texto das páginas inválido.');
    }
    $paginas = max(1, min(600, (int) ($_POST['paginas'] ?? count($textos))));
    $numero = trim((string) ($_POST['numero'] ?? '')) !== '' ? max(0, (int) $_POST['numero']) : null;
    $titulo = trim(mb_substr((string) ($_POST['titulo'] ?? ''), 0, 200)) ?: null;
    $descricao = trim(mb_substr((string) ($_POST['descricao'] ?? ''), 0, 300)) ?: null;
    $chamadas = chamadas_para_guardar((string) ($_POST['chamadas'] ?? ''), $paginas);
    $paginaManchete = pagina_manchete_do_pedido($paginas);

    foreach (['pdfs', 'capas'] as $pasta) {
        if (!is_dir(ARMAZENAMENTO . "/$pasta") && !@mkdir(ARMAZENAMENTO . "/$pasta", 0775, true)) {
            $falhar('A pasta storage/ não tem permissão de escrita.', 500);
        }
    }

    $slug = slug_livre($data);
    $sufixo = bin2hex(random_bytes(4));
    $arquivo = "$slug-$sufixo.pdf";
    $capa = null;
    if (isset($_FILES['capa']) && $_FILES['capa']['error'] === UPLOAD_ERR_OK && $_FILES['capa']['size'] < 3_000_000) {
        $info = @getimagesize($_FILES['capa']['tmp_name']);
        if ($info && $info[2] === IMAGETYPE_JPEG) {
            $capa = "$slug-$sufixo.jpg";
            move_uploaded_file($_FILES['capa']['tmp_name'], ARMAZENAMENTO . '/capas/' . $capa);
            // Recorte do alto da capa (1200 x 630) para a prévia do link no WhatsApp.
            if (isset($_FILES['previa']) && $_FILES['previa']['error'] === UPLOAD_ERR_OK && $_FILES['previa']['size'] < 1_000_000) {
                $infoPrevia = @getimagesize($_FILES['previa']['tmp_name']);
                if ($infoPrevia && $infoPrevia[2] === IMAGETYPE_JPEG) {
                    move_uploaded_file($_FILES['previa']['tmp_name'], ARMAZENAMENTO . "/capas/$slug-$sufixo-previa.jpg");
                }
            }
        }
    }
    if (!rename($temp, ARMAZENAMENTO . '/pdfs/' . $arquivo)) {
        $falhar('Não foi possível guardar o PDF em storage/pdfs.', 500);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $temTexto = 0;
        q(
            'INSERT INTO edicoes (slug, data_publicacao, numero, titulo, descricao, pagina_manchete, chamadas, arquivo, capa, paginas, tamanho_bytes, tem_texto, publicada, criado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?)',
            [$slug, $data, $numero, $titulo, $descricao, $paginaManchete, $chamadas, $arquivo, $capa, $paginas, filesize(ARMAZENAMENTO . '/pdfs/' . $arquivo), agora()]
        );
        $edicaoId = (int) $pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO edicao_paginas (edicao_id, pagina, texto) VALUES (?, ?, ?)');
        foreach (array_values($textos) as $i => $texto) {
            $texto = trim(mb_substr((string) $texto, 0, 200000));
            if ($i < $paginas && $texto !== '') {
                $st->execute([$edicaoId, $i + 1, $texto]);
                if (mb_strlen($texto) > 80) {
                    $temTexto = 1;
                }
            }
        }
        q('UPDATE edicoes SET tem_texto = ? WHERE id = ?', [$temTexto, $edicaoId]);
        $pdo->commit();
    } catch (Throwable $erro) {
        $pdo->rollBack();
        @unlink(ARMAZENAMENTO . '/pdfs/' . $arquivo);
        if ($capa) {
            @unlink(ARMAZENAMENTO . '/capas/' . $capa);
            @unlink(ARMAZENAMENTO . "/capas/$slug-$sufixo-previa.jpg");
        }
        error_log('Acervo: falha ao cadastrar edição: ' . $erro->getMessage());
        json_resposta(['erro' => 'Não foi possível gravar a edição no banco de dados.'], 500);
    }

    json_resposta(['ok' => true, 'id' => $edicaoId, 'slug' => $slug, 'tem_texto' => (bool) $temTexto, 'link' => url('admin/edicoes/' . $edicaoId)]);
}

function adm_edicao(string $id): void
{
    exigir_admin();
    $ed = linha('SELECT * FROM edicoes WHERE id = ?', [(int) $id]) ?? nao_encontrado();

    $resumo = linha(
        'SELECT COUNT(DISTINCT s.id) AS aberturas, COUNT(DISTINCT s.leitor_id) AS leitores,
                COALESCE(SUM(s.celular),0) AS no_celular
         FROM sessoes_leitura s WHERE s.edicao_id = ?',
        [$ed['id']]
    );
    $resumo['segundos'] = (int) valor('SELECT COALESCE(SUM(lp.segundos),0) FROM leituras_pagina lp JOIN sessoes_leitura s ON s.id = lp.sessao_id WHERE s.edicao_id = ?', [$ed['id']]);

    // Só conta como "leu a página" quem ficou pelo menos 3 segundos nela.
    $stats = q(
        'SELECT lp.pagina, SUM(lp.segundos) AS segundos, COUNT(DISTINCT IF(lp.segundos >= 3, COALESCE(s.leitor_id, -s.id), NULL)) AS leitores
         FROM leituras_pagina lp JOIN sessoes_leitura s ON s.id = lp.sessao_id
         WHERE s.edicao_id = ? GROUP BY lp.pagina',
        [$ed['id']]
    )->fetchAll(PDO::FETCH_UNIQUE);
    $trechos = q('SELECT pagina, LEFT(texto, 140) AS trecho FROM edicao_paginas WHERE edicao_id = ?', [$ed['id']])->fetchAll(PDO::FETCH_KEY_PAIR);

    $paginas = [];
    $maior = 1;
    for ($p = 1; $p <= (int) $ed['paginas']; $p++) {
        $seg = (int) ($stats[$p]['segundos'] ?? 0);
        $lei = (int) ($stats[$p]['leitores'] ?? 0);
        $maior = max($maior, $seg);
        $paginas[$p] = ['segundos' => $seg, 'leitores' => $lei, 'media' => $lei ? $seg / $lei : 0, 'trecho' => $trechos[$p] ?? ''];
    }

    $origens = q('SELECT COALESCE(origem, "direto") AS origem, COUNT(*) AS total FROM sessoes_leitura WHERE edicao_id = ? GROUP BY origem ORDER BY total DESC', [$ed['id']])->fetchAll();

    $quemLeu = q(
        'SELECT s.*, l.nome, (SELECT COALESCE(SUM(segundos),0) FROM leituras_pagina WHERE sessao_id = s.id) AS segundos,
                (SELECT COUNT(*) FROM leituras_pagina WHERE sessao_id = s.id AND segundos >= 3) AS paginas_lidas
         FROM sessoes_leitura s LEFT JOIN leitores l ON l.id = s.leitor_id
         WHERE s.edicao_id = ? ORDER BY s.iniciada_em DESC LIMIT 200',
        [$ed['id']]
    )->fetchAll();

    adm_view('edicao', compact('ed', 'resumo', 'paginas', 'maior', 'origens', 'quemLeu') + [
        'tituloPagina' => 'Edição de ' . data_curta($ed['data_publicacao']),
        'aba' => 'edicoes',
        'mensagem' => mensagem(),
        'linkWhats' => url_completa('edicao/' . $ed['slug'], ['o' => 'whatsapp']),
        'previa' => previa_da_edicao($ed),
    ]);
}

function adm_edicao_salvar(string $id): void
{
    exigir_admin(false, 'edicoes');
    conferir_csrf();
    $ed = linha('SELECT * FROM edicoes WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    $data = (string) ($_POST['data'] ?? '');
    if (!data_valida($data)) {
        mensagem('Data inválida; nada foi alterado.');
        redirecionar(url('admin/edicoes/' . $ed['id']));
    }
    $slug = $data === $ed['data_publicacao'] ? $ed['slug'] : slug_livre($data, (int) $ed['id']);
    $numero = trim((string) ($_POST['numero'] ?? '')) !== '' ? max(0, (int) $_POST['numero']) : null;
    q('UPDATE edicoes SET data_publicacao = ?, slug = ?, numero = ?, titulo = ?, descricao = ?, pagina_manchete = ?, chamadas = ?, publicada = ? WHERE id = ?', [
        $data, $slug, $numero, trim(mb_substr((string) ($_POST['titulo'] ?? ''), 0, 200)) ?: null,
        trim(mb_substr((string) ($_POST['descricao'] ?? ''), 0, 300)) ?: null,
        pagina_manchete_do_pedido((int) $ed['paginas']), chamadas_para_guardar((string) ($_POST['chamadas'] ?? ''), (int) $ed['paginas']),
        empty($_POST['publicada']) ? 0 : 1, $ed['id'],
    ]);
    mensagem($slug !== $ed['slug'] ? 'Edição salva. Como a data mudou, o link da edição também mudou.' : 'Edição salva.');
    redirecionar(url('admin/edicoes/' . $ed['id']));
}

/** Nome do recorte largo (imagem do link) que acompanha uma capa. */
function nome_da_previa(string $capa): string
{
    return preg_replace('/\.jpg$/', '-previa.jpg', $capa);
}

/**
 * Guarda a capa e o recorte largo enviados pelo navegador, com nome novo
 * (assim o WhatsApp e os navegadores não ficam com a imagem antiga guardada).
 * Devolve o nome da capa nova, ou null se não veio uma imagem válida.
 */
function guardar_imagens(string $slug, string $sufixo): ?string
{
    $valida = fn(string $campo, int $limite): bool => isset($_FILES[$campo]) && $_FILES[$campo]['error'] === UPLOAD_ERR_OK
        && $_FILES[$campo]['size'] < $limite && (@getimagesize($_FILES[$campo]['tmp_name'])[2] ?? 0) === IMAGETYPE_JPEG;
    if (!$valida('capa', 3_000_000)) {
        return null;
    }
    if (!is_dir(ARMAZENAMENTO . '/capas') && !@mkdir(ARMAZENAMENTO . '/capas', 0775, true)) {
        return null;
    }
    $capa = "$slug-$sufixo.jpg";
    if (!move_uploaded_file($_FILES['capa']['tmp_name'], ARMAZENAMENTO . '/capas/' . $capa)) {
        return null;
    }
    if ($valida('previa', 1_000_000)) {
        move_uploaded_file($_FILES['previa']['tmp_name'], ARMAZENAMENTO . '/capas/' . nome_da_previa($capa));
    }
    return $capa;
}

function apagar_imagens(?string $capa): void
{
    if ($capa) {
        @unlink(ARMAZENAMENTO . '/capas/' . basename($capa));
        @unlink(ARMAZENAMENTO . '/capas/' . nome_da_previa(basename($capa)));
    }
}

/** O PDF de uma edição para o painel (o navegador relê o arquivo para refazer as imagens). */
function adm_edicao_pdf(string $id): void
{
    exigir_admin(false, 'edicoes');
    $ed = linha('SELECT arquivo FROM edicoes WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    enviar_arquivo(ARMAZENAMENTO . '/pdfs/' . basename($ed['arquivo']), 'application/pdf', 'private, no-store');
}

/**
 * Outras chamadas da capa, prontas para guardar: texto JSON [{"t": título, "p": página}] ou null.
 * Aceita a lista lida do PDF (JSON) ou o texto do formulário, uma chamada por linha: "Título | 11".
 */
function chamadas_para_guardar(string $entrada, int $paginas): ?string
{
    $lista = json_decode($entrada, true);
    if (!is_array($lista)) {
        $lista = [];
        foreach (preg_split('/\R/u', $entrada) as $linha) {
            if (preg_match('/^(.*?)\s*\|\s*(\d{1,3})\s*$/u', $linha, $m)) {
                $lista[] = ['titulo' => $m[1], 'pagina' => $m[2]];
            } elseif (trim($linha) !== '') {
                $lista[] = ['titulo' => $linha, 'pagina' => 0];
            }
        }
    }
    $limpas = [];
    foreach (array_slice($lista, 0, 8) as $c) {
        $titulo = is_array($c) ? trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($c['titulo'] ?? $c['t'] ?? '')), 0, 160)) : '';
        $pagina = is_array($c) ? (int) ($c['pagina'] ?? $c['p'] ?? 0) : 0;
        if ($titulo !== '') {
            $limpas[] = ['t' => $titulo, 'p' => $pagina >= 1 && $pagina <= $paginas ? $pagina : 0];
        }
    }
    return $limpas ? json_encode($limpas, JSON_UNESCAPED_UNICODE) : null;
}

/** Chamadas guardadas de uma edição: [['t' => título, 'p' => página ou 0]]. */
function chamadas_da_edicao(array $ed): array
{
    $lista = json_decode((string) ($ed['chamadas'] ?? ''), true);
    return is_array($lista) ? $lista : [];
}

/** Confere um enquadramento (frações da página: x, y, largura l, altura a). Devolve o quadro limpo ou null. */
function quadro_valido(mixed $q): ?array
{
    if (!is_array($q)) {
        return null;
    }
    $n = [];
    foreach (['x', 'y', 'l', 'a'] as $k) {
        if (!isset($q[$k]) || !is_numeric($q[$k])) {
            return null;
        }
        $n[$k] = round((float) $q[$k], 4);
    }
    $dentro = $n['x'] >= 0 && $n['y'] >= 0 && $n['l'] >= 0.05 && $n['a'] >= 0.05 && $n['x'] + $n['l'] <= 1.001 && $n['y'] + $n['a'] <= 1.001;
    return $dentro ? $n : null;
}

/** Enquadramento padrão da imagem do link, gravado pela redação (ou null: o alto da página). */
function quadro_padrao(): ?array
{
    return quadro_valido(json_decode((string) ajuste('previa_quadro'), true));
}

/** Página da manchete informada no formulário (ou null). */
function pagina_manchete_do_pedido(int $paginas): ?int
{
    $p = (int) ($_POST['pagina_manchete'] ?? 0);
    return $p >= 1 && $p <= $paginas ? $p : null;
}

/** Refaz a capa e a imagem do link de uma edição já enviada; completa título, descrição e número se estiverem em branco. */
function adm_edicao_imagens(string $id): void
{
    exigir_admin(true, 'edicoes');
    conferir_csrf();
    $ed = linha('SELECT * FROM edicoes WHERE id = ?', [(int) $id]) ?? json_resposta(['erro' => 'Edição não encontrada.'], 404);
    if (!empty($_POST['so_chamadas'])) {
        // Só relê as chamadas da capa (troca as que estavam gravadas); as imagens ficam como estão.
        $chamadas = chamadas_para_guardar((string) ($_POST['chamadas'] ?? ''), (int) $ed['paginas']);
        q('UPDATE edicoes SET pagina_manchete = ?, chamadas = ? WHERE id = ?', [pagina_manchete_do_pedido((int) $ed['paginas']), $chamadas, $ed['id']]);
        json_resposta(['ok' => true, 'chamadas' => count(json_decode($chamadas ?? '[]', true))]);
    }
    $capa = guardar_imagens($ed['slug'], bin2hex(random_bytes(4)));
    if (!$capa) {
        json_resposta(['erro' => 'A imagem não chegou ao servidor ou a pasta storage/capas não aceita gravação.'], 422);
    }
    $limpo = fn(string $campo, int $max): ?string => trim(mb_substr((string) ($_POST[$campo] ?? ''), 0, $max)) ?: null;
    $numero = preg_match('/^\d{1,6}$/', (string) ($_POST['numero'] ?? '')) ? (int) $_POST['numero'] : null;
    q('UPDATE edicoes SET capa = ?, titulo = COALESCE(titulo, ?), descricao = COALESCE(descricao, ?), numero = COALESCE(numero, ?),
            pagina_manchete = COALESCE(pagina_manchete, ?), chamadas = COALESCE(chamadas, ?) WHERE id = ?', [
        $capa, $limpo('titulo', 200), $limpo('descricao', 300), $numero,
        pagina_manchete_do_pedido((int) $ed['paginas']), chamadas_para_guardar((string) ($_POST['chamadas'] ?? ''), (int) $ed['paginas']), $ed['id'],
    ]);
    if (($quadro = quadro_valido(json_decode((string) ($_POST['quadro_padrao'] ?? ''), true))) !== null) {
        ajuste_gravar('previa_quadro', json_encode($quadro));
    }
    apagar_imagens($ed['capa']);
    json_resposta(['ok' => true]);
}

/** Troca o PDF de uma edição, mantendo link, data, título e todo o histórico de leitura. */
function adm_edicao_arquivo(string $id): void
{
    exigir_admin(true, 'edicoes');
    conferir_csrf();
    $envio = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $envio) || !is_file(caminho_parte($envio))) {
        json_resposta(['erro' => 'O arquivo não chegou ao servidor. Envie de novo.'], 400);
    }
    $temp = caminho_parte($envio);
    $falhar = function (string $msg, int $status = 422) use ($temp): never {
        @unlink($temp);
        json_resposta(['erro' => $msg], $status);
    };
    $ed = linha('SELECT * FROM edicoes WHERE id = ?', [(int) $id]) ?? $falhar('Edição não encontrada.', 404);
    if ((int) ($_POST['tamanho'] ?? 0) !== filesize($temp)) {
        $falhar('O arquivo chegou incompleto. Envie de novo.');
    }
    if (file_get_contents($temp, false, null, 0, 5) !== '%PDF-') {
        $falhar('O arquivo não é um PDF.');
    }
    $textos = json_decode((string) ($_POST['textos'] ?? '[]'), true);
    if (!is_array($textos) || count($textos) > 600) {
        $falhar('Texto das páginas inválido.');
    }
    $paginas = max(1, min(600, (int) ($_POST['paginas'] ?? count($textos))));

    $sufixo = bin2hex(random_bytes(4));
    $arquivo = $ed['slug'] . "-$sufixo.pdf";
    if (!rename($temp, ARMAZENAMENTO . '/pdfs/' . $arquivo)) {
        $falhar('Não foi possível guardar o PDF em storage/pdfs.', 500);
    }
    $capa = guardar_imagens($ed['slug'], $sufixo);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('DELETE FROM edicao_paginas WHERE edicao_id = ?', [$ed['id']]);
        $temTexto = 0;
        $st = $pdo->prepare('INSERT INTO edicao_paginas (edicao_id, pagina, texto) VALUES (?, ?, ?)');
        foreach (array_values($textos) as $i => $texto) {
            $texto = trim(mb_substr((string) $texto, 0, 200000));
            if ($i < $paginas && $texto !== '') {
                $st->execute([$ed['id'], $i + 1, $texto]);
                if (mb_strlen($texto) > 80) {
                    $temTexto = 1;
                }
            }
        }
        // As chamadas da capa passam a ser as do arquivo novo (as páginas podem ter mudado).
        q('UPDATE edicoes SET arquivo = ?, capa = ?, paginas = ?, tamanho_bytes = ?, tem_texto = ?, pagina_manchete = ?, chamadas = ? WHERE id = ?', [
            $arquivo, $capa ?? $ed['capa'], $paginas, filesize(ARMAZENAMENTO . '/pdfs/' . $arquivo), $temTexto,
            pagina_manchete_do_pedido($paginas), chamadas_para_guardar((string) ($_POST['chamadas'] ?? ''), $paginas), $ed['id'],
        ]);
        $pdo->commit();
    } catch (Throwable $erro) {
        $pdo->rollBack();
        @unlink(ARMAZENAMENTO . '/pdfs/' . $arquivo);
        apagar_imagens($capa);
        error_log('Acervo: falha ao trocar o PDF: ' . $erro->getMessage());
        json_resposta(['erro' => 'Não foi possível gravar a troca no banco de dados. A edição ficou como estava.'], 500);
    }
    // Só depois de tudo gravado o arquivo antigo é apagado.
    @unlink(ARMAZENAMENTO . '/pdfs/' . basename($ed['arquivo']));
    if ($capa) {
        apagar_imagens($ed['capa']);
    }
    mensagem('PDF trocado. O link, os dados e o histórico de leitura da edição foram mantidos.');
    json_resposta(['ok' => true, 'paginas' => $paginas]);
}

function adm_edicao_excluir(string $id): void
{
    exigir_admin(false, 'edicoes');
    conferir_csrf();
    $ed = linha('SELECT * FROM edicoes WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    q('DELETE FROM edicoes WHERE id = ?', [$ed['id']]);
    @unlink(ARMAZENAMENTO . '/pdfs/' . basename($ed['arquivo']));
    if ($ed['capa']) {
        @unlink(ARMAZENAMENTO . '/capas/' . basename($ed['capa']));
        @unlink(ARMAZENAMENTO . '/capas/' . preg_replace('/\.jpg$/', '-previa.jpg', basename($ed['capa'])));
    }
    mensagem('Edição de ' . data_curta($ed['data_publicacao']) . ' excluída.');
    redirecionar(url('admin/edicoes'));
}

// ---------- Leitores ----------

function consulta_leitores(string $busca, string $ordenar = 'l.criado_em DESC'): array
{
    $where = '';
    $params = [];
    if ($busca !== '') {
        $where = 'WHERE l.nome LIKE ? OR l.whatsapp LIKE ? OR l.email LIKE ?';
        $like = '%' . addcslashes($busca, '%_\\') . '%';
        $digitos = preg_replace('/\D+/', '', $busca);
        $params = [$like, $digitos !== '' ? "%$digitos%" : $like, $like];
    }
    $sql = "SELECT l.*,
                   (SELECT COUNT(DISTINCT s.edicao_id) FROM sessoes_leitura s WHERE s.leitor_id = l.id) AS edicoes_lidas,
                   (SELECT COALESCE(SUM(lp.segundos),0) FROM leituras_pagina lp JOIN sessoes_leitura s2 ON s2.id = lp.sessao_id WHERE s2.leitor_id = l.id) AS segundos
            FROM leitores l $where ORDER BY $ordenar";
    return [$sql, $params];
}

function adm_leitores(): void
{
    exigir_admin();
    $busca = trim((string) ($_GET['q'] ?? ''));
    $pagina = max(1, (int) ($_GET['pg'] ?? 1));
    $porPagina = 50;
    $ordem = ordenacao(COLUNAS_LEITORES, 'cadastro', 'l.criado_em DESC, l.id DESC');
    [$sql, $params] = consulta_leitores($busca, $ordem[2]);
    $total = (int) valor('SELECT COUNT(*) FROM (' . $sql . ') t', $params);
    $leitores = q($sql . " LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina), $params)->fetchAll();
    adm_view('leitores', compact('leitores', 'busca', 'total', 'pagina', 'ordem') + [
        'paginasTotais' => (int) ceil($total / $porPagina),
        'tituloPagina' => 'Leitores',
        'aba' => 'leitores',
        'mensagem' => mensagem(),
    ]);
}

function adm_leitores_csv(): void
{
    exigir_admin(false, 'leitores');
    [$sql, $params] = consulta_leitores('');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leitores-' . date('Y-m-d') . '.csv"');
    $saida = fopen('php://output', 'w');
    fwrite($saida, "\xEF\xBB\xBF"); // para o Excel reconhecer os acentos
    $seguro = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    fputcsv($saida, ['Nome', 'WhatsApp', 'Conversa no WhatsApp', 'E-mail', 'Origem', 'Cadastro', 'Último acesso', 'Edições lidas', 'Minutos de leitura'], ';', '"', '');
    foreach (q($sql, $params) as $l) {
        fputcsv($saida, [
            $seguro($l['nome']), whatsapp_legivel($l['whatsapp']), 'https://wa.me/' . $l['whatsapp'], $seguro($l['email'] ?? ''), $seguro($l['origem'] ?? ''),
            $l['criado_em'], $l['ultimo_acesso_em'], $l['edicoes_lidas'], round($l['segundos'] / 60),
        ], ';', '"', '');
    }
    exit;
}

/** Aberturas por hora do dia (0 a 23). */
function horas_de_abertura(string $onde, array $params): array
{
    $porHora = q("SELECT HOUR(s.iniciada_em) AS h, COUNT(*) AS total FROM sessoes_leitura s WHERE $onde GROUP BY h", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
    $horas = [];
    for ($h = 0; $h < 24; $h++) {
        $horas[$h] = (int) ($porHora[$h] ?? 0);
    }
    return $horas;
}

/** Comportamento de um leitor: quando abre, quanto volta, o que lê e em qual aparelho. */
function adm_leitor(string $id): void
{
    exigir_admin();
    $leitor = linha('SELECT * FROM leitores WHERE id = ?', [(int) $id]) ?? nao_encontrado();

    $resumo = linha(
        'SELECT COUNT(*) AS aberturas, COUNT(DISTINCT edicao_id) AS edicoes, COUNT(DISTINCT DATE(iniciada_em)) AS dias,
                MIN(iniciada_em) AS primeira, MAX(iniciada_em) AS ultima
         FROM sessoes_leitura WHERE leitor_id = ?',
        [$leitor['id']]
    );
    $resumo['segundos'] = (int) valor('SELECT COALESCE(SUM(lp.segundos),0) FROM leituras_pagina lp JOIN sessoes_leitura s ON s.id = lp.sessao_id WHERE s.leitor_id = ?', [$leitor['id']]);

    $sessoes = q(
        'SELECT s.*, e.slug, e.data_publicacao, e.paginas FROM sessoes_leitura s JOIN edicoes e ON e.id = s.edicao_id
         WHERE s.leitor_id = ? ORDER BY s.iniciada_em DESC LIMIT 100',
        [$leitor['id']]
    )->fetchAll();
    $porSessao = [];
    if ($sessoes) {
        $ids = implode(',', array_map(fn($s) => (int) $s['id'], $sessoes));
        foreach (q("SELECT sessao_id, pagina, segundos FROM leituras_pagina WHERE sessao_id IN ($ids) ORDER BY pagina") as $lp) {
            $porSessao[$lp['sessao_id']][(int) $lp['pagina']] = (int) $lp['segundos'];
        }
    }
    foreach ($sessoes as &$s) {
        $s['paginas_tempo'] = $porSessao[$s['id']] ?? [];
        $s['segundos'] = array_sum($s['paginas_tempo']);
    }
    unset($s);

    $aparelhos = q(
        'SELECT COALESCE(dispositivo, IF(celular, "Celular", "Computador")) AS dispositivo, sistema, navegador, celular, COUNT(*) AS total
         FROM sessoes_leitura WHERE leitor_id = ? GROUP BY dispositivo, sistema, navegador, celular ORDER BY total DESC',
        [$leitor['id']]
    )->fetchAll();
    $buscas = q('SELECT termo, resultados, criado_em FROM buscas WHERE leitor_id = ? ORDER BY criado_em DESC LIMIT 30', [$leitor['id']])->fetchAll();
    $horas = horas_de_abertura('s.leitor_id = ?', [$leitor['id']]);

    adm_view('leitor', compact('leitor', 'resumo', 'sessoes', 'aparelhos', 'buscas', 'horas') + ['tituloPagina' => $leitor['nome'], 'aba' => 'leitores', 'mensagem' => mensagem()]);
}

/** Exclusão a pedido do leitor (direito previsto na LGPD). Apaga também o histórico de leitura. */
function adm_leitor_excluir(string $id): void
{
    exigir_admin(false, 'leitores');
    conferir_csrf();
    $l = linha('SELECT nome FROM leitores WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    q('UPDATE buscas SET leitor_id = NULL WHERE leitor_id = ?', [(int) $id]);
    q('DELETE FROM push_inscricoes WHERE leitor_id = ?', [(int) $id]);
    q('DELETE FROM leitores WHERE id = ?', [(int) $id]);
    mensagem('Os dados de ' . $l['nome'] . ' foram excluídos.');
    redirecionar(url('admin/leitores'));
}

/** Suspende ou libera o acesso de um leitor às edições, sem apagar o cadastro. */
function adm_leitor_bloquear(string $id): void
{
    exigir_admin(false, 'leitores');
    conferir_csrf();
    $l = linha('SELECT id, nome, bloqueado FROM leitores WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    q('UPDATE leitores SET bloqueado = ? WHERE id = ?', [$l['bloqueado'] ? 0 : 1, $l['id']]);
    mensagem($l['bloqueado'] ? 'Acesso de ' . $l['nome'] . ' liberado.' : 'Acesso de ' . $l['nome'] . ' suspenso.');
    redirecionar(url('admin/leitores/' . $l['id']));
}
