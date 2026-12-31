<?php
declare(strict_types=1);

/** Configuração (config.php na raiz). Devolve null se o sistema não foi instalado. */
function config(?string $chave = null, mixed $padrao = null): mixed
{
    static $cfg = false;
    if ($cfg === false) {
        $arquivo = RAIZ . '/config.php';
        $cfg = is_file($arquivo) ? require $arquivo : null;
    }
    if ($chave === null) {
        return $cfg;
    }
    return $cfg[$chave] ?? $padrao;
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Pasta onde o sistema está publicado ('' na raiz do domínio, '/acervo' numa subpasta). */
function caminho_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $fixo = config() ? config('caminho_base') : null;
    if (is_string($fixo)) {
        return $base = rtrim($fixo, '/');
    }
    if (PHP_SAPI === 'cli-server') {
        return $base = '';
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    // Quando a raiz do projeto redireciona para public/, a URL não mostra o "/public".
    if (str_ends_with($dir, '/public') && !str_starts_with($uri, $dir . '/') && $uri !== $dir) {
        $dir = substr($dir, 0, -7);
    }
    return $base = $dir;
}

function caminho_pedido(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $uri = rawurldecode($uri);
    $base = caminho_base();
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    $uri = '/' . trim($uri, '/');
    return $uri;
}

function url(string $caminho = '/', array $params = []): string
{
    $u = caminho_base() . '/' . ltrim($caminho, '/');
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    return $params ? $u . '?' . http_build_query($params) : $u;
}

function https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function url_completa(string $caminho = '/', array $params = []): string
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return (https() ? 'https://' : 'http://') . $host . url($caminho, $params);
}

function asset(string $arquivo): string
{
    $fs = RAIZ . '/public/assets/' . $arquivo;
    $v = is_file($fs) ? (string) filemtime($fs) : '1';
    return url('assets/' . $arquivo) . '?v=' . $v;
}

function redirecionar(string $destino): never
{
    header('Location: ' . $destino, true, 302);
    exit;
}

function view(string $__nome, array $__dados = [], ?string $__layout = 'layout'): void
{
    extract($__dados, EXTR_SKIP);
    ob_start();
    require RAIZ . '/app/views/' . $__nome . '.php';
    $conteudo = ob_get_clean();
    if ($__layout === null) {
        echo $conteudo;
        return;
    }
    require RAIZ . '/app/views/' . $__layout . '.php';
}

function nao_encontrado(): never
{
    http_response_code(404);
    view('erro', ['titulo' => 'Página não encontrada', 'mensagem' => 'O endereço pode ter mudado ou a edição ainda não foi publicada.']);
    exit;
}

