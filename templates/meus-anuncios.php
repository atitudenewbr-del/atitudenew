<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   TEMPLATE - MEUS ANÚNCIOS
===================================================== */

function cv_render_meus_anuncios() {
    if (!is_user_logged_in()) {
        return '<div class="cv-checkout-wrapper"><div class="cv-alert cv-alert-error">Voce precisa estar logado para ver seus anuncios. <a href="' . wp_login_url(get_permalink()) . '">Fazer login</a></div></div>';
    }

    global $wpdb;
    $table_anuncios = $wpdb->prefix . 'cv_anuncios';
    $table_clientes = $wpdb->prefix . 'cv_clientes';
    $user_id = get_current_user_id();

    $anuncios = $wpdb->get_results($wpdb->prepare(
        "SELECT a.* FROM $table_anuncios a
         INNER JOIN $table_clientes c ON a.cliente_id = c.id
         WHERE c.user_id = %d
         ORDER BY a.created_at DESC",
        $user_id
    ));

    ob_start();
    ?>
    <div class="cv-checkout-wrapper">
        <div class="cv-checkout-header" style="margin-bottom:30px;">
            <h1 class="cv-checkout-title" style="font-size:24px;">Meus Anuncios</h1>
        </div>

        <?php if (empty($anuncios)): ?>
            <div style="text-align:center;padding:60px 20px;">
                <p style="color:#666;font-size:16px;margin-bottom:20px;">Voce ainda nao possui anuncios.</p>
                <a href="<?php echo home_url('/classificados/novo/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:14px 40px;text-decoration:none;">
                    Criar Primeiro Anuncio
                </a>
            </div>
        <?php else: ?>
            <div class="cv-meus-anuncios-grid">
                <?php foreach ($anuncios as $a): ?>
                <div class="cv-meu-anuncio-card">
                    <div class="cv-meu-anuncio-header">
                        <code class="cv-protocolo"><?php echo esc_html($a->protocolo); ?></code>
                        <?php
                        $status_labels = [
                            'PUBLICADO' => ['cor' => '#10b981', 'texto' => 'Publicado'],
                            'AGUARDANDO_PAGAMENTO' => ['cor' => '#f59e0b', 'texto' => 'Aguardando Pagamento'],
                            'CANCELADO' => ['cor' => '#ef4444', 'texto' => 'Cancelado'],
                            'EXPIRADO' => ['cor' => '#6b7280', 'texto' => 'Expirado'],
                        ];
                        $s = $status_labels[$a->status_anuncio] ?? ['cor' => '#666', 'texto' => $a->status_anuncio];
                        ?>
                        <span style="background:<?php echo $s['cor']; ?>;color:#fff;padding:3px 8px;border-radius:4px;font-size:11px;font-weight:bold;">
                            <?php echo esc_html($s['texto']); ?>
                        </span>
                    </div>
                    <h3 class="cv-meu-anuncio-titulo"><?php echo esc_html($a->titulo); ?></h3>
                    <div class="cv-meu-anuncio-info">
                        <span>Plano: <strong><?php echo esc_html($a->plano); ?></strong></span>
                        <span>Valor: <strong>R$ <?php echo number_format($a->valor_total, 2, ',', '.'); ?></strong></span>
                    </div>
                    <div class="cv-meu-anuncio-datas">
                        <span>Criado: <?php echo date('d/m/Y', strtotime($a->created_at)); ?></span>
                        <?php if ($a->expires_at): ?>
                        <span>Expira: <?php echo date('d/m/Y', strtotime($a->expires_at)); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div style="text-align:center;margin-top:30px;">
                <a href="<?php echo home_url('/classificados/novo/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:12px 30px;text-decoration:none;">
                    + Novo Anuncio
                </a>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
