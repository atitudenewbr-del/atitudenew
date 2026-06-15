<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   TEMPLATE - PÁGINA DE CANCELAMENTO
===================================================== */

function cv_render_checkout_cancel() {
    $protocolo = sanitize_text_field($_GET['protocolo'] ?? '');

    ob_start();
    ?>
    <div class="cv-checkout-wrapper">
        <div class="cv-checkout-header">
            <img src="https://assinante.atitudenew.com/wp-content/uploads/2026/01/logo-atitudenew-portal-3D.png" alt="AtitudeNew" class="cv-checkout-logo">
        </div>

        <div class="cv-success-content" style="text-align:center;padding:60px 20px;">
            <div style="width:80px;height:80px;background:#ef4444;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:40px;color:#fff;">✗</div>
            <h2 style="font-size:28px;margin-bottom:10px;">Pagamento Cancelado</h2>
            <p style="color:#666;font-size:16px;margin-bottom:30px;">Seu pagamento foi cancelado. O anuncio nao foi publicado.</p>

            <?php if ($protocolo): ?>
            <p style="color:#999;font-size:14px;">Protocolo: <code><?php echo esc_html($protocolo); ?></code></p>
            <?php endif; ?>

            <div style="margin-top:30px;">
                <a href="<?php echo home_url('/classificados/novo/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:14px 40px;text-decoration:none;margin-right:10px;">
                    Tentar Novamente
                </a>
                <a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-outline" style="display:inline-block;padding:14px 40px;text-decoration:none;">
                    Voltar ao Inicio
                </a>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