function json_resposta(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

// ---------- Datas em português ----------

const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const DIAS_SEMANA = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

/** "quinta-feira, 31 de dezembro de 2026" */
function data_extenso(string $data, bool $comSemana = true): string
{
    $t = strtotime($data);
    $s = (int) date('j', $t) . ' de ' . MESES[(int) date('n', $t)] . ' de ' . date('Y', $t);
    return $comSemana ? DIAS_SEMANA[(int) date('w', $t)] . ', ' . $s : $s;
}

/** "31 dez 2026" */
function data_curta(string $data): string
{
    $t = strtotime($data);
    return (int) date('j', $t) . ' ' . mb_substr(MESES[(int) date('n', $t)], 0, 3) . ' ' . date('Y', $t);
}

function data_valida(string $d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function duracao(int|float $segundos): string
{
    $s = (int) round($segundos);
    if ($s < 60) {
        return $s . ' s';
    }
    if ($s < 3600) {
        return intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s';
    }
    return intdiv($s, 3600) . ' h ' . str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT) . ' min';
}

function numero(int|float $n): string
{
    return number_format((float) $n, 0, ',', '.');
}

function tamanho_legivel(int $bytes): string
{
    return $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.') . ' MB'
        : number_format($bytes / 1024, 0, ',', '.') . ' KB';
}

// ---------- WhatsApp ----------

/** Normaliza para 55 + DDD + número. Devolve null se não parecer um celular/telefone brasileiro. */
function normalizar_whatsapp(string $bruto): ?string
{
    $d = preg_replace('/\D+/', '', $bruto);
    if (strlen($d) >= 12 && str_starts_with($d, '55')) {
        $d = substr($d, 2);
    }
    $d = ltrim($d, '0');
    if (!preg_match('/^[1-9][0-9]9?[0-9]{8}$/', $d)) {
        return null;
    }
    return '55' . $d;
}

function whatsapp_legivel(string $w): string
{
    $d = str_starts_with($w, '55') ? substr($w, 2) : $w;
    $ddd = substr($d, 0, 2);
    $n = substr($d, 2);
    return '(' . $ddd . ') ' . substr($n, 0, -4) . '-' . substr($n, -4);
}

// ---------- Busca: trechos com destaque ----------

/** Palavras úteis de uma consulta (sem aspas e sinais). */
function termos_da_busca(string $q): array
{
    preg_match_all('/[\p{L}\p{N}]+/u', $q, $m);
    return array_values(array_unique(array_filter($m[0], fn($t) => mb_strlen($t) >= 2)));
}

/** Expressão regular que encontra o termo ignorando acentos e maiúsculas. */
function padrao_sem_acento(array $termos): ?string
{
    static $classes = [
        'a' => '[aáàâãä]', 'e' => '[eéèêë]', 'i' => '[iíìîï]', 'o' => '[oóòôõö]',
        'u' => '[uúùûü]', 'c' => '[cç]', 'n' => '[nñ]',
    ];
    $partes = [];
    foreach ($termos as $t) {
        $base = strtr(mb_strtolower($t), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        $p = '';
        foreach (mb_str_split($base) as $letra) {
            $p .= $classes[$letra] ?? preg_quote($letra, '/');
        }
        $partes[] = $p;
    }
    return $partes ? '/(' . implode('|', $partes) . ')/iu' : null;
}

/** Recorta o texto em volta da primeira ocorrência e marca os termos com <mark>. Devolve HTML seguro. */
function trecho_destacado(string $texto, array $termos, int $largura = 260): string
{
    $padrao = padrao_sem_acento($termos);
    $inicio = 0;
    if ($padrao && preg_match($padrao, $texto, $m, PREG_OFFSET_CAPTURE)) {
        $pos = mb_strlen(substr($texto, 0, $m[0][1]));
        $inicio = max(0, $pos - intdiv($largura, 3));
    }
    $corte = mb_substr($texto, $inicio, $largura);
    if ($inicio > 0) {
        $corte = '…' . preg_replace('/^\S*\s/u', '', $corte, 1);
    }
    if ($inicio + $largura < mb_strlen($texto)) {
        $corte = preg_replace('/\s\S*$/u', '', $corte, 1) . '…';
    }
    if (!$padrao) {
        return e($corte);
    }
    $html = '';
    foreach (preg_split($padrao, $corte, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $parte) {
        $html .= $i % 2 ? '<mark>' . e($parte) . '</mark>' : e($parte);
    }
    return $html;
}

// ---------- Envio de arquivos (com suporte a "Range", que o leitor de PDF usa) ----------

function enviar_arquivo(string $caminho, string $mime, string $cache = 'private, max-age=3600'): never
{
    if (!is_file($caminho)) {
        nao_encontrado();
    }
    $tamanho = filesize($caminho);
    $inicio = 0;
    $fim = $tamanho - 1;
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');

    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m)) {
        if ($m[1] === '' && $m[2] !== '') {
            $inicio = max(0, $tamanho - (int) $m[2]);
        } else {
            $inicio = (int) $m[1];
            if ($m[2] !== '') {
                $fim = min((int) $m[2], $tamanho - 1);
            }
        }
        if ($inicio > $fim || $inicio >= $tamanho) {
            http_response_code(416);
            header("Content-Range: bytes */$tamanho");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $inicio-$fim/$tamanho");
    }
    header('Content-Length: ' . ($fim - $inicio + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        exit;
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    $f = fopen($caminho, 'rb');
    fseek($f, $inicio);
    $resta = $fim - $inicio + 1;
    while ($resta > 0 && !feof($f) && !connection_aborted()) {
        $bloco = fread($f, (int) min(262144, $resta));
        if ($bloco === false) {
            break;
        }
        echo $bloco;
        flush();
        $resta -= strlen($bloco);
    }
    fclose($f);
    exit;
}

function ip_cliente(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function origem_limpa(?string $o): ?string
{
    $o = strtolower(trim((string) $o));
    return preg_match('/^[a-z0-9_-]{1,40}$/', $o) ? $o : null;
}

/** Tipo de aparelho, sistema e navegador a partir do "User-Agent". */
function aparelho(string $ua): array
{
    $dispositivo = match (true) {
        (bool) preg_match('/iPad|Tablet|Android(?!.*Mobi)/i', $ua) => 'Tablet',
        (bool) preg_match('/Mobi|iPhone|Android/i', $ua) => 'Celular',
        default => 'Computador',
    };
    $sistema = match (true) {
        str_contains($ua, 'Android') => 'Android',
        (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'CrOS') => 'ChromeOS',
        str_contains($ua, 'Mac OS X') => 'macOS',
        str_contains($ua, 'Linux') => 'Linux',
        default => null,
    };
    $navegador = match (true) {
        str_contains($ua, 'WhatsApp') => 'WhatsApp',
        (bool) preg_match('/FBAN|FBAV/', $ua) => 'Facebook',
        str_contains($ua, 'Instagram') => 'Instagram',
        str_contains($ua, 'Edg') => 'Edge',
        (bool) preg_match('/OPR|Opera/', $ua) => 'Opera',
        str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
        (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
        (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
        str_contains($ua, 'Safari') => 'Safari',
        default => null,
    };
    return ['dispositivo' => $dispositivo, 'sistema' => $sistema, 'navegador' => $navegador];
}

/** "Celular, Android, Chrome" para uma linha de sessoes_leitura (inclusive as antigas, sem detalhe). */
function aparelho_texto(array $sessao): string
{
    $partes = array_filter([$sessao['dispositivo'] ?? ($sessao['celular'] ? 'Celular' : 'Computador'), $sessao['sistema'] ?? null, $sessao['navegador'] ?? null]);
    return implode(', ', $partes);
}

/** "31/12/2026, quinta, 19:45" */
function momento(string $dataHora): string
{
    $t = strtotime($dataHora);
    return date('d/m/Y', $t) . ', ' . explode('-', DIAS_SEMANA[(int) date('w', $t)])[0] . ', ' . date('H:i', $t);
}
