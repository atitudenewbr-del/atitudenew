<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   MÓDULO FINANCEIRO
===================================================== */

/**
 * Retorna resumo financeiro
 */
function cv_resumo_financeiro($periodo = '30') {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';

    $data_inicio = date('Y-m-d H:i:s', strtotime("-{$periodo} days"));

    $total_vendas = $wpdb->get_var($wpdb->prepare(
        "SELECT SUM(valor_total) FROM $table WHERE status_pagamento = 'PAGO' AND paid_at >= %s",
        $data_inicio
    ));

    $total_transacoes = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE status_pagamento = 'PAGO' AND paid_at >= %s",
        $data_inicio
    ));

    $total_pendentes = $wpdb->get_var(
        "SELECT COUNT(*) FROM $table WHERE status_pagamento = 'PENDENTE'"
    );

    $total_cancelados = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE status_pagamento = 'CANCELADO' AND created_at >= %s",
        $data_inicio
    ));

    $ticket_medio = ($total_transacoes > 0) ? ($total_vendas / $total_transacoes) : 0;

    return [
        'total_vendas'     => floatval($total_vendas ?? 0),
        'total_transacoes' => intval($total_transacoes ?? 0),
        'total_pendentes'  => intval($total_pendentes ?? 0),
        'total_cancelados' => intval($total_cancelados ?? 0),
        'ticket_medio'     => $ticket_medio,
        'periodo'          => $periodo,
    ];
}

/**
 * Retorna transações recentes
 */
function cv_transacoes_recentes($limit = 20, $offset = 0) {
    global $wpdb;
    $table_anuncios = $wpdb->prefix . 'cv_anuncios';
    $table_clientes = $wpdb->prefix . 'cv_clientes';

    return $wpdb->get_results($wpdb->prepare(
        "SELECT a.*, c.nome as cliente_nome, c.email as cliente_email
         FROM $table_anuncios a
         LEFT JOIN $table_clientes c ON a.cliente_id = c.id
         ORDER BY a.created_at DESC
         LIMIT %d OFFSET %d",
        $limit, $offset
    ));
}

/**
 * Retorna logs de pagamento
 */
function cv_buscar_logs($filtros = [], $limit = 50, $offset = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'cv_logs_pagamentos';

    $where = "1=1";
    $params = [];

    if (!empty($filtros['protocolo'])) {
        $where .= " AND protocolo = %s";
        $params[] = $filtros['protocolo'];
    }
    if (!empty($filtros['tipo'])) {
        $where .= " AND tipo = %s";
        $params[] = $filtros['tipo'];
    }
    if (!empty($filtros['evento'])) {
        $where .= " AND evento LIKE %s";
        $params[] = '%' . $filtros['evento'] . '%';
    }

    $sql = "SELECT * FROM $table WHERE $where ORDER BY created_at DESC LIMIT %d OFFSET %d";
    $params[] = $limit;
    $params[] = $offset;

    if (count($params) > 2) {
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE 1=1 ORDER BY created_at DESC LIMIT %d OFFSET %d",
        $limit, $offset
    ));
}
