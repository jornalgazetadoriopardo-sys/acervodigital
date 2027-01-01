<?php
declare(strict_types=1);

// Usuários do painel e seus níveis de acesso (ver PAPEIS em admin.php).
// Os leitores do jornal são outra coisa: ficam na lista "Leitores" e não entram no painel.

function administradores_ativos(?int $semContar = null): int
{
    return (int) valor("SELECT COUNT(*) FROM admins WHERE papel = 'administrador' AND ativo = 1 AND id <> ?", [$semContar ?? 0]);
}

/** Confere usuário, nome, nível e senha. Devolve a lista de erros. */
function validar_usuario(array $d, bool $senhaObrigatoria, ?int $id = null): array
{
    $erros = [];
    if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $d['usuario'])) {
        $erros[] = 'O usuário deve ter de 3 a 60 letras ou números, sem espaços.';
    } elseif (valor('SELECT id FROM admins WHERE usuario = ? AND id <> ?', [$d['usuario'], $id ?? 0])) {
        $erros[] = 'Já existe alguém com este usuário.';
    }
    if (!isset(PAPEIS[$d['papel']])) {
        $erros[] = 'Escolha um nível de acesso.';
    }
    if (($senhaObrigatoria || $d['senha'] !== '') && strlen($d['senha']) < 10) {
        $erros[] = 'A senha precisa ter pelo menos 10 caracteres.';
    }
    return $erros;
}

function dados_do_formulario(): array
{
    return [
        'usuario' => trim((string) ($_POST['usuario'] ?? '')),
        'nome' => trim(mb_substr((string) ($_POST['nome'] ?? ''), 0, 120)),
        'papel' => (string) ($_POST['papel'] ?? ''),
        'senha' => (string) ($_POST['senha'] ?? ''),
        'ativo' => empty($_POST['ativo']) ? 0 : 1,
    ];
}

function adm_usuarios(array $erros = [], array $valores = []): void
{
    exigir_admin(false, 'usuarios');
    $usuarios = q('SELECT id, usuario, nome, papel, ativo, ultimo_acesso_em, criado_em FROM admins ORDER BY ativo DESC, nome, usuario')->fetchAll();
    adm_view('usuarios', compact('usuarios', 'erros', 'valores') + [
        'tituloPagina' => 'Usuários',
        'aba' => 'usuarios',
        'mensagem' => mensagem(),
        'totalLeitores' => (int) valor('SELECT COUNT(*) FROM leitores'),
    ]);
}

function adm_usuario_criar(): void
{
    exigir_admin(false, 'usuarios');
    conferir_csrf();
    $d = dados_do_formulario();
    $erros = validar_usuario($d, true);
    if ($erros) {
        http_response_code(422);
        adm_usuarios($erros, $d);
        return;
    }
    q('INSERT INTO admins (usuario, nome, papel, ativo, senha_hash, criado_em) VALUES (?, ?, ?, 1, ?, ?)', [
        $d['usuario'], $d['nome'] ?: null, $d['papel'], password_hash($d['senha'], PASSWORD_DEFAULT), agora(),
    ]);
    mensagem('Usuário ' . $d['usuario'] . ' criado como ' . PAPEIS[$d['papel']]['nome'] . '. Passe a senha para a pessoa por um meio seguro.');
    redirecionar(url('admin/usuarios'));
}

function adm_usuario(string $id, array $erros = []): void
{
    $eu = exigir_admin(false, 'usuarios');
    $u = linha('SELECT id, usuario, nome, papel, ativo, ultimo_acesso_em, criado_em FROM admins WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    adm_view('usuario', compact('u', 'erros') + ['tituloPagina' => 'Usuário ' . $u['usuario'], 'aba' => 'usuarios', 'souEu' => (int) $u['id'] === (int) $eu['id']]);
}

function adm_usuario_salvar(string $id): void
{
    exigir_admin(false, 'usuarios');
    conferir_csrf();
    $u = linha('SELECT * FROM admins WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    $d = dados_do_formulario();
    $erros = validar_usuario($d, false, (int) $u['id']);
    // O painel nunca pode ficar sem um administrador geral ativo.
    $deixaDeSerAdmin = $u['papel'] === 'administrador' && $u['ativo'] && ($d['papel'] !== 'administrador' || !$d['ativo']);
    if ($deixaDeSerAdmin && administradores_ativos((int) $u['id']) === 0) {
        $erros[] = 'Este é o único administrador geral ativo. Crie ou promova outro antes de mudar este.';
    }
    if ($erros) {
        http_response_code(422);
        adm_usuario($id, $erros);
        return;
    }
    q('UPDATE admins SET usuario = ?, nome = ?, papel = ?, ativo = ? WHERE id = ?', [$d['usuario'], $d['nome'] ?: null, $d['papel'], $d['ativo'], $u['id']]);
    if ($d['senha'] !== '') {
        q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash($d['senha'], PASSWORD_DEFAULT), $u['id']]);
    }
    mensagem('Usuário ' . $d['usuario'] . ' salvo.' . ($d['senha'] !== '' ? ' A senha foi trocada.' : ''));
    redirecionar(url('admin/usuarios'));
}

function adm_usuario_excluir(string $id): void
{
    $eu = exigir_admin(false, 'usuarios');
    conferir_csrf();
    $u = linha('SELECT * FROM admins WHERE id = ?', [(int) $id]) ?? nao_encontrado();
    if ((int) $u['id'] === (int) $eu['id']) {
        mensagem('Você não pode excluir o seu próprio usuário.');
    } elseif ($u['papel'] === 'administrador' && $u['ativo'] && administradores_ativos((int) $u['id']) === 0) {
        mensagem('Este é o único administrador geral ativo e não pode ser excluído.');
    } else {
        q('DELETE FROM admins WHERE id = ?', [$u['id']]);
        mensagem('Usuário ' . $u['usuario'] . ' excluído.');
    }
    redirecionar(url('admin/usuarios'));
}

/** Minha conta: qualquer nível pode trocar a própria senha. */
function adm_conta(array $erros = []): void
{
    $eu = exigir_admin();
    adm_view('conta', ['eu' => $eu, 'erros' => $erros, 'tituloPagina' => 'Minha conta', 'aba' => 'conta', 'mensagem' => mensagem()]);
}

function adm_conta_salvar(): void
{
    $eu = exigir_admin();
    conferir_csrf();
    $atual = (string) ($_POST['senha_atual'] ?? '');
    $nova = (string) ($_POST['senha_nova'] ?? '');
    $erros = [];
    if (!password_verify($atual, (string) valor('SELECT senha_hash FROM admins WHERE id = ?', [$eu['id']]))) {
        $erros[] = 'A senha atual não confere.';
    }
    if (strlen($nova) < 10) {
        $erros[] = 'A senha nova precisa ter pelo menos 10 caracteres.';
    }
    if ($erros) {
        http_response_code(422);
        adm_conta($erros);
        return;
    }
    q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $eu['id']]);
    mensagem('Senha trocada.');
    redirecionar(url('admin/conta'));
}
