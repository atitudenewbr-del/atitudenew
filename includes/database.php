<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   BANCO DE DADOS - CRIAÇÃO E GERENCIAMENTO DE TABELAS
===================================================== */

/**
 * Cria as tabelas do marketplace
 */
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
        KEY idx_tipo (tipo),
        KEY idx_created_at (created_at)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_clientes);
    dbDelta($sql_anuncios);
    dbDelta($sql_logs);

    update_option('cv_marketplace_db_version', '2.0.0');
}

/**
 * Gera protocolo único para anúncio
 */
function cv_gerar_protocolo() {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    $ano = date('Y');

    $ultimo = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT protocolo FROM $table WHERE protocolo LIKE %s ORDER BY id DESC LIMIT 1",
            "AN{$ano}%"
        )
    );

    if ($ultimo) {
        $numero = intval(substr($ultimo, 6)) + 1;
    } else {
        $numero = 1;
    }

    return 'AN' . $ano . str_pad($numero, 8, '0', STR_PAD_LEFT);
}

/**
 * Registra log de pagamento
 */
function cv_registrar_log($protocolo, $evento, $tipo = 'info', $json_recebido = '', $json_enviado = '', $status = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_logs_pagamentos';

    $wpdb->insert($table, [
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

/**
 * Busca cliente por CPF ou email
 */
function cv_buscar_cliente($cpf = '', $email = '') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_clientes';

    if ($cpf) {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE cpf = %s", $cpf));
    }
    if ($email) {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE email = %s", $email));
    }
    return null;
}

/**
 * Cria ou atualiza cliente
 */
function cv_salvar_cliente($dados) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_clientes';

    $existente = cv_buscar_cliente($dados['cpf'], $dados['email']);

    if ($existente) {
        $wpdb->update($table, [
            'nome'     => $dados['nome'],
            'telefone' => $dados['telefone'],
            'cep'      => $dados['cep'] ?? '',
            'cidade'   => $dados['cidade'] ?? '',
            'estado'   => $dados['estado'] ?? '',
        ], ['id' => $existente->id], ['%s','%s','%s','%s','%s'], ['%d']);
        return $existente->id;
    }

    $wpdb->insert($table, [
        'user_id'  => get_current_user_id() ?: null,
        'nome'     => $dados['nome'],
        'cpf'      => $dados['cpf'],
        'email'    => $dados['email'],
        'telefone' => $dados['telefone'],
        'cep'      => $dados['cep'] ?? '',
        'cidade'   => $dados['cidade'] ?? '',
        'estado'   => $dados['estado'] ?? '',
    ], ['%d','%s','%s','%s','%s','%s','%s','%s']);

    return $wpdb->insert_id;
}

/**
 * Busca anúncio por protocolo
 */
function cv_buscar_anuncio_por_protocolo($protocolo) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE protocolo = %s", $protocolo));
}

/**
 * Busca anúncios pendentes de pagamento
 */
function cv_buscar_anuncios_pendentes() {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';
    return $wpdb->get_results(
        "SELECT * FROM $table WHERE status_pagamento = 'PENDENTE' AND created_at > DATE_SUB(NOW(), INTERVAL 48 HOUR) ORDER BY created_at DESC"
    );
}
