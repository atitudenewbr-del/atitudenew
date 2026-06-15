<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   ADMIN - CONFIGURAÇÕES PAGBANK
===================================================== */

function cv_admin_pagbank_config_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }

    $mensagem = '';

    if (isset($_POST['salvar_pagbank_config']) && wp_verify_nonce($_POST['_cv_nonce'], 'cv_salvar_pagbank')) {
        $config = [
            'modo'             => sanitize_text_field($_POST['modo'] ?? 'sandbox'),
            'token'            => sanitize_text_field($_POST['token'] ?? ''),
            'client_id'        => sanitize_text_field($_POST['client_id'] ?? ''),
            'client_secret'    => sanitize_text_field($_POST['client_secret'] ?? ''),
            'public_key'       => sanitize_textarea_field($_POST['public_key'] ?? ''),
            'webhook_url'      => esc_url_raw($_POST['webhook_url'] ?? ''),
            'url_retorno'      => esc_url_raw($_POST['url_retorno'] ?? ''),
            'url_sucesso'      => esc_url_raw($_POST['url_sucesso'] ?? ''),
            'url_cancelamento' => esc_url_raw($_POST['url_cancelamento'] ?? ''),
        ];
        update_option('cv_pagbank_config', $config);
        wp_redirect(add_query_arg('cv_saved', 'pagbank', remove_query_arg(['cv_saved'])));
        exit;
    }

    if (isset($_GET['cv_saved']) && $_GET['cv_saved'] === 'pagbank') {
        $mensagem = '<div class="notice notice-success"><p>Configurações do PagBank salvas com sucesso!</p></div>';
    }

    $config = cv_get_pagbank_config();
    ?>
    <div class="wrap">
        <h1>Configurações PagBank</h1>
        <?php echo $mensagem; ?>

        <form method="post" class="cv-admin-form">
            <?php wp_nonce_field('cv_salvar_pagbank', '_cv_nonce'); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">Modo do Sistema</th>
                    <td>
                        <fieldset>
                            <label>
                                <input type="radio" name="modo" value="sandbox" <?php checked($config['modo'], 'sandbox'); ?>>
                                <strong>Sandbox</strong> - Ambiente de testes
                            </label><br>
                            <label>
                                <input type="radio" name="modo" value="producao" <?php checked($config['modo'], 'producao'); ?>>
                                <strong>Produção</strong> - Ambiente real
                            </label>
                        </fieldset>
                        <p class="description">
                            <?php if ($config['modo'] === 'sandbox'): ?>
                                <span style="color:#f59e0b;font-weight:bold;">⚠ SANDBOX ATIVO - Usando ambiente de testes</span>
                            <?php else: ?>
                                <span style="color:#10b981;font-weight:bold;">✓ PRODUÇÃO ATIVO - Usando ambiente real</span>
                            <?php endif; ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="token">Token</label></th>
                    <td>
                        <input type="password" name="token" id="token" value="<?php echo esc_attr($config['token']); ?>" class="regular-text" autocomplete="off">
                        <button type="button" class="button" onclick="var f=document.getElementById('token');f.type=f.type==='password'?'text':'password'">Mostrar/Ocultar</button>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="client_id">Client ID</label></th>
                    <td><input type="text" name="client_id" id="client_id" value="<?php echo esc_attr($config['client_id']); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="client_secret">Client Secret</label></th>
                    <td>
                        <input type="password" name="client_secret" id="client_secret" value="<?php echo esc_attr($config['client_secret']); ?>" class="regular-text" autocomplete="off">
                        <button type="button" class="button" onclick="var f=document.getElementById('client_secret');f.type=f.type==='password'?'text':'password'">Mostrar/Ocultar</button>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="public_key">Public Key</label></th>
                    <td><textarea name="public_key" id="public_key" rows="3" class="large-text"><?php echo esc_textarea($config['public_key']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row"><label for="webhook_url">Webhook URL</label></th>
                    <td>
                        <input type="url" name="webhook_url" id="webhook_url" value="<?php echo esc_attr($config['webhook_url']); ?>" class="large-text">
                        <p class="description">Cadastre esta URL no painel do PagBank para receber notificações.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="url_retorno">URL de Retorno</label></th>
                    <td><input type="url" name="url_retorno" id="url_retorno" value="<?php echo esc_attr($config['url_retorno']); ?>" class="large-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="url_sucesso">URL de Sucesso</label></th>
                    <td><input type="url" name="url_sucesso" id="url_sucesso" value="<?php echo esc_attr($config['url_sucesso']); ?>" class="large-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="url_cancelamento">URL de Cancelamento</label></th>
                    <td><input type="url" name="url_cancelamento" id="url_cancelamento" value="<?php echo esc_attr($config['url_cancelamento']); ?>" class="large-text"></td>
                </tr>
            </table>

            <?php submit_button('Salvar Configurações', 'primary', 'salvar_pagbank_config'); ?>
        </form>

        <hr>
        <h2>Testar Conexão</h2>
        <p>
            <button type="button" class="button button-secondary" id="cv_test_connection">
                Testar Conexão com PagBank
            </button>
            <span id="cv_test_result" style="margin-left:10px;"></span>
        </p>

        <script>
        document.getElementById('cv_test_connection').addEventListener('click', function() {
            var btn = this;
            var result = document.getElementById('cv_test_result');
            btn.disabled = true;
            result.innerHTML = 'Testando...';

            fetch(ajaxurl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=cv_test_pagbank_connection&nonce=<?php echo wp_create_nonce('cv_test_pagbank'); ?>'
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    result.innerHTML = '<span style="color:green;font-weight:bold;">✓ ' + data.data.message + '</span>';
                } else {
                    result.innerHTML = '<span style="color:red;font-weight:bold;">✗ ' + (data.data.message || 'Erro') + '</span>';
                }
                btn.disabled = false;
            })
            .catch(function() {
                result.innerHTML = '<span style="color:red;">Erro de conexão</span>';
                btn.disabled = false;
            });
        });
        </script>
    </div>
    <?php
}

// AJAX: Testar conexão PagBank
add_action('wp_ajax_cv_test_pagbank_connection', function() {
    check_ajax_referer('cv_test_pagbank', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Sem permissão']);

    $api_url = cv_pagbank_api_url();
    $token = cv_pagbank_token();

    if (empty($token)) {
        wp_send_json_error(['message' => 'Token não configurado']);
    }

    $response = wp_remote_get($api_url . '/orders', [
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json',
        ],
        'timeout' => 15,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error(['message' => 'Erro: ' . $response->get_error_message()]);
    }

    $code = wp_remote_retrieve_response_code($response);
    $config = cv_get_pagbank_config();
    $modo = $config['modo'] === 'producao' ? 'Produção' : 'Sandbox';

    if ($code === 401) {
        wp_send_json_error(['message' => "Token inválido ({$modo})"]);
    }

    wp_send_json_success(['message' => "Conexão OK - Modo: {$modo} (HTTP {$code})"]);
});
