<?php
/**
 * Plugin Name: Gerenciador de Banners Publicitários Pro
 * Description: Sistema completo de banners com sliders responsivos, setas de navegação, pause on hover, agendamento de datas, anúncios institucionais, métricas, exclusão de vagas e relatórios PNG.
 * Version: 2.8
 * Author: Developer Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================
// 1. Definição das posições e dimensões padrão
// ============================================================
function wp_banner_manager_get_positions() {
    return [
        'topo'      => [ 'label' => 'Banner Topo',      'type' => 'horizontal', 'default_w' => 600, 'default_h' => 200 ],
        'central'   => [ 'label' => 'Banner Central',   'type' => 'horizontal', 'default_w' => 600, 'default_h' => 200 ],
        'rodape'    => [ 'label' => 'Banner Rodapé',    'type' => 'horizontal', 'default_w' => 600, 'default_h' => 200 ],
        'lateral_1' => [ 'label' => 'Lateral 1',        'type' => 'lateral',    'default_w' => 300, 'default_h' => 200 ],
        'lateral_2' => [ 'label' => 'Lateral 2',        'type' => 'lateral',    'default_w' => 300, 'default_h' => 200 ],
        'lateral_3' => [ 'label' => 'Lateral 3',        'type' => 'lateral',    'default_w' => 300, 'default_h' => 200 ],
        'lateral_4' => [ 'label' => 'Lateral 4',        'type' => 'lateral',    'default_w' => 300, 'default_h' => 200 ],
    ];
}

// ============================================================
// Estrutura padrão de um banner
// ============================================================
function wp_banner_manager_default_banner() {
    return [
        'active'           => 0,
        'client_name'      => '',
        'image_url'        => '',
        'link'             => '',
        'start_date'       => '',
        'end_date'         => '',
        'is_institutional' => 0,
        'views'            => 0,
        'clicks'           => 0
    ];
}

// ============================================================
// 2. Inicialização e recuperação dos dados
// ============================================================
function wp_banner_manager_get_data() {
    $data = get_option('wp_banner_manager_ads');
    $positions = wp_banner_manager_get_positions();
    $needs_save = false;

    if ( ! is_array($data) ) {
        $data = [];
    }

    foreach ( $positions as $key => $pos ) {
        // Garante a posição principal
        if ( ! isset($data[$key]) || ! is_array($data[$key]) ) {
            $data[$key] = [ 'width' => $pos['default_w'], 'height' => $pos['default_h'], 'banners' => [] ];
            $needs_save = true;
        }

        // Garante que banners existe como array
        if ( ! isset($data[$key]['banners']) || ! is_array($data[$key]['banners']) ) {
            $data[$key]['banners'] = [];
            $needs_save = true;
        }

        // Re-indexa o array de banners para garantir chaves sequenciais 0,1,2
        $data[$key]['banners'] = array_values($data[$key]['banners']);

        // Remove banners extras (mantém apenas 3)
        if ( count($data[$key]['banners']) > 3 ) {
            $data[$key]['banners'] = array_slice($data[$key]['banners'], 0, 3);
            $needs_save = true;
        }

        // Garante 3 banners com todos os campos obrigatórios
        for ($i = 0; $i < 3; $i++) {
            if ( ! isset($data[$key]['banners'][$i]) || ! is_array($data[$key]['banners'][$i]) ) {
                $data[$key]['banners'][$i] = wp_banner_manager_default_banner();
                $needs_save = true;
            } else {
                // Verifica se falta ALGUM campo do default
                $def = wp_banner_manager_default_banner();
                foreach ( $def as $field => $val ) {
                    if ( ! array_key_exists($field, $data[$key]['banners'][$i]) ) {
                        $data[$key]['banners'][$i][$field] = $val;
                        $needs_save = true;
                    }
                }
            }
        }
    }

    if ( $needs_save ) {
        wp_cache_delete('wp_banner_manager_ads', 'options');
        update_option('wp_banner_manager_ads', $data);
    }

    return $data;
}

// ============================================================
// 3. Limpar caches de página (compatível com plugins populares)
// ============================================================
function wp_banner_manager_flush_page_cache() {
    wp_cache_flush();

    // WP Rocket
    if ( function_exists('rocket_clean_domain') ) {
        rocket_clean_domain();
    }

    // LiteSpeed Cache
    if ( class_exists('LiteSpeed_Cache_API') ) {
        do_action('litespeed_purge_all');
    }

    // WP Super Cache
    if ( function_exists('wp_cache_clear_cache') ) {
        wp_cache_clear_cache();
    }

    // W3 Total Cache
    if ( function_exists('w3tc_flush_all') ) {
        w3tc_flush_all();
    }

    // Autoptimize
    if ( class_exists('autoptimizeCache') ) {
        autoptimizeCache::clearall();
    }

    // Cloudflare (via WP plugin)
    if ( class_exists('CF\\WordPress\\Hooks') ) {
        do_action('cloudflare_purge_everything');
    }

    // Generic: muitos plugins escutam esse hook
    do_action('wp_banner_manager_cache_flushed');
}

// ============================================================
// 4. Roteamento de Salvar Dados / Resetar / Excluir / Rastrear / Baixar Relatório
// ============================================================
add_action('admin_init', 'wp_banner_manager_admin_actions');
function wp_banner_manager_admin_actions() {
    // -------------------------------------------------------
    // Ação: Salvar Configurações
    // -------------------------------------------------------
    if ( isset($_POST['wp_banner_manager_save']) && check_admin_referer('wp_banner_manager_save_action', 'wp_banner_manager_nonce') ) {
        if ( ! current_user_can('manage_options') ) return;

        $data = wp_banner_manager_get_data();
        $positions = wp_banner_manager_get_positions();

        foreach ($positions as $key => $pos) {
            if (isset($_POST['dims'][$key]['width'])) {
                $data[$key]['width'] = intval($_POST['dims'][$key]['width']);
            }
            if (isset($_POST['dims'][$key]['height'])) {
                $data[$key]['height'] = intval($_POST['dims'][$key]['height']);
            }

            for ($i = 0; $i < 3; $i++) {
                $field_prefix = "banner_{$key}_{$i}_";

                // Verifica se os campos do formulário foram enviados para esta posição/vaga
                $has_fields = isset($_POST[$field_prefix . 'client_name']);
                if ( ! $has_fields ) {
                    continue;
                }

                // PRESERVA views e clicks que já existem (NUNCA sobrescrever com zero)
                $existing_views  = isset($data[$key]['banners'][$i]['views'])  ? intval($data[$key]['banners'][$i]['views'])  : 0;
                $existing_clicks = isset($data[$key]['banners'][$i]['clicks']) ? intval($data[$key]['banners'][$i]['clicks']) : 0;

                $data[$key]['banners'][$i]['active']           = isset($_POST[$field_prefix . 'active']) ? 1 : 0;
                $data[$key]['banners'][$i]['client_name']      = sanitize_text_field( wp_unslash( $_POST[$field_prefix . 'client_name'] ?? '' ) );
                $data[$key]['banners'][$i]['image_url']        = esc_url_raw( $_POST[$field_prefix . 'image_url'] ?? '' );
                $data[$key]['banners'][$i]['link']             = esc_url_raw( $_POST[$field_prefix . 'link'] ?? '' );
                $data[$key]['banners'][$i]['start_date']       = sanitize_text_field( $_POST[$field_prefix . 'start_date'] ?? '' );
                $data[$key]['banners'][$i]['end_date']         = sanitize_text_field( $_POST[$field_prefix . 'end_date'] ?? '' );
                $data[$key]['banners'][$i]['is_institutional'] = isset($_POST[$field_prefix . 'is_institutional']) ? 1 : 0;

                // Restaura métricas
                $data[$key]['banners'][$i]['views']  = $existing_views;
                $data[$key]['banners'][$i]['clicks'] = $existing_clicks;
            }
        }

        wp_cache_delete('wp_banner_manager_ads', 'options');
        update_option('wp_banner_manager_ads', $data);
        wp_banner_manager_flush_page_cache();

        $active_tab = sanitize_text_field($_POST['wp_banner_manager_active_tab'] ?? 'horizontal-tab');
        wp_safe_redirect(admin_url('admin.php?page=wp-banner-manager&settings-updated=true&tab=' . urlencode($active_tab)));
        exit;
    }

    // -------------------------------------------------------
    // Ação: Resetar Estatísticas
    // -------------------------------------------------------
    if ( isset($_GET['wp_banner_reset_stats']) && check_admin_referer('wp_banner_reset_action', 'wp_banner_reset_nonce') ) {
        if ( ! current_user_can('manage_options') ) return;
        
        $position = sanitize_text_field($_GET['position'] ?? '');
        $index = intval($_GET['index'] ?? 0);
        $positions = wp_banner_manager_get_positions();
        $data = wp_banner_manager_get_data();

        if ( isset($positions[$position]) && isset($data[$position]['banners'][$index]) ) {
            $data[$position]['banners'][$index]['views'] = 0;
            $data[$position]['banners'][$index]['clicks'] = 0;
            wp_cache_delete('wp_banner_manager_ads', 'options');
            update_option('wp_banner_manager_ads', $data);
            wp_banner_manager_flush_page_cache();
        }
        $tab = in_array($position, ['lateral_1','lateral_2','lateral_3','lateral_4']) ? 'lateral-tab' : 'horizontal-tab';
        wp_safe_redirect(admin_url('admin.php?page=wp-banner-manager&stats-reset=true&tab=' . $tab));
        exit;
    }

    // -------------------------------------------------------
    // Ação: Excluir Anúncio
    // -------------------------------------------------------
    if ( isset($_GET['wp_banner_delete_ad']) && check_admin_referer('wp_banner_delete_action', 'wp_banner_delete_nonce') ) {
        if ( ! current_user_can('manage_options') ) return;

        $position = sanitize_text_field($_GET['position'] ?? '');
        $index = intval($_GET['index'] ?? 0);
        $positions = wp_banner_manager_get_positions();
        $data = wp_banner_manager_get_data();

        if ( isset($positions[$position]) && isset($data[$position]['banners'][$index]) ) {
            $data[$position]['banners'][$index] = wp_banner_manager_default_banner();
            wp_cache_delete('wp_banner_manager_ads', 'options');
            update_option('wp_banner_manager_ads', $data);
            wp_banner_manager_flush_page_cache();
        }
        $tab = in_array($position, ['lateral_1','lateral_2','lateral_3','lateral_4']) ? 'lateral-tab' : 'horizontal-tab';
        wp_safe_redirect(admin_url('admin.php?page=wp-banner-manager&ad-deleted=true&tab=' . $tab));
        exit;
    }
}

// ============================================================
// 4. Endpoint de rastreamento de cliques
// ============================================================
add_action('init', 'wp_banner_manager_click_tracker');
function wp_banner_manager_click_tracker() {
    if ( isset($_GET['wp_banner_click']) ) {
        $click_param = sanitize_text_field($_GET['wp_banner_click']);
        $parts = explode('||', $click_param);
        if ( count($parts) === 2 ) {
            $position = sanitize_text_field($parts[0]);
            $index = intval($parts[1]);
            $positions = wp_banner_manager_get_positions();

            if ( ! isset($positions[$position]) || $index < 0 || $index > 2 ) {
                wp_redirect(home_url());
                exit;
            }

            $data = wp_banner_manager_get_data();

            if ( isset($data[$position]['banners'][$index]) ) {
                $data[$position]['banners'][$index]['clicks']++;
                wp_cache_delete('wp_banner_manager_ads', 'options');
                update_option('wp_banner_manager_ads', $data);
                $target_url = $data[$position]['banners'][$index]['link'];
                if ( ! empty($target_url) ) {
                    wp_redirect(esc_url_raw($target_url));
                    exit;
                }
            }
        }
        wp_redirect(home_url());
        exit;
    }
}

// ============================================================
// 5. Relatório de Desempenho em PNG
// ============================================================
add_action('init', 'wp_banner_manager_download_report_handler');
function wp_banner_manager_download_report_handler() {
    if ( isset($_GET['wp_banner_download_report']) ) {
        if ( ! current_user_can('manage_options') ) {
            wp_die('Acesso negado.');
        }

        $position = sanitize_text_field($_GET['position'] ?? '');
        $index = intval($_GET['index'] ?? 0);
        $positions = wp_banner_manager_get_positions();
        $data = wp_banner_manager_get_data();

        if ( ! isset($positions[$position]) || ! isset($data[$position]['banners'][$index]) ) {
            wp_die('Anúncio não encontrado.');
        }

        if ( ! function_exists('imagecreatetruecolor') ) {
            wp_die('A biblioteca GD do PHP não está habilitada neste servidor para gerar imagens.');
        }

        $ad = $data[$position]['banners'][$index];
        $client_name = !empty($ad['client_name']) ? $ad['client_name'] : 'Anunciante Sem Nome';
        $views = intval($ad['views']);
        $clicks = intval($ad['clicks']);
        $start_date = !empty($ad['start_date']) ? str_replace('T', ' ', $ad['start_date']) : 'Nao Definido';
        $end_date = !empty($ad['end_date']) ? str_replace('T', ' ', $ad['end_date']) : 'Nao Definido';
        $is_inst = $ad['is_institutional'] ? 'Sim' : 'Nao';
        $ctr = ($views > 0) ? round(($clicks / $views) * 100, 2) : 0;

        $im = imagecreatetruecolor(600, 420);

        $bg = imagecolorallocate($im, 241, 245, 249);
        $primary = imagecolorallocate($im, 79, 70, 229);
        $text_dark = imagecolorallocate($im, 15, 23, 42);
        $text_muted = imagecolorallocate($im, 100, 116, 139);
        $white = imagecolorallocate($im, 255, 255, 255);
        $green = imagecolorallocate($im, 16, 185, 129);
        $blue = imagecolorallocate($im, 14, 165, 233);

        imagefill($im, 0, 0, $bg);

        imagefilledrectangle($im, 0, 0, 600, 95, $primary);
        imagestring($im, 5, 25, 25, "RELATORIO DE DESEMPENHO DA CAMPANHA", $white);
        imagestring($im, 3, 25, 55, "GERADO PELO SISTEMA WP BANNER MANAGER", $white);

        imagefilledrectangle($im, 25, 120, 575, 230, $white);
        imagestring($im, 5, 45, 135, "CLIENTE: " . strtoupper($client_name), $text_dark);
        imagestring($im, 3, 45, 165, "Posicao: " . strtoupper($position) . " - Vaga " . ($index + 1), $text_muted);
        imagestring($im, 3, 45, 190, "Vigencia: de " . $start_date . " ate " . $end_date, $text_muted);
        imagestring($im, 3, 45, 210, "Institucional: " . $is_inst, $text_muted);

        imagefilledrectangle($im, 25, 250, 285, 350, $white);
        imagestring($im, 4, 45, 265, "VISUALIZACOES", $text_muted);
        imagestring($im, 5, 45, 295, number_format($views), $blue);

        imagefilledrectangle($im, 315, 250, 575, 350, $white);
        imagestring($im, 4, 335, 265, "CLIQUES", $text_muted);
        imagestring($im, 5, 335, 295, number_format($clicks), $green);
        imagestring($im, 3, 335, 325, "CTR: " . $ctr . "%", $text_muted);

        imagestring($im, 2, 160, 385, "Relatorio emitido em: " . date('d/m/Y H:i'), $text_muted);

        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="relatorio-'.sanitize_title($client_name).'.png"');
        imagepng($im);
        imagedestroy($im);
        exit;
    }
}

// ============================================================
// 6. Assets no Painel Admin
// ============================================================
add_action('admin_enqueue_scripts', 'wp_banner_manager_enqueue_admin_assets');
function wp_banner_manager_enqueue_admin_assets($hook) {
    if ($hook !== 'toplevel_page_wp-banner-manager') {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script('jquery');
}

// ============================================================
// 7. Registro do Menu
// ============================================================
add_action('admin_menu', 'wp_banner_manager_add_menu');
function wp_banner_manager_add_menu() {
    add_menu_page(
        'Gestão de Banners',
        'Gestão de Banners',
        'manage_options',
        'wp-banner-manager',
        'wp_banner_manager_admin_page',
        'dashicons-format-image',
        81
    );
}

// ============================================================
// 8. Tela do Dashboard de Controle de Banners
// ============================================================
function wp_banner_manager_admin_page() {
    $data = wp_banner_manager_get_data();
    $positions = wp_banner_manager_get_positions();
    ?>
    <style>
        .wp-bm-wrap {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin-right: 20px;
            margin-top: 20px;
        }
        .wp-bm-header {
            background: linear-gradient(135deg, #4f46e5, #4338ca);
            color: #fff;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(79, 70, 229, 0.15);
        }
        .wp-bm-header h1 {
            color: #fff;
            font-size: 28px;
            margin: 0 0 10px 0;
            font-weight: 700;
        }
        .wp-bm-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 15px;
        }
        .wp-bm-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 10px;
        }
        .wp-bm-tab-btn {
            background: none;
            border: none;
            padding: 10px 20px;
            font-size: 15px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            transition: all 0.2s ease;
            border-radius: 6px;
        }
        .wp-bm-tab-btn:hover {
            background: #f1f5f9;
            color: #1e293b;
        }
        .wp-bm-tab-btn.active {
            background: #4f46e5;
            color: #fff;
        }
        .wp-bm-tab-content {
            display: none;
        }
        .wp-bm-tab-content.active {
            display: block;
        }
        .wp-bm-card {
            background: #fff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.03);
        }
        .wp-bm-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .wp-bm-card-header h2 {
            font-size: 20px;
            margin: 0;
            color: #1e293b;
        }
        .wp-bm-shortcode-badge {
            background: #f1f5f9;
            color: #334155;
            padding: 6px 12px;
            font-family: monospace;
            font-size: 13px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            cursor: pointer;
            transition: background 0.2s;
        }
        .wp-bm-shortcode-badge:hover {
            background: #e2e8f0;
        }
        .wp-bm-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }
        @media (max-width: 1200px) {
            .wp-bm-grid { grid-template-columns: 1fr; }
        }
        .wp-bm-vaga {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 15px;
            transition: border-color 0.2s;
        }
        .wp-bm-vaga:hover {
            border-color: #cbd5e1;
        }
        .wp-bm-vaga-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 700;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 8px;
        }
        .wp-bm-status {
            padding: 3px 8px;
            font-size: 11px;
            border-radius: 4px;
            text-transform: uppercase;
            font-weight: 700;
        }
        .wp-bm-status.ativo { background: #d1fae5; color: #065f46; }
        .wp-bm-status.programado { background: #dbeafe; color: #1e40af; }
        .wp-bm-status.expirado { background: #fee2e2; color: #991b1b; }
        .wp-bm-status.inativo { background: #f1f5f9; color: #475569; }

        .wp-bm-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .wp-bm-field label {
            font-size: 12px;
            font-weight: 600;
            color: #475569;
        }
        .wp-bm-field input[type="text"],
        .wp-bm-field input[type="datetime-local"] {
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
        }
        .wp-bm-preview-img {
            max-width: 100%;
            height: 110px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px dashed #cbd5e1;
            display: none;
            background: #fff;
        }
        .wp-bm-btn-upload {
            background: #e2e8f0;
            color: #334155;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 500;
            text-align: center;
        }
        .wp-bm-btn-upload:hover { background: #cbd5e1; }
        
        .wp-bm-switch-group {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fff;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
        }
        .wp-bm-switch {
            position: relative;
            display: inline-block;
            width: 38px;
            height: 22px;
        }
        .wp-bm-switch input { opacity: 0; width: 0; height: 0; }
        .wp-bm-slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: #cbd5e1;
            transition: .3s;
            border-radius: 34px;
        }
        .wp-bm-slider:before {
            position: absolute;
            content: "";
            height: 16px; width: 16px;
            left: 3px; bottom: 3px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }
        input:checked + .wp-bm-slider { background-color: #4f46e5; }
        input:checked + .wp-bm-slider:before { transform: translateX(16px); }

        .wp-bm-stats-box {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 12px;
            font-size: 13px;
        }
        .wp-bm-stats-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            font-weight: 500;
        }
        .wp-bm-stats-row span:last-child {
            font-weight: 700;
            color: #1e293b;
        }
        .wp-bm-stats-actions {
            margin-top: 10px;
            border-top: 1px solid #f1f5f9;
            padding-top: 8px;
            display: flex;
            justify-content: space-between;
            gap: 5px;
        }
        .wp-bm-action-link {
            text-decoration: none;
            font-size: 11px;
            font-weight: 700;
            color: #4f46e5;
        }
        .wp-bm-action-link:hover { text-decoration: underline; }
        .wp-bm-action-link.reset { color: #f59e0b; }
        .wp-bm-action-link.delete { color: #ef4444; }

        .wp-bm-submit-bar {
            position: sticky;
            bottom: 20px;
            background: rgba(255, 255, 255, 0.95);
            padding: 15px 25px;
            border-radius: 8px;
            box-shadow: 0 -4px 10px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            margin-top: 30px;
            z-index: 100;
        }
    </style>

    <div class="wp-bm-wrap">
        <div class="wp-bm-header">
            <h1>Gerenciador de Banners Publicitários</h1>
            <p>Monitore visualizações, configure sliders inteligentes e exporte relatórios visuais diretamente para seus anunciantes.</p>
        </div>

        <?php if ( isset($_GET['settings-updated']) ) : ?>
            <div class="notice notice-success is-dismissible" style="margin-left: 0;"><p><strong>Configurações salvas!</strong> Os banners foram atualizados com sucesso.</p></div>
        <?php endif; ?>
        <?php if ( isset($_GET['stats-reset']) ) : ?>
            <div class="notice notice-info is-dismissible" style="margin-left: 0;"><p><strong>Estatísticas resetadas!</strong> Visualizações e cliques voltaram ao zero para esta vaga.</p></div>
        <?php endif; ?>
        <?php if ( isset($_GET['ad-deleted']) ) : ?>
            <div class="notice notice-error is-dismissible" style="margin-left: 0;"><p><strong>Anúncio excluído!</strong> O anúncio e todos os seus dados foram apagados. A vaga foi liberada.</p></div>
        <?php endif; ?>

        <div class="wp-bm-tabs">
            <button class="wp-bm-tab-btn active" onclick="wpBmSwitchTab('horizontal-tab')">Banners Horizontais</button>
            <button class="wp-bm-tab-btn" onclick="wpBmSwitchTab('lateral-tab')">Banners Laterais</button>
            <button class="wp-bm-tab-btn" onclick="wpBmSwitchTab('shortcodes-tab')">Guia de Shortcodes</button>
        </div>

        <form method="post" action="">
            <?php wp_nonce_field('wp_banner_manager_save_action', 'wp_banner_manager_nonce'); ?>
            <input type="hidden" name="wp_banner_manager_active_tab" id="wp_banner_manager_active_tab" value="horizontal-tab">

            <div id="horizontal-tab" class="wp-bm-tab-content active">
                <?php 
                $horiz_keys = ['topo', 'central', 'rodape'];
                foreach ($horiz_keys as $key) {
                    wp_banner_manager_render_position_card($key, $positions[$key], $data);
                }
                ?>
            </div>

            <div id="lateral-tab" class="wp-bm-tab-content">
                <?php 
                $lat_keys = ['lateral_1', 'lateral_2', 'lateral_3', 'lateral_4'];
                foreach ($lat_keys as $key) {
                    wp_banner_manager_render_position_card($key, $positions[$key], $data);
                }
                ?>
            </div>

            <div id="shortcodes-tab" class="wp-bm-tab-content">
                <div class="wp-bm-card">
                    <div class="wp-bm-card-header">
                        <h2>Lista de Shortcodes (Copie clicando em cima)</h2>
                    </div>
                    <p style="font-size: 15px; color:#475569; margin-bottom: 20px;">Use esses códigos dentro de widgets de Shortcode ou Editor de Texto no seu <strong>Elementor Free</strong> para exibir os slides nos locais corretos.</p>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Posição</th>
                                <th>Dimensão Padrão</th>
                                <th>Shortcode</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($positions as $key => $pos) : ?>
                                <tr>
                                    <td><strong><?php echo esc_html($pos['label']); ?></strong></td>
                                    <td><?php echo esc_html($data[$key]['width'] . 'x' . $data[$key]['height'] . ' px'); ?></td>
                                    <td>
                                        <span class="wp-bm-shortcode-badge" onclick="wpBmCopyToClipboard('[wp_banner posicao=\'<?php echo $key; ?>\']')">
                                            [wp_banner posicao="<?php echo $key; ?>"]
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="wp-bm-submit-bar">
                <input type="submit" name="wp_banner_manager_save" class="button button-primary button-large" value="Salvar Todas as Configurações" style="background: #4f46e5; border-color: #4f46e5;">
            </div>
        </form>
    </div>

    <script>
        function wpBmSwitchTab(tabId) {
            document.querySelectorAll('.wp-bm-tab-content').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.wp-bm-tab-btn').forEach(el => el.classList.remove('active'));
            document.getElementById(tabId).classList.add('active');
            event.currentTarget.classList.add('active');
            var hiddenField = document.getElementById('wp_banner_manager_active_tab');
            if (hiddenField) hiddenField.value = tabId;
        }

        // Restaurar aba ativa via parametro ?tab= na URL
        (function() {
            var params = new URLSearchParams(window.location.search);
            var tab = params.get('tab');
            if (tab && document.getElementById(tab)) {
                document.querySelectorAll('.wp-bm-tab-content').forEach(function(el) { el.classList.remove('active'); });
                document.querySelectorAll('.wp-bm-tab-btn').forEach(function(el) { el.classList.remove('active'); });
                document.getElementById(tab).classList.add('active');
                var btns = document.querySelectorAll('.wp-bm-tab-btn');
                for (var i = 0; i < btns.length; i++) {
                    if (btns[i].getAttribute('onclick') && btns[i].getAttribute('onclick').indexOf(tab) !== -1) {
                        btns[i].classList.add('active');
                    }
                }
                var hiddenField = document.getElementById('wp_banner_manager_active_tab');
                if (hiddenField) hiddenField.value = tab;
            }
        })();

        function wpBmCopyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                alert('Shortcode copiado! ' + text);
            });
        }

        // WP Media Uploader - cada botão tem seu próprio frame
        jQuery(document).ready(function($){
            $('.wp-bm-btn-upload').each(function() {
                var button = $(this);
                var wrapper = button.closest('.wp-bm-vaga');
                var input = wrapper.find('.wp-bm-img-url-input');
                var preview = wrapper.find('.wp-bm-preview-img');

                button.on('click', function(e) {
                    e.preventDefault();

                    // Cria um frame exclusivo para cada botão
                    var frame = wp.media({
                        title: 'Selecionar Imagem do Banner',
                        button: { text: 'Inserir Imagem' },
                        multiple: false
                    });

                    frame.on('select', function() {
                        var attachment = frame.state().get('selection').first().toJSON();
                        input.val(attachment.url);
                        preview.attr('src', attachment.url).show();
                    });

                    frame.open();
                });
            });

            $('.wp-bm-img-url-input').each(function(){
                if($(this).val() !== '') {
                    $(this).closest('.wp-bm-vaga').find('.wp-bm-preview-img').show();
                }
            });
        });
    </script>
    <?php
}

// ============================================================
// 9. Helper para renderizar os cartões de Posições
// ============================================================
function wp_banner_manager_render_position_card($key, $pos, $data) {
    $now = current_time('timestamp');
    ?>
    <div class="wp-bm-card">
        <div class="wp-bm-card-header">
            <h2><?php echo esc_html($pos['label']); ?></h2>
            <div style="display: flex; gap:10px; align-items: center;">
                <span style="font-size:12px; font-weight:600; color:#475569;">Configurar Tamanho (px):</span>
                <input type="number" name="dims[<?php echo $key; ?>][width]" value="<?php echo esc_attr($data[$key]['width']); ?>" style="width:70px; padding: 4px;" placeholder="L">
                <span style="color:#64748b;">x</span>
                <input type="number" name="dims[<?php echo $key; ?>][height]" value="<?php echo esc_attr($data[$key]['height']); ?>" style="width:70px; padding: 4px;" placeholder="A">
                <span class="wp-bm-shortcode-badge" onclick="wpBmCopyToClipboard('[wp_banner posicao=\'<?php echo $key; ?>\']')">
                    [wp_banner posicao="<?php echo $key; ?>"]
                </span>
            </div>
        </div>

        <div class="wp-bm-grid">
            <?php for ($i = 0; $i < 3; $i++) : 
                $banner = $data[$key]['banners'][$i];
                $field_prefix = "banner_{$key}_{$i}_";

                $status_label = 'Desativado';
                $status_class = 'inativo';

                if ( $banner['active'] ) {
                    if ( $banner['is_institutional'] ) {
                        $status_label = 'Institucional Ativo';
                        $status_class = 'ativo';
                    } else {
                        $start = !empty($banner['start_date']) ? strtotime($banner['start_date']) : false;
                        $end = !empty($banner['end_date']) ? strtotime($banner['end_date']) : false;
                        if ( $start && $end ) {
                            if ( $now < $start ) {
                                $status_label = 'Programado';
                                $status_class = 'programado';
                            } elseif ( $now >= $start && $now <= $end ) {
                                $status_label = 'Ativo';
                                $status_class = 'ativo';
                            } else {
                                $status_label = 'Expirado';
                                $status_class = 'expirado';
                            }
                        } else {
                            // Ativo sem datas configuradas - mostra como Ativo
                            $status_label = 'Ativo (sem data)';
                            $status_class = 'ativo';
                        }
                    }
                }
                ?>
                <div class="wp-bm-vaga">
                    <div class="wp-bm-vaga-title">
                        <span>Vaga <?php echo ($i + 1); ?></span>
                        <span class="wp-bm-status <?php echo $status_class; ?>"><?php echo $status_label; ?></span>
                    </div>

                    <div class="wp-bm-switch-group">
                        <span style="font-size:13px; font-weight:600; color:#1e293b;">Ativar Anúncio</span>
                        <label class="wp-bm-switch">
                            <input type="checkbox" name="<?php echo $field_prefix; ?>active" <?php checked($banner['active'], 1); ?>>
                            <span class="wp-bm-slider"></span>
                        </label>
                    </div>

                    <div class="wp-bm-field">
                        <label>Nome do Cliente / Identificador</label>
                        <input type="text" name="<?php echo $field_prefix; ?>client_name" value="<?php echo esc_attr($banner['client_name']); ?>" placeholder="Ex: Patrocinador X">
                    </div>

                    <div class="wp-bm-field">
                        <label>Imagem do Banner</label>
                        <input type="hidden" class="wp-bm-img-url-input" name="<?php echo $field_prefix; ?>image_url" value="<?php echo esc_url($banner['image_url']); ?>">
                        <button type="button" class="wp-bm-btn-upload">Selecionar Imagem</button>
                        <img class="wp-bm-preview-img" src="<?php echo esc_url($banner['image_url']); ?>" alt="">
                    </div>

                    <div class="wp-bm-field">
                        <label>Link de Destino (Redirect)</label>
                        <input type="text" name="<?php echo $field_prefix; ?>link" value="<?php echo esc_url($banner['link']); ?>" placeholder="https://site.com">
                    </div>

                    <div class="wp-bm-switch-group">
                        <span style="font-size:12px; font-weight:600; color:#475569;">Campanha Institucional (Sem expiração)</span>
                        <label class="wp-bm-switch">
                            <input type="checkbox" name="<?php echo $field_prefix; ?>is_institutional" <?php checked($banner['is_institutional'], 1); ?>>
                            <span class="wp-bm-slider"></span>
                        </label>
                    </div>

                    <div class="wp-bm-field">
                        <label>Data de Início da Campanha</label>
                        <input type="datetime-local" name="<?php echo $field_prefix; ?>start_date" value="<?php echo esc_attr($banner['start_date']); ?>">
                    </div>

                    <div class="wp-bm-field">
                        <label>Data de Fim da Campanha</label>
                        <input type="datetime-local" name="<?php echo $field_prefix; ?>end_date" value="<?php echo esc_attr($banner['end_date']); ?>">
                    </div>

                    <div class="wp-bm-stats-box">
                        <div class="wp-bm-stats-row">
                            <span>Visualizações:</span>
                            <span><?php echo number_format($banner['views']); ?></span>
                        </div>
                        <div class="wp-bm-stats-row">
                            <span>Cliques:</span>
                            <span><?php echo number_format($banner['clicks']); ?></span>
                        </div>
                        <div class="wp-bm-stats-row">
                            <span>Taxa de Cliques (CTR):</span>
                            <span><?php echo ($banner['views'] > 0) ? round(($banner['clicks'] / $banner['views']) * 100, 2) : 0; ?>%</span>
                        </div>
                        <div class="wp-bm-stats-actions">
                            <a href="<?php echo esc_url(add_query_arg(['wp_banner_download_report' => '1', 'position' => $key, 'index' => $i], home_url('/'))); ?>" class="wp-bm-action-link" target="_blank" title="Download Relatório PNG">Relatório</a>
                            
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=wp-banner-manager&wp_banner_reset_stats=1&position='.$key.'&index='.$i), 'wp_banner_reset_action', 'wp_banner_reset_nonce'); ?>" class="wp-bm-action-link reset" onclick="return confirm('Resetar as estatísticas de cliques e views desta vaga para 0?')">Resetar</a>
                            
                            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=wp-banner-manager&wp_banner_delete_ad=1&position='.$key.'&index='.$i), 'wp_banner_delete_action', 'wp_banner_delete_nonce'); ?>" class="wp-bm-action-link delete" onclick="return confirm('Deseja realmente EXCLUIR este anúncio? Isso vai apagar todas as informações, imagem, datas e zerar as métricas desta vaga de forma permanente.')">Excluir</a>
                        </div>
                    </div>
                </div>
            <?php endfor; ?>
        </div>
    </div>
    <?php
}

// ============================================================
// 10. Shortcode (renderiza placeholder, JS carrega via REST API)
// ============================================================
add_shortcode('wp_banner', 'wp_banner_manager_shortcode');
function wp_banner_manager_shortcode($atts) {
    $atts = shortcode_atts([
        'posicao' => ''
    ], $atts, 'wp_banner');

    $position = sanitize_text_field($atts['posicao']);
    if ( empty($position) ) return '';

    $positions = wp_banner_manager_get_positions();
    if ( ! isset($positions[$position]) ) return '';

    $data = wp_banner_manager_get_data();
    $width  = intval($data[$position]['width']);
    $height = intval($data[$position]['height']);

    wp_banner_manager_enqueue_slider_assets();

    // Apenas um placeholder — o JS preenche com conteúdo fresco via REST API
    $output  = '<div class="wp-banner-placeholder" ';
    $output .= 'data-position="' . esc_attr($position) . '" ';
    $output .= 'style="max-width:' . esc_attr($width) . 'px; aspect-ratio:' . esc_attr($width) . '/' . esc_attr($height) . ';">';
    $output .= '</div>';

    return $output;
}

// ============================================================
// 10b. REST API endpoint para renderizar banners (nunca cacheado)
// ============================================================
add_action('rest_api_init', 'wp_banner_manager_register_rest_routes');
function wp_banner_manager_register_rest_routes() {
    register_rest_route('wp-banner-manager/v1', '/render/(?P<position>[a-z0-9_]+)', [
        'methods'             => 'GET',
        'callback'            => 'wp_banner_manager_rest_render',
        'permission_callback' => '__return_true',
        'args' => [
            'position' => [
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ],
    ]);
}

function wp_banner_manager_rest_render($request) {
    $position = $request->get_param('position');
    $positions = wp_banner_manager_get_positions();

    if ( ! isset($positions[$position]) ) {
        return new WP_REST_Response(['html' => ''], 404);
    }

    wp_cache_delete('wp_banner_manager_ads', 'options');
    $data = wp_banner_manager_get_data();
    if ( ! isset($data[$position]) ) {
        return new WP_REST_Response(['html' => ''], 200);
    }

    $width  = intval($data[$position]['width']);
    $height = intval($data[$position]['height']);
    $all_banners = $data[$position]['banners'];

    $active_banners = [];
    $now = current_time('timestamp');

    foreach ($all_banners as $index => $banner) {
        if ( ! $banner['active'] || empty($banner['image_url']) ) {
            continue;
        }

        if ( $banner['is_institutional'] ) {
            $active_banners[] = ['index' => $index, 'data' => $banner];
            continue;
        }

        $start = !empty($banner['start_date']) ? strtotime($banner['start_date']) : false;
        $end   = !empty($banner['end_date'])   ? strtotime($banner['end_date'])   : false;

        if ( $start && $end ) {
            if ( $now >= $start && $now <= $end ) {
                $active_banners[] = ['index' => $index, 'data' => $banner];
            }
        } elseif ( $start && ! $end ) {
            if ( $now >= $start ) {
                $active_banners[] = ['index' => $index, 'data' => $banner];
            }
        } elseif ( ! $start && $end ) {
            if ( $now <= $end ) {
                $active_banners[] = ['index' => $index, 'data' => $banner];
            }
        } else {
            $active_banners[] = ['index' => $index, 'data' => $banner];
        }
    }

    if ( empty($active_banners) ) {
        return new WP_REST_Response(['html' => ''], 200);
    }

    // Incrementa visualizações
    foreach ($active_banners as $item) {
        $data[$position]['banners'][$item['index']]['views']++;
    }
    wp_cache_delete('wp_banner_manager_ads', 'options');
    update_option('wp_banner_manager_ads', $data);

    $slider_id = 'wp-bm-slider-' . esc_attr($position) . '-' . rand(100, 999);
    $html  = '<div id="' . $slider_id . '" class="wp-banner-slider-container" style="max-width:' . esc_attr($width) . 'px; aspect-ratio:' . esc_attr($width) . '/' . esc_attr($height) . ';">';
    $html .= '<div class="wp-banner-slider-wrapper">';

    foreach ($active_banners as $item) {
        $banner = $item['data'];
        $click_url = add_query_arg('wp_banner_click', $position . '||' . $item['index'], home_url('/'));

        $html .= '<div class="wp-banner-slide">';
        if ( ! empty($banner['link']) ) {
            $html .= '<a href="' . esc_url($click_url) . '" target="_blank" rel="nofollow">';
        }
        $html .= '<img src="' . esc_url($banner['image_url']) . '" alt="' . esc_attr($banner['client_name']) . '" loading="lazy">';
        if ( ! empty($banner['link']) ) {
            $html .= '</a>';
        }
        $html .= '</div>';
    }

    $html .= '</div>';
    $html .= '</div>';

    $response = new WP_REST_Response(['html' => $html], 200);
    $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    $response->header('Pragma', 'no-cache');
    return $response;
}

// ============================================================
// 11. Assets do slider (CSS via wp_enqueue, JS via wp_footer)
// ============================================================
add_action('wp_enqueue_scripts', 'wp_banner_manager_register_assets');
function wp_banner_manager_register_assets() {
    wp_register_style('wp-banner-manager-slider', false, [], '2.8');
    wp_add_inline_style('wp-banner-manager-slider', '
        .wp-banner-placeholder {
            width: 100%;
            margin: 15px auto;
        }
        .wp-banner-slider-container {
            position: relative;
            overflow: hidden;
            width: 100%;
            margin: 15px auto;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            background: transparent;
        }
        .wp-banner-slider-wrapper {
            display: flex;
            transition: transform 0.6s cubic-bezier(0.25, 1, 0.5, 1);
            width: 100%;
            height: 100%;
        }
        .wp-banner-slide {
            min-width: 100%;
            width: 100%;
            height: 100%;
            flex-shrink: 0;
        }
        .wp-banner-slide img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .wp-banner-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(15, 23, 42, 0.45);
            color: #ffffff;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: background 0.3s, opacity 0.3s;
            z-index: 10;
            opacity: 0;
            pointer-events: none;
        }
        .wp-banner-slider-container:hover .wp-banner-arrow {
            opacity: 1;
            pointer-events: auto;
        }
        .wp-banner-arrow:hover {
            background: rgba(15, 23, 42, 0.85);
        }
        .wp-banner-prev {
            left: 10px;
        }
        .wp-banner-next {
            right: 10px;
        }
    ');
}

function wp_banner_manager_enqueue_slider_assets() {
    wp_enqueue_style('wp-banner-manager-slider');
    if ( ! has_action('wp_footer', 'wp_banner_manager_print_slider_js') ) {
        add_action('wp_footer', 'wp_banner_manager_print_slider_js');
    }
}

function wp_banner_manager_print_slider_js() {
    $rest_url = esc_url_raw(rest_url('wp-banner-manager/v1/render/'));
    ?>
    <script>
    (function() {
        var WP_BANNER_REST = '<?php echo $rest_url; ?>';

        function wpBannerSliderInit() {
            var sliders = document.querySelectorAll('.wp-banner-slider-container');
            for (var s = 0; s < sliders.length; s++) {
                (function(slider) {
                    if (slider.dataset.wpBannerInit) return;
                    slider.dataset.wpBannerInit = '1';

                    var wrapper = slider.querySelector('.wp-banner-slider-wrapper');
                    var slides = slider.querySelectorAll('.wp-banner-slide');
                    if (slides.length <= 1) return;

                    var prevBtn = document.createElement('button');
                    prevBtn.className = 'wp-banner-arrow wp-banner-prev';
                    prevBtn.innerHTML = '&#10094;';
                    prevBtn.type = 'button';

                    var nextBtn = document.createElement('button');
                    nextBtn.className = 'wp-banner-arrow wp-banner-next';
                    nextBtn.innerHTML = '&#10095;';
                    nextBtn.type = 'button';

                    slider.appendChild(prevBtn);
                    slider.appendChild(nextBtn);

                    var currentIndex = 0;
                    var slideInterval = null;
                    var intervalTime = 5000;

                    function showSlide(index) {
                        if (index >= slides.length) {
                            currentIndex = 0;
                        } else if (index < 0) {
                            currentIndex = slides.length - 1;
                        } else {
                            currentIndex = index;
                        }
                        wrapper.style.transform = 'translateX(-' + (currentIndex * 100) + '%)';
                    }

                    function startTimer() {
                        if (!slideInterval) {
                            slideInterval = setInterval(function() {
                                showSlide(currentIndex + 1);
                            }, intervalTime);
                        }
                    }

                    function stopTimer() {
                        if (slideInterval) {
                            clearInterval(slideInterval);
                            slideInterval = null;
                        }
                    }

                    startTimer();

                    slider.addEventListener('mouseenter', stopTimer);
                    slider.addEventListener('mouseleave', startTimer);

                    prevBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        showSlide(currentIndex - 1);
                    });

                    nextBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        showSlide(currentIndex + 1);
                    });
                })(sliders[s]);
            }
        }

        function wpBannerLoadFromAPI() {
            var placeholders = document.querySelectorAll('.wp-banner-placeholder');
            for (var p = 0; p < placeholders.length; p++) {
                (function(el) {
                    var position = el.getAttribute('data-position');
                    if (!position) return;

                    var url = WP_BANNER_REST + encodeURIComponent(position) + '?_=' + Date.now();

                    var xhr = new XMLHttpRequest();
                    xhr.open('GET', url, true);
                    xhr.onreadystatechange = function() {
                        if (xhr.readyState === 4 && xhr.status === 200) {
                            try {
                                var resp = JSON.parse(xhr.responseText);
                                if (resp.html) {
                                    el.innerHTML = resp.html;
                                    wpBannerSliderInit();
                                }
                            } catch(e) {}
                        }
                    };
                    xhr.send();
                })(placeholders[p]);
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', wpBannerLoadFromAPI);
        } else {
            wpBannerLoadFromAPI();
        }
    })();
    </script>
    <?php
}

// Compatibilidade: função legada retorna vazio (assets agora via hooks)
function wp_banner_manager_get_frontend_assets() {
    wp_banner_manager_enqueue_slider_assets();
    return '';
}
