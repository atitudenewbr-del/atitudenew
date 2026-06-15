<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   INTEGRAÇÃO PAGBANK - API OFICIAL
===================================================== */

/**
 * Cria pagamento no PagBank
 */
function cv_criar_pagamento_pagbank($dados) {
    $config = cv_get_pagbank_config();
    $api_url = cv_pagbank_api_url();
    $token = cv_pagbank_token();

    if (empty($token)) {
        cv_registrar_log($dados['protocolo'], 'criar_pagamento_erro', 'erro', '', '', 'Token PagBank não configurado');
        return ['success' => false, 'error' => 'Token PagBank não configurado'];
    }

    $order_data = [
        'reference_id' => $dados['protocolo'],
        'customer' => [
            'name'  => $dados['cliente']['nome'],
            'email' => $dados['cliente']['email'],
            'tax_id' => preg_replace('/\D/', '', $dados['cliente']['cpf']),
            'phones' => [[
                'country' => '55',
                'area'    => substr(preg_replace('/\D/', '', $dados['cliente']['telefone']), 0, 2),
                'number'  => substr(preg_replace('/\D/', '', $dados['cliente']['telefone']), 2),
                'type'    => 'MOBILE',
            ]],
        ],
        'items' => [],
        'notification_urls' => [$config['webhook_url']],
    ];

    // Adicionar plano como item
    $order_data['items'][] = [
        'reference_id' => $dados['plano_id'],
        'name'         => $dados['plano_nome'],
        'quantity'     => 1,
        'unit_amount'  => intval($dados['valor_plano'] * 100),
    ];

    // Adicionar selos como itens
    if (!empty($dados['selos'])) {
        foreach ($dados['selos'] as $selo) {
            $order_data['items'][] = [
                'reference_id' => $selo['id'],
                'name'         => 'Selo: ' . $selo['nome'],
                'quantity'     => 1,
                'unit_amount'  => intval($selo['preco'] * 100),
            ];
        }
    }

    $valor_total_centavos = intval($dados['valor_total'] * 100);

    // Configurar método de pagamento
    $metodo = $dados['metodo_pagamento'] ?? 'pix';

    if ($metodo === 'pix') {
        $order_data['qr_codes'] = [[
            'amount' => ['value' => $valor_total_centavos],
            'expiration_date' => date('c', strtotime('+1 hour')),
        ]];
    } elseif ($metodo === 'cartao') {
        $order_data['charges'] = [[
            'reference_id' => $dados['protocolo'],
            'description'  => 'Anúncio ' . $dados['protocolo'],
            'amount' => [
                'value'    => $valor_total_centavos,
                'currency' => 'BRL',
            ],
            'payment_method' => [
                'type' => 'CREDIT_CARD',
                'installments' => 1,
                'capture' => true,
                'card' => [
                    'encrypted' => $dados['card_encrypted'] ?? '',
                    'holder' => [
                        'name' => $dados['cliente']['nome'],
                    ],
                ],
            ],
        ]];
    }

    cv_registrar_log($dados['protocolo'], 'criar_pagamento_request', 'info', '', $order_data, 'enviando');

    $response = wp_remote_post($api_url . '/orders', [
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'x-idempotency-key' => $dados['protocolo'] . '-' . time(),
        ],
        'body'    => wp_json_encode($order_data),
        'timeout' => 30,
    ]);

    if (is_wp_error($response)) {
        $error = $response->get_error_message();
        cv_registrar_log($dados['protocolo'], 'criar_pagamento_erro', 'erro', $error, '', 'wp_error');
        return ['success' => false, 'error' => $error];
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    $http_code = wp_remote_retrieve_response_code($response);

    cv_registrar_log($dados['protocolo'], 'criar_pagamento_response', 'info', $body, '', "http_{$http_code}");

    if ($http_code >= 200 && $http_code < 300 && !empty($body['id'])) {
        return [
            'success'  => true,
            'order_id' => $body['id'],
            'data'     => $body,
        ];
    }

    return [
        'success' => false,
        'error'   => $body['error_messages'][0]['description'] ?? 'Erro ao criar pagamento',
        'data'    => $body,
    ];
}

/**
 * Consulta pagamento no PagBank
 */
function cv_consultar_pagamento_pagbank($order_id) {
    $api_url = cv_pagbank_api_url();
    $token = cv_pagbank_token();

    if (empty($token) || empty($order_id)) {
        return ['success' => false, 'error' => 'Dados inválidos para consulta'];
    }

    $response = wp_remote_get($api_url . '/orders/' . $order_id, [
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ],
        'timeout' => 30,
    ]);

    if (is_wp_error($response)) {
        $error = $response->get_error_message();
        cv_registrar_log('', 'consultar_pagamento_erro', 'erro', $error, '', 'wp_error');
        return ['success' => false, 'error' => $error];
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    $http_code = wp_remote_retrieve_response_code($response);

    if ($http_code >= 200 && $http_code < 300 && !empty($body['id'])) {
        return ['success' => true, 'data' => $body];
    }

    return ['success' => false, 'error' => 'Erro ao consultar pagamento', 'data' => $body];
}

/**
 * Verifica pagamento PagBank - confirma status via API
 */
