<?php
declare(strict_types=1);

// Avisos no celular (notificações push), sem bibliotecas externas:
// chaves do servidor (VAPID), cifragem da mensagem (RFC 8291) e envio aos serviços de push.

function b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64u_ler(string $txt): string
{
    return (string) base64_decode(strtr($txt, '-_', '+/') . str_repeat('=', (4 - strlen($txt) % 4) % 4), true);
}

function ajuste(string $chave): ?string
{
    $v = valor('SELECT valor FROM ajustes WHERE chave = ?', [$chave]);
    return $v === null ? null : (string) $v;
}

function ajuste_gravar(string $chave, string $valor): void
{
    q('INSERT INTO ajustes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$chave, $valor]);
}

/** Ponto público de uma chave EC P-256 no formato cru (65 bytes). */
function ec_ponto_publico($chave): string
{
    $ec = openssl_pkey_get_details($chave)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/**
 * Par de chaves do servidor para os avisos. É criado uma vez e guardado no banco:
 * se for trocado, todos os aparelhos inscritos deixam de receber.
 * Devolve ['pem' => chave privada, 'publica' => chave pública em base64url] ou null se a hospedagem não tiver o recurso.
 */
function push_chaves(): ?array
{
    static $chaves = false;
    if ($chaves !== false) {
        return $chaves;
    }
    if (!function_exists('openssl_pkey_derive') || !function_exists('hash_hkdf') || !function_exists('curl_init')) {
        return $chaves = null;
    }
    $pem = ajuste('push_chave_privada');
    $publica = ajuste('push_chave_publica');
    if (!$pem || !$publica) {
        $nova = @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$nova || !openssl_pkey_export($nova, $pem)) {
            return $chaves = null;
        }
        $publica = b64u(ec_ponto_publico($nova));
        ajuste_gravar('push_chave_privada', $pem);
        ajuste_gravar('push_chave_publica', $publica);
    }
    return $chaves = ['pem' => $pem, 'publica' => $publica];
}

/** Só aceitamos inscrições dos serviços de push dos navegadores (o servidor não envia nada para outros endereços). */
function push_endpoint_valido(string $endpoint): bool
{
    $p = parse_url($endpoint);
    if (($p['scheme'] ?? '') !== 'https' || empty($p['host']) || strlen($endpoint) > 1000) {
        return false;
    }
    return (bool) preg_match(
        '/(^|\.)(fcm\.googleapis\.com|android\.googleapis\.com|push\.services\.mozilla\.com|notify\.windows\.com|push\.apple\.com)$/i',
        $p['host']
    );
}

/** Cifra a mensagem para um aparelho (padrão "aes128gcm" da Web Push). Devolve o corpo do pedido ou null. */
function push_cifrar(string $p256dh, string $auth, string $texto): ?string
{
    $ua = b64u_ler($p256dh);
    $segredo = b64u_ler($auth);
    if (strlen($ua) !== 65 || $ua[0] !== "\x04" || strlen($segredo) < 16) {
        return null;
    }
    $pemUa = "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $ua), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    $chaveUa = openssl_pkey_get_public($pemUa);
    $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$chaveUa || !$local) {
        return null;
    }
    $comum = openssl_pkey_derive($chaveUa, $local, 32);
    if ($comum === false) {
        return null;
    }
    $as = ec_ponto_publico($local);
    $sal = random_bytes(16);
    $ikm = hash_hkdf('sha256', $comum, 32, "WebPush: info\0" . $ua . $as, $segredo);
    $chave = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sal);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sal);
    $cifrado = openssl_encrypt($texto . "\x02", 'aes-128-gcm', $chave, OPENSSL_RAW_DATA, $nonce, $etiqueta);
    if ($cifrado === false) {
        return null;
    }
    return $sal . pack('N', 4096) . chr(65) . $as . $cifrado . $etiqueta;
}

