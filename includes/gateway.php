<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   GATEWAY DE PAGAMENTO - MÓDULO ABSTRATO
   Preparado para múltiplos gateways futuros
===================================================== */

/**
 * Interface do Gateway
 * Cada gateway implementa: criar, consultar, verificar
 */
function cv_gateway_criar_pagamento($dados) {
    $config = cv_get_gateway_config();
    $gateway = $config['gateway_ativo'];

    switch ($gateway) {
        case 'pagbank':
            return cv_criar_pagamento_pagbank($dados);
        case 'mercadopago':
            // Futuro: return cv_criar_pagamento_mercadopago($dados);
            return ['success' => false, 'error' => 'Gateway Mercado Pago não implementado'];
        case 'stripe':
            // Futuro: return cv_criar_pagamento_stripe($dados);
            return ['success' => false, 'error' => 'Gateway Stripe não implementado'];
        case 'asaas':
            // Futuro: return cv_criar_pagamento_asaas($dados);
            return ['success' => false, 'error' => 'Gateway Asaas não implementado'];
        default:
            return ['success' => false, 'error' => 'Nenhum gateway configurado'];
    }
}

/**
 * Consulta pagamento via gateway ativo
 */
function cv_gateway_consultar_pagamento($order_id) {
    $config = cv_get_gateway_config();
    $gateway = $config['gateway_ativo'];

    switch ($gateway) {
        case 'pagbank':
            return cv_consultar_pagamento_pagbank($order_id);
        default:
            return ['success' => false, 'error' => 'Gateway não configurado'];
    }
}

/**
 * Verifica pagamento via gateway ativo
 */
function cv_gateway_verificar_pagamento($order_id) {
    $config = cv_get_gateway_config();
    $gateway = $config['gateway_ativo'];

    switch ($gateway) {
        case 'pagbank':
            return cv_verificar_pagamento_pagbank($order_id);
        default:
            return ['confirmado' => false, 'error' => 'Gateway não configurado'];
    }
}

/**
 * Retorna gateways disponíveis
 */
function cv_gateways_disponiveis() {
    return [
        'pagbank'     => ['nome' => 'PagBank', 'disponivel' => true, 'icone' => '💳'],
        'mercadopago' => ['nome' => 'Mercado Pago', 'disponivel' => false, 'icone' => '🟡'],
        'stripe'      => ['nome' => 'Stripe', 'disponivel' => false, 'icone' => '🟣'],
        'asaas'       => ['nome' => 'Asaas', 'disponivel' => false, 'icone' => '🔵'],
    ];
}
