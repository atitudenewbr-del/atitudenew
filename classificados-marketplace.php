<?php
/**
 * Plugin Name: Classificados Marketplace
 * Description: Sistema completo de classificados com checkout próprio e integração PagBank
 * Version: 2.0.0
 * Author: AtitudeNew
 */
if (!defined('ABSPATH')) exit;

// Carregar módulos
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/pagbank.php';
require_once __DIR__ . '/includes/gateway.php';
require_once __DIR__ . '/includes/financeiro.php';
require_once __DIR__ . '/admin/pagbank-config.php';
require_once __DIR__ . '/admin/planos.php';
require_once __DIR__ . '/admin/financeiro.php';
require_once __DIR__ . '/admin/logs.php';
require_once __DIR__ . '/templates/checkout.php';
require_once __DIR__ . '/templates/checkout-success.php';
require_once __DIR__ . '/templates/checkout-cancel.php';
require_once __DIR__ . '/templates/meus-anuncios.php';

/* =====================================================
   ATIVAÇÃO - CRIAR TABELAS
===================================================== */
register_activation_hook(__FILE__, 'cv_create_tables');

add_action('init', function() {
    $db_version = get_option('cv_marketplace_db_version', '');
    if ($db_version !== '2.0.0') {
        cv_create_tables();
    }
});

/* =====================================================
   POST TYPE
===================================================== */
add_action('init', function () {
    register_post_type('classificado', [
        'label'    => 'Classificados',
        'public'   => true,
        'supports' => ['title','editor','thumbnail'],
        'menu_icon'=> 'dashicons-megaphone',
        'rewrite'  => ['slug' => 'classificado']
    ]);
});

/* =====================================================
   RAMOS DE ATIVIDADE
===================================================== */
function cv_ramos() {
    return [
        'Comercio','Servicos','Industria','Alimentacao','Saude','Educacao',
        'Tecnologia','Construcao','Imobiliario','Transporte','Turismo',
        'Beleza e Estetica','Moda','Automotivo','Agronegocio',
        'Marketing','Eventos','Outros'
    ];
}

function cv_icone_ramo($ramo) {
    $icones = [
        'Comercio'=>'🛍️','Servicos'=>'🔧','Industria'=>'🏭','Alimentacao'=>'🍽️',
        'Saude'=>'⚕️','Educacao'=>'📚','Tecnologia'=>'💻','Construcao'=>'🏗️',
        'Imobiliario'=>'🏠','Transporte'=>'🚚','Turismo'=>'✈️','Beleza e Estetica'=>'💄',
        'Moda'=>'👗','Automotivo'=>'🚗','Agronegocio'=>'🌾','Marketing'=>'📈',
        'Eventos'=>'🎉','Outros'=>'📌'
    ];
    return $icones[$ramo] ?? '📌';
}

/* =====================================================
   PLANOS E SELOS
===================================================== */
function cv_get_planos() {
    $planos = get_option('cv_planos');
    if (!is_array($planos) || empty($planos)) {
        $planos = [
            'plano_a' => ['nome'=>'Essencial','duracao'=>'30 dias','valor'=>'R$ 19,90','preco'=>19.90,'descricao'=>'','beneficios'=>'Anuncio basico por 30 dias\nVisibilidade na secao Essencial'],
            'plano_b' => ['nome'=>'Destaque','duracao'=>'60 dias','valor'=>'R$ 49,90','preco'=>49.90,'descricao'=>'','beneficios'=>'Anuncio com imagem\nLink externo permitido\nVisibilidade na secao Destaque\n60 dias de exposicao'],
            'plano_c' => ['nome'=>'Premium','duracao'=>'90 dias','valor'=>'R$ 89,90','preco'=>89.90,'descricao'=>'','beneficios'=>'Galeria de ate 3 imagens\nLink externo permitido\nVisibilidade na secao Premium\n90 dias de exposicao\nPrioridade na exibicao']
        ];
        update_option('cv_planos', $planos);
    }
    return $planos;
}

function cv_get_selos() {
    $selos = get_option('cv_selos');
    if (!is_array($selos) || empty($selos)) {
        $selos = [
            'selo_verificado' => ['nome'=>'Verificado','duracao'=>'30 dias','preco'=>9.90,'tipo'=>'verificado','descricao'=>'Selo de perfil verificado','beneficios'=>'Selo de confianca\nMaior credibilidade'],
            'selo_destaque'   => ['nome'=>'Destaque','duracao'=>'30 dias','preco'=>14.90,'tipo'=>'destaque_home','descricao'=>'Destaque na pagina inicial','beneficios'=>'Exibido na home\nPrioridade sobre anuncios sem selo'],
            'selo_premium'    => ['nome'=>'Selo Premium','duracao'=>'30 dias','preco'=>19.90,'tipo'=>'selo_premium','descricao'=>'Selo premium exclusivo','beneficios'=>'Badge premium exclusivo\nMaior destaque visual']
        ];
        update_option('cv_selos', $selos);
    }
    return $selos;
}

/* =====================================================
   MENU ADMINISTRATIVO
===================================================== */
add_action('admin_menu', function() {
    add_menu_page(
        'Marketplace',
        'Marketplace',
        'manage_options',
        'cv-marketplace',
        'cv_admin_financeiro_page',
        'dashicons-store',
        30
    );

    add_submenu_page('cv-marketplace', 'Painel Financeiro', 'Painel Financeiro', 'manage_options', 'cv-marketplace', 'cv_admin_financeiro_page');
    add_submenu_page('cv-marketplace', 'Configuracoes PagBank', 'PagBank', 'manage_options', 'cv-marketplace-pagbank', 'cv_admin_pagbank_config_page');
    add_submenu_page('cv-marketplace', 'Planos e Selos', 'Planos', 'manage_options', 'cv-marketplace-planos', 'cv_admin_planos_page');
    add_submenu_page('cv-marketplace', 'Gateway', 'Gateway', 'manage_options', 'cv-marketplace-gateway', 'cv_admin_gateway_page');
    add_submenu_page('cv-marketplace', 'Logs Financeiros', 'Logs', 'manage_options', 'cv-marketplace-logs', 'cv_admin_logs_page');
});

/* =====================================================
   REWRITE RULES PARA WEBHOOK
===================================================== */
add_action('init', function() {
    add_rewrite_rule('^api/pagbank/webhook/?$', 'index.php?cv_pagbank_webhook=1', 'top');
});

add_filter('query_vars', function($vars) {
    $vars[] = 'cv_pagbank_webhook';
    return $vars;
});

add_action('template_redirect', function() {
    if (get_query_var('cv_pagbank_webhook')) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            die('Method not allowed');
        }

        $raw_body = file_get_contents('php://input');
        $data = json_decode($raw_body, true);

        cv_registrar_log(
            $data['reference_id'] ?? '',
            'webhook_recebido',
            'info',
            $data,
            '',
            $data['charges'][0]['status'] ?? ($data['status'] ?? 'RECEIVED')
        );

        if (empty($data) || empty($data['id'])) {
            cv_registrar_log('', 'webhook_invalido', 'erro', $raw_body, '', 'payload_invalido');
            http_response_code(400);
            die('Invalid payload');
        }

        $order_id = $data['id'];
        $protocolo = $data['reference_id'] ?? '';

        if (empty($protocolo)) {
            global $wpdb;
            $table = $wpdb->prefix . 'cv_anuncios';
            $anuncio = $wpdb->get_row($wpdb->prepare(
                "SELECT protocolo FROM $table WHERE pagbank_order_id = %s", $order_id
            ));
            $protocolo = $anuncio ? $anuncio->protocolo : '';
        }

        if (empty($protocolo)) {
            cv_registrar_log('', 'webhook_sem_protocolo', 'erro', $data, '', 'nao_encontrado');
            http_response_code(200);
            die('OK');
        }

        // REGRA DE SEGURANCA: consultar API oficial para confirmar
        $resultado = cv_verificar_pagamento_pagbank($order_id);

        cv_registrar_log($protocolo, 'webhook_verificacao', 'info', $resultado, '', $resultado['confirmado'] ? 'CONFIRMADO' : 'NAO_CONFIRMADO');

        if ($resultado['confirmado']) {
            cv_ativar_anuncio($protocolo, $resultado);
            cv_registrar_log($protocolo, 'webhook_anuncio_ativado', 'sucesso', $resultado, '', 'PUBLICADO');
        }

        http_response_code(200);
        echo 'OK';
        exit;
    }
});