/** Cabeçalho que identifica este servidor para o serviço de push (VAPID). */
function push_autorizacao(string $endpoint, array $chaves): ?string
{
    static $prontos = [];
    $p = parse_url($endpoint);
    $destino = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (isset($prontos[$destino])) {
        return $prontos[$destino];
    }
    $contato = (string) config('contato_privacidade', '');
    $quem = filter_var($contato, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $contato : url_completa('/');
    $dados = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
        . '.' . b64u(json_encode(['aud' => $destino, 'exp' => time() + 12 * 3600, 'sub' => $quem], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign($dados, $der, $chaves['pem'], OPENSSL_ALGO_SHA256)) {
        return null;
    }
    // A assinatura sai em DER (dois inteiros); o padrão pede os dois números colados, com 32 bytes cada.
    $pos = 2 + (ord($der[1]) > 0x80 ? ord($der[1]) - 0x80 : 0);
    $partes = '';
    for ($i = 0; $i < 2; $i++) {
        $tam = ord($der[$pos + 1]);
        $partes .= str_pad(ltrim(substr($der, $pos + 2, $tam), "\0"), 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $tam;
    }
    return $prontos[$destino] = 'vapid t=' . $dados . '.' . b64u($partes) . ', k=' . $chaves['publica'];
}

/** Assinatura curta que o aparelho devolve ao confirmar que mostrou ou abriu o aviso. */
function push_marca(int $notificacao, int $inscricao): string
{
    return substr(hash_hmac('sha256', "aviso.$notificacao.$inscricao", (string) config('segredo')), 0, 20);
}

/** Guarda (ou devolve) o último motivo de um envio sem resposta, para mostrar no painel. */
function push_ultimo_erro(?string $novo = null): ?string
{
    static $erro = null;
    return $novo === null ? $erro : ($erro = $novo);
}

/**
 * Envia vários avisos ao mesmo tempo.
 * $envios: [chave => ['endpoint', 'p256dh', 'auth', 'mensagem' => texto JSON]].
 * Devolve [chave => código HTTP do serviço de push (0 = sem resposta)].
 */
function push_enviar(array $envios, int $validade = 172800): array
{
    $chaves = push_chaves();
    $codigos = array_fill_keys(array_keys($envios), 0);
    if (!$chaves || !$envios) {
        return $codigos;
    }
    $disponivel = fn(string $f) => function_exists($f) && !in_array($f, array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
    $emParalelo = $disponivel('curl_multi_init') && $disponivel('curl_multi_exec') && $disponivel('curl_multi_add_handle');
    $multi = $emParalelo ? curl_multi_init() : null;
    $pedidos = [];
    foreach ($envios as $k => $e) {
        $corpo = push_cifrar($e['p256dh'], $e['auth'], $e['mensagem']);
        $autorizacao = $corpo === null ? null : push_autorizacao($e['endpoint'], $chaves);
        if ($corpo === null || $autorizacao === null) {
            $codigos[$k] = 400; // inscrição com chave inválida
            continue;
        }
        $c = curl_init($e['endpoint']);
        curl_setopt_array($c, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corpo,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/octet-stream',
                'Content-Encoding: aes128gcm',
                'TTL: ' . $validade,
                'Urgency: normal',
                'Authorization: ' . $autorizacao,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        if ($multi) {
            curl_multi_add_handle($multi, $c);
        } else {
            // Hospedagem sem envio em paralelo: um pedido de cada vez.
            curl_exec($c);
        }
        $pedidos[$k] = $c;
    }
    if ($multi) {
        do {
            $estado = curl_multi_exec($multi, $rodando);
            if ($rodando) {
                $disponivel('curl_multi_select') ? curl_multi_select($multi, 1.0) : usleep(50000);
            }
        } while ($rodando && $estado === CURLM_OK);
    }
    foreach ($pedidos as $k => $c) {
        $codigos[$k] = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        if ($codigos[$k] === 0 && curl_error($c) !== '') {
            push_ultimo_erro(curl_error($c));
        }
        if ($multi) {
            curl_multi_remove_handle($multi, $c);
        }
    }
    if ($multi) {
        curl_multi_close($multi);
    }
    return $codigos;
}

// ---------- Rotas públicas ----------

/** Dados para o navegador instalar o site como aplicativo. */
function pub_manifesto(): void
{
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode([
        'name' => config('nome_site') . ' | Acervo digital',
        'short_name' => config('nome_app', 'Gazeta'),
        'description' => 'Leia as edições da ' . config('nome_site') . ' e receba um aviso quando sair uma nova.',
        'lang' => 'pt-BR',
        'start_url' => url('/'),
        'scope' => url('/'),
        'display' => 'standalone',
        'background_color' => '#1c2452',
        'theme_color' => '#1c2452',
        'icons' => [
            ['src' => asset('img/icone-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => asset('img/icone-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
            ['src' => asset('img/icone-mascara-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function corpo_json(): array
{
    $dados = json_decode((string) file_get_contents('php://input', false, null, 0, 8000), true);
    return is_array($dados) ? $dados : [];
}

/** O aparelho aceitou receber avisos: guarda (ou atualiza) a inscrição. */
function pub_push_inscrever(): void
{
    $d = corpo_json();
    $endpoint = (string) ($d['endpoint'] ?? '');
    $p256dh = (string) ($d['p256dh'] ?? '');
    $auth = (string) ($d['auth'] ?? '');
    if (!push_endpoint_valido($endpoint) || strlen(b64u_ler($p256dh)) !== 65 || strlen(b64u_ler($auth)) < 16 || strlen($auth) > 60) {
        json_resposta(['erro' => 'Inscrição inválida.'], 422);
    }
    $leitor = leitor_atual();
    $ap = aparelho((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    q(
        'INSERT INTO push_inscricoes (leitor_id, endpoint, endpoint_hash, p256dh, auth, dispositivo, sistema, navegador, instalado, ativa, criado_em, visto_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
         ON DUPLICATE KEY UPDATE leitor_id = COALESCE(VALUES(leitor_id), leitor_id), p256dh = VALUES(p256dh), auth = VALUES(auth),
            instalado = GREATEST(instalado, VALUES(instalado)), ativa = 1, visto_em = VALUES(visto_em)',
        [$leitor['id'] ?? null, $endpoint, hash('sha256', $endpoint), $p256dh, $auth, $ap['dispositivo'], $ap['sistema'], $ap['navegador'], empty($d['instalado']) ? 0 : 1, agora(), agora()]
    );
    json_resposta(['ok' => true]);
}

/** O leitor desligou os avisos neste aparelho. */
function pub_push_sair(): void
{
    $endpoint = (string) (corpo_json()['endpoint'] ?? '');
    q('UPDATE push_inscricoes SET ativa = 0 WHERE endpoint_hash = ?', [hash('sha256', $endpoint)]);
    json_resposta(['ok' => true]);
}

/** O aparelho confirma que mostrou o aviso ("entregue") ou que o leitor tocou nele ("aberta"). */
function pub_push_evento(): void
{
    $d = corpo_json();
    $n = (int) ($d['n'] ?? 0);
    $i = (int) ($d['i'] ?? 0);
    if (!$n || !$i || !hash_equals(push_marca($n, $i), (string) ($d['k'] ?? ''))) {
        json_resposta(['erro' => 'Pedido inválido.'], 403);
    }
    $agora = agora();
    if (($d['e'] ?? '') === 'aberta') {
        q('UPDATE notificacao_envios SET entregue_em = COALESCE(entregue_em, ?), aberta_em = COALESCE(aberta_em, ?) WHERE notificacao_id = ? AND inscricao_id = ?', [$agora, $agora, $n, $i]);
    } else {
        q('UPDATE notificacao_envios SET entregue_em = COALESCE(entregue_em, ?) WHERE notificacao_id = ? AND inscricao_id = ?', [$agora, $n, $i]);
    }
    json_resposta(['ok' => true]);
}
