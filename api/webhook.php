<?php
/**
 * Webhook PagBank
 * Endpoint: /api/pagbank/webhook.php
 * Recebe notificações POST do PagBank
 */

// Carregar WordPress
$wp_load_paths = [
    dirname(__FILE__) . '/../../../wp-load.php',
    dirname(__FILE__) . '/../../../../wp-load.php',
    ABSPATH . 'wp-load.php',
];

$loaded = false;
foreach ($wp_load_paths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $loaded = true;
        break;
    }
}

if (!$loaded) {
    http_response_code(500);
    die('WordPress not found');
}

// Apenas aceitar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Method not allowed');
}

// Ler corpo da requisição
$raw_body = file_get_contents('php://input');
$data = json_decode($raw_body, true);

// Registrar todas as notificações
cv_registrar_log(
    $data['reference_id'] ?? '',
    'webhook_recebido',
    'info',
    $data,
    '',
    $data['charges'][0]['status'] ?? ($data['status'] ?? 'RECEIVED')
);

// Validar payload
if (empty($data) || empty($data['id'])) {
    cv_registrar_log('', 'webhook_invalido', 'erro', $raw_body, '', 'payload_invalido');
    http_response_code(400);
    die('Invalid payload');
}

// REGRA DE SEGURANÇA: Nunca confiar apenas no webhook
// Consultar API oficial para confirmar status
$order_id = $data['id'];
$protocolo = $data['reference_id'] ?? '';

// Buscar anúncio pelo order_id no banco
if (empty($protocolo)) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    $anuncio = $wpdb->get_row($wpdb->prepare(
        "SELECT protocolo FROM $table WHERE pagbank_order_id = %s",
        $order_id
    ));
    $protocolo = $anuncio ? $anuncio->protocolo : '';
}

if (empty($protocolo)) {
    cv_registrar_log('', 'webhook_sem_protocolo', 'erro', $data, '', 'protocolo_nao_encontrado');
    http_response_code(200);
    die('OK - protocolo not found');
}

// Consultar API oficial PagBank para verificação
$resultado = cv_verificar_pagamento_pagbank($order_id);

cv_registrar_log($protocolo, 'webhook_verificacao', 'info', $resultado, '', $resultado['confirmado'] ? 'CONFIRMADO' : 'NAO_CONFIRMADO');

if ($resultado['confirmado']) {
    $ativado = cv_ativar_anuncio($protocolo, $resultado);

    if ($ativado) {
        cv_registrar_log($protocolo, 'webhook_anuncio_ativado', 'sucesso', $resultado, '', 'PUBLICADO');
    }
} else {
    cv_registrar_log($protocolo, 'webhook_pagamento_nao_confirmado', 'info', $resultado, '', 'PENDENTE');
}

http_response_code(200);
echo 'OK';