/* =====================================================
   SHORTCODES
===================================================== */
add_shortcode('cv_checkout', function($atts) {
    return cv_render_checkout($atts);
});

add_shortcode('cv_checkout_sucesso', function() {
    return cv_render_checkout_success();
});

add_shortcode('cv_checkout_cancelado', function() {
    return cv_render_checkout_cancel();
});

add_shortcode('cv_meus_anuncios', function() {
    return cv_render_meus_anuncios();
});

/* =====================================================
   AJAX: PROCESSAR CHECKOUT / CRIAR PAGAMENTO
===================================================== */
add_action('wp_ajax_cv_criar_pagamento', 'cv_ajax_criar_pagamento');
add_action('wp_ajax_nopriv_cv_criar_pagamento', 'cv_ajax_criar_pagamento');

function cv_ajax_criar_pagamento() {
    check_ajax_referer('cv_checkout_nonce', 'nonce');

    // Validar dados do cliente
    $nome     = sanitize_text_field($_POST['nome'] ?? '');
    $cpf      = sanitize_text_field($_POST['cpf'] ?? '');
    $email    = sanitize_email($_POST['email'] ?? '');
    $telefone = sanitize_text_field($_POST['telefone'] ?? '');
    $cep      = sanitize_text_field($_POST['cep'] ?? '');
    $cidade   = sanitize_text_field($_POST['cidade'] ?? '');
    $estado   = sanitize_text_field($_POST['estado'] ?? '');

    // Validar CPF
    $cpf_limpo = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf_limpo) !== 11 || !cv_validar_cpf($cpf_limpo)) {
        wp_send_json_error(['message' => 'CPF invalido.']);
    }

    // Validar email
    if (!is_email($email)) {
        wp_send_json_error(['message' => 'E-mail invalido.']);
    }

    // Validar telefone
    $tel_limpo = preg_replace('/\D/', '', $telefone);
    if (strlen($tel_limpo) < 10) {
        wp_send_json_error(['message' => 'Telefone invalido.']);
    }

    if (empty($nome)) {
        wp_send_json_error(['message' => 'Nome obrigatorio.']);
    }

    // Dados do anúncio
    $titulo     = sanitize_text_field($_POST['titulo'] ?? '');
    $descricao  = sanitize_textarea_field($_POST['descricao'] ?? '');
    $categoria  = sanitize_text_field($_POST['categoria'] ?? '');
    $plano_id   = sanitize_text_field($_POST['plano'] ?? '');
    $selos_ids  = isset($_POST['selos']) ? array_map('sanitize_text_field', (array)$_POST['selos']) : [];
    $metodo     = sanitize_text_field($_POST['metodo_pagamento'] ?? 'pix');

    if (empty($titulo)) {
        wp_send_json_error(['message' => 'Titulo do anuncio obrigatorio.']);
    }

    // Validar plano
    $planos = cv_get_planos();
    if (!isset($planos[$plano_id])) {
        wp_send_json_error(['message' => 'Plano invalido.']);
    }

    $plano_data = $planos[$plano_id];
    $valor_plano = floatval($plano_data['preco']);

    // Calcular selos
    $all_selos = cv_get_selos();
    $selos_selecionados = [];
    $valor_selos = 0;

    foreach ($selos_ids as $selo_id) {
        if (isset($all_selos[$selo_id])) {
            $selos_selecionados[] = [
                'id'    => $selo_id,
                'nome'  => $all_selos[$selo_id]['nome'],
                'preco' => floatval($all_selos[$selo_id]['preco']),
                'tipo'  => $all_selos[$selo_id]['tipo'],
            ];
            $valor_selos += floatval($all_selos[$selo_id]['preco']);
        }
    }

    $valor_total = $valor_plano + $valor_selos;

    // Salvar cliente
    $cliente_id = cv_salvar_cliente([
        'nome'     => $nome,
        'cpf'      => $cpf_limpo,
        'email'    => $email,
        'telefone' => $telefone,
        'cep'      => $cep,
        'cidade'   => $cidade,
        'estado'   => $estado,
    ]);

    if (!$cliente_id) {
        wp_send_json_error(['message' => 'Erro ao salvar dados do cliente.']);
    }

    // Gerar protocolo
    $protocolo = cv_gerar_protocolo();

    // Criar post WordPress (rascunho)
    $post_id = wp_insert_post([
        'post_type'    => 'classificado',
        'post_title'   => $titulo,
        'post_content' => $descricao,
        'post_status'  => 'draft',
        'post_author'  => get_current_user_id() ?: 1,
    ]);

    if ($post_id) {
        update_post_meta($post_id, 'plano', $plano_id);
        update_post_meta($post_id, 'ramo', $categoria);
        update_post_meta($post_id, 'telefone', $telefone);
        update_post_meta($post_id, 'protocolo', $protocolo);
        update_post_meta($post_id, 'aguardando_pagamento', 'sim');

        // Handle link and image restrictions
        if ($plano_id !== 'plano_a') {
            $link = sanitize_url($_POST['link_externo'] ?? '');
            if ($link) update_post_meta($post_id, 'link_externo', $link);
        }

        // Handle image upload
        if ($plano_id !== 'plano_a' && !empty($_FILES['imagem']['name'])) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/media.php');
            $attach_id = media_handle_upload('imagem', $post_id);
            if (!is_wp_error($attach_id)) {
                set_post_thumbnail($post_id, $attach_id);
            }
        }
    }

    // Salvar anúncio na tabela custom
    global $wpdb;
    $table = $wpdb->prefix . 'cv_anuncios';

    $wpdb->insert($table, [
        'cliente_id'       => $cliente_id,
        'post_id'          => $post_id ?: null,
        'protocolo'        => $protocolo,
        'titulo'           => $titulo,
        'descricao'        => $descricao,
        'categoria'        => $categoria,
        'plano'            => $plano_id,
        'selos'            => !empty($selos_selecionados) ? wp_json_encode(array_column($selos_selecionados, 'id')) : null,
        'valor'            => $valor_plano,
        'valor_selos'      => $valor_selos,
        'valor_total'      => $valor_total,
        'payment_method'   => $metodo,
        'status_pagamento' => 'PENDENTE',
        'status_anuncio'   => 'AGUARDANDO_PAGAMENTO',
        'created_at'       => current_time('mysql'),
    ], ['%d','%d','%s','%s','%s','%s','%s','%s','%f','%f','%f','%s','%s','%s','%s']);

    // Criar pagamento no PagBank
    $payment_data = [
        'protocolo'    => $protocolo,
        'cliente'      => [
            'nome'     => $nome,
            'cpf'      => $cpf,
            'email'    => $email,
            'telefone' => $telefone,
        ],
        'plano_id'      => $plano_id,
        'plano_nome'    => $plano_data['nome'],
        'valor_plano'   => $valor_plano,
        'selos'         => $selos_selecionados,
        'valor_total'   => $valor_total,
        'metodo_pagamento' => $metodo,
        'card_encrypted'   => sanitize_text_field($_POST['card_encrypted'] ?? ''),
    ];

    $resultado = cv_gateway_criar_pagamento($payment_data);

    if (!$resultado['success']) {
        cv_registrar_log($protocolo, 'pagamento_falha', 'erro', $resultado, $payment_data, 'FALHA');
        wp_send_json_error(['message' => $resultado['error'] ?? 'Erro ao processar pagamento.', 'protocolo' => $protocolo]);
    }

    // Atualizar order_id no banco
    $wpdb->update($table, [
        'pagbank_order_id' => $resultado['order_id'],
    ], ['protocolo' => $protocolo]);

    cv_registrar_log($protocolo, 'pagamento_criado', 'sucesso', $resultado, '', 'CRIADO');

    // Preparar resposta
    $response_data = [
        'protocolo' => $protocolo,
        'order_id'  => $resultado['order_id'],
        'metodo'    => $metodo,
    ];

    // Se PIX, retornar dados do QR Code
    if ($metodo === 'pix' && !empty($resultado['data']['qr_codes'])) {
        $qr = $resultado['data']['qr_codes'][0];
        $response_data['pix'] = [
            'qr_code'      => $qr['text'] ?? '',
            'qr_code_url'  => $qr['links'][0]['href'] ?? '',
            'expiration'   => $qr['expiration_date'] ?? '',
        ];
    }

    // Se cartão e pago imediatamente
    if ($metodo === 'cartao' && !empty($resultado['data']['charges'])) {
        $charge = $resultado['data']['charges'][0];
        if (in_array($charge['status'], ['PAID', 'AUTHORIZED'])) {
            cv_ativar_anuncio($protocolo, [
                'charge_id'      => $charge['id'] ?? '',
                'transaction_id' => $charge['payment_response']['reference'] ?? '',
                'payment_method' => 'CREDIT_CARD',
            ]);
            $response_data['pago'] = true;
        }
    }

    $config = cv_get_pagbank_config();
    $response_data['url_sucesso'] = $config['url_sucesso'] ? $config['url_sucesso'] . '?protocolo=' . $protocolo : '';

    wp_send_json_success($response_data);
}

