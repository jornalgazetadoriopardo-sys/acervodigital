<?php
declare(strict_types=1);

function conectar(array $c): PDO
{
    $host = $c['host'] ?? 'localhost';
    $dsn = 'mysql:';
    if (str_starts_with($host, '/')) {
        $dsn .= 'unix_socket=' . $host;
    } elseif (str_contains($host, ':')) {
        [$h, $porta] = explode(':', $host, 2);
        $dsn .= "host=$h;port=$porta";
    } else {
        $dsn .= 'host=' . $host;
    }
    $dsn .= ';dbname=' . $c['nome'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $c['usuario'], $c['senha'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // As datas são gravadas pelo PHP no horário de Brasília; o banco acompanha.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = conectar(config('banco'));
        // Depois de uma atualização do sistema, acrescenta ao banco as colunas novas (uma vez só).
        $marca = ARMAZENAMENTO . '/esquema.versao';
        if ((int) @file_get_contents($marca) !== VERSAO_ESQUEMA) {
            atualizar_esquema($pdo);
            @file_put_contents($marca, (string) VERSAO_ESQUEMA, LOCK_EX);
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function linha(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function valor(string $sql, array $params = []): mixed
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function instalar_esquema(PDO $pdo): void
{
    $sql = file_get_contents(RAIZ . '/database/schema.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $comando) {
        $pdo->exec($comando);
    }
}

/** Aumente este número sempre que atualizar_esquema() ganhar colunas novas. */
const VERSAO_ESQUEMA = 5;

/** Acrescenta colunas criadas em versões mais novas a um banco já instalado. */
function atualizar_esquema(PDO $pdo): void
{
    // Tabelas novas: o arquivo do esquema só cria o que ainda não existe.
    instalar_esquema($pdo);
    $novas = [
        'admins' => [
            'nome' => 'VARCHAR(120) NULL AFTER usuario',
            'papel' => "VARCHAR(20) NOT NULL DEFAULT 'administrador' AFTER nome",
            'ativo' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER papel',
            'ultimo_acesso_em' => 'DATETIME NULL',
        ],
        'leitores' => ['bloqueado' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER origem'],
        'edicoes' => [
            'descricao' => 'VARCHAR(300) NULL AFTER titulo',
            'pagina_manchete' => 'SMALLINT UNSIGNED NULL AFTER descricao',
            'chamadas' => 'TEXT NULL AFTER pagina_manchete',
        ],
        'sessoes_leitura' => [
            'dispositivo' => 'VARCHAR(20) NULL AFTER celular',
            'sistema' => 'VARCHAR(20) NULL AFTER dispositivo',
            'navegador' => 'VARCHAR(30) NULL AFTER sistema',
        ],
    ];
    foreach ($novas as $tabela => $colunas) {
        $existentes = $pdo->query("SHOW COLUMNS FROM $tabela")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($colunas as $nome => $definicao) {
            if (!in_array($nome, $existentes, true)) {
                $pdo->exec("ALTER TABLE $tabela ADD COLUMN $nome $definicao");
            }
        }
    }
}
