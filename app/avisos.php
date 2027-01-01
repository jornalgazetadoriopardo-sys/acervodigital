<?php
declare(strict_types=1);

// Painel: avisos (notificações push) para os leitores que aceitaram receber.

const AVISOS_POR_LOTE = 25;

/** Números de um aviso: destinatários, aceitos pelo serviço de push, entregues, abertos e falhas. */
function numeros_do_aviso(int $id): array
{
    $n = linha(
        "SELECT COUNT(*) AS destinatarios,
                COALESCE(SUM(situacao = 'pendente'), 0) AS pendentes,
                COALESCE(SUM(situacao = 'enviada'), 0) AS enviadas,
                COALESCE(SUM(situacao IN ('falhou', 'expirada')), 0) AS falhas,
                COALESCE(SUM(entregue_em IS NOT NULL), 0) AS entregues,
                COALESCE(SUM(aberta_em IS NOT NULL), 0) AS abertas
         FROM notificacao_envios WHERE notificacao_id = ?",
        [$id]
    );
    return array_map('intval', $n);
}

function inscritos_ativos(): int
{
    return (int) valor('SELECT COUNT(*) FROM push_inscricoes WHERE ativa = 1');
}

/** Texto padrão do aviso de edição nova. */
function texto_de_edicao_nova(array $ed): string
{
    return 'Leia agora a edição de ' . data_extenso($ed['data_publicacao'], false) . ', que acaba de ser publicada.';
}

function adm_avisos(array $erros = [], array $valores = []): void
{
    exigir_admin();
    $avisos = q(
        "SELECT n.*, COUNT(e.inscricao_id) AS destinatarios,
                COALESCE(SUM(e.situacao = 'enviada'), 0) AS enviadas,
                COALESCE(SUM(e.situacao = 'pendente'), 0) AS pendentes,
                COALESCE(SUM(e.situacao IN ('falhou', 'expirada')), 0) AS falhas,
                COALESCE(SUM(e.entregue_em IS NOT NULL), 0) AS entregues,
                COALESCE(SUM(e.aberta_em IS NOT NULL), 0) AS abertas
         FROM notificacoes n LEFT JOIN notificacao_envios e ON e.notificacao_id = n.id
         GROUP BY n.id ORDER BY n.id DESC LIMIT 60"
    )->fetchAll();
    $resumo = [
        'leitores' => (int) valor('SELECT COUNT(*) FROM leitores'),
        'inscritos' => inscritos_ativos(),
        'identificados' => (int) valor('SELECT COUNT(DISTINCT leitor_id) FROM push_inscricoes WHERE ativa = 1 AND leitor_id IS NOT NULL'),
        'instalados' => (int) valor('SELECT COUNT(*) FROM push_inscricoes WHERE ativa = 1 AND instalado = 1'),
        'novos7' => (int) valor('SELECT COUNT(*) FROM push_inscricoes WHERE ativa = 1 AND criado_em > ?', [date('Y-m-d H:i:s', time() - 7 * 86400)]),
        'desligados' => (int) valor('SELECT COUNT(*) FROM push_inscricoes WHERE ativa = 0'),
    ];
    $sistemas = q("SELECT COALESCE(sistema, 'Outro') AS sistema, COUNT(*) AS total FROM push_inscricoes WHERE ativa = 1 GROUP BY sistema ORDER BY total DESC")->fetchAll();
    adm_view('avisos', compact('avisos', 'resumo', 'sistemas', 'erros', 'valores') + [
        'tituloPagina' => 'Avisos',
        'aba' => 'avisos',
        'mensagem' => mensagem(),
        'disponivel' => push_chaves() !== null,
    ]);
}

/** Cria o aviso e a lista de aparelhos que vão receber. O envio em si é feito em lotes pela página do aviso. */
function adm_aviso_criar(): void
{
    $eu = exigir_admin(false, 'avisos');
    conferir_csrf();
    if (!push_chaves()) {
        mensagem('Esta hospedagem não tem os recursos necessários para enviar avisos.');
        redirecionar(url('admin/avisos'));
    }
    $edicaoId = (int) ($_POST['edicao_id'] ?? 0);
    $erros = [];
    if ($edicaoId) {
        $ed = linha('SELECT * FROM edicoes WHERE id = ?', [$edicaoId]) ?? nao_encontrado();
        if (!$ed['publicada']) {
            mensagem('Esta edição não está visível no site. Publique antes de avisar os leitores.');
            redirecionar(url('admin/edicoes/' . $ed['id']));
        }
        $titulo = (string) config('nome_site');
        $texto = texto_de_edicao_nova($ed);
        $link = url_completa('edicao/' . $ed['slug'], ['o' => 'aviso']);
    } else {
        $titulo = trim(mb_substr((string) ($_POST['titulo'] ?? ''), 0, 80));
        $texto = trim(mb_substr((string) ($_POST['texto'] ?? ''), 0, 240));
        $link = trim((string) ($_POST['link'] ?? ''));
        if ($titulo === '') {
            $erros[] = 'Escreva o título do aviso.';
        }
        if ($texto === '') {
            $erros[] = 'Escreva a mensagem do aviso.';
        }
        if ($link === '') {
            $link = url_completa('/');
        } elseif (!preg_match('#^https?://[^\s]+$#i', $link) || strlen($link) > 500) {
            $erros[] = 'O link precisa ser um endereço completo, começando com https://';
        }
    }
    if (!$erros && inscritos_ativos() === 0) {
        $erros[] = 'Ainda não há nenhum aparelho inscrito para receber avisos.';
    }
    if ($erros) {
        if ($edicaoId) {
            mensagem($erros[0]);
            redirecionar(url('admin/edicoes/' . $edicaoId));
        }
        http_response_code(422);
        adm_avisos($erros, ['titulo' => $titulo, 'texto' => $texto, 'link' => (string) ($_POST['link'] ?? '')]);
        return;
    }
    $pdo = db();
    $pdo->beginTransaction();
    q('INSERT INTO notificacoes (titulo, texto, link, edicao_id, autor, criado_em) VALUES (?, ?, ?, ?, ?, ?)', [$titulo, $texto, $link, $edicaoId ?: null, $eu['usuario'], agora()]);
    $id = (int) $pdo->lastInsertId();
    q("INSERT INTO notificacao_envios (notificacao_id, inscricao_id, situacao) SELECT ?, id, 'pendente' FROM push_inscricoes WHERE ativa = 1", [$id]);
    $pdo->commit();
    redirecionar(url('admin/avisos/' . $id));
}

