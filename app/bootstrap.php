<?php
declare(strict_types=1);

define('RAIZ', dirname(__DIR__));
define('ARMAZENAMENTO', RAIZ . '/storage');

date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');

require __DIR__ . '/funcoes.php';
require __DIR__ . '/banco.php';
require __DIR__ . '/publico.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/usuarios.php';
require __DIR__ . '/push.php';
require __DIR__ . '/avisos.php';
require __DIR__ . '/instalador.php';

function despachar(): void
{
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($metodo === 'HEAD') {
        $metodo = 'GET';
    }
    $caminho = caminho_pedido();

    // Sem config.php o sistema ainda não foi instalado.
    if (config() === null) {
        instalador($metodo);
        return;
    }

    $rotas = [
        ['GET',  '#^/$#', 'pub_inicio'],
        ['GET',  '#^/acervo/(\d{4})$#', 'pub_ano'],
        ['GET',  '#^/edicao/([a-z0-9-]+)$#', 'pub_edicao'],
        ['GET',  '#^/edicao/([a-z0-9-]+)/pdf$#', 'pub_pdf'],
        ['GET',  '#^/capa/([a-z0-9-]+)\.jpg$#', 'pub_capa'],
        ['GET',  '#^/previa/([a-z0-9-]+)\.jpg$#', 'pub_previa'],
        ['GET',  '#^/busca$#', 'pub_busca'],
        ['GET',  '#^/ir$#', 'pub_ir_data'],
        ['POST', '#^/cadastro$#', 'pub_cadastro'],
        ['POST', '#^/api/leitura$#', 'pub_api_leitura'],
        ['GET',  '#^/manifest\.json$#', 'pub_manifesto'],
        ['POST', '#^/api/push/inscrever$#', 'pub_push_inscrever'],
        ['POST', '#^/api/push/sair$#', 'pub_push_sair'],
        ['POST', '#^/api/push/evento$#', 'pub_push_evento'],
        ['GET',  '#^/privacidade$#', 'pub_privacidade'],

        ['GET',  '#^/admin/entrar$#', 'adm_entrar'],
        ['POST', '#^/admin/entrar$#', 'adm_entrar_post'],
        ['POST', '#^/admin/sair$#', 'adm_sair'],
        ['GET',  '#^/admin$#', 'adm_painel'],
        ['GET',  '#^/admin/edicoes$#', 'adm_edicoes'],
        ['GET',  '#^/admin/edicoes/enviar$#', 'adm_enviar'],
        ['POST', '#^/admin/envio/parte$#', 'adm_envio_parte'],
        ['POST', '#^/admin/envio/concluir$#', 'adm_envio_concluir'],
        ['GET',  '#^/admin/edicoes/(\d+)$#', 'adm_edicao'],
        ['POST', '#^/admin/edicoes/(\d+)$#', 'adm_edicao_salvar'],
        ['POST', '#^/admin/edicoes/(\d+)/excluir$#', 'adm_edicao_excluir'],
        ['GET',  '#^/admin/edicoes/(\d+)/pdf$#', 'adm_edicao_pdf'],
        ['POST', '#^/admin/edicoes/(\d+)/imagens$#', 'adm_edicao_imagens'],
        ['POST', '#^/admin/edicoes/(\d+)/arquivo$#', 'adm_edicao_arquivo'],
        ['GET',  '#^/admin/leitores$#', 'adm_leitores'],
        ['GET',  '#^/admin/leitores\.csv$#', 'adm_leitores_csv'],
        ['GET',  '#^/admin/leitores/(\d+)$#', 'adm_leitor'],
        ['POST', '#^/admin/leitores/(\d+)/excluir$#', 'adm_leitor_excluir'],
        ['POST', '#^/admin/leitores/(\d+)/bloquear$#', 'adm_leitor_bloquear'],
        ['GET',  '#^/admin/avisos$#', 'adm_avisos'],
        ['POST', '#^/admin/avisos$#', 'adm_aviso_criar'],
        ['GET',  '#^/admin/avisos/(\d+)$#', 'adm_aviso'],
        ['POST', '#^/admin/avisos/(\d+)/enviar$#', 'adm_aviso_enviar'],
        ['GET',  '#^/admin/usuarios$#', 'adm_usuarios'],
        ['POST', '#^/admin/usuarios$#', 'adm_usuario_criar'],
        ['GET',  '#^/admin/usuarios/(\d+)$#', 'adm_usuario'],
        ['POST', '#^/admin/usuarios/(\d+)$#', 'adm_usuario_salvar'],
        ['POST', '#^/admin/usuarios/(\d+)/excluir$#', 'adm_usuario_excluir'],
        ['GET',  '#^/admin/conta$#', 'adm_conta'],
        ['POST', '#^/admin/conta$#', 'adm_conta_salvar'],
    ];

    foreach ($rotas as [$m, $padrao, $funcao]) {
        if ($m === $metodo && preg_match($padrao, $caminho, $partes)) {
            array_shift($partes);
            $funcao(...$partes);
            return;
        }
    }
    nao_encontrado();
}
