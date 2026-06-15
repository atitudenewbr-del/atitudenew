<?php
if (!defined('ABSPATH')) exit;

/* =============================================================================
   CLASSIFICADOS MARKETPLACE - SISTEMA COMPLETO (SINGLE FILE)
   Sem WooCommerce - Integração direta PagBank
   v2.0.0
============================================================================= */

/* =====================================================
   CONFIGURAÇÃO CENTRAL
===================================================== */
define('CV_MARKETPLACE_VERSION', '2.0.0');

function cv_get_pagbank_config() {
    $defaults = [
        'modo'              => 'sandbox',
        'token'             => '',
        'client_id'         => '',
        'client_secret'     => '',
        'public_key'        => '',
        'webhook_url'       => home_url('/api/pagbank/webhook/'),
        'url_retorno'       => home_url('/'),
        'url_sucesso'       => '',
        'url_cancelamento'  => '',
    ];
    $config = get_option('cv_pagbank_config', []);
    return wp_parse_args($config, $defaults);
}

function cv_pagbank_api_url() {
    $config = cv_get_pagbank_config();
    return ($config['modo'] === 'producao') ? 'https://api.pagseguro.com' : 'https://sandbox.api.pagseguro.com';
}

function cv_pagbank_token() {
    $config = cv_get_pagbank_config();
    return $config['token'];
}

function cv_get_gateway_config() {
    $defaults = [
        'gateway_ativo' => 'pagbank',
        'metodos_pagamento' => ['pix', 'cartao'],
    ];
    $config = get_option('cv_gateway_config', []);
    return wp_parse_args($config, $defaults);
}

/* =====================================================
   BANCO DE DADOS
===================================================== */
function cv_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    $table_clientes = $wpdb->prefix . 'cv_clientes';
    $table_anuncios = $wpdb->prefix . 'cv_anuncios';
    $table_logs     = $wpdb->prefix . 'cv_logs_pagamentos';

    $sql_clientes = "CREATE TABLE IF NOT EXISTS $table_clientes (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT(20) UNSIGNED DEFAULT NULL,
        nome VARCHAR(255) NOT NULL,
        cpf VARCHAR(14) NOT NULL,
        email VARCHAR(255) NOT NULL,
        telefone VARCHAR(20) NOT NULL,
        cep VARCHAR(10) DEFAULT '',
        cidade VARCHAR(100) DEFAULT '',
        estado VARCHAR(2) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_cpf (cpf),
        KEY idx_email (email),
        KEY idx_user_id (user_id)
    ) $charset_collate;";

    $sql_anuncios = "CREATE TABLE IF NOT EXISTS $table_anuncios (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        cliente_id BIGINT(20) UNSIGNED NOT NULL,
        post_id BIGINT(20) UNSIGNED DEFAULT NULL,
        protocolo VARCHAR(20) NOT NULL,
        titulo VARCHAR(255) NOT NULL,
        descricao TEXT,
        categoria VARCHAR(100) DEFAULT '',
        plano VARCHAR(50) NOT NULL,
        selos TEXT DEFAULT NULL,
        valor DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        valor_selos DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        valor_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        pagbank_order_id VARCHAR(100) DEFAULT '',
        pagbank_charge_id VARCHAR(100) DEFAULT '',
        pagbank_transaction_id VARCHAR(100) DEFAULT '',
        payment_method VARCHAR(50) DEFAULT '',
        status_pagamento VARCHAR(50) DEFAULT 'PENDENTE',
        status_anuncio VARCHAR(50) DEFAULT 'AGUARDANDO_PAGAMENTO',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        paid_at DATETIME DEFAULT NULL,
        expires_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY idx_protocolo (protocolo),
        KEY idx_cliente_id (cliente_id),
        KEY idx_post_id (post_id),
        KEY idx_status_pagamento (status_pagamento),
        KEY idx_status_anuncio (status_anuncio),
        KEY idx_pagbank_order_id (pagbank_order_id)
    ) $charset_collate;";

    $sql_logs = "CREATE TABLE IF NOT EXISTS $table_logs (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        protocolo VARCHAR(20) DEFAULT '',
        evento VARCHAR(100) NOT NULL,
        tipo VARCHAR(50) DEFAULT 'info',
        json_recebido LONGTEXT DEFAULT NULL,
        json_enviado LONGTEXT DEFAULT NULL,
        status VARCHAR(50) DEFAULT '',
        ip_origem VARCHAR(45) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_protocolo (protocolo),
        KEY idx_evento (evento),
        KEY idx_created_at (created_at)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_clientes);
    dbDelta($sql_anuncios);
    dbDelta($sql_logs);
    update_option('cv_marketplace_db_version', '2.0.0');
}

function cv_gerar_protocolo() {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    $ano = date('Y');
    $ultimo = $wpdb->get_var($wpdb->prepare("SELECT protocolo FROM $table WHERE protocolo LIKE %s ORDER BY id DESC LIMIT 1", "AN{$ano}%"));
    $numero = $ultimo ? intval(substr($ultimo, 6)) + 1 : 1;
    return 'AN' . $ano . str_pad($numero, 8, '0', STR_PAD_LEFT);
}

function cv_registrar_log($protocolo, $evento, $tipo = 'info', $json_recebido = '', $json_enviado = '', $status = '') {
    global $wpdb;
    $wpdb->insert($wpdb->prefix . 'cv_logs_pagamentos', [
        'protocolo'     => $protocolo,
        'evento'        => $evento,
        'tipo'          => $tipo,
        'json_recebido' => is_array($json_recebido) ? wp_json_encode($json_recebido) : $json_recebido,
        'json_enviado'  => is_array($json_enviado) ? wp_json_encode($json_enviado) : $json_enviado,
        'status'        => $status,
        'ip_origem'     => $_SERVER['REMOTE_ADDR'] ?? '',
        'created_at'    => current_time('mysql'),
    ], ['%s','%s','%s','%s','%s','%s','%s','%s']);
}

function cv_buscar_cliente($cpf = '', $email = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_clientes';
    if ($cpf) return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE cpf = %s", $cpf));
    if ($email) return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE email = %s", $email));
    return null;
}

function cv_salvar_cliente($dados) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_clientes';
    $existente = cv_buscar_cliente($dados['cpf'], $dados['email']);
    if ($existente) {
        $wpdb->update($table, [
            'nome'=>$dados['nome'], 'telefone'=>$dados['telefone'],
            'cep'=>$dados['cep']??'', 'cidade'=>$dados['cidade']??'', 'estado'=>$dados['estado']??'',
        ], ['id'=>$existente->id], ['%s','%s','%s','%s','%s'], ['%d']);
        return $existente->id;
    }
    $wpdb->insert($table, [
        'user_id'=>get_current_user_id()?:null, 'nome'=>$dados['nome'], 'cpf'=>$dados['cpf'],
        'email'=>$dados['email'], 'telefone'=>$dados['telefone'],
        'cep'=>$dados['cep']??'', 'cidade'=>$dados['cidade']??'', 'estado'=>$dados['estado']??'',
    ], ['%d','%s','%s','%s','%s','%s','%s','%s']);
    return $wpdb->insert_id;
}

function cv_buscar_anuncio_por_protocolo($protocolo) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cv_anuncios WHERE protocolo = %s", $protocolo));
}

function cv_buscar_anuncios_pendentes() {
    global $wpdb;
    return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cv_anuncios WHERE status_pagamento = 'PENDENTE' AND created_at > DATE_SUB(NOW(), INTERVAL 48 HOUR) ORDER BY created_at DESC");
}

/* =====================================================
   INTEGRAÇÃO PAGBANK
===================================================== */
function cv_criar_pagamento_pagbank($dados) {
    $config = cv_get_pagbank_config();
    $api_url = cv_pagbank_api_url();
    $token = cv_pagbank_token();

    if (empty($token)) {
        cv_registrar_log($dados['protocolo'], 'criar_pagamento_erro', 'erro', '', '', 'Token nao configurado');
        return ['success'=>false, 'error'=>'Token PagBank nao configurado'];
    }

    $order_data = [
        'reference_id' => $dados['protocolo'],
        'customer' => [
            'name'  => $dados['cliente']['nome'],
            'email' => $dados['cliente']['email'],
            'tax_id' => preg_replace('/\D/', '', $dados['cliente']['cpf']),
            'phones' => [[
                'country'=>'55',
                'area'=>substr(preg_replace('/\D/', '', $dados['cliente']['telefone']), 0, 2),
                'number'=>substr(preg_replace('/\D/', '', $dados['cliente']['telefone']), 2),
                'type'=>'MOBILE',
            ]],
        ],
        'items' => [],
        'notification_urls' => [$config['webhook_url']],
    ];

    $order_data['items'][] = [
        'reference_id'=>$dados['plano_id'], 'name'=>$dados['plano_nome'],
        'quantity'=>1, 'unit_amount'=>intval($dados['valor_plano'] * 100),
    ];

    if (!empty($dados['selos'])) {
        foreach ($dados['selos'] as $selo) {
            $order_data['items'][] = [
                'reference_id'=>$selo['id'], 'name'=>'Selo: '.$selo['nome'],
                'quantity'=>1, 'unit_amount'=>intval($selo['preco'] * 100),
            ];
        }
    }

    $valor_total_centavos = intval($dados['valor_total'] * 100);
    $metodo = $dados['metodo_pagamento'] ?? 'pix';

    if ($metodo === 'pix') {
        $order_data['qr_codes'] = [['amount'=>['value'=>$valor_total_centavos], 'expiration_date'=>date('c', strtotime('+1 hour'))]];
    } elseif ($metodo === 'cartao') {
        $order_data['charges'] = [[
            'reference_id'=>$dados['protocolo'], 'description'=>'Anuncio '.$dados['protocolo'],
            'amount'=>['value'=>$valor_total_centavos, 'currency'=>'BRL'],
            'payment_method'=>[
                'type'=>'CREDIT_CARD', 'installments'=>1, 'capture'=>true,
                'card'=>['encrypted'=>$dados['card_encrypted']??'', 'holder'=>['name'=>$dados['cliente']['nome']]],
            ],
        ]];
    }

    cv_registrar_log($dados['protocolo'], 'criar_pagamento_request', 'info', '', $order_data, 'enviando');

    $response = wp_remote_post($api_url . '/orders', [
        'headers'=>['Authorization'=>'Bearer '.$token, 'Content-Type'=>'application/json', 'Accept'=>'application/json', 'x-idempotency-key'=>$dados['protocolo'].'-'.time()],
        'body'=>wp_json_encode($order_data), 'timeout'=>30,
    ]);

    if (is_wp_error($response)) {
        $error = $response->get_error_message();
        cv_registrar_log($dados['protocolo'], 'criar_pagamento_erro', 'erro', $error, '', 'wp_error');
        return ['success'=>false, 'error'=>$error];
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    $http_code = wp_remote_retrieve_response_code($response);
    cv_registrar_log($dados['protocolo'], 'criar_pagamento_response', 'info', $body, '', "http_{$http_code}");

    if ($http_code >= 200 && $http_code < 300 && !empty($body['id'])) {
        return ['success'=>true, 'order_id'=>$body['id'], 'data'=>$body];
    }
    return ['success'=>false, 'error'=>$body['error_messages'][0]['description'] ?? 'Erro ao criar pagamento', 'data'=>$body];
}

function cv_consultar_pagamento_pagbank($order_id) {
    $api_url = cv_pagbank_api_url();
    $token = cv_pagbank_token();
    if (empty($token) || empty($order_id)) return ['success'=>false, 'error'=>'Dados invalidos'];

    $response = wp_remote_get($api_url . '/orders/' . $order_id, [
        'headers'=>['Authorization'=>'Bearer '.$token, 'Content-Type'=>'application/json', 'Accept'=>'application/json'], 'timeout'=>30,
    ]);

    if (is_wp_error($response)) return ['success'=>false, 'error'=>$response->get_error_message()];

    $body = json_decode(wp_remote_retrieve_body($response), true);
    $http_code = wp_remote_retrieve_response_code($response);

    if ($http_code >= 200 && $http_code < 300 && !empty($body['id'])) return ['success'=>true, 'data'=>$body];
    return ['success'=>false, 'error'=>'Erro ao consultar pagamento', 'data'=>$body];
}

function cv_verificar_pagamento_pagbank($order_id) {
    $resultado = cv_consultar_pagamento_pagbank($order_id);
    if (!$resultado['success']) return ['confirmado'=>false, 'error'=>$resultado['error']];

    $order_data = $resultado['data'];
    $status = ''; $charge_id = ''; $transaction_id = ''; $payment_method = '';

    if (!empty($order_data['charges'])) {
        foreach ($order_data['charges'] as $charge) {
            if (in_array($charge['status'], ['PAID','AUTHORIZED'])) {
                $status = 'PAGO'; $charge_id = $charge['id'] ?? '';
                $payment_method = $charge['payment_method']['type'] ?? '';
                $transaction_id = $charge['payment_response']['reference'] ?? '';
                break;
            }
        }
    }

    if (!$status && !empty($order_data['qr_codes'])) {
        foreach ($order_data['qr_codes'] as $qr) {
            if (!empty($qr['arrangements'])) {
                foreach ($qr['arrangements'] as $arr) {
                    if (isset($arr['status']) && $arr['status'] === 'PAID') {
                        $status = 'PAGO'; $payment_method = 'PIX'; break 2;
                    }
                }
            }
        }
    }

    if ($status === 'PAGO') {
        return ['confirmado'=>true, 'charge_id'=>$charge_id, 'transaction_id'=>$transaction_id, 'payment_method'=>$payment_method, 'data'=>$order_data];
    }
    return ['confirmado'=>false, 'status_atual'=>$order_data['status'] ?? 'UNKNOWN', 'data'=>$order_data];
}

function cv_ativar_anuncio($protocolo, $payment_data = []) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    if (!$anuncio) return false;

    $planos = cv_get_planos();
    $plano_data = $planos[$anuncio->plano] ?? null;
    $duracao = $plano_data['duracao'] ?? '30 dias';
    preg_match('/(\d+)/', $duracao, $matches);
    $dias = isset($matches[1]) ? intval($matches[1]) : 30;
    $expires_at = date('Y-m-d H:i:s', strtotime("+{$dias} days"));

    $wpdb->update($table, [
        'status_pagamento'=>'PAGO', 'status_anuncio'=>'PUBLICADO',
        'paid_at'=>current_time('mysql'), 'expires_at'=>$expires_at,
        'pagbank_charge_id'=>$payment_data['charge_id']??'',
        'pagbank_transaction_id'=>$payment_data['transaction_id']??'',
        'payment_method'=>$payment_data['payment_method']??'',
    ], ['protocolo'=>$protocolo]);

    if ($anuncio->post_id) {
        wp_update_post(['ID'=>$anuncio->post_id, 'post_status'=>'publish']);
        update_post_meta($anuncio->post_id, 'data_expiracao', $expires_at);
        update_post_meta($anuncio->post_id, 'aguardando_pagamento', 'nao');
        update_post_meta($anuncio->post_id, 'pagamento_confirmado', 'sim');

        if ($anuncio->selos) {
            $selos = json_decode($anuncio->selos, true);
            if (is_array($selos)) {
                $all_selos = cv_get_selos();
                foreach ($selos as $selo_id) {
                    if (isset($all_selos[$selo_id])) {
                        $tipo = $all_selos[$selo_id]['tipo'] ?? '';
                        if ($tipo === 'verificado') update_post_meta($anuncio->post_id, 'verificado', 'yes');
                        if ($tipo === 'destaque_home') update_post_meta($anuncio->post_id, 'destaque_home', 'yes');
                        if ($tipo === 'selo_premium') update_post_meta($anuncio->post_id, 'selo_premium', 'yes');
                    }
                }
            }
        }
    }
    cv_registrar_log($protocolo, 'anuncio_ativado', 'sucesso', $payment_data, '', 'PUBLICADO');
    return true;
}

function cv_cancelar_anuncio($protocolo, $motivo = '') {
    global $wpdb;
    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    if (!$anuncio) return false;
    $wpdb->update($wpdb->prefix.'cv_anuncios', ['status_pagamento'=>'CANCELADO','status_anuncio'=>'CANCELADO'], ['protocolo'=>$protocolo]);
    if ($anuncio->post_id) wp_update_post(['ID'=>$anuncio->post_id, 'post_status'=>'draft']);
    cv_registrar_log($protocolo, 'anuncio_cancelado', 'info', ['motivo'=>$motivo], '', 'CANCELADO');
    return true;
}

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

add_action('cv_cron_reprocessar_pendentes', 'cv_reprocessar_pagamentos_pendentes');
if (!wp_next_scheduled('cv_cron_reprocessar_pendentes')) {
    wp_schedule_event(time(), 'hourly', 'cv_cron_reprocessar_pendentes');
}

/* =====================================================
   GATEWAY ABSTRATO
===================================================== */
function cv_gateway_criar_pagamento($dados) {
    $config = cv_get_gateway_config();
    switch ($config['gateway_ativo']) {
        case 'pagbank': return cv_criar_pagamento_pagbank($dados);
        default: return ['success'=>false, 'error'=>'Gateway nao configurado'];
    }
}