function adm_aviso(string $id): void
{
    exigir_admin();
    $aviso = linha('SELECT n.*, e.data_publicacao FROM notificacoes n LEFT JOIN edicoes e ON e.id = n.edicao_id WHERE n.id = ?', [(int) $id]) ?? nao_encontrado();
    $numeros = numeros_do_aviso((int) $aviso['id']);
    $porSistema = q(
        "SELECT COALESCE(i.sistema, 'Outro') AS sistema, COUNT(*) AS total,
                COALESCE(SUM(e.situacao = 'enviada'), 0) AS enviadas,
                COALESCE(SUM(e.entregue_em IS NOT NULL), 0) AS entregues,
                COALESCE(SUM(e.aberta_em IS NOT NULL), 0) AS abertas
         FROM notificacao_envios e LEFT JOIN push_inscricoes i ON i.id = e.inscricao_id
         WHERE e.notificacao_id = ? GROUP BY sistema ORDER BY total DESC",
        [$aviso['id']]
    )->fetchAll();
    $quemAbriu = q(
        'SELECT l.id, l.nome, e.aberta_em FROM notificacao_envios e
         JOIN push_inscricoes i ON i.id = e.inscricao_id JOIN leitores l ON l.id = i.leitor_id
         WHERE e.notificacao_id = ? AND e.aberta_em IS NOT NULL ORDER BY e.aberta_em DESC LIMIT 100',
        [$aviso['id']]
    )->fetchAll();
    adm_view('aviso', compact('aviso', 'numeros', 'porSistema', 'quemAbriu') + ['tituloPagina' => 'Aviso', 'aba' => 'avisos', 'mensagem' => mensagem()]);
}

/** Envia o próximo lote de um aviso e devolve os números atualizados. A página chama até não restar pendente. */
function adm_aviso_enviar(string $id): void
{
    exigir_admin(true, 'avisos');
    conferir_csrf();
    $aviso = linha('SELECT * FROM notificacoes WHERE id = ?', [(int) $id]) ?? json_resposta(['erro' => 'Aviso não encontrado.'], 404);
    $lote = q(
        "SELECT i.id, i.endpoint, i.p256dh, i.auth FROM notificacao_envios e JOIN push_inscricoes i ON i.id = e.inscricao_id
         WHERE e.notificacao_id = ? AND e.situacao = 'pendente' ORDER BY i.id LIMIT " . AVISOS_POR_LOTE,
        [$aviso['id']]
    )->fetchAll();
    $imagem = null;
    if ($aviso['edicao_id'] && ($ed = linha('SELECT slug, capa FROM edicoes WHERE id = ?', [$aviso['edicao_id']])) && $ed['capa']) {
        $imagem = url_completa('previa/' . $ed['slug'] . '.jpg');
    }
    $envios = [];
    foreach ($lote as $i) {
        $envios[$i['id']] = $i + ['mensagem' => json_encode([
            't' => $aviso['titulo'], 'c' => $aviso['texto'], 'u' => $aviso['link'], 'g' => $imagem,
            'n' => (int) $aviso['id'], 'i' => (int) $i['id'], 'k' => push_marca((int) $aviso['id'], (int) $i['id']),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }
    try {
        $codigos = push_enviar($envios);
    } catch (Throwable $erro) {
        error_log('Acervo: falha ao enviar aviso: ' . $erro->getMessage() . ' em ' . $erro->getFile() . ':' . $erro->getLine());
        json_resposta(['erro' => 'o servidor não conseguiu enviar: ' . $erro->getMessage() . ' (' . basename($erro->getFile()) . ', linha ' . $erro->getLine() . ')'], 500);
    }
    foreach ($codigos as $inscricao => $codigo) {
        $situacao = $codigo >= 200 && $codigo < 300 ? 'enviada' : (in_array($codigo, [400, 404, 410], true) ? 'expirada' : 'falhou');
        q('UPDATE notificacao_envios SET situacao = ?, codigo = ?, enviada_em = ? WHERE notificacao_id = ? AND inscricao_id = ?', [$situacao, $codigo, agora(), $aviso['id'], $inscricao]);
        if ($situacao === 'expirada') {
            // O aparelho desinstalou o aplicativo ou desligou os avisos: sai da lista.
            q('UPDATE push_inscricoes SET ativa = 0 WHERE id = ?', [$inscricao]);
        }
    }
    json_resposta(numeros_do_aviso((int) $aviso['id']) + ['motivo' => push_ultimo_erro()]);
}

/** Avisos já enviados sobre uma edição (para a página da edição). */
function avisos_da_edicao(int $edicaoId): array
{
    return q('SELECT id, criado_em FROM notificacoes WHERE edicao_id = ? ORDER BY id DESC', [$edicaoId])->fetchAll();
}
