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
    return $pdo ??= conectar(config('banco'));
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

/** Acrescenta colunas criadas em versões mais novas a um banco já instalado. */
function atualizar_esquema(PDO $pdo): void
{
    $novas = [
        'edicoes' => ['descricao' => 'VARCHAR(300) NULL AFTER titulo'],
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
