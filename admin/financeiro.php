<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   ADMIN - PAINEL FINANCEIRO E GATEWAY
===================================================== */

function cv_admin_financeiro_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }

    $periodo = intval($_GET['periodo'] ?? 30);
    $resumo = cv_resumo_financeiro($periodo);
    $transacoes = cv_transacoes_recentes(20);
    ?>
    <div class="wrap">
        <h1>Painel Financeiro</h1>

        <div style="margin:20px 0;">
            <a href="<?php echo add_query_arg('periodo', '7'); ?>" class="button <?php echo $periodo==7?'button-primary':''; ?>">7 dias</a>
            <a href="<?php echo add_query_arg('periodo', '30'); ?>" class="button <?php echo $periodo==30?'button-primary':''; ?>">30 dias</a>
            <a href="<?php echo add_query_arg('periodo', '90'); ?>" class="button <?php echo $periodo==90?'button-primary':''; ?>">90 dias</a>
        </div>

        <!-- Cards resumo -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:15px;margin:20px 0;">
            <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center;">
                <div style="font-size:28px;font-weight:bold;color:#10b981;">R$ <?php echo number_format($resumo['total_vendas'], 2, ',', '.'); ?></div>
                <div style="color:#666;margin-top:5px;">Total Vendas</div>
            </div>
            <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center;">
                <div style="font-size:28px;font-weight:bold;color:#2563eb;"><?php echo $resumo['total_transacoes']; ?></div>
                <div style="color:#666;margin-top:5px;">Transações</div>
            </div>
            <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center;">
                <div style="font-size:28px;font-weight:bold;color:#f59e0b;"><?php echo $resumo['total_pendentes']; ?></div>
                <div style="color:#666;margin-top:5px;">Pendentes</div>
            </div>
            <div style="background:#fff;padding:20px;border-radius:8px;border:1px solid #ccd0d4;text-align:center;">
                <div style="font-size:28px;font-weight:bold;color:#6366f1;">R$ <?php echo number_format($resumo['ticket_medio'], 2, ',', '.'); ?></div>
                <div style="color:#666;margin-top:5px;">Ticket Médio</div>
            </div>
        </div>

        <!-- Tabela de transações -->
        <h2>Transações Recentes</h2>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>Protocolo</th>
                    <th>Cliente</th>
                    <th>Plano</th>
                    <th>Valor</th>
                    <th>Pagamento</th>
                    <th>Status</th>
                    <th>Data</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transacoes)): ?>
                    <tr><td colspan="7" style="text-align:center;">Nenhuma transação encontrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($transacoes as $t): ?>
                    <tr>
                        <td><code><?php echo esc_html($t->protocolo); ?></code></td>
                        <td><?php echo esc_html($t->cliente_nome ?? 'N/A'); ?></td>
                        <td><?php echo esc_html($t->plano); ?></td>
                        <td>R$ <?php echo number_format($t->valor_total, 2, ',', '.'); ?></td>
                        <td><?php echo esc_html($t->payment_method ?: '-'); ?></td>
                        <td>
                            <?php
                            $status_colors = [
                                'PAGO' => '#10b981',
                                'PENDENTE' => '#f59e0b',
                                'CANCELADO' => '#ef4444',
                            ];
                            $cor = $status_colors[$t->status_pagamento] ?? '#666';
                            ?>
                            <span style="background:<?php echo $cor; ?>;color:#fff;padding:3px 8px;border-radius:4px;font-size:11px;font-weight:bold;">
                                <?php echo esc_html($t->status_pagamento); ?>
                            </span>
                        </td>
                        <td><?php echo date('d/m/Y H:i', strtotime($t->created_at)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

/* =====================================================
   ADMIN - CONFIGURAÇÃO DO GATEWAY
===================================================== */
function cv_admin_gateway_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }

    $mensagem = '';

    if (isset($_POST['salvar_gateway']) && wp_verify_nonce($_POST['_cv_nonce'], 'cv_salvar_gateway')) {
        $config = [
            'gateway_ativo'      => sanitize_text_field($_POST['gateway_ativo'] ?? 'pagbank'),
            'metodos_pagamento'  => isset($_POST['metodos_pagamento']) ? array_map('sanitize_text_field', (array)$_POST['metodos_pagamento']) : ['pix'],
        ];
        update_option('cv_gateway_config', $config);
        wp_redirect(add_query_arg('cv_saved', 'gateway', remove_query_arg(['cv_saved'])));
        exit;
    }

    if (isset($_GET['cv_saved']) && $_GET['cv_saved'] === 'gateway') {
        $mensagem = '<div class="notice notice-success"><p>Configuração do Gateway salva!</p></div>';
    }

    $config = cv_get_gateway_config();
    $gateways = cv_gateways_disponiveis();
    ?>
    <div class="wrap">
        <h1>Configuração do Gateway</h1>
        <?php echo $mensagem; ?>

        <form method="post">
            <?php wp_nonce_field('cv_salvar_gateway', '_cv_nonce'); ?>

            <h2>Gateway Ativo</h2>
            <table class="form-table">
                <tr>
                    <th>Selecione o Gateway</th>
                    <td>
                        <?php foreach ($gateways as $id => $gw): ?>
                        <label style="display:block;margin:10px 0;padding:15px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;<?php echo !$gw['disponivel'] ? 'opacity:0.5;' : ''; ?>">
                            <input type="radio" name="gateway_ativo" value="<?php echo $id; ?>"
                                <?php checked($config['gateway_ativo'], $id); ?>
                                <?php disabled(!$gw['disponivel']); ?>>
                            <strong><?php echo $gw['icone'] . ' ' . $gw['nome']; ?></strong>
                            <?php if (!$gw['disponivel']): ?>
                                <span style="color:#999;font-size:12px;">(Em breve)</span>
                            <?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th>Métodos de Pagamento</th>
                    <td>
                        <label><input type="checkbox" name="metodos_pagamento[]" value="pix" <?php checked(in_array('pix', $config['metodos_pagamento'])); ?>> PIX</label><br>
                        <label><input type="checkbox" name="metodos_pagamento[]" value="cartao" <?php checked(in_array('cartao', $config['metodos_pagamento'])); ?>> Cartão de Crédito</label><br>
                        <label><input type="checkbox" name="metodos_pagamento[]" value="boleto" <?php checked(in_array('boleto', $config['metodos_pagamento'])); ?>> Boleto</label>
                    </td>
                </tr>
            </table>

            <?php submit_button('Salvar Gateway', 'primary', 'salvar_gateway'); ?>
        </form>
    </div>
    <?php
}