function cv_verificar_pagamento_pagbank($order_id) {
    $resultado = cv_consultar_pagamento_pagbank($order_id);

    if (!$resultado['success']) {
        return ['confirmado' => false, 'error' => $resultado['error']];
    }

    $order_data = $resultado['data'];
    $status = '';
    $charge_id = '';
    $transaction_id = '';
    $payment_method = '';

    // Verificar charges
    if (!empty($order_data['charges'])) {
        foreach ($order_data['charges'] as $charge) {
            if (in_array($charge['status'], ['PAID', 'AUTHORIZED'])) {
                $status = 'PAGO';
                $charge_id = $charge['id'] ?? '';
                $payment_method = $charge['payment_method']['type'] ?? '';
                if (!empty($charge['payment_response'])) {
                    $transaction_id = $charge['payment_response']['reference'] ?? '';
                }
                break;
            }
        }
    }

    // Verificar QR Codes (PIX)
    if (!$status && !empty($order_data['qr_codes'])) {
        foreach ($order_data['qr_codes'] as $qr) {
            if (!empty($qr['arrangements'])) {
                foreach ($qr['arrangements'] as $arr) {
                    if (isset($arr['status']) && $arr['status'] === 'PAID') {
                        $status = 'PAGO';
                        $payment_method = 'PIX';
                        break 2;
                    }
                }
            }
        }
    }

    if ($status === 'PAGO') {
        return [
            'confirmado'     => true,
            'charge_id'      => $charge_id,
            'transaction_id' => $transaction_id,
            'payment_method' => $payment_method,
            'data'           => $order_data,
        ];
    }

    return ['confirmado' => false, 'status_atual' => $order_data['status'] ?? 'UNKNOWN', 'data' => $order_data];
}

/**
 * Ativa anúncio após confirmação de pagamento
 */
function cv_ativar_anuncio($protocolo, $payment_data = []) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';

    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    if (!$anuncio) return false;

    // Calcular data de expiração baseada na duração do plano
    $planos = cv_get_planos();
    $plano_data = $planos[$anuncio->plano] ?? null;
    $duracao = $plano_data['duracao'] ?? '30 dias';
    preg_match('/(\d+)/', $duracao, $matches);
    $dias = isset($matches[1]) ? intval($matches[1]) : 30;
    $expires_at = date('Y-m-d H:i:s', strtotime("+{$dias} days"));

    $update_data = [
        'status_pagamento'      => 'PAGO',
        'status_anuncio'        => 'PUBLICADO',
        'paid_at'               => current_time('mysql'),
        'expires_at'            => $expires_at,
        'pagbank_charge_id'     => $payment_data['charge_id'] ?? '',
        'pagbank_transaction_id'=> $payment_data['transaction_id'] ?? '',
        'payment_method'        => $payment_data['payment_method'] ?? '',
    ];

    $wpdb->update($table, $update_data, ['protocolo' => $protocolo]);

    // Publicar post WordPress associado
    if ($anuncio->post_id) {
        wp_update_post(['ID' => $anuncio->post_id, 'post_status' => 'publish']);
        update_post_meta($anuncio->post_id, 'data_expiracao', $expires_at);
        update_post_meta($anuncio->post_id, 'aguardando_pagamento', 'nao');
        update_post_meta($anuncio->post_id, 'pagamento_confirmado', 'sim');

        // Aplicar selos
        if ($anuncio->selos) {
            $selos = json_decode($anuncio->selos, true);
            if (is_array($selos)) {
                foreach ($selos as $selo_id) {
                    $all_selos = cv_get_selos();
                    if (isset($all_selos[$selo_id])) {
                        $tipo = $all_selos[$selo_id]['tipo'] ?? '';
                        switch ($tipo) {
                            case 'verificado':
                                update_post_meta($anuncio->post_id, 'verificado', 'yes');
                                break;
                            case 'destaque_home':
                                update_post_meta($anuncio->post_id, 'destaque_home', 'yes');
                                break;
                            case 'selo_premium':
                                update_post_meta($anuncio->post_id, 'selo_premium', 'yes');
                                break;
                        }
                    }
                }
            }
        }
    }

    cv_registrar_log($protocolo, 'anuncio_ativado', 'sucesso', $payment_data, '', 'PUBLICADO');
    return true;
}

/**
 * Cancela anúncio
 */
function cv_cancelar_anuncio($protocolo, $motivo = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';

    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    if (!$anuncio) return false;

    $wpdb->update($table, [
        'status_pagamento' => 'CANCELADO',
        'status_anuncio'   => 'CANCELADO',
    ], ['protocolo' => $protocolo]);

    if ($anuncio->post_id) {
        wp_update_post(['ID' => $anuncio->post_id, 'post_status' => 'draft']);
    }

    cv_registrar_log($protocolo, 'anuncio_cancelado', 'info', ['motivo' => $motivo], '', 'CANCELADO');
    return true;
}

/**
 * Reprocessa pagamentos pendentes
 */
function cv_reprocessar_pagamentos_pendentes() {
    $pendentes = cv_buscar_anuncios_pendentes();

    foreach ($pendentes as $anuncio) {
        if (empty($anuncio->pagbank_order_id)) continue;

        $resultado = cv_verificar_pagamento_pagbank($anuncio->pagbank_order_id);

        if ($resultado['confirmado']) {
            cv_ativar_anuncio($anuncio->protocolo, $resultado);
            cv_registrar_log($anuncio->protocolo, 'reprocessamento_sucesso', 'sucesso', $resultado, '', 'PAGO');
        }
    }
}

// Agendar rotina de recuperação
add_action('cv_cron_reprocessar_pendentes', 'cv_reprocessar_pagamentos_pendentes');

if (!wp_next_scheduled('cv_cron_reprocessar_pendentes')) {
    wp_schedule_event(time(), 'hourly', 'cv_cron_reprocessar_pendentes');
}