function cv_gateways_disponiveis() {
    return [
        'pagbank'=>['nome'=>'PagBank','disponivel'=>true,'icone'=>'💳'],
        'mercadopago'=>['nome'=>'Mercado Pago','disponivel'=>false,'icone'=>'🟡'],
        'stripe'=>['nome'=>'Stripe','disponivel'=>false,'icone'=>'🟣'],
        'asaas'=>['nome'=>'Asaas','disponivel'=>false,'icone'=>'🔵'],
    ];
}

/* =====================================================
   MÓDULO FINANCEIRO
===================================================== */
function cv_resumo_financeiro($periodo = '30') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    $data_inicio = date('Y-m-d H:i:s', strtotime("-{$periodo} days"));

    $total_vendas = $wpdb->get_var($wpdb->prepare("SELECT SUM(valor_total) FROM $table WHERE status_pagamento = 'PAGO' AND paid_at >= %s", $data_inicio));
    $total_transacoes = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status_pagamento = 'PAGO' AND paid_at >= %s", $data_inicio));
    $total_pendentes = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status_pagamento = 'PENDENTE'");
    $total_cancelados = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status_pagamento = 'CANCELADO' AND created_at >= %s", $data_inicio));
    $ticket_medio = ($total_transacoes > 0) ? ($total_vendas / $total_transacoes) : 0;

    return [
        'total_vendas'=>floatval($total_vendas??0), 'total_transacoes'=>intval($total_transacoes??0),
        'total_pendentes'=>intval($total_pendentes??0), 'total_cancelados'=>intval($total_cancelados??0),
        'ticket_medio'=>$ticket_medio, 'periodo'=>$periodo,
    ];
}

function cv_transacoes_recentes($limit = 20, $offset = 0) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        "SELECT a.*, c.nome as cliente_nome, c.email as cliente_email FROM {$wpdb->prefix}cv_anuncios a LEFT JOIN {$wpdb->prefix}cv_clientes c ON a.cliente_id = c.id ORDER BY a.created_at DESC LIMIT %d OFFSET %d",
        $limit, $offset
    ));
}

function cv_buscar_logs($filtros = [], $limit = 50, $offset = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_logs_pagamentos';
    $where = "1=1"; $params = [];

    if (!empty($filtros['protocolo'])) { $where .= " AND protocolo = %s"; $params[] = $filtros['protocolo']; }
    if (!empty($filtros['tipo'])) { $where .= " AND tipo = %s"; $params[] = $filtros['tipo']; }
    if (!empty($filtros['evento'])) { $where .= " AND evento LIKE %s"; $params[] = '%'.$filtros['evento'].'%'; }

    $sql = "SELECT * FROM $table WHERE $where ORDER BY created_at DESC LIMIT %d OFFSET %d";
    $params[] = $limit; $params[] = $offset;
    return $wpdb->get_results($wpdb->prepare($sql, $params));
}

/* =====================================================
   POST TYPE
===================================================== */
add_action('init', function () {
    register_post_type('classificado', [
        'label'=>'Classificados', 'public'=>true,
        'supports'=>['title','editor','thumbnail'],
        'menu_icon'=>'dashicons-megaphone', 'rewrite'=>['slug'=>'classificado']
    ]);
});

/* =====================================================
   RAMOS DE ATIVIDADE
===================================================== */
function cv_ramos() {
    return ['Comercio','Servicos','Industria','Alimentacao','Saude','Educacao','Tecnologia','Construcao','Imobiliario','Transporte','Turismo','Beleza e Estetica','Moda','Automotivo','Agronegocio','Marketing','Eventos','Outros'];
}

function cv_icone_ramo($ramo) {
    $icones = ['Comercio'=>'🛍️','Servicos'=>'🔧','Industria'=>'🏭','Alimentacao'=>'🍽️','Saude'=>'⚕️','Educacao'=>'📚','Tecnologia'=>'💻','Construcao'=>'🏗️','Imobiliario'=>'🏠','Transporte'=>'🚚','Turismo'=>'✈️','Beleza e Estetica'=>'💄','Moda'=>'👗','Automotivo'=>'🚗','Agronegocio'=>'🌾','Marketing'=>'📈','Eventos'=>'🎉','Outros'=>'📌'];
    return $icones[$ramo] ?? '📌';
}

/* =====================================================
   PLANOS E SELOS
===================================================== */
function cv_get_planos() {
    $planos = get_option('cv_planos');
    if (!is_array($planos) || empty($planos)) {
        $planos = [
            'plano_a'=>['nome'=>'Essencial','duracao'=>'30 dias','valor'=>'R$ 19,90','preco'=>19.90,'descricao'=>'','beneficios'=>"Anuncio basico por 30 dias\nVisibilidade na secao Essencial"],
            'plano_b'=>['nome'=>'Destaque','duracao'=>'60 dias','valor'=>'R$ 49,90','preco'=>49.90,'descricao'=>'','beneficios'=>"Anuncio com imagem\nLink externo permitido\nVisibilidade na secao Destaque\n60 dias de exposicao"],
            'plano_c'=>['nome'=>'Premium','duracao'=>'90 dias','valor'=>'R$ 89,90','preco'=>89.90,'descricao'=>'','beneficios'=>"Galeria de ate 3 imagens\nLink externo permitido\nVisibilidade na secao Premium\n90 dias de exposicao\nPrioridade na exibicao"]
        ];
        update_option('cv_planos', $planos);
    }
    return $planos;
}

function cv_get_selos() {
    $selos = get_option('cv_selos');
    if (!is_array($selos) || empty($selos)) {
        $selos = [
            'selo_verificado'=>['nome'=>'Verificado','duracao'=>'30 dias','preco'=>9.90,'tipo'=>'verificado','descricao'=>'Selo de perfil verificado','beneficios'=>"Selo de confianca\nMaior credibilidade"],
            'selo_destaque'=>['nome'=>'Destaque','duracao'=>'30 dias','preco'=>14.90,'tipo'=>'destaque_home','descricao'=>'Destaque na pagina inicial','beneficios'=>"Exibido na home\nPrioridade sobre anuncios sem selo"],
            'selo_premium'=>['nome'=>'Selo Premium','duracao'=>'30 dias','preco'=>19.90,'tipo'=>'selo_premium','descricao'=>'Selo premium exclusivo','beneficios'=>"Badge premium exclusivo\nMaior destaque visual"]
        ];
        update_option('cv_selos', $selos);
    }
    return $selos;
}

/* =====================================================
   CRIAR TABELAS NA ATIVAÇÃO
===================================================== */
add_action('init', function() {
    $db_version = get_option('cv_marketplace_db_version', '');
    if ($db_version !== '2.0.0') cv_create_tables();
}, 5);

/* =====================================================
   MENU ADMINISTRATIVO
===================================================== */
add_action('admin_menu', function() {
    add_menu_page('Marketplace', 'Marketplace', 'manage_options', 'cv-marketplace', 'cv_admin_financeiro_page', 'dashicons-store', 30);
    add_submenu_page('cv-marketplace', 'Painel Financeiro', 'Financeiro', 'manage_options', 'cv-marketplace', 'cv_admin_financeiro_page');
    add_submenu_page('cv-marketplace', 'PagBank', 'PagBank', 'manage_options', 'cv-marketplace-pagbank', 'cv_admin_pagbank_config_page');
    add_submenu_page('cv-marketplace', 'Planos e Selos', 'Planos', 'manage_options', 'cv-marketplace-planos', 'cv_admin_planos_page');
    add_submenu_page('cv-marketplace', 'Gateway', 'Gateway', 'manage_options', 'cv-marketplace-gateway', 'cv_admin_gateway_page');
    add_submenu_page('cv-marketplace', 'Logs', 'Logs', 'manage_options', 'cv-marketplace-logs', 'cv_admin_logs_page');
});

/* =====================================================
   ADMIN: CONFIGURAÇÕES PAGBANK
===================================================== */
function cv_admin_pagbank_config_page() {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.');
    $mensagem = '';
    if (isset($_POST['salvar_pagbank_config']) && wp_verify_nonce($_POST['_cv_nonce'], 'cv_salvar_pagbank')) {
        $config = [
            'modo'=>sanitize_text_field($_POST['modo']??'sandbox'),
            'token'=>sanitize_text_field($_POST['token']??''),
            'client_id'=>sanitize_text_field($_POST['client_id']??''),
            'client_secret'=>sanitize_text_field($_POST['client_secret']??''),
            'public_key'=>sanitize_textarea_field($_POST['public_key']??''),
            'webhook_url'=>esc_url_raw($_POST['webhook_url']??''),
            'url_retorno'=>esc_url_raw($_POST['url_retorno']??''),
            'url_sucesso'=>esc_url_raw($_POST['url_sucesso']??''),
            'url_cancelamento'=>esc_url_raw($_POST['url_cancelamento']??''),
        ];
        update_option('cv_pagbank_config', $config);
        wp_redirect(add_query_arg('cv_saved', 'pagbank', remove_query_arg(['cv_saved']))); exit;
    }
    if (isset($_GET['cv_saved']) && $_GET['cv_saved'] === 'pagbank') $mensagem = '<div class="notice notice-success"><p>Configuracoes do PagBank salvas!</p></div>';
    $config = cv_get_pagbank_config();
    ?>
    <div class="wrap"><h1>Configuracoes PagBank</h1><?php echo $mensagem; ?>
    <form method="post"><?php wp_nonce_field('cv_salvar_pagbank', '_cv_nonce'); ?>
    <table class="form-table">
    <tr><th>Modo do Sistema</th><td><fieldset><label><input type="radio" name="modo" value="sandbox" <?php checked($config['modo'],'sandbox'); ?>> <strong>Sandbox</strong> - Testes</label><br><label><input type="radio" name="modo" value="producao" <?php checked($config['modo'],'producao'); ?>> <strong>Producao</strong> - Real</label></fieldset><p class="description"><?php echo $config['modo']==='sandbox'?'<span style="color:#f59e0b;font-weight:bold;">⚠ SANDBOX ATIVO</span>':'<span style="color:#10b981;font-weight:bold;">✓ PRODUCAO ATIVO</span>'; ?></p></td></tr>
    <tr><th><label for="token">Token</label></th><td><input type="password" name="token" id="token" value="<?php echo esc_attr($config['token']); ?>" class="regular-text"><button type="button" class="button" onclick="var f=document.getElementById('token');f.type=f.type==='password'?'text':'password'">Mostrar</button></td></tr>
    <tr><th><label for="client_id">Client ID</label></th><td><input type="text" name="client_id" id="client_id" value="<?php echo esc_attr($config['client_id']); ?>" class="regular-text"></td></tr>
    <tr><th><label for="client_secret">Client Secret</label></th><td><input type="password" name="client_secret" id="client_secret" value="<?php echo esc_attr($config['client_secret']); ?>" class="regular-text"><button type="button" class="button" onclick="var f=document.getElementById('client_secret');f.type=f.type==='password'?'text':'password'">Mostrar</button></td></tr>
    <tr><th><label for="public_key">Public Key</label></th><td><textarea name="public_key" id="public_key" rows="3" class="large-text"><?php echo esc_textarea($config['public_key']); ?></textarea></td></tr>
    <tr><th><label for="webhook_url">Webhook URL</label></th><td><input type="url" name="webhook_url" id="webhook_url" value="<?php echo esc_attr($config['webhook_url']); ?>" class="large-text"><p class="description">Cadastre esta URL no painel PagBank.</p></td></tr>
    <tr><th><label for="url_retorno">URL Retorno</label></th><td><input type="url" name="url_retorno" id="url_retorno" value="<?php echo esc_attr($config['url_retorno']); ?>" class="large-text"></td></tr>
    <tr><th><label for="url_sucesso">URL Sucesso</label></th><td><input type="url" name="url_sucesso" id="url_sucesso" value="<?php echo esc_attr($config['url_sucesso']); ?>" class="large-text"></td></tr>
    <tr><th><label for="url_cancelamento">URL Cancelamento</label></th><td><input type="url" name="url_cancelamento" id="url_cancelamento" value="<?php echo esc_attr($config['url_cancelamento']); ?>" class="large-text"></td></tr>
    </table><?php submit_button('Salvar Configuracoes', 'primary', 'salvar_pagbank_config'); ?></form>
    <hr><h2>Testar Conexao</h2><p><button type="button" class="button" id="cv_test_conn">Testar Conexao PagBank</button> <span id="cv_test_res"></span></p>
    <script>document.getElementById('cv_test_conn').onclick=function(){var b=this,r=document.getElementById('cv_test_res');b.disabled=true;r.innerHTML='Testando...';fetch(ajaxurl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'action=cv_test_pagbank&nonce=<?php echo wp_create_nonce("cv_test_pagbank"); ?>'}).then(function(x){return x.json()}).then(function(d){r.innerHTML=d.success?'<span style="color:green">✓ '+d.data.message+'</span>':'<span style="color:red">✗ '+(d.data.message||'Erro')+'</span>';b.disabled=false}).catch(function(){r.innerHTML='<span style="color:red">Erro</span>';b.disabled=false})};</script>
    </div><?php
}

