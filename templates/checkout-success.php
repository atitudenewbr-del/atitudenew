<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   TEMPLATE - PÁGINA DE SUCESSO
===================================================== */

function cv_render_checkout_success() {
    $protocolo = sanitize_text_field($_GET['protocolo'] ?? '');

    if (empty($protocolo)) {
        return '<div class="cv-checkout-wrapper"><div class="cv-alert cv-alert-error">Protocolo não encontrado.</div></div>';
    }

    $anuncio = cv_buscar_anuncio_por_protocolo($protocolo);

    ob_start();
    ?>
    <div class="cv-checkout-wrapper">
        <div class="cv-checkout-header">
            <img src="https://assinante.atitudenew.com/wp-content/uploads/2026/01/logo-atitudenew-portal-3D.png" alt="AtitudeNew" class="cv-checkout-logo">
        </div>

        <div class="cv-success-content" style="text-align:center;padding:60px 20px;">
            <div class="cv-success-icon" style="width:80px;height:80px;background:#10b981;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:40px;color:#fff;">✓</div>
            <h2 style="font-size:28px;margin-bottom:10px;">Pagamento Confirmado!</h2>
            <p style="color:#666;font-size:16px;margin-bottom:30px;">Seu anuncio foi publicado com sucesso.</p>

            <?php if ($anuncio): ?>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:24px;max-width:400px;margin:0 auto 30px;">
                <div style="margin-bottom:12px;">
                    <span style="color:#666;">Protocolo:</span>
                    <strong style="font-family:monospace;font-size:16px;"><?php echo esc_html($anuncio->protocolo); ?></strong>
                </div>
                <div style="margin-bottom:12px;">
                    <span style="color:#666;">Titulo:</span>
                    <strong><?php echo esc_html($anuncio->titulo); ?></strong>
                </div>
                <div style="margin-bottom:12px;">
                    <span style="color:#666;">Plano:</span>
                    <strong><?php echo esc_html($anuncio->plano); ?></strong>
                </div>
                <div style="margin-bottom:12px;">
                    <span style="color:#666;">Valor Total:</span>
                    <strong style="color:#10b981;">R$ <?php echo number_format($anuncio->valor_total, 2, ',', '.'); ?></strong>
                </div>
                <div>
                    <span style="color:#666;">Status:</span>
                    <span style="background:#10b981;color:#fff;padding:3px 10px;border-radius:4px;font-size:12px;font-weight:bold;">
                        <?php echo esc_html($anuncio->status_anuncio); ?>
                    </span>
                </div>
            </div>
            <?php endif; ?>

            <a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-primary" style="display:inline-block;padding:14px 40px;text-decoration:none;">
                Ver Classificados
            </a>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