/* =====================================================
   AJAX: CONSULTAR STATUS DE PAGAMENTO
===================================================== */
add_action('wp_ajax_cv_consultar_status_pagamento', 'cv_ajax_consultar_status');
add_action('wp_ajax_nopriv_cv_consultar_status_pagamento', 'cv_ajax_consultar_status');

function cv_ajax_consultar_status() {
    $protocolo = sanitize_text_field($_POST['protocolo'] ?? $_GET['protocolo'] ?? '');

    if (empty($protocolo)) {
        wp_send_json_error(['message' => 'Protocolo nao informado.']);
    }

    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);
    if (!$anuncio) {
        wp_send_json_error(['message' => 'Anuncio nao encontrado.']);
    }

    // Se já está pago no banco
    if ($anuncio->status_pagamento === 'PAGO') {
        wp_send_json_success(['status' => 'PAGO', 'protocolo' => $protocolo]);
    }

    // Consultar na API se tem order_id
    if (!empty($anuncio->pagbank_order_id)) {
        $resultado = cv_verificar_pagamento_pagbank($anuncio->pagbank_order_id);

        if ($resultado['confirmado']) {
            cv_ativar_anuncio($protocolo, $resultado);
            wp_send_json_success(['status' => 'PAGO', 'protocolo' => $protocolo]);
        }
    }

    wp_send_json_success(['status' => 'PENDENTE', 'protocolo' => $protocolo]);
}

/* =====================================================
   VALIDAÇÃO CPF
===================================================== */
function cv_validar_cpf($cpf) {
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) !== 11) return false;
    if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

    for ($t = 9; $t < 11; $t++) {
        $d = 0;
        for ($c = 0; $c < $t; $c++) {
            $d += $cpf[$c] * (($t + 1) - $c);
        }
        $d = ((10 * $d) % 11) % 10;
        if ($cpf[$c] != $d) return false;
    }
    return true;
}