add_action('wp_ajax_cv_test_pagbank', function() {
    check_ajax_referer('cv_test_pagbank', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(['message'=>'Sem permissao']);
    $token = cv_pagbank_token();
    if (empty($token)) wp_send_json_error(['message'=>'Token nao configurado']);
    $response = wp_remote_get(cv_pagbank_api_url().'/orders', ['headers'=>['Authorization'=>'Bearer '.$token,'Accept'=>'application/json'],'timeout'=>15]);
    if (is_wp_error($response)) wp_send_json_error(['message'=>$response->get_error_message()]);
    $code = wp_remote_retrieve_response_code($response);
    $config = cv_get_pagbank_config();
    $modo = $config['modo']==='producao'?'Producao':'Sandbox';
    if ($code === 401) wp_send_json_error(['message'=>"Token invalido ({$modo})"]);
    wp_send_json_success(['message'=>"Conexao OK - {$modo} (HTTP {$code})"]);
});

/* =====================================================
   ADMIN: PLANOS E SELOS
===================================================== */
function cv_admin_planos_page() {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.');
    $mensagem = '';

    if (isset($_POST['salvar_planos']) && wp_verify_nonce($_POST['_cv_nonce'], 'cv_salvar_planos')) {
        $planos = [
            'plano_a'=>['nome'=>sanitize_text_field($_POST['a_nome']??'Essencial'),'duracao'=>sanitize_text_field($_POST['a_duracao']??'30 dias'),'preco'=>floatval($_POST['a_preco']??19.90),'valor'=>'R$ '.number_format(floatval($_POST['a_preco']??19.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['a_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['a_beneficios']??'')],
            'plano_b'=>['nome'=>sanitize_text_field($_POST['b_nome']??'Destaque'),'duracao'=>sanitize_text_field($_POST['b_duracao']??'60 dias'),'preco'=>floatval($_POST['b_preco']??49.90),'valor'=>'R$ '.number_format(floatval($_POST['b_preco']??49.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['b_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['b_beneficios']??'')],
            'plano_c'=>['nome'=>sanitize_text_field($_POST['c_nome']??'Premium'),'duracao'=>sanitize_text_field($_POST['c_duracao']??'90 dias'),'preco'=>floatval($_POST['c_preco']??89.90),'valor'=>'R$ '.number_format(floatval($_POST['c_preco']??89.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['c_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['c_beneficios']??'')],
        ];
        update_option('cv_planos', $planos);
        wp_redirect(add_query_arg('cv_saved','planos',remove_query_arg(['cv_saved']))); exit;
    }

    if (isset($_POST['salvar_selos']) && wp_verify_nonce($_POST['_cv_nonce_selos'], 'cv_salvar_selos')) {
        $selos = [];
        if (!empty($_POST['selo_id'])) {
            foreach ($_POST['selo_id'] as $i => $selo_id) {
                $selo_id = sanitize_key($selo_id);
                if (empty($selo_id)) continue;
                $selos[$selo_id] = [
                    'nome'=>sanitize_text_field($_POST['selo_nome'][$i]??''),
                    'duracao'=>sanitize_text_field($_POST['selo_duracao'][$i]??'30 dias'),
                    'preco'=>floatval($_POST['selo_preco'][$i]??0),
                    'tipo'=>sanitize_text_field($_POST['selo_tipo'][$i]??''),
                    'descricao'=>sanitize_textarea_field($_POST['selo_descricao'][$i]??''),
                    'beneficios'=>sanitize_textarea_field($_POST['selo_beneficios'][$i]??''),
                ];
            }
        }
        update_option('cv_selos', $selos);
        wp_redirect(add_query_arg('cv_saved','selos',remove_query_arg(['cv_saved']))); exit;
    }

    if (isset($_GET['cv_saved'])) {
        $tipo = sanitize_text_field($_GET['cv_saved']);
        if ($tipo==='planos') $mensagem='<div class="notice notice-success"><p>Planos atualizados!</p></div>';
        if ($tipo==='selos') $mensagem='<div class="notice notice-success"><p>Selos atualizados!</p></div>';
    }

    $planos = cv_get_planos(); $selos = cv_get_selos();
    ?>
    <div class="wrap"><h1>Planos e Selos</h1><?php echo $mensagem; ?>
    <h2 class="nav-tab-wrapper"><a href="#" class="nav-tab nav-tab-active" onclick="cvTab('planos',this);return false">Planos</a><a href="#" class="nav-tab" onclick="cvTab('selos',this);return false">Selos</a></h2>

    <div id="cv-tab-planos" style="display:block">
    <form method="post"><?php wp_nonce_field('cv_salvar_planos', '_cv_nonce'); ?>
    <?php
    $labels = ['a'=>'plano_a','b'=>'plano_b','c'=>'plano_c'];
    foreach ($labels as $prefix=>$plano_id):
        $p = $planos[$plano_id] ?? [];
    ?>
    <div style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px">
    <h3 style="margin-top:0"><?php echo esc_html($p['nome']??$plano_id); ?></h3>
    <table class="form-table">
    <tr><th>Nome</th><td><input type="text" name="<?php echo $prefix; ?>_nome" value="<?php echo esc_attr($p['nome']??''); ?>" class="regular-text"></td></tr>
    <tr><th>Duracao</th><td><input type="text" name="<?php echo $prefix; ?>_duracao" value="<?php echo esc_attr($p['duracao']??''); ?>" class="regular-text" placeholder="30 dias"></td></tr>
    <tr><th>Preco (R$)</th><td><input type="number" step="0.01" name="<?php echo $prefix; ?>_preco" value="<?php echo esc_attr($p['preco']??0); ?>" class="regular-text"></td></tr>
    <tr><th>Descricao</th><td><textarea name="<?php echo $prefix; ?>_descricao" rows="2" class="large-text"><?php echo esc_textarea($p['descricao']??''); ?></textarea></td></tr>
    <tr><th>Beneficios</th><td><textarea name="<?php echo $prefix; ?>_beneficios" rows="4" class="large-text" placeholder="Um por linha"><?php echo esc_textarea($p['beneficios']??''); ?></textarea><p class="description">Um beneficio por linha. Aparece no checkout.</p></td></tr>
    </table></div>
    <?php endforeach; ?>
    <?php submit_button('Salvar Planos', 'primary', 'salvar_planos'); ?></form></div>

    <div id="cv-tab-selos" style="display:none">
    <form method="post"><?php wp_nonce_field('cv_salvar_selos', '_cv_nonce_selos'); ?>
    <div id="cv-selos-list">
    <?php foreach ($selos as $selo_id => $selo): ?>
    <div class="cv-selo-item" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;position:relative">
    <button type="button" class="button" style="position:absolute;top:10px;right:10px;color:red" onclick="this.parentElement.remove()">Remover</button>
    <h3 style="margin-top:0"><?php echo esc_html($selo['nome']); ?></h3>
    <table class="form-table">
    <tr><th>ID</th><td><input type="text" name="selo_id[]" value="<?php echo esc_attr($selo_id); ?>" class="regular-text" readonly></td></tr>
    <tr><th>Nome</th><td><input type="text" name="selo_nome[]" value="<?php echo esc_attr($selo['nome']); ?>" class="regular-text"></td></tr>
    <tr><th>Duracao</th><td><input type="text" name="selo_duracao[]" value="<?php echo esc_attr($selo['duracao']); ?>" class="regular-text"></td></tr>
    <tr><th>Preco (R$)</th><td><input type="number" step="0.01" name="selo_preco[]" value="<?php echo esc_attr($selo['preco']); ?>" class="regular-text"></td></tr>
    <tr><th>Tipo</th><td><select name="selo_tipo[]"><option value="verificado" <?php selected($selo['tipo']??'','verificado'); ?>>Verificado</option><option value="destaque_home" <?php selected($selo['tipo']??'','destaque_home'); ?>>Destaque Home</option><option value="selo_premium" <?php selected($selo['tipo']??'','selo_premium'); ?>>Selo Premium</option><option value="banner_patrocinado" <?php selected($selo['tipo']??'','banner_patrocinado'); ?>>Banner Patrocinado</option></select></td></tr>
    <tr><th>Descricao</th><td><textarea name="selo_descricao[]" rows="2" class="large-text"><?php echo esc_textarea($selo['descricao']??''); ?></textarea></td></tr>
    <tr><th>Beneficios</th><td><textarea name="selo_beneficios[]" rows="3" class="large-text" placeholder="Um por linha"><?php echo esc_textarea($selo['beneficios']??''); ?></textarea></td></tr>
    </table></div>
    <?php endforeach; ?>
    </div>
    <p><button type="button" class="button" onclick="cvAddSelo()">+ Novo Selo</button></p>
    <?php submit_button('Salvar Selos', 'primary', 'salvar_selos'); ?></form></div>

    <script>
    function cvTab(t,el){document.getElementById('cv-tab-planos').style.display='none';document.getElementById('cv-tab-selos').style.display='none';document.getElementById('cv-tab-'+t).style.display='block';document.querySelectorAll('.nav-tab').forEach(function(x){x.classList.remove('nav-tab-active')});el.classList.add('nav-tab-active')}
    function cvAddSelo(){var id='selo_'+Date.now();var h='<div class="cv-selo-item" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;position:relative"><button type="button" class="button" style="position:absolute;top:10px;right:10px;color:red" onclick="this.parentElement.remove()">Remover</button><h3 style="margin-top:0">Novo Selo</h3><table class="form-table"><tr><th>ID</th><td><input type="text" name="selo_id[]" value="'+id+'" class="regular-text"></td></tr><tr><th>Nome</th><td><input type="text" name="selo_nome[]" class="regular-text"></td></tr><tr><th>Duracao</th><td><input type="text" name="selo_duracao[]" value="30 dias" class="regular-text"></td></tr><tr><th>Preco</th><td><input type="number" step="0.01" name="selo_preco[]" value="0" class="regular-text"></td></tr><tr><th>Tipo</th><td><select name="selo_tipo[]"><option value="verificado">Verificado</option><option value="destaque_home">Destaque Home</option><option value="selo_premium">Selo Premium</option><option value="banner_patrocinado">Banner Patrocinado</option></select></td></tr><tr><th>Descricao</th><td><textarea name="selo_descricao[]" rows="2" class="large-text"></textarea></td></tr><tr><th>Beneficios</th><td><textarea name="selo_beneficios[]" rows="3" class="large-text" placeholder="Um por linha"></textarea></td></tr></table></div>';document.getElementById('cv-selos-list').insertAdjacentHTML('beforeend',h)}
    </script></div><?php
}

/* =====================================================
   ADMIN: FINANCEIRO
===================================================== */
function cv_admin_financeiro_page() {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.');
    $periodo = intval($_GET['periodo'] ?? 30);
    $resumo = cv_resumo_financeiro($periodo);
    $transacoes = cv_transacoes_recentes(20);
    ?>
    <div class="wrap"><h1>Painel Financeiro</h1>
    <div style="margin:20px 0"><a href="<?php echo add_query_arg('periodo','7'); ?>" class="button <?php echo $periodo==7?'button-primary':''; ?>">7 dias</a> <a href="<?php echo add_query_arg('periodo','30'); ?>" class="button <?php echo $periodo==30?'button-primary':''; ?>">30 dias</a> <a href="<?php echo add_query_arg('periodo','90'); ?>" class="button <?php echo $periodo==90?'button-primary':''; ?>">90 dias</a></div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:15px;margin:20px 0">
    <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center"><div style="font-size:28px;font-weight:bold;color:#10b981">R$ <?php echo number_format($resumo['total_vendas'],2,',','.'); ?></div><div style="color:#666;margin-top:5px">Total Vendas</div></div>
    <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center"><div style="font-size:28px;font-weight:bold;color:#2563eb"><?php echo $resumo['total_transacoes']; ?></div><div style="color:#666;margin-top:5px">Transacoes</div></div>
    <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center"><div style="font-size:28px;font-weight:bold;color:#f59e0b"><?php echo $resumo['total_pendentes']; ?></div><div style="color:#666;margin-top:5px">Pendentes</div></div>
    <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center"><div style="font-size:28px;font-weight:bold;color:#6366f1">R$ <?php echo number_format($resumo['ticket_medio'],2,',','.'); ?></div><div style="color:#666;margin-top:5px">Ticket Medio</div></div>
    </div>
    <h2>Transacoes Recentes</h2>
    <table class="wp-list-table widefat fixed striped"><thead><tr><th>Protocolo</th><th>Cliente</th><th>Plano</th><th>Valor</th><th>Pagamento</th><th>Status</th><th>Data</th></tr></thead><tbody>
    <?php if (empty($transacoes)): ?><tr><td colspan="7" style="text-align:center">Nenhuma transacao.</td></tr>
    <?php else: foreach ($transacoes as $t):
        $cor = ['PAGO'=>'#10b981','PENDENTE'=>'#f59e0b','CANCELADO'=>'#ef4444'][$t->status_pagamento] ?? '#666';
    ?><tr><td><code><?php echo esc_html($t->protocolo); ?></code></td><td><?php echo esc_html($t->cliente_nome??'N/A'); ?></td><td><?php echo esc_html($t->plano); ?></td><td>R$ <?php echo number_format($t->valor_total,2,',','.'); ?></td><td><?php echo esc_html($t->payment_method?:'-'); ?></td><td><span style="background:<?php echo $cor; ?>;color:#fff;padding:3px 8px;border-radius:4px;font-size:11px;font-weight:bold"><?php echo esc_html($t->status_pagamento); ?></span></td><td><?php echo date('d/m/Y H:i', strtotime($t->created_at)); ?></td></tr>
    <?php endforeach; endif; ?></tbody></table></div><?php
}

/* =====================================================
   ADMIN: GATEWAY
===================================================== */
function cv_admin_gateway_page() {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.');
    $mensagem = '';
    if (isset($_POST['salvar_gateway']) && wp_verify_nonce($_POST['_cv_nonce'],'cv_salvar_gateway')) {
        $config = ['gateway_ativo'=>sanitize_text_field($_POST['gateway_ativo']??'pagbank'),'metodos_pagamento'=>isset($_POST['metodos_pagamento'])?array_map('sanitize_text_field',(array)$_POST['metodos_pagamento']):['pix']];
        update_option('cv_gateway_config', $config);
        wp_redirect(add_query_arg('cv_saved','gateway',remove_query_arg(['cv_saved']))); exit;
    }
    if (isset($_GET['cv_saved'])&&$_GET['cv_saved']==='gateway') $mensagem='<div class="notice notice-success"><p>Gateway salvo!</p></div>';
    $config = cv_get_gateway_config(); $gateways = cv_gateways_disponiveis();
    ?>
    <div class="wrap"><h1>Gateway de Pagamento</h1><?php echo $mensagem; ?>
    <form method="post"><?php wp_nonce_field('cv_salvar_gateway','_cv_nonce'); ?>
    <h2>Gateway Ativo</h2><table class="form-table">
    <tr><th>Selecione</th><td><?php foreach ($gateways as $id=>$gw): ?><label style="display:block;margin:10px 0;padding:15px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;<?php echo !$gw['disponivel']?'opacity:0.5;':''; ?>"><input type="radio" name="gateway_ativo" value="<?php echo $id; ?>" <?php checked($config['gateway_ativo'],$id); ?> <?php disabled(!$gw['disponivel']); ?>> <strong><?php echo $gw['icone'].' '.$gw['nome']; ?></strong><?php if(!$gw['disponivel']) echo ' <span style="color:#999;font-size:12px">(Em breve)</span>'; ?></label><?php endforeach; ?></td></tr>
    <tr><th>Metodos</th><td><label><input type="checkbox" name="metodos_pagamento[]" value="pix" <?php checked(in_array('pix',$config['metodos_pagamento'])); ?>> PIX</label><br><label><input type="checkbox" name="metodos_pagamento[]" value="cartao" <?php checked(in_array('cartao',$config['metodos_pagamento'])); ?>> Cartao</label><br><label><input type="checkbox" name="metodos_pagamento[]" value="boleto" <?php checked(in_array('boleto',$config['metodos_pagamento'])); ?>> Boleto</label></td></tr>
    </table><?php submit_button('Salvar Gateway','primary','salvar_gateway'); ?></form></div><?php
}

/* =====================================================
   ADMIN: LOGS
===================================================== */
function cv_admin_logs_page() {
    if (!current_user_can('manage_options')) wp_die('Acesso negado.');
    $filtros = [];
    if (!empty($_GET['filtro_protocolo'])) $filtros['protocolo'] = sanitize_text_field($_GET['filtro_protocolo']);
    if (!empty($_GET['filtro_tipo'])) $filtros['tipo'] = sanitize_text_field($_GET['filtro_tipo']);
    if (!empty($_GET['filtro_evento'])) $filtros['evento'] = sanitize_text_field($_GET['filtro_evento']);
    $page = max(1, intval($_GET['paged']??1)); $per_page = 50; $offset = ($page-1)*$per_page;
    $logs = cv_buscar_logs($filtros, $per_page, $offset);
    ?>
    <div class="wrap"><h1>Logs Financeiros</h1>
    <div style="background:#fff;padding:15px;border:1px solid #ccd0d4;border-radius:8px;margin:15px 0">
    <form method="get" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap"><input type="hidden" name="page" value="cv-marketplace-logs">
    <div><label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px">Protocolo</label><input type="text" name="filtro_protocolo" value="<?php echo esc_attr($filtros['protocolo']??''); ?>" style="width:160px"></div>
    <div><label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px">Tipo</label><select name="filtro_tipo" style="width:120px"><option value="">Todos</option><option value="info" <?php selected($filtros['tipo']??'','info'); ?>>Info</option><option value="erro" <?php selected($filtros['tipo']??'','erro'); ?>>Erro</option><option value="sucesso" <?php selected($filtros['tipo']??'','sucesso'); ?>>Sucesso</option></select></div>
    <div><label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px">Evento</label><input type="text" name="filtro_evento" value="<?php echo esc_attr($filtros['evento']??''); ?>" style="width:160px"></div>
    <button type="submit" class="button button-primary">Filtrar</button><a href="<?php echo admin_url('admin.php?page=cv-marketplace-logs'); ?>" class="button">Limpar</a></form></div>
    <table class="wp-list-table widefat fixed striped"><thead><tr><th style="width:50px">ID</th><th style="width:140px">Protocolo</th><th style="width:200px">Evento</th><th style="width:80px">Tipo</th><th>Status</th><th style="width:120px">IP</th><th style="width:150px">Data</th><th style="width:80px">JSON</th></tr></thead><tbody>
    <?php if (empty($logs)): ?><tr><td colspan="8" style="text-align:center">Nenhum log.</td></tr>
    <?php else: foreach ($logs as $log):
        $cor = ['info'=>'#2563eb','erro'=>'#ef4444','sucesso'=>'#10b981'][$log->tipo] ?? '#666';
    ?><tr><td><?php echo $log->id; ?></td><td><code style="font-size:11px"><?php echo esc_html($log->protocolo?:'-'); ?></code></td><td><?php echo esc_html($log->evento); ?></td><td><span style="background:<?php echo $cor; ?>;color:#fff;padding:2px 6px;border-radius:3px;font-size:10px;font-weight:bold"><?php echo strtoupper($log->tipo); ?></span></td><td style="font-size:12px"><?php echo esc_html($log->status?:'-'); ?></td><td style="font-size:11px"><?php echo esc_html($log->ip_origem?:'-'); ?></td><td style="font-size:12px"><?php echo date('d/m/Y H:i:s',strtotime($log->created_at)); ?></td><td><?php if($log->json_recebido||$log->json_enviado): ?><button type="button" class="button button-small" onclick="document.getElementById('cvlog<?php echo $log->id; ?>').style.display='block'">Ver</button><div id="cvlog<?php echo $log->id; ?>" style="display:none;position:fixed;top:10%;left:10%;width:80%;max-height:70vh;overflow:auto;background:#fff;border:2px solid #ccd0d4;border-radius:8px;padding:20px;z-index:9999;box-shadow:0 10px 30px rgba(0,0,0,.3)"><button onclick="this.parentElement.style.display='none'" style="float:right" class="button">Fechar</button><h3>Log #<?php echo $log->id; ?></h3><?php if($log->json_enviado): ?><h4>Enviado:</h4><pre style="background:#f5f5f5;padding:10px;border-radius:4px;overflow:auto;max-height:200px;font-size:11px"><?php echo esc_html(json_encode(json_decode($log->json_enviado),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre><?php endif; ?><?php if($log->json_recebido): ?><h4>Recebido:</h4><pre style="background:#f5f5f5;padding:10px;border-radius:4px;overflow:auto;max-height:200px;font-size:11px"><?php echo esc_html(json_encode(json_decode($log->json_recebido),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre><?php endif; ?></div><?php else: ?>-<?php endif; ?></td></tr>
    <?php endforeach; endif; ?></tbody></table></div><?php
}

/* =====================================================
   REWRITE PARA WEBHOOK
===================================================== */
add_action('init', function() {
    add_rewrite_rule('^api/pagbank/webhook/?$', 'index.php?cv_pagbank_webhook=1', 'top');
});
add_filter('query_vars', function($vars) { $vars[] = 'cv_pagbank_webhook'; return $vars; });

add_action('template_redirect', function() {
    if (!get_query_var('cv_pagbank_webhook')) return;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); die('Method not allowed'); }

    $raw_body = file_get_contents('php://input');
    $data = json_decode($raw_body, true);
    cv_registrar_log($data['reference_id']??'', 'webhook_recebido', 'info', $data, '', $data['charges'][0]['status'] ?? ($data['status']??'RECEIVED'));

    if (empty($data) || empty($data['id'])) { cv_registrar_log('','webhook_invalido','erro',$raw_body,'','invalido'); http_response_code(400); die('Invalid'); }

    $order_id = $data['id']; $protocolo = $data['reference_id'] ?? '';
    if (empty($protocolo)) {
        global $wpdb;
        $anuncio = $wpdb->get_row($wpdb->prepare("SELECT protocolo FROM {$wpdb->prefix}cv_anuncios WHERE pagbank_order_id = %s", $order_id));
        $protocolo = $anuncio ? $anuncio->protocolo : '';
    }
    if (empty($protocolo)) { http_response_code(200); die('OK'); }

    // SEGURANCA: consultar API oficial
    $resultado = cv_verificar_pagamento_pagbank($order_id);
    cv_registrar_log($protocolo, 'webhook_verificacao', 'info', $resultado, '', $resultado['confirmado']?'CONFIRMADO':'NAO_CONFIRMADO');
    if ($resultado['confirmado']) { cv_ativar_anuncio($protocolo, $resultado); cv_registrar_log($protocolo,'webhook_ativado','sucesso',$resultado,'','PUBLICADO'); }

    http_response_code(200); echo 'OK'; exit;
});

/* =====================================================
   SHORTCODES
===================================================== */
add_shortcode('cv_checkout', function() {
    $planos = cv_get_planos(); $selos = cv_get_selos();
    $config = cv_get_pagbank_config(); $gateway_config = cv_get_gateway_config();
    $current_user = wp_get_current_user();
    $user_nome = $current_user->display_name ?? ''; $user_email = $current_user->user_email ?? '';
    ob_start(); ?>
    <div id="cv-checkout-app" class="cv-checkout-wrapper">
    <div class="cv-checkout-header"><img src="https://assinante.atitudenew.com/wp-content/uploads/2026/01/logo-atitudenew-portal-3D.png" alt="AtitudeNew" class="cv-checkout-logo"><h1 class="cv-checkout-title">Publique seu anuncio e alcance novos clientes.</h1><p class="cv-checkout-subtitle">Escolha seu plano, preencha seus dados e comece a anunciar agora mesmo.</p></div>

    <div class="cv-checkout-steps"><div class="cv-step active" data-step="1"><span class="cv-step-number">1</span><span class="cv-step-label">Dados</span></div><div class="cv-step-line"></div><div class="cv-step" data-step="2"><span class="cv-step-number">2</span><span class="cv-step-label">Anuncio</span></div><div class="cv-step-line"></div><div class="cv-step" data-step="3"><span class="cv-step-number">3</span><span class="cv-step-label">Plano</span></div><div class="cv-step-line"></div><div class="cv-step" data-step="4"><span class="cv-step-number">4</span><span class="cv-step-label">Pagamento</span></div></div>

    <form id="cv-checkout-form" class="cv-checkout-form" method="post" enctype="multipart/form-data">
    <?php wp_nonce_field('cv_checkout_nonce', '_cv_checkout_nonce'); ?>

    <!-- ETAPA 1 -->
    <div class="cv-checkout-section cv-section-active" id="cv-section-1"><h2 class="cv-section-title">Dados do Anunciante</h2>
    <div class="cv-form-row"><div class="cv-form-group cv-full"><label class="cv-label">Nome Completo <span class="cv-required">*</span></label><input type="text" name="nome" id="cv_nome" class="cv-input" required value="<?php echo esc_attr($user_nome); ?>" placeholder="Seu nome completo"><span class="cv-field-error" id="cv_nome_error"></span></div></div>
    <div class="cv-form-row cv-row-2"><div class="cv-form-group"><label class="cv-label">CPF <span class="cv-required">*</span></label><input type="text" name="cpf" id="cv_cpf" class="cv-input" required placeholder="000.000.000-00" maxlength="14"><span class="cv-field-error" id="cv_cpf_error"></span></div><div class="cv-form-group"><label class="cv-label">E-mail <span class="cv-required">*</span></label><input type="email" name="email" id="cv_email" class="cv-input" required value="<?php echo esc_attr($user_email); ?>" placeholder="seu@email.com"><span class="cv-field-error" id="cv_email_error"></span></div></div>
    <div class="cv-form-row cv-row-2"><div class="cv-form-group"><label class="cv-label">Telefone <span class="cv-required">*</span></label><input type="tel" name="telefone" id="cv_telefone" class="cv-input" required placeholder="(00) 00000-0000" maxlength="15"><span class="cv-field-error" id="cv_telefone_error"></span></div><div class="cv-form-group"><label class="cv-label">CEP</label><input type="text" name="cep" id="cv_cep" class="cv-input" placeholder="00000-000" maxlength="9"></div></div>
    <div class="cv-form-row cv-row-2"><div class="cv-form-group"><label class="cv-label">Cidade</label><input type="text" name="cidade" id="cv_cidade" class="cv-input"></div><div class="cv-form-group"><label class="cv-label">Estado</label><select name="estado" id="cv_estado" class="cv-input"><option value="">Selecione</option><option value="AC">AC</option><option value="AL">AL</option><option value="AP">AP</option><option value="AM">AM</option><option value="BA">BA</option><option value="CE">CE</option><option value="DF">DF</option><option value="ES">ES</option><option value="GO">GO</option><option value="MA">MA</option><option value="MT">MT</option><option value="MS">MS</option><option value="MG">MG</option><option value="PA">PA</option><option value="PB">PB</option><option value="PR">PR</option><option value="PE">PE</option><option value="PI">PI</option><option value="RJ">RJ</option><option value="RN">RN</option><option value="RS">RS</option><option value="RO">RO</option><option value="RR">RR</option><option value="SC">SC</option><option value="SP">SP</option><option value="SE">SE</option><option value="TO">TO</option></select></div></div>
    <div class="cv-form-actions"><button type="button" class="cv-btn cv-btn-primary" onclick="cvNextStep(2)">Continuar &rarr;</button></div></div>

    <!-- ETAPA 2 -->
    <div class="cv-checkout-section" id="cv-section-2"><h2 class="cv-section-title">Dados do Anuncio</h2>
    <div class="cv-form-row"><div class="cv-form-group cv-full"><label class="cv-label">Titulo <span class="cv-required">*</span></label><input type="text" name="titulo" id="cv_titulo" class="cv-input" required placeholder="Ex: Restaurante Italiano no Centro"><span class="cv-field-error" id="cv_titulo_error"></span></div></div>
    <div class="cv-form-row"><div class="cv-form-group cv-full"><label class="cv-label">Descricao <span class="cv-required">*</span></label><textarea name="descricao" id="cv_descricao" class="cv-input cv-textarea" required placeholder="Descreva seu negocio..." rows="4"></textarea><span class="cv-field-error" id="cv_descricao_error"></span></div></div>
    <div class="cv-form-row cv-row-2"><div class="cv-form-group"><label class="cv-label">Categoria <span class="cv-required">*</span></label><select name="categoria" id="cv_categoria" class="cv-input" required><option value="">Selecione</option><?php foreach (cv_ramos() as $r): ?><option value="<?php echo esc_attr($r); ?>"><?php echo cv_icone_ramo($r).' '.esc_html($r); ?></option><?php endforeach; ?></select><span class="cv-field-error" id="cv_categoria_error"></span></div><div class="cv-form-group"><label class="cv-label">Telefone Comercial</label><input type="tel" name="telefone_comercial" class="cv-input" placeholder="(00) 0000-0000"></div></div>
    <div class="cv-form-row cv-row-2"><div class="cv-form-group"><label class="cv-label">Link Externo</label><input type="url" name="link_externo" id="cv_link" class="cv-input" placeholder="https://seusite.com"><span class="cv-field-hint" id="cv_link_hint"></span></div><div class="cv-form-group"><label class="cv-label">Imagem</label><input type="file" name="imagem" id="cv_imagem" class="cv-input-file" accept="image/*"><span class="cv-field-hint" id="cv_imagem_hint"></span></div></div>
    <div class="cv-form-actions"><button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(1)">&larr; Voltar</button><button type="button" class="cv-btn cv-btn-primary" onclick="cvNextStep(3)">Continuar &rarr;</button></div></div>

    <!-- ETAPA 3 -->
    <div class="cv-checkout-section" id="cv-section-3"><h2 class="cv-section-title">Escolha seu Plano</h2>
    <div class="cv-planos-grid">
    <?php foreach ($planos as $plano_id => $plano): ?>
    <label class="cv-plano-card"><input type="radio" name="plano" value="<?php echo esc_attr($plano_id); ?>" class="cv-plano-radio" data-preco="<?php echo esc_attr($plano['preco']); ?>" data-nome="<?php echo esc_attr($plano['nome']); ?>"><div class="cv-plano-card-inner"><?php if($plano_id==='plano_c'): ?><span class="cv-plano-badge">Mais Popular</span><?php endif; ?><h3 class="cv-plano-nome"><?php echo esc_html($plano['nome']); ?></h3><div class="cv-plano-preco"><span class="cv-preco-cifrao">R$</span><span class="cv-preco-valor"><?php echo number_format($plano['preco'],2,',','.'); ?></span></div><div class="cv-plano-duracao"><?php echo esc_html($plano['duracao']); ?></div><?php if(!empty($plano['beneficios'])): ?><ul class="cv-plano-beneficios"><?php foreach(explode("\n",$plano['beneficios']) as $b): $b=trim($b); if(empty($b)) continue; ?><li><?php echo esc_html($b); ?></li><?php endforeach; ?></ul><?php endif; ?><?php if($plano_id==='plano_a'): ?><ul class="cv-plano-beneficios cv-plano-restricoes"><li class="cv-restricao">Sem upload de imagem</li><li class="cv-restricao">Sem link externo</li></ul><?php endif; ?></div></label>
    <?php endforeach; ?>
    </div>
    <?php if(!empty($selos)): ?>
    <div class="cv-selos-section"><h3 class="cv-selos-title">Servicos Adicionais (Opcionais)</h3><p class="cv-selos-subtitle">Potencialize seu anuncio com selos exclusivos.</p>
    <div class="cv-selos-grid">
    <?php foreach ($selos as $selo_id => $selo): ?>
    <label class="cv-selo-card"><input type="checkbox" name="selos[]" value="<?php echo esc_attr($selo_id); ?>" class="cv-selo-check" data-preco="<?php echo esc_attr($selo['preco']); ?>" data-nome="<?php echo esc_attr($selo['nome']); ?>"><div class="cv-selo-card-inner"><div class="cv-selo-header"><span class="cv-selo-nome"><?php echo esc_html($selo['nome']); ?></span><span class="cv-selo-preco">R$ <?php echo number_format($selo['preco'],2,',','.'); ?></span></div><div class="cv-selo-duracao"><?php echo esc_html($selo['duracao']); ?></div><?php if(!empty($selo['beneficios'])): ?><ul class="cv-selo-beneficios"><?php foreach(explode("\n",$selo['beneficios']) as $b): $b=trim($b); if(empty($b)) continue; ?><li><?php echo esc_html($b); ?></li><?php endforeach; ?></ul><?php endif; ?></div></label>
    <?php endforeach; ?>
    </div></div>
    <?php endif; ?>
    <div class="cv-form-actions"><button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(2)">&larr; Voltar</button><button type="button" class="cv-btn cv-btn-primary" onclick="cvNextStep(4)">Continuar &rarr;</button></div></div>

    <!-- ETAPA 4 -->
    <div class="cv-checkout-section" id="cv-section-4"><h2 class="cv-section-title">Resumo e Pagamento</h2>
    <div class="cv-resumo-box"><div class="cv-resumo-item"><span>Plano</span><strong id="cv_resumo_plano">-</strong></div><div class="cv-resumo-item" id="cv_resumo_selos_container" style="display:none"><span>Adicionais</span><div id="cv_resumo_selos_list"></div></div><div class="cv-resumo-divider"></div><div class="cv-resumo-item"><span>Subtotal Plano</span><span id="cv_resumo_subtotal_plano">R$ 0,00</span></div><div class="cv-resumo-item" id="cv_resumo_subtotal_selos_row" style="display:none"><span>Subtotal Selos</span><span id="cv_resumo_subtotal_selos">R$ 0,00</span></div><div class="cv-resumo-divider"></div><div class="cv-resumo-item cv-resumo-total"><span>Total</span><strong id="cv_resumo_total">R$ 0,00</strong></div></div>
    <div class="cv-pagamento-metodos"><h3>Forma de Pagamento</h3>
    <?php if(in_array('pix',$gateway_config['metodos_pagamento'])): ?><label class="cv-metodo-card"><input type="radio" name="metodo_pagamento" value="pix" checked><div class="cv-metodo-inner"><span class="cv-metodo-icon">◼</span><span class="cv-metodo-nome">PIX</span><span class="cv-metodo-desc">Instantaneo</span></div></label><?php endif; ?>
    <?php if(in_array('cartao',$gateway_config['metodos_pagamento'])): ?><label class="cv-metodo-card"><input type="radio" name="metodo_pagamento" value="cartao" <?php if(!in_array('pix',$gateway_config['metodos_pagamento'])) echo 'checked'; ?>><div class="cv-metodo-inner"><span class="cv-metodo-icon">💳</span><span class="cv-metodo-nome">Cartao de Credito</span><span class="cv-metodo-desc">Ate 12x</span></div></label><?php endif; ?>
    </div>
    <div id="cv-cartao-dados" style="display:none"><div class="cv-form-row"><div class="cv-form-group cv-full"><label class="cv-label">Numero do Cartao</label><input type="text" id="cv_card_number" class="cv-input" placeholder="0000 0000 0000 0000" maxlength="19"></div></div><div class="cv-form-row cv-row-3"><div class="cv-form-group"><label class="cv-label">Validade</label><input type="text" id="cv_card_expiry" class="cv-input" placeholder="MM/AA" maxlength="5"></div><div class="cv-form-group"><label class="cv-label">CVV</label><input type="text" id="cv_card_cvv" class="cv-input" placeholder="123" maxlength="4"></div><div class="cv-form-group"><label class="cv-label">Nome no Cartao</label><input type="text" id="cv_card_holder" class="cv-input" placeholder="NOME IMPRESSO"></div></div></div>
    <div class="cv-form-actions cv-form-actions-final"><button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(3)">&larr; Voltar</button><button type="button" class="cv-btn cv-btn-success cv-btn-large" id="cv_btn_publicar" onclick="cvProcessarPagamento()">PUBLICAR E PAGAR</button></div></div>
    </form>

    <div id="cv-processing-modal" class="cv-modal-overlay" style="display:none"><div class="cv-modal-content"><div class="cv-processing-spinner"></div><h3>Processando pagamento...</h3><p>Aguarde enquanto processamos.</p></div></div>
    <div id="cv-pix-modal" class="cv-modal-overlay" style="display:none"><div class="cv-modal-content"><h3>Pagamento PIX</h3><p>Escaneie o QR Code ou copie o codigo:</p><div id="cv_pix_qrcode" class="cv-pix-qrcode"></div><div class="cv-pix-copy"><input type="text" id="cv_pix_code" readonly class="cv-input"><button type="button" class="cv-btn cv-btn-primary" onclick="cvCopyPix()">Copiar</button></div><p class="cv-pix-info">Apos o pagamento, seu anuncio sera liberado automaticamente.</p><div class="cv-pix-status"><span>⏳</span><span id="cv_pix_status_text">Aguardando pagamento...</span></div></div></div>
    <div id="cv-success-section" class="cv-checkout-section" style="display:none"><div class="cv-success-content"><div class="cv-success-icon">✓</div><h2>Anuncio Publicado com Sucesso!</h2><p>Seu anuncio foi ativado e ja esta visivel.</p><div class="cv-success-protocolo"><span>Protocolo:</span> <strong id="cv_success_protocolo"></strong></div><a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-primary">Ver Classificados</a></div></div>
    </div>
    <script>var cvCheckoutData={ajaxUrl:'<?php echo admin_url("admin-ajax.php"); ?>',nonce:'<?php echo wp_create_nonce("cv_checkout_nonce"); ?>',publicKey:'<?php echo esc_js($config["public_key"]); ?>'};</script>
    <?php return ob_get_clean();
});

add_shortcode('cv_checkout_sucesso', function() {
    $protocolo = sanitize_text_field($_GET['protocolo']??'');
    if (empty($protocolo)) return '<div class="cv-checkout-wrapper"><div class="cv-alert cv-alert-error">Protocolo nao encontrado.</div></div>';
    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    ob_start(); ?>
    <div class="cv-checkout-wrapper"><div style="text-align:center;padding:60px 20px"><div style="width:80px;height:80px;background:#10b981;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:40px;color:#fff">✓</div><h2>Pagamento Confirmado!</h2><p style="color:#666">Seu anuncio foi publicado.</p><?php if($anuncio): ?><div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:24px;max-width:400px;margin:0 auto 30px"><p><strong>Protocolo:</strong> <?php echo esc_html($anuncio->protocolo); ?></p><p><strong>Titulo:</strong> <?php echo esc_html($anuncio->titulo); ?></p><p><strong>Valor:</strong> R$ <?php echo number_format($anuncio->valor_total,2,',','.'); ?></p></div><?php endif; ?><a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:14px 40px;text-decoration:none">Ver Classificados</a></div></div>
    <?php return ob_get_clean();
});

add_shortcode('cv_checkout_cancelado', function() {
    ob_start(); ?>
    <div class="cv-checkout-wrapper"><div style="text-align:center;padding:60px 20px"><div style="width:80px;height:80px;background:#ef4444;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:40px;color:#fff">✗</div><h2>Pagamento Cancelado</h2><p style="color:#666">Seu pagamento foi cancelado.</p><a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:14px 40px;text-decoration:none;margin-top:20px">Voltar</a></div></div>
    <?php return ob_get_clean();
});

add_shortcode('cv_meus_anuncios', function() {
    if (!is_user_logged_in()) return '<div class="cv-checkout-wrapper"><div class="cv-alert cv-alert-error">Faca login para ver seus anuncios. <a href="'.wp_login_url(get_permalink()).'">Login</a></div></div>';
    global $wpdb; $user_id = get_current_user_id();
    $anuncios = $wpdb->get_results($wpdb->prepare("SELECT a.* FROM {$wpdb->prefix}cv_anuncios a INNER JOIN {$wpdb->prefix}cv_clientes c ON a.cliente_id=c.id WHERE c.user_id=%d ORDER BY a.created_at DESC", $user_id));
    ob_start(); ?>
    <div class="cv-checkout-wrapper"><h2 style="margin-bottom:20px">Meus Anuncios</h2>
    <?php if(empty($anuncios)): ?><p style="text-align:center;color:#666">Nenhum anuncio ainda.</p>
    <?php else: foreach($anuncios as $a): $cor=['PUBLICADO'=>'#10b981','AGUARDANDO_PAGAMENTO'=>'#f59e0b','CANCELADO'=>'#ef4444'][$a->status_anuncio]??'#666'; ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;margin-bottom:16px"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><code style="font-size:11px;background:#f3f4f6;padding:4px 8px;border-radius:4px"><?php echo esc_html($a->protocolo); ?></code><span style="background:<?php echo $cor; ?>;color:#fff;padding:3px 8px;border-radius:4px;font-size:11px;font-weight:bold"><?php echo esc_html($a->status_anuncio); ?></span></div><h3 style="margin:0 0 8px;font-size:16px"><?php echo esc_html($a->titulo); ?></h3><div style="font-size:13px;color:#666"><span>Plano: <strong><?php echo esc_html($a->plano); ?></strong></span> | <span>Valor: <strong>R$ <?php echo number_format($a->valor_total,2,',','.'); ?></strong></span> | <span>Data: <?php echo date('d/m/Y',strtotime($a->created_at)); ?></span></div></div>
    <?php endforeach; endif; ?></div>
    <?php return ob_get_clean();
});

/* =====================================================
   ADMIN PAINEL (SHORTCODE FRONTEND)
===================================================== */
add_shortcode('cv_admin_painel', function() {
    if (!current_user_can('manage_options')) return '<div class="cv-checkout-wrapper"><div class="cv-alert cv-alert-error">Acesso restrito a administradores.</div></div>';
    global $wpdb;
    $tab = sanitize_text_field($_GET['cv_tab'] ?? 'planos');
    $mensagem = '';

    // --- SALVAR PLANOS ---
    if (isset($_POST['cv_admin_salvar_planos']) && wp_verify_nonce($_POST['_cv_admin_nonce'], 'cv_admin_planos')) {
        $planos = [
            'plano_a'=>['nome'=>sanitize_text_field($_POST['a_nome']??'Essencial'),'duracao'=>sanitize_text_field($_POST['a_duracao']??'30 dias'),'preco'=>floatval($_POST['a_preco']??19.90),'valor'=>'R$ '.number_format(floatval($_POST['a_preco']??19.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['a_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['a_beneficios']??'')],
            'plano_b'=>['nome'=>sanitize_text_field($_POST['b_nome']??'Destaque'),'duracao'=>sanitize_text_field($_POST['b_duracao']??'60 dias'),'preco'=>floatval($_POST['b_preco']??49.90),'valor'=>'R$ '.number_format(floatval($_POST['b_preco']??49.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['b_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['b_beneficios']??'')],
            'plano_c'=>['nome'=>sanitize_text_field($_POST['c_nome']??'Premium'),'duracao'=>sanitize_text_field($_POST['c_duracao']??'90 dias'),'preco'=>floatval($_POST['c_preco']??89.90),'valor'=>'R$ '.number_format(floatval($_POST['c_preco']??89.90),2,',','.'),'descricao'=>sanitize_textarea_field($_POST['c_descricao']??''),'beneficios'=>sanitize_textarea_field($_POST['c_beneficios']??'')],
        ];
        update_option('cv_planos', $planos);
        $mensagem = '<div class="cv-admin-msg cv-admin-msg-success">Planos atualizados com sucesso!</div>';
        $tab = 'planos';
    }

    // --- SALVAR SELOS ---
    if (isset($_POST['cv_admin_salvar_selos']) && wp_verify_nonce($_POST['_cv_admin_nonce_selos'], 'cv_admin_selos')) {
        $selos = [];
        if (!empty($_POST['selo_id'])) {
            foreach ($_POST['selo_id'] as $i => $selo_id) {
                $selo_id = sanitize_key($selo_id);
                if (empty($selo_id)) continue;
                $selos[$selo_id] = [
                    'nome'=>sanitize_text_field($_POST['selo_nome'][$i]??''),
                    'duracao'=>sanitize_text_field($_POST['selo_duracao'][$i]??'30 dias'),
                    'preco'=>floatval($_POST['selo_preco'][$i]??0),
                    'tipo'=>sanitize_text_field($_POST['selo_tipo'][$i]??''),
                    'descricao'=>sanitize_textarea_field($_POST['selo_descricao'][$i]??''),
                    'beneficios'=>sanitize_textarea_field($_POST['selo_beneficios'][$i]??''),
                ];
            }
        }
        update_option('cv_selos', $selos);
        $mensagem = '<div class="cv-admin-msg cv-admin-msg-success">Selos atualizados com sucesso!</div>';
        $tab = 'selos';
    }

    // --- PUBLICAR ANÚNCIO MANUAL ---
    if (isset($_POST['cv_admin_publicar_manual']) && wp_verify_nonce($_POST['_cv_admin_nonce_pub'], 'cv_admin_publicar')) {
        $titulo_pub = sanitize_text_field($_POST['pub_titulo']??'');
        $descricao_pub = sanitize_textarea_field($_POST['pub_descricao']??'');
        $categoria_pub = sanitize_text_field($_POST['pub_categoria']??'');
        $plano_pub = sanitize_text_field($_POST['pub_plano']??'plano_a');
        $telefone_pub = sanitize_text_field($_POST['pub_telefone']??'');
        $link_pub = sanitize_url($_POST['pub_link']??'');
        $selos_pub = isset($_POST['pub_selos']) ? array_map('sanitize_text_field', (array)$_POST['pub_selos']) : [];

        if (!empty($titulo_pub)) {
            $protocolo_pub = cv_gerar_protocolo();
            $post_id = wp_insert_post(['post_type'=>'classificado','post_title'=>$titulo_pub,'post_content'=>$descricao_pub,'post_status'=>'publish','post_author'=>get_current_user_id()]);
            if ($post_id) {
                update_post_meta($post_id, 'plano', $plano_pub);
                update_post_meta($post_id, 'ramo', $categoria_pub);
                update_post_meta($post_id, 'telefone', $telefone_pub);
                update_post_meta($post_id, 'protocolo', $protocolo_pub);
                if (!empty($link_pub) && $plano_pub !== 'plano_a') update_post_meta($post_id, 'link_externo', $link_pub);
                foreach ($selos_pub as $sp) { if (in_array($sp, ['verificado','destaque_home','selo_premium','banner_patrocinado'])) update_post_meta($post_id, $sp, 'yes'); }
                if (!empty($_FILES['pub_imagem']['name']) && $plano_pub !== 'plano_a') {
                    require_once(ABSPATH.'wp-admin/includes/image.php');
                    require_once(ABSPATH.'wp-admin/includes/file.php');
                    require_once(ABSPATH.'wp-admin/includes/media.php');
                    $att = media_handle_upload('pub_imagem', $post_id);
                    if (!is_wp_error($att)) set_post_thumbnail($post_id, $att);
                }
                $wpdb->insert($wpdb->prefix.'cv_anuncios', [
                    'cliente_id'=>0,'post_id'=>$post_id,'protocolo'=>$protocolo_pub,'titulo'=>$titulo_pub,
                    'descricao'=>$descricao_pub,'categoria'=>$categoria_pub,'plano'=>$plano_pub,
                    'selos'=>!empty($selos_pub)?wp_json_encode($selos_pub):null,
                    'valor'=>0,'valor_selos'=>0,'valor_total'=>0,
                    'payment_method'=>'MANUAL','status_pagamento'=>'PAGO','status_anuncio'=>'PUBLICADO','created_at'=>current_time('mysql'),'paid_at'=>current_time('mysql'),
                ],['%d','%d','%s','%s','%s','%s','%s','%s','%f','%f','%f','%s','%s','%s','%s','%s']);
                $mensagem = '<div class="cv-admin-msg cv-admin-msg-success">Anuncio publicado! Protocolo: <strong>'.$protocolo_pub.'</strong></div>';
            }
        } else {
            $mensagem = '<div class="cv-admin-msg cv-admin-msg-error">Titulo obrigatorio.</div>';
        }
        $tab = 'publicar';
    }

    $planos = cv_get_planos(); $selos = cv_get_selos();
    $page_url = get_permalink();
    ob_start(); ?>
    <div class="cv-admin-wrapper">
    <div class="cv-admin-header">
        <img src="https://assinante.atitudenew.com/wp-content/uploads/2026/01/logo-atitudenew-portal-3D.png" alt="AtitudeNew" class="cv-admin-logo">
        <h1 class="cv-admin-title">Painel Administrativo</h1>
        <p class="cv-admin-subtitle">Gerencie planos, selos e publicacoes</p>
    </div>
    <?php echo $mensagem; ?>
    <div class="cv-admin-tabs">
        <a href="<?php echo esc_url(add_query_arg('cv_tab','planos',$page_url)); ?>" class="cv-admin-tab <?php echo $tab==='planos'?'active':''; ?>">Planos</a>
        <a href="<?php echo esc_url(add_query_arg('cv_tab','selos',$page_url)); ?>" class="cv-admin-tab <?php echo $tab==='selos'?'active':''; ?>">Selos</a>
        <a href="<?php echo esc_url(add_query_arg('cv_tab','publicar',$page_url)); ?>" class="cv-admin-tab <?php echo $tab==='publicar'?'active':''; ?>">Publicar Anuncio</a>
        <a href="<?php echo esc_url(add_query_arg('cv_tab','anuncios',$page_url)); ?>" class="cv-admin-tab <?php echo $tab==='anuncios'?'active':''; ?>">Todos Anuncios</a>
    </div>

    <?php if ($tab === 'planos'): ?>
    <div class="cv-admin-section">
        <h2 class="cv-admin-section-title">Gerenciar Planos</h2>
        <form method="post">
        <?php wp_nonce_field('cv_admin_planos', '_cv_admin_nonce'); ?>
        <?php
        $labels = ['a'=>'plano_a','b'=>'plano_b','c'=>'plano_c'];
        foreach ($labels as $prefix=>$plano_id):
            $p = $planos[$plano_id] ?? [];
        ?>
        <div class="cv-admin-card">
            <h3 class="cv-admin-card-title"><?php echo esc_html($p['nome']??ucfirst($plano_id)); ?></h3>
            <div class="cv-admin-form-grid">
                <div class="cv-admin-field"><label>Nome</label><input type="text" name="<?php echo $prefix; ?>_nome" value="<?php echo esc_attr($p['nome']??''); ?>" class="cv-admin-input"></div>
                <div class="cv-admin-field"><label>Duracao</label><input type="text" name="<?php echo $prefix; ?>_duracao" value="<?php echo esc_attr($p['duracao']??''); ?>" class="cv-admin-input" placeholder="30 dias"></div>
                <div class="cv-admin-field"><label>Preco (R$)</label><input type="number" step="0.01" name="<?php echo $prefix; ?>_preco" value="<?php echo esc_attr($p['preco']??0); ?>" class="cv-admin-input"></div>
            </div>
            <div class="cv-admin-field"><label>Descricao</label><textarea name="<?php echo $prefix; ?>_descricao" rows="2" class="cv-admin-input cv-admin-textarea"><?php echo esc_textarea($p['descricao']??''); ?></textarea></div>
            <div class="cv-admin-field"><label>Beneficios (um por linha)</label><textarea name="<?php echo $prefix; ?>_beneficios" rows="4" class="cv-admin-input cv-admin-textarea" placeholder="Beneficio 1&#10;Beneficio 2&#10;Beneficio 3"><?php echo esc_textarea($p['beneficios']??''); ?></textarea><small class="cv-admin-hint">Estes beneficios aparecem no checkout para o anunciante.</small></div>
        </div>
        <?php endforeach; ?>
        <button type="submit" name="cv_admin_salvar_planos" class="cv-admin-btn cv-admin-btn-primary">Salvar Planos</button>
        </form>
    </div>

    <?php elseif ($tab === 'selos'): ?>
    <div class="cv-admin-section">
        <h2 class="cv-admin-section-title">Gerenciar Selos / Adicionais</h2>
        <form method="post">
        <?php wp_nonce_field('cv_admin_selos', '_cv_admin_nonce_selos'); ?>
        <div id="cv-admin-selos-list">
        <?php foreach ($selos as $selo_id => $selo): ?>
        <div class="cv-admin-card cv-admin-selo-item">
            <div class="cv-admin-card-header"><h3 class="cv-admin-card-title"><?php echo esc_html($selo['nome']); ?></h3><button type="button" class="cv-admin-btn-remove" onclick="this.closest('.cv-admin-selo-item').remove()">Remover</button></div>
            <div class="cv-admin-form-grid">
                <div class="cv-admin-field"><label>ID</label><input type="text" name="selo_id[]" value="<?php echo esc_attr($selo_id); ?>" class="cv-admin-input" readonly></div>
                <div class="cv-admin-field"><label>Nome</label><input type="text" name="selo_nome[]" value="<?php echo esc_attr($selo['nome']); ?>" class="cv-admin-input"></div>
                <div class="cv-admin-field"><label>Duracao</label><input type="text" name="selo_duracao[]" value="<?php echo esc_attr($selo['duracao']); ?>" class="cv-admin-input"></div>
                <div class="cv-admin-field"><label>Preco (R$)</label><input type="number" step="0.01" name="selo_preco[]" value="<?php echo esc_attr($selo['preco']); ?>" class="cv-admin-input"></div>
                <div class="cv-admin-field"><label>Tipo</label><select name="selo_tipo[]" class="cv-admin-input"><option value="verificado" <?php selected($selo['tipo']??'','verificado'); ?>>Verificado</option><option value="destaque_home" <?php selected($selo['tipo']??'','destaque_home'); ?>>Destaque Home</option><option value="selo_premium" <?php selected($selo['tipo']??'','selo_premium'); ?>>Selo Premium</option><option value="banner_patrocinado" <?php selected($selo['tipo']??'','banner_patrocinado'); ?>>Banner Patrocinado</option></select></div>
            </div>
            <div class="cv-admin-field"><label>Descricao</label><textarea name="selo_descricao[]" rows="2" class="cv-admin-input cv-admin-textarea"><?php echo esc_textarea($selo['descricao']??''); ?></textarea></div>
            <div class="cv-admin-field"><label>Beneficios (um por linha)</label><textarea name="selo_beneficios[]" rows="3" class="cv-admin-input cv-admin-textarea"><?php echo esc_textarea($selo['beneficios']??''); ?></textarea></div>
        </div>
        <?php endforeach; ?>
        </div>
        <button type="button" class="cv-admin-btn cv-admin-btn-secondary" onclick="cvAdminAddSelo()">+ Novo Selo</button>
        <button type="submit" name="cv_admin_salvar_selos" class="cv-admin-btn cv-admin-btn-primary">Salvar Selos</button>
        </form>
    </div>

    <?php elseif ($tab === 'publicar'): ?>
    <div class="cv-admin-section">
        <h2 class="cv-admin-section-title">Publicar Anuncio (Manual - Admin)</h2>
        <p class="cv-admin-hint">Publicacao direta sem pagamento. Ilimitado para administradores.</p>
        <form method="post" enctype="multipart/form-data">
        <?php wp_nonce_field('cv_admin_publicar', '_cv_admin_nonce_pub'); ?>
        <div class="cv-admin-card">
            <div class="cv-admin-form-grid">
                <div class="cv-admin-field cv-admin-field-full"><label>Titulo *</label><input type="text" name="pub_titulo" class="cv-admin-input" required></div>
                <div class="cv-admin-field cv-admin-field-full"><label>Descricao</label><textarea name="pub_descricao" rows="4" class="cv-admin-input cv-admin-textarea"></textarea></div>
                <div class="cv-admin-field"><label>Categoria</label><select name="pub_categoria" class="cv-admin-input"><?php foreach(cv_ramos() as $r): ?><option value="<?php echo esc_attr($r); ?>"><?php echo esc_html($r); ?></option><?php endforeach; ?></select></div>
                <div class="cv-admin-field"><label>Plano</label><select name="pub_plano" class="cv-admin-input"><?php foreach($planos as $pid=>$pd): ?><option value="<?php echo esc_attr($pid); ?>"><?php echo esc_html($pd['nome']); ?> - R$ <?php echo number_format($pd['preco'],2,',','.'); ?></option><?php endforeach; ?></select></div>
                <div class="cv-admin-field"><label>Telefone</label><input type="text" name="pub_telefone" class="cv-admin-input" placeholder="(00) 00000-0000"></div>
                <div class="cv-admin-field"><label>Link Externo</label><input type="url" name="pub_link" class="cv-admin-input" placeholder="https://"></div>
                <div class="cv-admin-field cv-admin-field-full"><label>Imagem</label><input type="file" name="pub_imagem" class="cv-admin-input" accept="image/*"></div>
                <div class="cv-admin-field cv-admin-field-full"><label>Selos</label><div class="cv-admin-checkboxes"><?php foreach($selos as $sid=>$sd): ?><label class="cv-admin-checkbox-label"><input type="checkbox" name="pub_selos[]" value="<?php echo esc_attr($sd['tipo']); ?>"> <?php echo esc_html($sd['nome']); ?></label><?php endforeach; ?></div></div>
            </div>
        </div>
        <button type="submit" name="cv_admin_publicar_manual" class="cv-admin-btn cv-admin-btn-primary">Publicar Anuncio</button>
        </form>
    </div>

    <?php elseif ($tab === 'anuncios'): ?>
    <div class="cv-admin-section">
        <h2 class="cv-admin-section-title">Todos os Anuncios</h2>
        <?php
        $anuncios_all = $wpdb->get_results("SELECT a.*, c.nome as cliente_nome FROM {$wpdb->prefix}cv_anuncios a LEFT JOIN {$wpdb->prefix}cv_clientes c ON a.cliente_id=c.id ORDER BY a.created_at DESC LIMIT 100");
        ?>
        <?php if (empty($anuncios_all)): ?>
        <p style="text-align:center;color:#666;padding:40px">Nenhum anuncio cadastrado.</p>
        <?php else: ?>
        <div class="cv-admin-table-wrap">
        <table class="cv-admin-table">
        <thead><tr><th>Protocolo</th><th>Titulo</th><th>Cliente</th><th>Plano</th><th>Valor</th><th>Pagamento</th><th>Status</th><th>Data</th></tr></thead>
        <tbody>
        <?php foreach ($anuncios_all as $a):
            $cor = ['PAGO'=>'#10b981','PENDENTE'=>'#f59e0b','CANCELADO'=>'#ef4444'][$a->status_pagamento] ?? '#666';
        ?>
        <tr>
            <td><code class="cv-admin-code"><?php echo esc_html($a->protocolo); ?></code></td>
            <td><?php echo esc_html(mb_strimwidth($a->titulo,0,30,'...')); ?></td>
            <td><?php echo esc_html($a->cliente_nome?:($a->payment_method==='MANUAL'?'Admin':'-')); ?></td>
            <td><?php echo esc_html($planos[$a->plano]['nome']??$a->plano); ?></td>
            <td>R$ <?php echo number_format($a->valor_total,2,',','.'); ?></td>
            <td><?php echo esc_html($a->payment_method?:'-'); ?></td>
            <td><span class="cv-admin-status" style="background:<?php echo $cor; ?>"><?php echo esc_html($a->status_pagamento); ?></span></td>
            <td><?php echo date('d/m/Y', strtotime($a->created_at)); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    </div>

    <script>
    function cvAdminAddSelo(){var id='selo_'+Date.now();var h='<div class="cv-admin-card cv-admin-selo-item"><div class="cv-admin-card-header"><h3 class="cv-admin-card-title">Novo Selo</h3><button type="button" class="cv-admin-btn-remove" onclick="this.closest(\'.cv-admin-selo-item\').remove()">Remover</button></div><div class="cv-admin-form-grid"><div class="cv-admin-field"><label>ID</label><input type="text" name="selo_id[]" value="'+id+'" class="cv-admin-input"></div><div class="cv-admin-field"><label>Nome</label><input type="text" name="selo_nome[]" class="cv-admin-input"></div><div class="cv-admin-field"><label>Duracao</label><input type="text" name="selo_duracao[]" value="30 dias" class="cv-admin-input"></div><div class="cv-admin-field"><label>Preco (R$)</label><input type="number" step="0.01" name="selo_preco[]" value="0" class="cv-admin-input"></div><div class="cv-admin-field"><label>Tipo</label><select name="selo_tipo[]" class="cv-admin-input"><option value="verificado">Verificado</option><option value="destaque_home">Destaque Home</option><option value="selo_premium">Selo Premium</option><option value="banner_patrocinado">Banner Patrocinado</option></select></div></div><div class="cv-admin-field"><label>Descricao</label><textarea name="selo_descricao[]" rows="2" class="cv-admin-input cv-admin-textarea"></textarea></div><div class="cv-admin-field"><label>Beneficios (um por linha)</label><textarea name="selo_beneficios[]" rows="3" class="cv-admin-input cv-admin-textarea"></textarea></div></div>';document.getElementById('cv-admin-selos-list').insertAdjacentHTML('beforeend',h);}
    </script>
    <?php return ob_get_clean();
});

/* =====================================================
   VITRINE
===================================================== */
add_shortcode('classificados_vitrine', function() {
    $planos = cv_get_planos(); $ramo_filtro = sanitize_text_field($_GET['ramo']??'');
    $meta_query = [['key'=>'aguardando_pagamento','compare'=>'NOT EXISTS']];
    if(!empty($ramo_filtro)) $meta_query[]=['key'=>'ramo','value'=>$ramo_filtro];
    $query = new WP_Query(['post_type'=>'classificado','post_status'=>'publish','posts_per_page'=>-1,'meta_query'=>$meta_query]);
    $posts = $query->posts;
    $premium_ads=$destaque_ads=$essencial_ads=[];
    foreach($posts as $p){$pl=get_post_meta($p->ID,'plano',true)?:'plano_a';if($pl==='plano_c')$premium_ads[]=$p;elseif($pl==='plano_b')$destaque_ads[]=$p;else $essencial_ads[]=$p;}
    $sort_fn=function($a,$b){$as=(get_post_meta($a->ID,'destaque_home',true)==='yes'||get_post_meta($a->ID,'selo_premium',true)==='yes')?1:0;$bs=(get_post_meta($b->ID,'destaque_home',true)==='yes'||get_post_meta($b->ID,'selo_premium',true)==='yes')?1:0;if($as!==$bs)return $bs-$as;return strtotime($b->post_date)-strtotime($a->post_date);};
    usort($premium_ads,$sort_fn);usort($destaque_ads,$sort_fn);usort($essencial_ads,$sort_fn);
    ob_start(); ?>
    <div class="cv-container">
    <div class="cv-vitrine-header"><h1 class="cv-vitrine-title">Classificados</h1><p class="cv-vitrine-subtitle">Encontre os melhores servicos e produtos</p></div>
    <div class="cv-filters"><select id="cv_filter_ramo" class="cv-input" onchange="window.location.href=this.value?'?ramo='+encodeURIComponent(this.value):window.location.pathname" style="max-width:300px"><option value="">Todas as categorias</option><?php foreach(cv_ramos() as $r): ?><option value="<?php echo esc_attr($r); ?>" <?php selected($ramo_filtro,$r); ?>><?php echo cv_icone_ramo($r).' '.esc_html($r); ?></option><?php endforeach; ?></select></div>
    <div class="cv-desktop-view">
    <?php if(!empty($premium_ads)): ?><div class="cv-section-divider"><span class="cv-section-divider-title">Premium</span><span class="cv-section-divider-line"></span></div><div class="cv-grid-4col"><?php foreach($premium_ads as $ad) echo cv_render_card($ad,$planos,'premium'); ?></div><?php endif; ?>
    <?php if(!empty($destaque_ads)): ?><div class="cv-section-divider"><span class="cv-section-divider-title">Destaque</span><span class="cv-section-divider-line"></span></div><div class="cv-grid-4col"><?php foreach($destaque_ads as $ad) echo cv_render_card($ad,$planos,'destaque'); ?></div><?php endif; ?>
    <?php if(!empty($essencial_ads)): ?><div class="cv-section-divider"><span class="cv-section-divider-title">Essencial</span><span class="cv-section-divider-line"></span></div><div class="cv-grid-4col"><?php foreach($essencial_ads as $ad) echo cv_render_card($ad,$planos,'essencial'); ?></div><?php endif; ?>
    </div>
    <div class="cv-mobile-view"><div class="cv-grid"><?php $max=max(count($premium_ads),count($essencial_ads),count($destaque_ads));for($i=0;$i<$max;$i++){if(isset($premium_ads[$i]))echo cv_render_card($premium_ads[$i],$planos,'premium');if(isset($essencial_ads[$i]))echo cv_render_card($essencial_ads[$i],$planos,'essencial');if(isset($destaque_ads[$i]))echo cv_render_card($destaque_ads[$i],$planos,'destaque');} ?></div></div>
    </div>
    <?php return ob_get_clean();
});

/* =====================================================
   RENDER CARD
===================================================== */
function cv_render_card($post_obj, $planos, $badge_class) {
    $ad_id=$post_obj->ID; $ad_plano=get_post_meta($ad_id,'plano',true)?:'plano_a';
    $plano_nome=$planos[$ad_plano]['nome']??'Essencial'; $ramo=get_post_meta($ad_id,'ramo',true);
    $telefone=get_post_meta($ad_id,'telefone',true); $link_externo=get_post_meta($ad_id,'link_externo',true);
    $gallery_ids=get_post_meta($ad_id,'_cv_gallery_ids',true)?:[];
    $is_clickable=!empty($link_externo)&&$ad_plano!=='plano_a';
    ob_start(); ?>
    <div class="cv-card<?php echo $is_clickable?' clickable':''; ?><?php echo $ad_plano==='plano_a'?' cv-card-essencial':''; ?>" <?php if($is_clickable) echo 'onclick="if(!event.target.closest(\'.cv-gallery-slider,.cv-gallery-nav\'))window.open(\''.esc_url($link_externo).'\',\'_blank\')"'; ?>>
    <?php if($ad_plano==='plano_c'&&!empty($gallery_ids)): ?><div class="cv-gallery-slider" id="slider-<?php echo $ad_id; ?>" data-post-id="<?php echo $ad_id; ?>"><?php foreach($gallery_ids as $idx=>$img_id): ?><img src="<?php echo esc_url(wp_get_attachment_url($img_id)); ?>" class="cv-gallery-img<?php echo $idx===0?' active':''; ?>"><?php endforeach; ?><?php if(count($gallery_ids)>1): ?><button class="cv-gallery-arrow left" onclick="event.stopPropagation();cvGalleryPrev(<?php echo $ad_id; ?>)">&#10094;</button><button class="cv-gallery-arrow right" onclick="event.stopPropagation();cvGalleryNext(<?php echo $ad_id; ?>)">&#10095;</button><?php endif; ?></div>
    <?php elseif(has_post_thumbnail($ad_id)&&$ad_plano!=='plano_a'): echo get_the_post_thumbnail($ad_id,'medium',['class'=>'cv-card-image']);
    elseif($ad_plano!=='plano_a'): ?><div class="cv-card-image" style="display:flex;align-items:center;justify-content:center;font-size:64px"><?php echo cv_icone_ramo($ramo); ?></div><?php endif; ?>
    <div class="cv-card-body<?php echo $ad_plano==='plano_a'?' cv-card-body-essencial':''; ?>">
    <?php if($ad_plano==='plano_a'): ?><div class="cv-card-essencial-header"><span class="cv-card-essencial-icon"><?php echo cv_icone_ramo($ramo); ?></span><span class="cv-card-plan-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html(strtoupper($plano_nome)); ?></span></div>
    <?php else: ?><span class="cv-card-plan-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html(strtoupper($plano_nome)); ?></span><?php endif; ?>
    <h3 class="cv-card-title"><?php echo esc_html($post_obj->post_title); ?></h3>
    <?php echo cv_render_beneficios_badges($ad_id); ?>
    <p class="cv-card-description"><?php echo wp_trim_words($post_obj->post_content,15); ?></p>
    <div class="cv-card-meta"><span><?php echo esc_html($telefone); ?></span><span><?php echo esc_html($ramo); ?></span></div></div></div>
    <?php return ob_get_clean();
}

function cv_render_beneficios_badges($post_id) {
    $b=[];
    if(get_post_meta($post_id,'verificado',true)==='yes') $b[]='<span class="cv-badge-flag verified">Verificado</span>';
    if(get_post_meta($post_id,'destaque_home',true)==='yes') $b[]='<span class="cv-badge-flag destaque">Destaque</span>';
    if(get_post_meta($post_id,'selo_premium',true)==='yes') $b[]='<span class="cv-badge-flag selo">Premium</span>';
    return !empty($b)?'<div class="cv-badges-inline">'.implode('',$b).'</div>':'';
}

/* =====================================================
   AJAX: CRIAR PAGAMENTO
===================================================== */
add_action('wp_ajax_cv_criar_pagamento', 'cv_ajax_criar_pagamento');
add_action('wp_ajax_nopriv_cv_criar_pagamento', 'cv_ajax_criar_pagamento');

function cv_ajax_criar_pagamento() {
    check_ajax_referer('cv_checkout_nonce', 'nonce');
    $nome=sanitize_text_field($_POST['nome']??''); $cpf=sanitize_text_field($_POST['cpf']??'');
    $email=sanitize_email($_POST['email']??''); $telefone=sanitize_text_field($_POST['telefone']??'');
    $cep=sanitize_text_field($_POST['cep']??''); $cidade=sanitize_text_field($_POST['cidade']??''); $estado=sanitize_text_field($_POST['estado']??'');

    $cpf_limpo=preg_replace('/\D/','',$cpf);
    if(strlen($cpf_limpo)!==11||!cv_validar_cpf($cpf_limpo)) wp_send_json_error(['message'=>'CPF invalido.']);
    if(!is_email($email)) wp_send_json_error(['message'=>'E-mail invalido.']);
    if(strlen(preg_replace('/\D/','',$telefone))<10) wp_send_json_error(['message'=>'Telefone invalido.']);
    if(empty($nome)) wp_send_json_error(['message'=>'Nome obrigatorio.']);

    $titulo=sanitize_text_field($_POST['titulo']??''); $descricao=sanitize_textarea_field($_POST['descricao']??'');
    $categoria=sanitize_text_field($_POST['categoria']??''); $plano_id=sanitize_text_field($_POST['plano']??'');
    $selos_ids=isset($_POST['selos'])?array_map('sanitize_text_field',(array)$_POST['selos']):[];
    $metodo=sanitize_text_field($_POST['metodo_pagamento']??'pix');

    if(empty($titulo)) wp_send_json_error(['message'=>'Titulo obrigatorio.']);
    $planos=cv_get_planos();
    if(!isset($planos[$plano_id])) wp_send_json_error(['message'=>'Plano invalido.']);

    $plano_data=$planos[$plano_id]; $valor_plano=floatval($plano_data['preco']);
    $all_selos=cv_get_selos(); $selos_sel=[]; $valor_selos=0;
    foreach($selos_ids as $sid){if(isset($all_selos[$sid])){$selos_sel[]=['id'=>$sid,'nome'=>$all_selos[$sid]['nome'],'preco'=>floatval($all_selos[$sid]['preco']),'tipo'=>$all_selos[$sid]['tipo']];$valor_selos+=floatval($all_selos[$sid]['preco']);}}
    $valor_total=$valor_plano+$valor_selos;

    $cliente_id=cv_salvar_cliente(['nome'=>$nome,'cpf'=>$cpf_limpo,'email'=>$email,'telefone'=>$telefone,'cep'=>$cep,'cidade'=>$cidade,'estado'=>$estado]);
    if(!$cliente_id) wp_send_json_error(['message'=>'Erro ao salvar cliente.']);

    $protocolo=cv_gerar_protocolo();
    $post_id=wp_insert_post(['post_type'=>'classificado','post_title'=>$titulo,'post_content'=>$descricao,'post_status'=>'draft','post_author'=>get_current_user_id()?:1]);
    if($post_id){
        update_post_meta($post_id,'plano',$plano_id); update_post_meta($post_id,'ramo',$categoria);
        update_post_meta($post_id,'telefone',$telefone); update_post_meta($post_id,'protocolo',$protocolo);
        update_post_meta($post_id,'aguardando_pagamento','sim');
        if($plano_id!=='plano_a'){$link=sanitize_url($_POST['link_externo']??'');if($link)update_post_meta($post_id,'link_externo',$link);}
        if($plano_id!=='plano_a'&&!empty($_FILES['imagem']['name'])){
            require_once(ABSPATH.'wp-admin/includes/image.php');require_once(ABSPATH.'wp-admin/includes/file.php');require_once(ABSPATH.'wp-admin/includes/media.php');
            $att=media_handle_upload('imagem',$post_id);if(!is_wp_error($att))set_post_thumbnail($post_id,$att);
        }
    }

    global $wpdb;
    $wpdb->insert($wpdb->prefix.'cv_anuncios', [
        'cliente_id'=>$cliente_id,'post_id'=>$post_id?:null,'protocolo'=>$protocolo,'titulo'=>$titulo,
        'descricao'=>$descricao,'categoria'=>$categoria,'plano'=>$plano_id,
        'selos'=>!empty($selos_sel)?wp_json_encode(array_column($selos_sel,'id')):null,
        'valor'=>$valor_plano,'valor_selos'=>$valor_selos,'valor_total'=>$valor_total,
        'payment_method'=>$metodo,'status_pagamento'=>'PENDENTE','status_anuncio'=>'AGUARDANDO_PAGAMENTO','created_at'=>current_time('mysql'),
    ],['%d','%d','%s','%s','%s','%s','%s','%s','%f','%f','%f','%s','%s','%s','%s']);

    $resultado=cv_gateway_criar_pagamento([
        'protocolo'=>$protocolo,'cliente'=>['nome'=>$nome,'cpf'=>$cpf,'email'=>$email,'telefone'=>$telefone],
        'plano_id'=>$plano_id,'plano_nome'=>$plano_data['nome'],'valor_plano'=>$valor_plano,
        'selos'=>$selos_sel,'valor_total'=>$valor_total,'metodo_pagamento'=>$metodo,
        'card_encrypted'=>sanitize_text_field($_POST['card_encrypted']??''),
    ]);

    if(!$resultado['success']){
        cv_registrar_log($protocolo,'pagamento_falha','erro',$resultado,[],'FALHA');
        wp_send_json_error(['message'=>$resultado['error']??'Erro ao processar.','protocolo'=>$protocolo]);
    }

    $wpdb->update($wpdb->prefix.'cv_anuncios',['pagbank_order_id'=>$resultado['order_id']],['protocolo'=>$protocolo]);
    cv_registrar_log($protocolo,'pagamento_criado','sucesso',$resultado,'','CRIADO');

    $resp=['protocolo'=>$protocolo,'order_id'=>$resultado['order_id'],'metodo'=>$metodo];
    if($metodo==='pix'&&!empty($resultado['data']['qr_codes'])){$qr=$resultado['data']['qr_codes'][0];$resp['pix']=['qr_code'=>$qr['text']??'','qr_code_url'=>$qr['links'][0]['href']??'','expiration'=>$qr['expiration_date']??''];}
    if($metodo==='cartao'&&!empty($resultado['data']['charges'])){$ch=$resultado['data']['charges'][0];if(in_array($ch['status'],['PAID','AUTHORIZED'])){cv_ativar_anuncio($protocolo,['charge_id'=>$ch['id']??'','transaction_id'=>$ch['payment_response']['reference']??'','payment_method'=>'CREDIT_CARD']);$resp['pago']=true;}}
    $config=cv_get_pagbank_config();$resp['url_sucesso']=$config['url_sucesso']?$config['url_sucesso'].'?protocolo='.$protocolo:'';
    wp_send_json_success($resp);
}

/* =====================================================
   AJAX: CONSULTAR STATUS
===================================================== */
add_action('wp_ajax_cv_consultar_status_pagamento', 'cv_ajax_consultar_status');
add_action('wp_ajax_nopriv_cv_consultar_status_pagamento', 'cv_ajax_consultar_status');
function cv_ajax_consultar_status() {
    $protocolo=sanitize_text_field($_POST['protocolo']??$_GET['protocolo']??'');
    if(empty($protocolo)) wp_send_json_error(['message'=>'Protocolo nao informado.']);
    $anuncio=cv_buscar_anuncio_por_protocolo($protocolo);
    if(!$anuncio) wp_send_json_error(['message'=>'Nao encontrado.']);
    if($anuncio->status_pagamento==='PAGO') wp_send_json_success(['status'=>'PAGO','protocolo'=>$protocolo]);
    if(!empty($anuncio->pagbank_order_id)){$r=cv_verificar_pagamento_pagbank($anuncio->pagbank_order_id);if($r['confirmado']){cv_ativar_anuncio($protocolo,$r);wp_send_json_success(['status'=>'PAGO','protocolo'=>$protocolo]);}}
    wp_send_json_success(['status'=>'PENDENTE','protocolo'=>$protocolo]);
}

/* =====================================================
   VALIDAÇÃO CPF
===================================================== */
function cv_validar_cpf($cpf) {
    $cpf=preg_replace('/\D/','',$cpf);
    if(strlen($cpf)!==11||preg_match('/^(\d)\1{10}$/',$cpf)) return false;
    for($t=9;$t<11;$t++){$d=0;for($c=0;$c<$t;$c++)$d+=$cpf[$c]*(($t+1)-$c);$d=((10*$d)%11)%10;if($cpf[$c]!=$d)return false;}
    return true;
}

/* =====================================================
   ESTILOS
===================================================== */
add_action('wp_footer', function() { ?>
<style>
:root{--cv-primary:#2563eb;--cv-primary-dark:#1e40af;--cv-success:#10b981;--cv-danger:#ef4444;--cv-warning:#f59e0b;--cv-gray-50:#f9fafb;--cv-gray-100:#f3f4f6;--cv-gray-200:#e5e7eb;--cv-gray-300:#d1d5db;--cv-gray-700:#374151;--cv-gray-900:#111827;--cv-radius:12px;--cv-shadow:0 4px 6px -1px rgb(0 0 0/.1);--cv-shadow-lg:0 10px 15px -3px rgb(0 0 0/.1);}
.cv-container{max-width:1200px;margin:0 auto;padding:20px}.cv-vitrine-header{margin-bottom:30px;background:linear-gradient(135deg,var(--cv-primary),var(--cv-primary-dark));padding:40px;border-radius:var(--cv-radius);color:white;text-align:center}.cv-vitrine-title{font-size:32px;font-weight:700;margin:0 0 10px}.cv-vitrine-subtitle{font-size:16px;opacity:.9;margin:0}
.cv-filters{background:white;padding:20px;border-radius:var(--cv-radius);box-shadow:var(--cv-shadow);margin-bottom:30px}.cv-grid-4col{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;margin-bottom:20px}.cv-grid{display:grid;grid-template-columns:1fr;gap:20px}
.cv-section-divider{margin:30px 0 20px;display:flex;align-items:center;gap:15px}.cv-section-divider-title{font-size:18px;font-weight:700;color:var(--cv-gray-900);white-space:nowrap}.cv-section-divider-line{flex:1;height:2px;background:var(--cv-gray-200)}
.cv-desktop-view{display:block}.cv-mobile-view{display:none}
.cv-card{background:white;border-radius:var(--cv-radius);overflow:hidden;box-shadow:var(--cv-shadow);transition:all .3s;position:relative}.cv-card.clickable{cursor:pointer}.cv-card.clickable:hover{transform:translateY(-5px) scale(1.02);box-shadow:var(--cv-shadow-lg)}.cv-card.cv-card-essencial:hover{transform:none}
.cv-card-image{width:100%;height:180px;object-fit:cover}.cv-card-body{padding:16px}.cv-card-body-essencial{padding:12px 16px}.cv-card-essencial-header{display:flex;align-items:center;gap:8px;margin-bottom:8px}.cv-card-essencial-icon{font-size:24px}
.cv-card-plan-badge{display:inline-block;padding:4px 10px;border-radius:6px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px}.cv-card-plan-badge.essencial{background:#fbbf24;color:#78350f}.cv-card-plan-badge.destaque{background:#C0C0C0;color:#333}.cv-card-plan-badge.premium{background:#FFD700;color:#333}
.cv-card-title{font-size:16px;font-weight:600;margin:0 0 8px;color:var(--cv-gray-900)}.cv-card-description{font-size:13px;color:var(--cv-gray-700);margin:8px 0;line-height:1.4}.cv-card-meta{display:flex;justify-content:space-between;font-size:12px;color:var(--cv-gray-700);margin-top:10px}
.cv-badges-inline{display:flex;gap:4px;flex-wrap:wrap;margin:6px 0}.cv-badge-flag{display:inline-block;padding:2px 8px;border-radius:4px;font-size:10px;font-weight:600}.cv-badge-flag.verified{background:#dcfce7;color:#166534}.cv-badge-flag.destaque{background:#fef3c7;color:#92400e}.cv-badge-flag.selo{background:#f3e8ff;color:#6b21a8}
.cv-gallery-slider{position:relative;width:100%;height:180px;overflow:hidden}.cv-gallery-img{position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .5s}.cv-gallery-img.active{opacity:1}.cv-gallery-arrow{position:absolute;top:50%;transform:translateY(-50%);background:rgba(0,0,0,.5);color:white;border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;font-size:14px;z-index:2}.cv-gallery-arrow.left{left:8px}.cv-gallery-arrow.right{right:8px}
.cv-checkout-wrapper{max-width:800px;margin:0 auto;padding:20px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif}.cv-checkout-header{text-align:center;margin-bottom:40px}.cv-checkout-logo{max-width:90px;height:auto;margin-bottom:12px}.cv-checkout-title{font-size:24px;font-weight:700;color:var(--cv-gray-900);margin:0 0 8px}.cv-checkout-subtitle{font-size:15px;color:var(--cv-gray-700);margin:0}
.cv-checkout-steps{display:flex;align-items:center;justify-content:center;margin-bottom:40px}.cv-step{display:flex;flex-direction:column;align-items:center;gap:6px;opacity:.4;transition:all .3s}.cv-step.active{opacity:1}.cv-step.completed{opacity:.7}.cv-step-number{width:36px;height:36px;border-radius:50%;background:var(--cv-gray-200);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;transition:all .3s}.cv-step.active .cv-step-number{background:var(--cv-primary);color:white}.cv-step.completed .cv-step-number{background:var(--cv-success);color:white}.cv-step-label{font-size:11px;font-weight:600;text-transform:uppercase}.cv-step-line{width:40px;height:2px;background:var(--cv-gray-200);margin:0 8px;margin-bottom:20px}
.cv-checkout-section{display:none;animation:cvFadeIn .3s ease}.cv-section-active{display:block!important}@keyframes cvFadeIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}.cv-section-title{font-size:20px;font-weight:700;margin:0 0 24px;padding-bottom:12px;border-bottom:2px solid var(--cv-gray-100)}
.cv-form-row{margin-bottom:16px}.cv-row-2{display:grid;grid-template-columns:1fr 1fr;gap:16px}.cv-row-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px}.cv-form-group.cv-full{grid-column:1/-1}.cv-label{display:block;font-size:13px;font-weight:600;color:var(--cv-gray-700);margin-bottom:6px}.cv-required{color:var(--cv-danger)}
.cv-input{width:100%;padding:12px 16px;border:2px solid var(--cv-gray-200);border-radius:8px;font-size:14px;transition:all .2s;background:white;box-sizing:border-box}.cv-input:focus{outline:none;border-color:var(--cv-primary);box-shadow:0 0 0 3px rgba(37,99,235,.1)}.cv-input.cv-input-error{border-color:var(--cv-danger)}.cv-textarea{min-height:100px;resize:vertical;font-family:inherit}.cv-input-file{padding:10px}.cv-field-error{display:block;font-size:12px;color:var(--cv-danger);margin-top:4px;min-height:16px}.cv-field-hint{display:block;font-size:12px;color:var(--cv-gray-700);margin-top:4px}
.cv-form-actions{display:flex;justify-content:space-between;margin-top:30px;gap:12px}.cv-form-actions-final{flex-direction:column;align-items:stretch}
.cv-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;border-radius:8px;font-size:15px;font-weight:600;border:none;cursor:pointer;transition:all .2s;text-decoration:none}.cv-btn-primary{background:var(--cv-primary);color:white}.cv-btn-primary:hover{background:var(--cv-primary-dark)}.cv-btn-success{background:var(--cv-success);color:white}.cv-btn-success:hover{background:#059669}.cv-btn-outline{background:transparent;color:var(--cv-gray-700);border:2px solid var(--cv-gray-200)}.cv-btn-outline:hover{border-color:var(--cv-gray-300);background:var(--cv-gray-50)}.cv-btn-large{padding:18px 32px;font-size:18px;border-radius:12px}.cv-btn:disabled{opacity:.5;cursor:not-allowed}
.cv-planos-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:30px}.cv-plano-card{cursor:pointer;display:block}.cv-plano-radio{display:none}.cv-plano-card-inner{padding:24px;border:2px solid var(--cv-gray-200);border-radius:12px;text-align:center;transition:all .2s;position:relative}.cv-plano-radio:checked+.cv-plano-card-inner{border-color:var(--cv-primary);background:rgba(37,99,235,.03);box-shadow:0 0 0 3px rgba(37,99,235,.1)}.cv-plano-badge{position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:var(--cv-primary);color:white;padding:4px 12px;border-radius:12px;font-size:11px;font-weight:700}.cv-plano-nome{font-size:18px;font-weight:700;margin:0 0 12px}.cv-preco-cifrao{font-size:14px;color:var(--cv-gray-700)}.cv-preco-valor{font-size:32px;font-weight:800;color:var(--cv-primary)}.cv-plano-duracao{font-size:13px;color:var(--cv-gray-700);margin-bottom:12px}.cv-plano-beneficios{list-style:none;padding:0;margin:12px 0 0;text-align:left}.cv-plano-beneficios li{padding:4px 0;font-size:13px;color:var(--cv-gray-700)}.cv-plano-beneficios li::before{content:'✓ ';color:var(--cv-success);font-weight:bold}.cv-plano-restricoes li::before{content:'✗ ';color:var(--cv-danger)}.cv-restricao{color:var(--cv-danger)!important}
.cv-selos-section{margin-top:30px;padding-top:30px;border-top:2px solid var(--cv-gray-100)}.cv-selos-title{font-size:18px;font-weight:700;margin:0 0 6px}.cv-selos-subtitle{font-size:14px;color:var(--cv-gray-700);margin:0 0 16px}.cv-selos-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.cv-selo-card{cursor:pointer;display:block}.cv-selo-check{display:none}.cv-selo-card-inner{padding:16px;border:2px solid var(--cv-gray-200);border-radius:10px;transition:all .2s}.cv-selo-check:checked+.cv-selo-card-inner{border-color:var(--cv-success);background:rgba(16,185,129,.03)}.cv-selo-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px}.cv-selo-nome{font-weight:700;font-size:14px}.cv-selo-preco{font-weight:700;color:var(--cv-primary);font-size:14px}.cv-selo-duracao{font-size:12px;color:var(--cv-gray-700)}.cv-selo-beneficios{list-style:none;padding:0;margin:8px 0 0}.cv-selo-beneficios li{font-size:11px;color:var(--cv-gray-700);padding:2px 0}.cv-selo-beneficios li::before{content:'+ ';color:var(--cv-success)}
.cv-resumo-box{background:var(--cv-gray-50);border:1px solid var(--cv-gray-200);border-radius:12px;padding:24px;margin-bottom:24px}.cv-resumo-item{display:flex;justify-content:space-between;align-items:center;padding:10px 0}.cv-resumo-divider{height:1px;background:var(--cv-gray-200);margin:8px 0}.cv-resumo-total{font-size:18px}.cv-resumo-total strong{color:var(--cv-primary);font-size:24px}
.cv-pagamento-metodos{margin-bottom:24px}.cv-pagamento-metodos h3{font-size:16px;margin:0 0 12px}.cv-metodo-card{display:block;cursor:pointer;margin-bottom:10px}.cv-metodo-card input{display:none}.cv-metodo-inner{display:flex;align-items:center;gap:12px;padding:16px;border:2px solid var(--cv-gray-200);border-radius:10px;transition:all .2s}.cv-metodo-card input:checked+.cv-metodo-inner{border-color:var(--cv-primary);background:rgba(37,99,235,.03)}.cv-metodo-icon{font-size:24px}.cv-metodo-nome{font-weight:700;font-size:14px}.cv-metodo-desc{font-size:12px;color:var(--cv-gray-700);margin-left:auto}
.cv-modal-overlay{position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.6);z-index:99999;display:flex;align-items:center;justify-content:center;padding:20px}.cv-modal-content{background:white;border-radius:16px;padding:40px;max-width:450px;width:100%;text-align:center}.cv-processing-spinner{width:50px;height:50px;border:4px solid var(--cv-gray-200);border-top-color:var(--cv-primary);border-radius:50%;animation:cvSpin 1s linear infinite;margin:0 auto 20px}@keyframes cvSpin{to{transform:rotate(360deg)}}.cv-pix-qrcode{margin:20px auto;max-width:200px}.cv-pix-qrcode img{width:100%;height:auto}.cv-pix-copy{display:flex;gap:8px;margin:16px 0}.cv-pix-copy input{flex:1}.cv-pix-info{font-size:13px;color:var(--cv-gray-700);margin:12px 0}.cv-pix-status{display:flex;align-items:center;justify-content:center;gap:8px;margin-top:12px}
.cv-success-content{text-align:center;padding:60px 20px}.cv-success-icon{width:80px;height:80px;background:var(--cv-success);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:40px;color:white}.cv-success-protocolo{background:var(--cv-gray-50);padding:16px;border-radius:8px;margin:20px 0;display:inline-block}
.cv-alert{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:14px}.cv-alert-success{background:#dcfce7;color:#166534;border:1px solid #86efac}.cv-alert-error{background:#fef2f2;color:#991b1b;border:1px solid #fca5a5}
@media(max-width:768px){.cv-desktop-view{display:none}.cv-mobile-view{display:block}.cv-grid-4col{grid-template-columns:repeat(2,1fr)}.cv-planos-grid{grid-template-columns:1fr}.cv-row-2,.cv-row-3{grid-template-columns:1fr}.cv-checkout-steps{transform:scale(.85)}.cv-form-actions{flex-direction:column}.cv-btn-large{font-size:16px;padding:16px 24px}}
@media(max-width:480px){.cv-grid-4col{grid-template-columns:1fr}}
.cv-admin-wrapper{max-width:900px;margin:0 auto;padding:20px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif}
.cv-admin-header{text-align:center;margin-bottom:30px;padding:30px;background:linear-gradient(135deg,#1e293b,#334155);border-radius:16px;color:white}
.cv-admin-logo{max-width:80px;height:auto;margin-bottom:10px}
.cv-admin-title{font-size:22px;font-weight:700;margin:0 0 6px}
.cv-admin-subtitle{font-size:14px;opacity:.8;margin:0}
.cv-admin-tabs{display:flex;gap:4px;margin-bottom:24px;background:#f1f5f9;padding:4px;border-radius:10px;flex-wrap:wrap}
.cv-admin-tab{padding:10px 18px;border-radius:8px;text-decoration:none;color:#475569;font-weight:600;font-size:13px;transition:all .2s;text-align:center;flex:1}
.cv-admin-tab.active{background:white;color:#1e293b;box-shadow:0 2px 4px rgba(0,0,0,.08)}
.cv-admin-tab:hover{color:#1e293b}
.cv-admin-section{margin-bottom:30px}
.cv-admin-section-title{font-size:18px;font-weight:700;color:#1e293b;margin:0 0 20px;padding-bottom:12px;border-bottom:2px solid #e2e8f0}
.cv-admin-card{background:white;border:1px solid #e2e8f0;border-radius:12px;padding:24px;margin-bottom:16px;box-shadow:0 1px 3px rgba(0,0,0,.05)}
.cv-admin-card-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.cv-admin-card-title{font-size:16px;font-weight:700;color:#1e293b;margin:0 0 16px}
.cv-admin-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px}
.cv-admin-field{margin-bottom:12px}
.cv-admin-field label{display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px;text-transform:uppercase;letter-spacing:.3px}
.cv-admin-field-full{grid-column:1/-1}
.cv-admin-input{width:100%;padding:10px 14px;border:2px solid #e2e8f0;border-radius:8px;font-size:14px;transition:border-color .2s;box-sizing:border-box;background:white}
.cv-admin-input:focus{outline:none;border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.1)}
.cv-admin-textarea{min-height:60px;resize:vertical;font-family:inherit}
.cv-admin-hint{font-size:12px;color:#64748b;margin-top:4px;display:block}
.cv-admin-btn{display:inline-block;padding:12px 24px;border-radius:8px;font-weight:700;font-size:14px;cursor:pointer;border:none;transition:all .2s;text-decoration:none;margin-top:12px}
.cv-admin-btn-primary{background:#2563eb;color:white}.cv-admin-btn-primary:hover{background:#1d4ed8}
.cv-admin-btn-secondary{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}.cv-admin-btn-secondary:hover{background:#e2e8f0}
.cv-admin-btn-remove{background:none;border:1px solid #fca5a5;color:#ef4444;padding:6px 12px;border-radius:6px;cursor:pointer;font-size:12px;font-weight:600}.cv-admin-btn-remove:hover{background:#fef2f2}
.cv-admin-msg{padding:14px 18px;border-radius:8px;margin-bottom:20px;font-size:14px;font-weight:500}
.cv-admin-msg-success{background:#dcfce7;color:#166534;border:1px solid #86efac}
.cv-admin-msg-error{background:#fef2f2;color:#991b1b;border:1px solid #fca5a5}
.cv-admin-table-wrap{overflow-x:auto;border-radius:12px;border:1px solid #e2e8f0}
.cv-admin-table{width:100%;border-collapse:collapse;font-size:13px}
.cv-admin-table thead{background:#f8fafc}.cv-admin-table th{padding:12px 14px;text-align:left;font-weight:600;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:.3px;border-bottom:2px solid #e2e8f0}
.cv-admin-table td{padding:10px 14px;border-bottom:1px solid #f1f5f9}
.cv-admin-table tbody tr:hover{background:#f8fafc}
.cv-admin-code{font-size:11px;background:#f1f5f9;padding:3px 6px;border-radius:4px;font-family:monospace}
.cv-admin-status{display:inline-block;padding:3px 8px;border-radius:4px;font-size:10px;font-weight:700;color:white}
.cv-admin-checkboxes{display:flex;flex-wrap:wrap;gap:12px}
.cv-admin-checkbox-label{display:flex;align-items:center;gap:6px;font-size:14px;cursor:pointer}
@media(max-width:768px){.cv-admin-form-grid{grid-template-columns:1fr}.cv-admin-tabs{flex-direction:column}.cv-admin-table{font-size:11px}}
</style>
<?php });

/* =====================================================
   CHECKOUT JAVASCRIPT
===================================================== */
add_action('wp_footer', function() { ?>
<script>
(function(){
var cs=1;
window.cvNextStep=function(s){if(!cvVal(cs))return;cvGo(s)};
window.cvPrevStep=function(s){cvGo(s)};
function cvGo(s){document.querySelectorAll('.cv-checkout-section').forEach(function(x){x.classList.remove('cv-section-active')});var el=document.getElementById('cv-section-'+s);if(el)el.classList.add('cv-section-active');document.querySelectorAll('.cv-step').forEach(function(x,i){x.classList.remove('active','completed');if(i+1<s)x.classList.add('completed');if(i+1===s)x.classList.add('active')});cs=s;if(s===4)cvResumo();if(s===3)cvPlanoRestrict();window.scrollTo({top:0,behavior:'smooth'})}
function cvVal(s){var v=true;if(s===1){v=cvVF('cv_nome','Nome obrigatorio')&&v;v=cvVCPF()&&v;v=cvVEmail()&&v;v=cvVPhone()&&v}if(s===2){v=cvVF('cv_titulo','Titulo obrigatorio')&&v;v=cvVF('cv_descricao','Descricao obrigatoria')&&v;v=cvVF('cv_categoria','Categoria obrigatoria')&&v}if(s===3){if(!document.querySelector('input[name="plano"]:checked')){alert('Selecione um plano.');v=false}}return v}
function cvVF(id,msg){var el=document.getElementById(id),er=document.getElementById(id+'_error');if(!el)return true;if(!el.value.trim()){el.classList.add('cv-input-error');if(er)er.textContent=msg;return false}el.classList.remove('cv-input-error');if(er)er.textContent='';return true}
function cvVCPF(){var el=document.getElementById('cv_cpf'),er=document.getElementById('cv_cpf_error'),c=el.value.replace(/\D/g,'');if(c.length!==11){el.classList.add('cv-input-error');er.textContent='CPF deve ter 11 digitos';return false}if(/^(\d)\1{10}$/.test(c)){el.classList.add('cv-input-error');er.textContent='CPF invalido';return false}var s=0,r;for(var i=1;i<=9;i++)s+=parseInt(c[i-1])*(11-i);r=(s*10)%11;if(r>=10)r=0;if(r!==parseInt(c[9])){el.classList.add('cv-input-error');er.textContent='CPF invalido';return false}s=0;for(var i=1;i<=10;i++)s+=parseInt(c[i-1])*(12-i);r=(s*10)%11;if(r>=10)r=0;if(r!==parseInt(c[10])){el.classList.add('cv-input-error');er.textContent='CPF invalido';return false}el.classList.remove('cv-input-error');er.textContent='';return true}
function cvVEmail(){var el=document.getElementById('cv_email'),er=document.getElementById('cv_email_error');if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value)){el.classList.add('cv-input-error');er.textContent='E-mail invalido';return false}el.classList.remove('cv-input-error');er.textContent='';return true}
function cvVPhone(){var el=document.getElementById('cv_telefone'),er=document.getElementById('cv_telefone_error'),p=el.value.replace(/\D/g,'');if(p.length<10){el.classList.add('cv-input-error');er.textContent='Telefone invalido';return false}el.classList.remove('cv-input-error');er.textContent='';return true}
function cvPlanoRestrict(){var p=document.querySelector('input[name="plano"]:checked'),l=document.getElementById('cv_link'),im=document.getElementById('cv_imagem'),lh=document.getElementById('cv_link_hint'),ih=document.getElementById('cv_imagem_hint');if(p&&p.value==='plano_a'){if(l){l.disabled=true;l.value=''}if(im)im.disabled=true;if(lh)lh.textContent='Disponivel apenas nos planos Destaque e Premium.';if(ih)ih.textContent='Disponivel apenas nos planos Destaque e Premium.'}else{if(l)l.disabled=false;if(im)im.disabled=false;if(lh)lh.textContent='';if(ih)ih.textContent=''}}
function cvResumo(){var p=document.querySelector('input[name="plano"]:checked');if(!p)return;var pn=p.getAttribute('data-nome'),pp=parseFloat(p.getAttribute('data-preco'));document.getElementById('cv_resumo_plano').textContent=pn;document.getElementById('cv_resumo_subtotal_plano').textContent='R$ '+pp.toFixed(2).replace('.',',');var st=0,sl='',cbs=document.querySelectorAll('.cv-selo-check:checked');if(cbs.length>0){document.getElementById('cv_resumo_selos_container').style.display='';document.getElementById('cv_resumo_subtotal_selos_row').style.display='';cbs.forEach(function(cb){var pr=parseFloat(cb.getAttribute('data-preco'));st+=pr;sl+='<div style="font-size:13px;color:#666">+ '+cb.getAttribute('data-nome')+' (R$ '+pr.toFixed(2).replace('.',',')+')  </div>'});document.getElementById('cv_resumo_selos_list').innerHTML=sl;document.getElementById('cv_resumo_subtotal_selos').textContent='R$ '+st.toFixed(2).replace('.',',')}else{document.getElementById('cv_resumo_selos_container').style.display='none';document.getElementById('cv_resumo_subtotal_selos_row').style.display='none'}var t=pp+st;document.getElementById('cv_resumo_total').textContent='R$ '+t.toFixed(2).replace('.',',')}
document.querySelectorAll('input[name="metodo_pagamento"]').forEach(function(r){r.addEventListener('change',function(){var cd=document.getElementById('cv-cartao-dados');if(cd)cd.style.display=this.value==='cartao'?'block':'none'})});
document.querySelectorAll('.cv-plano-radio').forEach(function(r){r.addEventListener('change',cvPlanoRestrict)});
var cpfEl=document.getElementById('cv_cpf');if(cpfEl)cpfEl.addEventListener('input',function(){var v=this.value.replace(/\D/g,'');if(v.length>11)v=v.slice(0,11);if(v.length>9)v=v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/,'$1.$2.$3-$4');else if(v.length>6)v=v.replace(/(\d{3})(\d{3})(\d{1,3})/,'$1.$2.$3');else if(v.length>3)v=v.replace(/(\d{3})(\d{1,3})/,'$1.$2');this.value=v});
var telEl=document.getElementById('cv_telefone');if(telEl)telEl.addEventListener('input',function(){var v=this.value.replace(/\D/g,'');if(v.length>11)v=v.slice(0,11);if(v.length>6)v=v.replace(/(\d{2})(\d{4,5})(\d{1,4})/,'($1) $2-$3');else if(v.length>2)v=v.replace(/(\d{2})(\d{1,5})/,'($1) $2');this.value=v});
var cepEl=document.getElementById('cv_cep');if(cepEl){cepEl.addEventListener('input',function(){var v=this.value.replace(/\D/g,'');if(v.length>8)v=v.slice(0,8);if(v.length>5)v=v.replace(/(\d{5})(\d{1,3})/,'$1-$2');this.value=v});cepEl.addEventListener('blur',function(){var c=this.value.replace(/\D/g,'');if(c.length===8)fetch('https://viacep.com.br/ws/'+c+'/json/').then(function(r){return r.json()}).then(function(d){if(!d.erro){document.getElementById('cv_cidade').value=d.localidade||'';document.getElementById('cv_estado').value=d.uf||''}}).catch(function(){})})}
window.cvProcessarPagamento=function(){var btn=document.getElementById('cv_btn_publicar');btn.disabled=true;btn.innerHTML='Processando...';document.getElementById('cv-processing-modal').style.display='flex';var form=document.getElementById('cv-checkout-form');var fd=new FormData(form);fd.append('action','cv_criar_pagamento');fd.append('nonce',cvCheckoutData.nonce);fetch(cvCheckoutData.ajaxUrl,{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(resp){document.getElementById('cv-processing-modal').style.display='none';if(resp.success){var d=resp.data;if(d.pago){cvSuccess(d.protocolo)}else if(d.metodo==='pix'&&d.pix){cvShowPix(d)}else if(d.url_sucesso){window.location.href=d.url_sucesso}else{cvSuccess(d.protocolo)}}else{alert('Erro: '+(resp.data.message||'Erro'));btn.disabled=false;btn.innerHTML='PUBLICAR E PAGAR'}}).catch(function(){document.getElementById('cv-processing-modal').style.display='none';alert('Erro de conexao.');btn.disabled=false;btn.innerHTML='PUBLICAR E PAGAR'})};
function cvShowPix(d){var m=document.getElementById('cv-pix-modal');m.style.display='flex';if(d.pix.qr_code_url)document.getElementById('cv_pix_qrcode').innerHTML='<img src="'+d.pix.qr_code_url+'">';if(d.pix.qr_code)document.getElementById('cv_pix_code').value=d.pix.qr_code;var iv=setInterval(function(){var fd2=new FormData();fd2.append('action','cv_consultar_status_pagamento');fd2.append('protocolo',d.protocolo);fetch(cvCheckoutData.ajaxUrl,{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){if(r.success&&r.data.status==='PAGO'){clearInterval(iv);m.style.display='none';cvSuccess(d.protocolo)}})},5000)}
function cvSuccess(p){document.querySelectorAll('.cv-checkout-section').forEach(function(s){s.classList.remove('cv-section-active')});document.getElementById('cv-checkout-form').style.display='none';var steps=document.querySelector('.cv-checkout-steps');if(steps)steps.style.display='none';document.getElementById('cv-success-section').style.display='block';document.getElementById('cv_success_protocolo').textContent=p}
window.cvCopyPix=function(){var i=document.getElementById('cv_pix_code');i.select();document.execCommand('copy');alert('Codigo PIX copiado!')};
var cvGT={};window.cvGalleryPrev=function(id){var s=document.getElementById('slider-'+id);if(!s)return;var imgs=s.querySelectorAll('.cv-gallery-img');var c=Array.prototype.findIndex.call(imgs,function(i){return i.classList.contains('active')});cvGalleryGoto(id,(c-1+imgs.length)%imgs.length)};window.cvGalleryNext=function(id){var s=document.getElementById('slider-'+id);if(!s)return;var imgs=s.querySelectorAll('.cv-gallery-img');var c=Array.prototype.findIndex.call(imgs,function(i){return i.classList.contains('active')});cvGalleryGoto(id,(c+1)%imgs.length)};window.cvGalleryGoto=function(id,idx){var s=document.getElementById('slider-'+id);if(!s)return;s.querySelectorAll('.cv-gallery-img').forEach(function(i){i.classList.remove('active')});s.querySelectorAll('.cv-gallery-img')[idx].classList.add('active');if(cvGT[id])clearInterval(cvGT[id]);cvGT[id]=setInterval(function(){cvGalleryNext(id)},5000)};
window.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('.cv-gallery-slider').forEach(function(s){var id=s.getAttribute('data-post-id');if(id&&s.querySelectorAll('.cv-gallery-img').length>1)cvGT[id]=setInterval(function(){cvGalleryNext(id)},5000)})});
})();
</script>
<?php });
