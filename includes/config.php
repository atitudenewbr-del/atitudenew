<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   CONFIGURAÇÃO CENTRAL DO MARKETPLACE
===================================================== */

define('CV_MARKETPLACE_VERSION', '2.0.0');
define('CV_MARKETPLACE_PREFIX', 'cv_mkt_');

/**
 * Retorna configurações do PagBank
 */
function cv_get_pagbank_config() {
    $defaults = [
        'modo'              => 'sandbox',
        'token'             => '',
        'client_id'         => '',
        'client_secret'     => '',
        'public_key'        => '',
        'webhook_url'       => home_url('/api/pagbank/webhook.php'),
        'url_retorno'       => home_url('/'),
        'url_sucesso'       => '',
        'url_cancelamento'  => '',
    ];
    $config = get_option('cv_pagbank_config', []);
    return wp_parse_args($config, $defaults);
}

/**
 * Retorna a URL base da API PagBank conforme o modo
 */
function cv_pagbank_api_url() {
    $config = cv_get_pagbank_config();
    if ($config['modo'] === 'producao') {
        return 'https://api.pagseguro.com';
    }
    return 'https://sandbox.api.pagseguro.com';
}

/**
 * Retorna o token ativo do PagBank
 */
function cv_pagbank_token() {
    $config = cv_get_pagbank_config();
    return $config['token'];
}

/**
 * Retorna configuração do gateway ativo
 */
function cv_get_gateway_config() {
    $defaults = [
        'gateway_ativo' => 'pagbank',
        'metodos_pagamento' => ['pix', 'cartao'],
    ];
    $config = get_option('cv_gateway_config', []);
    return wp_parse_args($config, $defaults);
}