/* =====================================================
   SHORTCODE: VITRINE DE CLASSIFICADOS
===================================================== */
add_shortcode('classificados_vitrine', function ($atts) {
    $planos = cv_get_planos();
    $ramo_filtro = sanitize_text_field($_GET['ramo'] ?? '');

    $meta_query = [
        ['key' => 'aguardando_pagamento', 'compare' => 'NOT EXISTS'],
    ];
    if (!empty($ramo_filtro)) {
        $meta_query[] = ['key' => 'ramo', 'value' => $ramo_filtro];
    }

    $args = [
        'post_type'      => 'classificado',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'meta_query'     => $meta_query,
    ];
    $query = new WP_Query($args);
    $posts = $query->posts;

    // Separar por plano
    $premium_ads = $destaque_ads = $essencial_ads = [];
    foreach ($posts as $p) {
        $ad_plano = get_post_meta($p->ID, 'plano', true) ?: 'plano_a';
        switch ($ad_plano) {
            case 'plano_c': $premium_ads[] = $p; break;
            case 'plano_b': $destaque_ads[] = $p; break;
            default: $essencial_ads[] = $p;
        }
    }

    // Ordenar: selos primeiro, depois por data
    $sort_fn = function($a, $b) {
        $a_selo = (get_post_meta($a->ID, 'destaque_home', true) === 'yes' || get_post_meta($a->ID, 'selo_premium', true) === 'yes') ? 1 : 0;
        $b_selo = (get_post_meta($b->ID, 'destaque_home', true) === 'yes' || get_post_meta($b->ID, 'selo_premium', true) === 'yes') ? 1 : 0;
        if ($a_selo !== $b_selo) return $b_selo - $a_selo;

        $a_destaque = get_post_meta($a->ID, 'destaque_home', true) === 'yes' ? 1 : 0;
        $b_destaque = get_post_meta($b->ID, 'destaque_home', true) === 'yes' ? 1 : 0;
        if ($a_destaque !== $b_destaque) return $b_destaque - $a_destaque;

        return strtotime($b->post_date) - strtotime($a->post_date);
    };

    usort($premium_ads, $sort_fn);
    usort($destaque_ads, $sort_fn);
    usort($essencial_ads, $sort_fn);

    ob_start();
    ?>
    <div class="cv-container">
        <div class="cv-vitrine-header">
            <h1 class="cv-vitrine-title">Classificados</h1>
            <p class="cv-vitrine-subtitle">Encontre os melhores servicos e produtos da sua regiao</p>
        </div>

        <div class="cv-filters">
            <div class="cv-filter-group">
                <select id="cv_filter_ramo" class="cv-input" onchange="window.location.href=this.value?'?ramo='+encodeURIComponent(this.value):window.location.pathname">
                    <option value="">Todas as categorias</option>
                    <?php foreach (cv_ramos() as $ramo): ?>
                    <option value="<?php echo esc_attr($ramo); ?>" <?php selected($ramo_filtro, $ramo); ?>><?php echo cv_icone_ramo($ramo).' '.esc_html($ramo); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- DESKTOP VIEW -->
        <div class="cv-desktop-view">
            <?php if (!empty($premium_ads)): ?>
            <div class="cv-section-divider">
                <span class="cv-section-divider-title">Premium</span>
                <span class="cv-section-divider-line"></span>
            </div>
            <div class="cv-grid-4col">
                <?php foreach ($premium_ads as $ad): echo cv_render_card($ad, $planos, 'premium'); endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($destaque_ads)): ?>
            <div class="cv-section-divider">
                <span class="cv-section-divider-title">Destaque</span>
                <span class="cv-section-divider-line"></span>
            </div>
            <div class="cv-grid-4col">
                <?php foreach ($destaque_ads as $ad): echo cv_render_card($ad, $planos, 'destaque'); endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($essencial_ads)): ?>
            <div class="cv-section-divider">
                <span class="cv-section-divider-title">Essencial</span>
                <span class="cv-section-divider-line"></span>
            </div>
            <div class="cv-grid-4col">
                <?php foreach ($essencial_ads as $ad): echo cv_render_card($ad, $planos, 'essencial'); endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- MOBILE VIEW: Intercalado Premium > Essencial > Destaque -->
        <div class="cv-mobile-view">
            <div class="cv-grid">
                <?php
                $max_len = max(count($premium_ads), count($essencial_ads), count($destaque_ads));
                for ($i = 0; $i < $max_len; $i++):
                    if (isset($premium_ads[$i])): echo cv_render_card($premium_ads[$i], $planos, 'premium'); endif;
                    if (isset($essencial_ads[$i])): echo cv_render_card($essencial_ads[$i], $planos, 'essencial'); endif;
                    if (isset($destaque_ads[$i])): echo cv_render_card($destaque_ads[$i], $planos, 'destaque'); endif;
                endfor;
                ?>
            </div>
        </div>
    </div>

    <script>
    var cvGalleryTimers = {};
    function cvGalleryPrev(postId) {
        var slider = document.getElementById('slider-' + postId);
        if (!slider) return;
        var imgs = slider.querySelectorAll('.cv-gallery-img');
        var current = Array.prototype.findIndex.call(imgs, function(i){ return i.classList.contains('active'); });
        cvGalleryGoto(postId, (current - 1 + imgs.length) % imgs.length);
    }
    function cvGalleryNext(postId) {
        var slider = document.getElementById('slider-' + postId);
        if (!slider) return;
        var imgs = slider.querySelectorAll('.cv-gallery-img');
        var current = Array.prototype.findIndex.call(imgs, function(i){ return i.classList.contains('active'); });
        cvGalleryGoto(postId, (current + 1) % imgs.length);
    }
    function cvGalleryGoto(postId, idx) {
        var slider = document.getElementById('slider-' + postId);
        if (!slider) return;
        var imgs = slider.querySelectorAll('.cv-gallery-img');
        imgs.forEach(function(i){ i.classList.remove('active'); });
        imgs[idx].classList.add('active');
        var nav = slider.parentElement.querySelector('.cv-gallery-nav');
        if (nav) { var dots = nav.querySelectorAll('.cv-gallery-dot'); dots.forEach(function(d){d.classList.remove('active');}); if(dots[idx]) dots[idx].classList.add('active'); }
        if (cvGalleryTimers[postId]) clearInterval(cvGalleryTimers[postId]);
        cvGalleryStartAutoPlay(postId);
    }
    function cvGalleryStartAutoPlay(postId) {
        var slider = document.getElementById('slider-' + postId);
        if (!slider) return;
        var imgs = slider.querySelectorAll('.cv-gallery-img');
        if (imgs.length <= 1) return;
        cvGalleryTimers[postId] = setInterval(function(){ cvGalleryNext(postId); }, 5000);
    }
    window.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.cv-gallery-slider').forEach(function(s) {
            var id = s.getAttribute('data-post-id');
            if (id) cvGalleryStartAutoPlay(id);
        });
    });
    </script>
    <?php
    return ob_get_clean();
});

