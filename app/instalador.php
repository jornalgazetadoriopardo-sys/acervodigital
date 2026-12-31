<?php
declare(strict_types=1);

/**
 * Instalação pelo navegador: aparece enquanto não existir config.php.
 * Testa o banco, cria as tabelas, o primeiro usuário do painel e grava o config.php.
 */
function instalador(string $metodo): void
{
    sessao_admin();
    $erros = [];
    $v = [
        'nome_site' => 'Gazeta do Rio Pardo',
        'host' => 'localhost', 'nome' => '', 'usuario' => '', 'senha' => '',
        'admin' => '', 'contato' => '',
    ];
    $manual = null;

    if ($metodo === 'POST') {
        conferir_csrf();
        foreach ($v as $k => $_) {
            $v[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        $senhaAdmin = (string) ($_POST['senha_admin'] ?? '');
        if ($v['nome_site'] === '') {
            $erros[] = 'Informe o nome do jornal.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $v['admin'])) {
            $erros[] = 'O usuário do painel deve ter de 3 a 60 letras ou números, sem espaços.';
        }
        if (strlen($senhaAdmin) < 10) {
            $erros[] = 'A senha do painel precisa ter pelo menos 10 caracteres.';
        }
        if (!$erros) {
            try {
                $pdo = conectar($v);
                instalar_esquema($pdo);
                atualizar_esquema($pdo);
                if (!$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn()) {
                    $pdo->prepare('INSERT INTO admins (usuario, senha_hash, criado_em) VALUES (?, ?, ?)')
                        ->execute([$v['admin'], password_hash($senhaAdmin, PASSWORD_DEFAULT), agora()]);
                }
            } catch (PDOException $e) {
                error_log('Acervo: instalação: ' . $e->getMessage());
                $erros[] = 'Não foi possível usar o banco de dados. Confira servidor, nome do banco, usuário e senha. (' . $e->getCode() . ')';
            }
        }
        if (!$erros) {
            $cfg = [
                'nome_site' => $v['nome_site'],
                'banco' => ['host' => $v['host'], 'nome' => $v['nome'], 'usuario' => $v['usuario'], 'senha' => $v['senha']],
                'segredo' => bin2hex(random_bytes(32)),
                'exigir_cadastro' => true,
                'contato_privacidade' => $v['contato'],
            ];
            $php = "<?php\n// Gerado pelo instalador em " . agora() . ". Não publique este arquivo.\nreturn " . var_export($cfg, true) . ";\n";
            if (@file_put_contents(RAIZ . '/config.php', $php, LOCK_EX) !== false) {
                @chmod(RAIZ . '/config.php', 0640);
                redirecionar(url('admin/entrar'));
            }
            $manual = $php;
        }
    }

    $avisos = [];
    foreach (['storage/pdfs', 'storage/capas', 'storage/tmp'] as $pasta) {
        if (!is_dir(RAIZ . '/' . $pasta)) {
            @mkdir(RAIZ . '/' . $pasta, 0775, true);
        }
        if (!is_writable(RAIZ . '/' . $pasta)) {
            $avisos[] = "A pasta $pasta precisa de permissão de escrita.";
        }
    }
    if (!extension_loaded('pdo_mysql')) {
        $avisos[] = 'A extensão pdo_mysql do PHP não está ativa neste servidor.';
    }

    view('instalar', ['v' => $v, 'erros' => $erros, 'avisos' => $avisos, 'manual' => $manual, 'csrf' => csrf(), 'tituloPagina' => 'Instalação'], 'admin/layout');
}
