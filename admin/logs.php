<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   ADMIN - LOGS FINANCEIROS
===================================================== */

function cv_admin_logs_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }

    $filtros = [];
    if (!empty($_GET['filtro_protocolo'])) $filtros['protocolo'] = sanitize_text_field($_GET['filtro_protocolo']);
    if (!empty($_GET['filtro_tipo']))      $filtros['tipo'] = sanitize_text_field($_GET['filtro_tipo']);
    if (!empty($_GET['filtro_evento']))    $filtros['evento'] = sanitize_text_field($_GET['filtro_evento']);

    $page = max(1, intval($_GET['paged'] ?? 1));
    $per_page = 50;
    $offset = ($page - 1) * $per_page;

    $logs = cv_buscar_logs($filtros, $per_page, $offset);
    ?>
    <div class="wrap">
        <h1>Logs Financeiros</h1>

        <!-- Filtros -->
        <div style="background:#fff;padding:15px;border:1px solid #ccd0d4;border-radius:8px;margin:15px 0;">
            <form method="get" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;">
                <input type="hidden" name="page" value="cv-marketplace-logs">
                <div>
                    <label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px;">Protocolo</label>
                    <input type="text" name="filtro_protocolo" value="<?php echo esc_attr($filtros['protocolo'] ?? ''); ?>" placeholder="AN202600000001" style="width:160px;">
                </div>
                <div>
                    <label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px;">Tipo</label>
                    <select name="filtro_tipo" style="width:120px;">
                        <option value="">Todos</option>
                        <option value="info" <?php selected($filtros['tipo'] ?? '', 'info'); ?>>Info</option>
                        <option value="erro" <?php selected($filtros['tipo'] ?? '', 'erro'); ?>>Erro</option>
                        <option value="sucesso" <?php selected($filtros['tipo'] ?? '', 'sucesso'); ?>>Sucesso</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;font-weight:bold;font-size:12px;margin-bottom:4px;">Evento</label>
                    <input type="text" name="filtro_evento" value="<?php echo esc_attr($filtros['evento'] ?? ''); ?>" placeholder="webhook, pagamento..." style="width:160px;">
                </div>
                <button type="submit" class="button button-primary">Filtrar</button>
                <a href="<?php echo admin_url('admin.php?page=cv-marketplace-logs'); ?>" class="button">Limpar</a>
            </form>
        </div>

        <!-- Tabela de logs -->
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:50px;">ID</th>
                    <th style="width:140px;">Protocolo</th>
                    <th style="width:200px;">Evento</th>
                    <th style="width:80px;">Tipo</th>
                    <th>Status</th>
                    <th style="width:120px;">IP</th>
                    <th style="width:150px;">Data</th>
                    <th style="width:80px;">Detalhes</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="8" style="text-align:center;">Nenhum log encontrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo $log->id; ?></td>
                        <td><code style="font-size:11px;"><?php echo esc_html($log->protocolo ?: '-'); ?></code></td>
                        <td><?php echo esc_html($log->evento); ?></td>
                        <td>
                            <?php
                            $tipo_colors = ['info' => '#2563eb', 'erro' => '#ef4444', 'sucesso' => '#10b981'];
                            $cor = $tipo_colors[$log->tipo] ?? '#666';
                            ?>
                            <span style="background:<?php echo $cor; ?>;color:#fff;padding:2px 6px;border-radius:3px;font-size:10px;font-weight:bold;">
                                <?php echo strtoupper($log->tipo); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;"><?php echo esc_html($log->status ?: '-'); ?></td>
                        <td style="font-size:11px;"><?php echo esc_html($log->ip_origem ?: '-'); ?></td>
                        <td style="font-size:12px;"><?php echo date('d/m/Y H:i:s', strtotime($log->created_at)); ?></td>
                        <td>
                            <?php if ($log->json_recebido || $log->json_enviado): ?>
                            <button type="button" class="button button-small" onclick="cvShowLogDetail(<?php echo $log->id; ?>)">Ver</button>
                            <div id="cv-log-<?php echo $log->id; ?>" style="display:none;position:fixed;top:10%;left:10%;width:80%;max-height:70vh;overflow:auto;background:#fff;border:2px solid #ccd0d4;border-radius:8px;padding:20px;z-index:9999;box-shadow:0 10px 30px rgba(0,0,0,.3);">
                                <button onclick="document.getElementById('cv-log-<?php echo $log->id; ?>').style.display='none'" style="float:right;" class="button">Fechar</button>
                                <h3>Log #<?php echo $log->id; ?> - <?php echo esc_html($log->evento); ?></h3>
                                <?php if ($log->json_enviado): ?>
                                <h4>Enviado:</h4>
                                <pre style="background:#f5f5f5;padding:10px;border-radius:4px;overflow:auto;max-height:200px;font-size:11px;"><?php echo esc_html(json_encode(json_decode($log->json_enviado), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                                <?php endif; ?>
                                <?php if ($log->json_recebido): ?>
                                <h4>Recebido:</h4>
                                <pre style="background:#f5f5f5;padding:10px;border-radius:4px;overflow:auto;max-height:200px;font-size:11px;"><?php echo esc_html(json_encode(json_decode($log->json_recebido), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                            -
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (count($logs) >= $per_page): ?>
        <div class="tablenav bottom">
            <div class="tablenav-pages">
                <?php if ($page > 1): ?>
                <a href="<?php echo add_query_arg('paged', $page - 1); ?>" class="button">&laquo; Anterior</a>
                <?php endif; ?>
                <span class="paging-input">Página <?php echo $page; ?></span>
                <a href="<?php echo add_query_arg('paged', $page + 1); ?>" class="button">Próxima &raquo;</a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
    function cvShowLogDetail(id) {
        document.getElementById('cv-log-' + id).style.display = 'block';
    }
    </script>
    <?php
}