/* =====================================================
   HELPER: RENDER CARD
===================================================== */
function cv_render_card($post_obj, $planos, $badge_class) {
    $ad_id = $post_obj->ID;
    $ad_plano = get_post_meta($ad_id, 'plano', true) ?: 'plano_a';
    $plano_nome = $planos[$ad_plano]['nome'] ?? 'Essencial';
    $ramo = get_post_meta($ad_id, 'ramo', true);
    $telefone = get_post_meta($ad_id, 'telefone', true);
    $link_externo = get_post_meta($ad_id, 'link_externo', true);
    $gallery_ids = get_post_meta($ad_id, '_cv_gallery_ids', true) ?: [];
    $is_clickable = !empty($link_externo) && $ad_plano !== 'plano_a';

    ob_start();
    ?>
    <div class="cv-card<?php echo $is_clickable ? ' clickable' : ''; ?><?php echo $ad_plano === 'plano_a' ? ' cv-card-essencial' : ''; ?>"
        <?php if ($is_clickable) echo 'onclick="if(!event.target.closest(\'.cv-gallery-slider, .cv-gallery-nav\')) window.open(\''.esc_url($link_externo).'\',\'_blank\')"'; ?>>
        <?php if ($ad_plano === 'plano_c' && !empty($gallery_ids)): ?>
            <div class="cv-gallery-slider" id="slider-<?php echo $ad_id; ?>" data-post-id="<?php echo $ad_id; ?>" onclick="event.stopPropagation()">
                <?php foreach ($gallery_ids as $idx => $img_id): ?>
                    <img src="<?php echo esc_url(wp_get_attachment_url($img_id)); ?>" alt="Imagem <?php echo $idx + 1; ?>" class="cv-gallery-img<?php echo $idx === 0 ? ' active' : ''; ?>">
                <?php endforeach; ?>
                <?php if (count($gallery_ids) > 1): ?>
                    <button class="cv-gallery-arrow left" onclick="event.stopPropagation(); cvGalleryPrev(<?php echo $ad_id; ?>)">&#10094;</button>
                    <button class="cv-gallery-arrow right" onclick="event.stopPropagation(); cvGalleryNext(<?php echo $ad_id; ?>)">&#10095;</button>
                <?php endif; ?>
            </div>
            <?php if (count($gallery_ids) > 1): ?>
            <div class="cv-gallery-nav" onclick="event.stopPropagation()">
                <?php foreach ($gallery_ids as $idx => $img_id): ?>
                    <span class="cv-gallery-dot<?php echo $idx === 0 ? ' active' : ''; ?>" onclick="event.stopPropagation(); cvGalleryGoto(<?php echo $ad_id; ?>, <?php echo $idx; ?>)"></span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        <?php elseif (has_post_thumbnail($ad_id) && $ad_plano !== 'plano_a'): ?>
            <?php echo get_the_post_thumbnail($ad_id,'medium',['class'=>'cv-card-image']); ?>
        <?php elseif ($ad_plano !== 'plano_a'): ?>
            <div class="cv-card-image" style="display:flex;align-items:center;justify-content:center;font-size:64px"><?php echo cv_icone_ramo($ramo); ?></div>
        <?php endif; ?>

        <div class="cv-card-body<?php echo $ad_plano === 'plano_a' ? ' cv-card-body-essencial' : ''; ?>">
            <?php if ($ad_plano === 'plano_a'): ?>
                <div class="cv-card-essencial-header">
                    <span class="cv-card-essencial-icon"><?php echo cv_icone_ramo($ramo); ?></span>
                    <span class="cv-card-plan-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html(strtoupper($plano_nome)); ?></span>
                </div>
            <?php else: ?>
                <span class="cv-card-plan-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html(strtoupper($plano_nome)); ?></span>
            <?php endif; ?>
            <h3 class="cv-card-title"><?php echo esc_html($post_obj->post_title); ?></h3>
            <?php echo cv_render_beneficios_badges($ad_id); ?>
            <p class="cv-card-description"><?php echo wp_trim_words($post_obj->post_content, 15); ?></p>
            <div class="cv-card-meta">
                <span class="cv-card-phone"><?php echo esc_html($telefone); ?></span>
                <span class="cv-card-ramo"><?php echo esc_html($ramo); ?></span>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/* =====================================================
   RENDER BADGES
===================================================== */
function cv_render_beneficios_badges($post_id) {
    $badges = [];
    if (get_post_meta($post_id, 'verificado', true) === 'yes')
        $badges[] = '<span class="cv-badge-flag verified">Verificado</span>';
    if (get_post_meta($post_id, 'destaque_home', true) === 'yes')
        $badges[] = '<span class="cv-badge-flag destaque">Destaque</span>';
    if (get_post_meta($post_id, 'banner_patrocinado', true) === 'yes')
        $badges[] = '<span class="cv-badge-flag banner">Patrocinado</span>';
    if (get_post_meta($post_id, 'selo_premium', true) === 'yes')
        $badges[] = '<span class="cv-badge-flag selo">Selo</span>';
    return !empty($badges) ? '<div class="cv-badges-inline">' . implode('', $badges) . '</div>' : '';
}

/* =====================================================
   ESTILOS GLOBAIS
===================================================== */
add_action('wp_footer', function() { ?>
<style>
:root {
    --cv-primary:#2563eb; --cv-primary-dark:#1e40af;
    --cv-success:#10b981; --cv-danger:#ef4444; --cv-warning:#f59e0b;
    --cv-gray-50:#f9fafb; --cv-gray-100:#f3f4f6; --cv-gray-200:#e5e7eb;
    --cv-gray-300:#d1d5db; --cv-gray-700:#374151; --cv-gray-900:#111827;
    --cv-radius:12px;
    --cv-shadow:0 4px 6px -1px rgb(0 0 0/.1);
    --cv-shadow-lg:0 10px 15px -3px rgb(0 0 0/.1);
}

/* Vitrine */
.cv-container { max-width:1200px; margin:0 auto; padding:20px; }
.cv-vitrine-header { margin-bottom:30px; background:linear-gradient(135deg,var(--cv-primary),var(--cv-primary-dark)); padding:40px; border-radius:var(--cv-radius); color:white; text-align:center; }
.cv-vitrine-title { font-size:32px; font-weight:700; margin:0 0 10px; }
.cv-vitrine-subtitle { font-size:16px; opacity:.9; margin:0; }
.cv-filters { background:white; padding:20px; border-radius:var(--cv-radius); box-shadow:var(--cv-shadow); margin-bottom:30px; }
.cv-grid-4col { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; margin-bottom:20px; }
.cv-grid { display:grid; grid-template-columns:1fr; gap:20px; }
.cv-section-divider { margin:30px 0 20px; display:flex; align-items:center; gap:15px; }
.cv-section-divider-title { font-size:18px; font-weight:700; color:var(--cv-gray-900); white-space:nowrap; }
.cv-section-divider-line { flex:1; height:2px; background:var(--cv-gray-200); }
.cv-desktop-view { display:block; }
.cv-mobile-view { display:none; }

/* Cards */
.cv-card { background:white; border-radius:var(--cv-radius); overflow:hidden; box-shadow:var(--cv-shadow); transition:all .3s; position:relative; }
.cv-card.clickable { cursor:pointer; }
.cv-card.clickable:hover { transform:translateY(-5px) scale(1.02); box-shadow:var(--cv-shadow-lg); }
.cv-card.cv-card-essencial:hover { transform:none; box-shadow:var(--cv-shadow); }
.cv-card-image { width:100%; height:180px; object-fit:cover; }
.cv-card-body { padding:16px; }
.cv-card-body-essencial { padding:12px 16px; }
.cv-card-essencial-header { display:flex; align-items:center; gap:8px; margin-bottom:8px; }
.cv-card-essencial-icon { font-size:24px; }
.cv-card-plan-badge { display:inline-block; padding:4px 10px; border-radius:6px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; margin-bottom:10px; }
.cv-card-plan-badge.essencial { background:#fbbf24; color:#78350f; }
.cv-card-plan-badge.destaque { background:#C0C0C0; color:#333; }
.cv-card-plan-badge.premium { background:#FFD700; color:#333; }
.cv-card-title { font-size:16px; font-weight:600; margin:0 0 8px; color:var(--cv-gray-900); }
.cv-card-description { font-size:13px; color:var(--cv-gray-700); margin:8px 0; line-height:1.4; }
.cv-card-meta { display:flex; justify-content:space-between; font-size:12px; color:var(--cv-gray-700); margin-top:10px; }
.cv-badges-inline { display:flex; gap:4px; flex-wrap:wrap; margin:6px 0; }
.cv-badge-flag { display:inline-block; padding:2px 8px; border-radius:4px; font-size:10px; font-weight:600; }
.cv-badge-flag.verified { background:#dcfce7; color:#166534; }
.cv-badge-flag.destaque { background:#fef3c7; color:#92400e; }
.cv-badge-flag.banner { background:#dbeafe; color:#1e40af; }
.cv-badge-flag.selo { background:#f3e8ff; color:#6b21a8; }

/* Gallery */
.cv-gallery-slider { position:relative; width:100%; height:180px; overflow:hidden; }
.cv-gallery-img { position:absolute; top:0; left:0; width:100%; height:100%; object-fit:cover; opacity:0; transition:opacity .5s; }
.cv-gallery-img.active { opacity:1; }
.cv-gallery-arrow { position:absolute; top:50%; transform:translateY(-50%); background:rgba(0,0,0,.5); color:white; border:none; width:30px; height:30px; border-radius:50%; cursor:pointer; font-size:14px; z-index:2; }
.cv-gallery-arrow.left { left:8px; }
.cv-gallery-arrow.right { right:8px; }
.cv-gallery-nav { text-align:center; padding:8px; }
.cv-gallery-dot { display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--cv-gray-300); margin:0 3px; cursor:pointer; }
.cv-gallery-dot.active { background:var(--cv-primary); }

/* ===== CHECKOUT STYLES ===== */
.cv-checkout-wrapper { max-width:800px; margin:0 auto; padding:20px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; }
.cv-checkout-header { text-align:center; margin-bottom:40px; }
.cv-checkout-logo { max-width:200px; height:auto; margin-bottom:20px; }
.cv-checkout-title { font-size:24px; font-weight:700; color:var(--cv-gray-900); margin:0 0 8px; }
.cv-checkout-subtitle { font-size:15px; color:var(--cv-gray-700); margin:0; }

/* Steps */
.cv-checkout-steps { display:flex; align-items:center; justify-content:center; margin-bottom:40px; gap:0; }
.cv-step { display:flex; flex-direction:column; align-items:center; gap:6px; opacity:.4; transition:all .3s; }
.cv-step.active { opacity:1; }
.cv-step.completed { opacity:.7; }
.cv-step-number { width:36px; height:36px; border-radius:50%; background:var(--cv-gray-200); display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px; color:var(--cv-gray-700); transition:all .3s; }
.cv-step.active .cv-step-number { background:var(--cv-primary); color:white; }
.cv-step.completed .cv-step-number { background:var(--cv-success); color:white; }
.cv-step-label { font-size:11px; font-weight:600; color:var(--cv-gray-700); text-transform:uppercase; }
.cv-step-line { width:40px; height:2px; background:var(--cv-gray-200); margin:0 8px; margin-bottom:20px; }

/* Sections */
.cv-checkout-section { display:none; animation:cvFadeIn .3s ease; }
.cv-checkout-section.cv-section-active { display:block; }
@keyframes cvFadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
.cv-section-title { font-size:20px; font-weight:700; color:var(--cv-gray-900); margin:0 0 24px; padding-bottom:12px; border-bottom:2px solid var(--cv-gray-100); }

/* Form */
.cv-form-row { margin-bottom:16px; }
.cv-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.cv-row-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; }
.cv-form-group { margin-bottom:0; }
.cv-form-group.cv-full { grid-column:1/-1; }
.cv-label { display:block; font-size:13px; font-weight:600; color:var(--cv-gray-700); margin-bottom:6px; }
.cv-required { color:var(--cv-danger); }
.cv-input { width:100%; padding:12px 16px; border:2px solid var(--cv-gray-200); border-radius:8px; font-size:14px; transition:all .2s; background:white; box-sizing:border-box; }
.cv-input:focus { outline:none; border-color:var(--cv-primary); box-shadow:0 0 0 3px rgba(37,99,235,.1); }
.cv-input.cv-input-error { border-color:var(--cv-danger); }
.cv-textarea { min-height:100px; resize:vertical; font-family:inherit; }
.cv-input-file { padding:10px; }
.cv-field-error { display:block; font-size:12px; color:var(--cv-danger); margin-top:4px; min-height:16px; }
.cv-field-hint { display:block; font-size:12px; color:var(--cv-gray-700); margin-top:4px; }

/* Buttons */
.cv-form-actions { display:flex; justify-content:space-between; margin-top:30px; gap:12px; }
.cv-form-actions-final { flex-direction:column; align-items:stretch; }
.cv-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 24px; border-radius:8px; font-size:15px; font-weight:600; border:none; cursor:pointer; transition:all .2s; text-decoration:none; }
.cv-btn-primary { background:var(--cv-primary); color:white; }
.cv-btn-primary:hover { background:var(--cv-primary-dark); transform:translateY(-1px); }
.cv-btn-success { background:var(--cv-success); color:white; }
.cv-btn-success:hover { background:#059669; }
.cv-btn-outline { background:transparent; color:var(--cv-gray-700); border:2px solid var(--cv-gray-200); }
.cv-btn-outline:hover { border-color:var(--cv-gray-300); background:var(--cv-gray-50); }
.cv-btn-large { padding:18px 32px; font-size:18px; border-radius:12px; }
.cv-btn-arrow { font-size:18px; }
.cv-btn:disabled { opacity:.5; cursor:not-allowed; }

/* Planos grid */
.cv-planos-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:30px; }
.cv-plano-card { cursor:pointer; display:block; }
.cv-plano-radio { display:none; }
.cv-plano-card-inner { padding:24px; border:2px solid var(--cv-gray-200); border-radius:12px; text-align:center; transition:all .2s; position:relative; }
.cv-plano-radio:checked + .cv-plano-card-inner { border-color:var(--cv-primary); background:rgba(37,99,235,.03); box-shadow:0 0 0 3px rgba(37,99,235,.1); }
.cv-plano-badge { position:absolute; top:-10px; left:50%; transform:translateX(-50%); background:var(--cv-primary); color:white; padding:4px 12px; border-radius:12px; font-size:11px; font-weight:700; }
.cv-plano-nome { font-size:18px; font-weight:700; margin:0 0 12px; color:var(--cv-gray-900); }
.cv-plano-preco { margin:10px 0; }
.cv-preco-cifrao { font-size:14px; color:var(--cv-gray-700); vertical-align:top; }
.cv-preco-valor { font-size:32px; font-weight:800; color:var(--cv-primary); }
.cv-plano-duracao { font-size:13px; color:var(--cv-gray-700); margin-bottom:12px; }
.cv-plano-desc { font-size:12px; color:var(--cv-gray-700); margin:8px 0; }
.cv-plano-beneficios { list-style:none; padding:0; margin:12px 0 0; text-align:left; }
.cv-plano-beneficios li { padding:4px 0; font-size:13px; color:var(--cv-gray-700); }
.cv-plano-beneficios li::before { content:'✓ '; color:var(--cv-success); font-weight:bold; }
.cv-plano-restricoes li::before { content:'✗ '; color:var(--cv-danger); }
.cv-restricao { color:var(--cv-danger) !important; }

/* Selos */
.cv-selos-section { margin-top:30px; padding-top:30px; border-top:2px solid var(--cv-gray-100); }
.cv-selos-title { font-size:18px; font-weight:700; margin:0 0 6px; }
.cv-selos-subtitle { font-size:14px; color:var(--cv-gray-700); margin:0 0 16px; }
.cv-selos-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; }
.cv-selo-card { cursor:pointer; display:block; }
.cv-selo-check { display:none; }
.cv-selo-card-inner { padding:16px; border:2px solid var(--cv-gray-200); border-radius:10px; transition:all .2s; }
.cv-selo-check:checked + .cv-selo-card-inner { border-color:var(--cv-success); background:rgba(16,185,129,.03); }
.cv-selo-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; }
.cv-selo-nome { font-weight:700; font-size:14px; }
.cv-selo-preco { font-weight:700; color:var(--cv-primary); font-size:14px; }
.cv-selo-duracao { font-size:12px; color:var(--cv-gray-700); }
.cv-selo-desc { font-size:12px; color:var(--cv-gray-700); margin:6px 0; }
.cv-selo-beneficios { list-style:none; padding:0; margin:8px 0 0; }
.cv-selo-beneficios li { font-size:11px; color:var(--cv-gray-700); padding:2px 0; }
.cv-selo-beneficios li::before { content:'+ '; color:var(--cv-success); }

/* Resumo */
.cv-resumo-box { background:var(--cv-gray-50); border:1px solid var(--cv-gray-200); border-radius:12px; padding:24px; margin-bottom:24px; }
.cv-resumo-item { display:flex; justify-content:space-between; align-items:center; padding:10px 0; }
.cv-resumo-divider { height:1px; background:var(--cv-gray-200); margin:8px 0; }
.cv-resumo-total { font-size:18px; }
.cv-resumo-total strong { color:var(--cv-primary); font-size:24px; }

/* Metodos pagamento */
.cv-pagamento-metodos { margin-bottom:24px; }
.cv-pagamento-metodos h3 { font-size:16px; margin:0 0 12px; }
.cv-metodo-card { display:block; cursor:pointer; margin-bottom:10px; }
.cv-metodo-card input { display:none; }
.cv-metodo-inner { display:flex; align-items:center; gap:12px; padding:16px; border:2px solid var(--cv-gray-200); border-radius:10px; transition:all .2s; }
.cv-metodo-card input:checked + .cv-metodo-inner { border-color:var(--cv-primary); background:rgba(37,99,235,.03); }
.cv-metodo-icon { font-size:24px; }
.cv-metodo-nome { font-weight:700; font-size:14px; }
.cv-metodo-desc { font-size:12px; color:var(--cv-gray-700); margin-left:auto; }

/* Modal */
.cv-modal-overlay { position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.6); z-index:99999; display:flex; align-items:center; justify-content:center; padding:20px; }
.cv-modal-content { background:white; border-radius:16px; padding:40px; max-width:450px; width:100%; text-align:center; }
.cv-processing-spinner { width:50px; height:50px; border:4px solid var(--cv-gray-200); border-top-color:var(--cv-primary); border-radius:50%; animation:cvSpin 1s linear infinite; margin:0 auto 20px; }
@keyframes cvSpin { to { transform:rotate(360deg); } }
.cv-pix-qrcode { margin:20px auto; max-width:200px; }
.cv-pix-qrcode img { width:100%; height:auto; }
.cv-pix-copy { display:flex; gap:8px; margin:16px 0; }
.cv-pix-copy input { flex:1; }
.cv-pix-info { font-size:13px; color:var(--cv-gray-700); margin:12px 0; }
.cv-pix-status { display:flex; align-items:center; justify-content:center; gap:8px; margin-top:12px; font-size:14px; }

/* Sucesso */
.cv-success-content { text-align:center; padding:60px 20px; }
.cv-success-icon { width:80px; height:80px; background:var(--cv-success); border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 20px; font-size:40px; color:white; }
.cv-success-protocolo { background:var(--cv-gray-50); padding:16px; border-radius:8px; margin:20px 0; display:inline-block; }

/* Meus anuncios */
.cv-meus-anuncios-grid { display:grid; gap:16px; }
.cv-meu-anuncio-card { background:white; border:1px solid var(--cv-gray-200); border-radius:12px; padding:20px; }
.cv-meu-anuncio-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
.cv-protocolo { font-size:11px; background:var(--cv-gray-100); padding:4px 8px; border-radius:4px; }
.cv-meu-anuncio-titulo { font-size:16px; font-weight:600; margin:0 0 8px; }
.cv-meu-anuncio-info { display:flex; gap:20px; font-size:13px; color:var(--cv-gray-700); }
.cv-meu-anuncio-datas { display:flex; gap:20px; font-size:12px; color:var(--cv-gray-700); margin-top:8px; }

/* Alert */
.cv-alert { padding:12px 16px; border-radius:8px; margin-bottom:16px; font-size:14px; }
.cv-alert-success { background:#dcfce7; color:#166534; border:1px solid #86efac; }
.cv-alert-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; }
.cv-alert-info { background:#dbeafe; color:#1e40af; border:1px solid #93c5fd; }

/* Responsive */
@media (max-width:768px) {
    .cv-desktop-view { display:none; }
    .cv-mobile-view { display:block; }
    .cv-grid-4col { grid-template-columns:repeat(2,1fr); }
    .cv-planos-grid { grid-template-columns:1fr; }
    .cv-row-2, .cv-row-3 { grid-template-columns:1fr; }
    .cv-checkout-steps { transform:scale(.85); }
    .cv-form-actions { flex-direction:column; }
    .cv-btn-large { font-size:16px; padding:16px 24px; }
}
@media (max-width:480px) {
    .cv-grid-4col { grid-template-columns:1fr; }
}
</style>
<?php });

/* =====================================================
   CHECKOUT JAVASCRIPT
===================================================== */
add_action('wp_footer', function() {
    if (!is_page()) return;
    global $post;
    if (!$post || !has_shortcode($post->post_content, 'cv_checkout')) return;
    ?>
<script>
(function() {
    var currentStep = 1;

    function cvNextStep(step) {
        if (!cvValidateStep(currentStep)) return;
        cvGoToStep(step);
    }

    function cvPrevStep(step) {
        cvGoToStep(step);
    }

    function cvGoToStep(step) {
        document.querySelectorAll('.cv-checkout-section').forEach(function(s) { s.classList.remove('cv-section-active'); });
        var section = document.getElementById('cv-section-' + step);
        if (section) section.classList.add('cv-section-active');

        document.querySelectorAll('.cv-step').forEach(function(s, i) {
            s.classList.remove('active', 'completed');
            if (i + 1 < step) s.classList.add('completed');
            if (i + 1 === step) s.classList.add('active');
        });

        currentStep = step;

        if (step === 4) cvUpdateResumo();
        if (step === 3) cvUpdatePlanoRestrictions();

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function cvValidateStep(step) {
        var valid = true;
        if (step === 1) {
            valid = cvValidateField('cv_nome', 'Nome obrigatorio') && valid;
            valid = cvValidateCPF() && valid;
            valid = cvValidateEmail() && valid;
            valid = cvValidatePhone() && valid;
        }
        if (step === 2) {
            valid = cvValidateField('cv_titulo', 'Titulo obrigatorio') && valid;
            valid = cvValidateField('cv_descricao', 'Descricao obrigatoria') && valid;
            valid = cvValidateField('cv_categoria', 'Categoria obrigatoria') && valid;
        }
        if (step === 3) {
            var plano = document.querySelector('input[name="plano"]:checked');
            if (!plano) { alert('Selecione um plano.'); valid = false; }
        }
        return valid;
    }

    function cvValidateField(id, msg) {
        var el = document.getElementById(id);
        var err = document.getElementById(id + '_error');
        if (!el) return true;
        if (!el.value.trim()) {
            el.classList.add('cv-input-error');
            if (err) err.textContent = msg;
            return false;
        }
        el.classList.remove('cv-input-error');
        if (err) err.textContent = '';
        return true;
    }

    function cvValidateCPF() {
        var el = document.getElementById('cv_cpf');
        var err = document.getElementById('cv_cpf_error');
        var cpf = el.value.replace(/\D/g, '');
        if (cpf.length !== 11) { el.classList.add('cv-input-error'); err.textContent = 'CPF deve ter 11 digitos'; return false; }
        if (/^(\d)\1{10}$/.test(cpf)) { el.classList.add('cv-input-error'); err.textContent = 'CPF invalido'; return false; }
        var sum = 0, rest;
        for (var i = 1; i <= 9; i++) sum += parseInt(cpf[i-1]) * (11 - i);
        rest = (sum * 10) % 11; if (rest >= 10) rest = 0;
        if (rest !== parseInt(cpf[9])) { el.classList.add('cv-input-error'); err.textContent = 'CPF invalido'; return false; }
        sum = 0;
        for (var i = 1; i <= 10; i++) sum += parseInt(cpf[i-1]) * (12 - i);
        rest = (sum * 10) % 11; if (rest >= 10) rest = 0;
        if (rest !== parseInt(cpf[10])) { el.classList.add('cv-input-error'); err.textContent = 'CPF invalido'; return false; }
        el.classList.remove('cv-input-error'); err.textContent = '';
        return true;
    }

    function cvValidateEmail() {
        var el = document.getElementById('cv_email');
        var err = document.getElementById('cv_email_error');
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value)) { el.classList.add('cv-input-error'); err.textContent = 'E-mail invalido'; return false; }
        el.classList.remove('cv-input-error'); err.textContent = '';
        return true;
    }

    function cvValidatePhone() {
        var el = document.getElementById('cv_telefone');
        var err = document.getElementById('cv_telefone_error');
        var phone = el.value.replace(/\D/g, '');
        if (phone.length < 10) { el.classList.add('cv-input-error'); err.textContent = 'Telefone invalido'; return false; }
        el.classList.remove('cv-input-error'); err.textContent = '';
        return true;
    }

    function cvUpdatePlanoRestrictions() {
        var plano = document.querySelector('input[name="plano"]:checked');
        var linkInput = document.getElementById('cv_link');
        var imgInput = document.getElementById('cv_imagem');
        var linkHint = document.getElementById('cv_link_hint');
        var imgHint = document.getElementById('cv_imagem_hint');

        if (plano && plano.value === 'plano_a') {
            if (linkInput) { linkInput.disabled = true; linkInput.value = ''; }
            if (imgInput) imgInput.disabled = true;
            if (linkHint) linkHint.textContent = 'Disponivel apenas nos planos Destaque e Premium.';
            if (imgHint) imgHint.textContent = 'Disponivel apenas nos planos Destaque e Premium.';
        } else {
            if (linkInput) linkInput.disabled = false;
            if (imgInput) imgInput.disabled = false;
            if (linkHint) linkHint.textContent = '';
            if (imgHint) imgHint.textContent = '';
        }
    }

    function cvUpdateResumo() {
        var plano = document.querySelector('input[name="plano"]:checked');
        if (!plano) return;

        var planoNome = plano.getAttribute('data-nome');
        var planoPreco = parseFloat(plano.getAttribute('data-preco'));

        document.getElementById('cv_resumo_plano').textContent = planoNome;
        document.getElementById('cv_resumo_subtotal_plano').textContent = 'R$ ' + planoPreco.toFixed(2).replace('.', ',');

        var selosTotal = 0;
        var selosList = '';
        var selosChecked = document.querySelectorAll('.cv-selo-check:checked');

        if (selosChecked.length > 0) {
            document.getElementById('cv_resumo_selos_container').style.display = '';
            document.getElementById('cv_resumo_subtotal_selos_row').style.display = '';
            selosChecked.forEach(function(cb) {
                var preco = parseFloat(cb.getAttribute('data-preco'));
                selosTotal += preco;
                selosList += '<div style="font-size:13px;color:#666;">+ ' + cb.getAttribute('data-nome') + ' (R$ ' + preco.toFixed(2).replace('.', ',') + ')</div>';
            });
            document.getElementById('cv_resumo_selos_list').innerHTML = selosList;
            document.getElementById('cv_resumo_subtotal_selos').textContent = 'R$ ' + selosTotal.toFixed(2).replace('.', ',');
        } else {
            document.getElementById('cv_resumo_selos_container').style.display = 'none';
            document.getElementById('cv_resumo_subtotal_selos_row').style.display = 'none';
        }

        var total = planoPreco + selosTotal;
        document.getElementById('cv_resumo_total').textContent = 'R$ ' + total.toFixed(2).replace('.', ',');
    }

    // Método pagamento toggle
    document.querySelectorAll('input[name="metodo_pagamento"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            var cartaoDados = document.getElementById('cv-cartao-dados');
            if (cartaoDados) {
                cartaoDados.style.display = this.value === 'cartao' ? 'block' : 'none';
            }
        });
    });

    // Plano change event
    document.querySelectorAll('.cv-plano-radio').forEach(function(radio) {
        radio.addEventListener('change', function() {
            cvUpdatePlanoRestrictions();
        });
    });

    // Masks
    document.getElementById('cv_cpf').addEventListener('input', function() {
        var v = this.value.replace(/\D/g, '');
        if (v.length > 11) v = v.slice(0, 11);
        if (v.length > 9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
        else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
        else if (v.length > 3) v = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
        this.value = v;
    });

    document.getElementById('cv_telefone').addEventListener('input', function() {
        var v = this.value.replace(/\D/g, '');
        if (v.length > 11) v = v.slice(0, 11);
        if (v.length > 6) v = v.replace(/(\d{2})(\d{4,5})(\d{1,4})/, '($1) $2-$3');
        else if (v.length > 2) v = v.replace(/(\d{2})(\d{1,5})/, '($1) $2');
        this.value = v;
    });

    var cepInput = document.getElementById('cv_cep');
    if (cepInput) {
        cepInput.addEventListener('input', function() {
            var v = this.value.replace(/\D/g, '');
            if (v.length > 8) v = v.slice(0, 8);
            if (v.length > 5) v = v.replace(/(\d{5})(\d{1,3})/, '$1-$2');
            this.value = v;
        });
        cepInput.addEventListener('blur', function() {
            var cep = this.value.replace(/\D/g, '');
            if (cep.length === 8) {
                fetch('https://viacep.com.br/ws/' + cep + '/json/')
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!data.erro) {
                            document.getElementById('cv_cidade').value = data.localidade || '';
                            document.getElementById('cv_estado').value = data.uf || '';
                        }
                    }).catch(function(){});
            }
        });
    }

    // Processar pagamento
    window.cvProcessarPagamento = function() {
        var btn = document.getElementById('cv_btn_publicar');
        btn.disabled = true;
        btn.innerHTML = 'Processando...';

        document.getElementById('cv-processing-modal').style.display = 'flex';

        var form = document.getElementById('cv-checkout-form');
        var fd = new FormData(form);
        fd.append('action', 'cv_criar_pagamento');
        fd.append('nonce', cvCheckoutData.nonce);

        fetch(cvCheckoutData.ajaxUrl, { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(resp) {
                document.getElementById('cv-processing-modal').style.display = 'none';

                if (resp.success) {
                    var data = resp.data;

                    if (data.pago) {
                        // Cartão pago imediatamente
                        cvShowSuccess(data.protocolo);
                    } else if (data.metodo === 'pix' && data.pix) {
                        // Mostrar QR PIX
                        cvShowPixModal(data);
                    } else if (data.url_sucesso) {
                        window.location.href = data.url_sucesso;
                    } else {
                        cvShowSuccess(data.protocolo);
                    }
                } else {
                    alert('Erro: ' + (resp.data.message || 'Erro ao processar pagamento'));
                    btn.disabled = false;
                    btn.innerHTML = 'PUBLICAR E PAGAR';
                }
            })
            .catch(function(err) {
                document.getElementById('cv-processing-modal').style.display = 'none';
                alert('Erro de conexao. Tente novamente.');
                btn.disabled = false;
                btn.innerHTML = 'PUBLICAR E PAGAR';
            });
    };

    function cvShowPixModal(data) {
        var modal = document.getElementById('cv-pix-modal');
        modal.style.display = 'flex';

        if (data.pix.qr_code_url) {
            document.getElementById('cv_pix_qrcode').innerHTML = '<img src="' + data.pix.qr_code_url + '" alt="QR Code PIX">';
        }
        if (data.pix.qr_code) {
            document.getElementById('cv_pix_code').value = data.pix.qr_code;
        }

        // Polling para verificar pagamento
        var pollInterval = setInterval(function() {
            var pollFd = new FormData();
            pollFd.append('action', 'cv_consultar_status_pagamento');
            pollFd.append('protocolo', data.protocolo);

            fetch(cvCheckoutData.ajaxUrl, { method: 'POST', body: pollFd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success && resp.data.status === 'PAGO') {
                        clearInterval(pollInterval);
                        modal.style.display = 'none';
                        cvShowSuccess(data.protocolo);
                    }
                });
        }, 5000);
    }

    function cvShowSuccess(protocolo) {
        document.querySelectorAll('.cv-checkout-section').forEach(function(s) { s.classList.remove('cv-section-active'); });
        document.getElementById('cv-checkout-form').style.display = 'none';
        document.querySelector('.cv-checkout-steps').style.display = 'none';

        var successSection = document.getElementById('cv-success-section');
        successSection.style.display = 'block';
        document.getElementById('cv_success_protocolo').textContent = protocolo;
    }

    window.cvCopyPix = function() {
        var input = document.getElementById('cv_pix_code');
        input.select();
        document.execCommand('copy');
        alert('Codigo PIX copiado!');
    };

    // Expose to global
    window.cvNextStep = cvNextStep;
    window.cvPrevStep = cvPrevStep;
})();
</script>
    <?php
});

/* =====================================================
   FLUSH REWRITE RULES ON ACTIVATION
===================================================== */
register_activation_hook(__FILE__, function() {
    cv_create_tables();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function() {
    flush_rewrite_rules();
    wp_clear_scheduled_hook('cv_cron_reprocessar_pendentes');
});
