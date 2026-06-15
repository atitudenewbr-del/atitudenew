<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   ADMIN - GERENCIAMENTO DE PLANOS E SELOS
===================================================== */

function cv_admin_planos_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso negado.');
    }

    $mensagem = '';

    // Salvar planos
    if (isset($_POST['salvar_planos']) && wp_verify_nonce($_POST['_cv_nonce'], 'cv_salvar_planos')) {
        $planos = [
            'plano_a' => [
                'nome'       => sanitize_text_field($_POST['a_nome'] ?? 'Essencial'),
                'duracao'    => sanitize_text_field($_POST['a_duracao'] ?? '30 dias'),
                'preco'      => floatval($_POST['a_preco'] ?? 19.90),
                'valor'      => 'R$ ' . number_format(floatval($_POST['a_preco'] ?? 19.90), 2, ',', '.'),
                'descricao'  => sanitize_textarea_field($_POST['a_descricao'] ?? ''),
                'beneficios' => sanitize_textarea_field($_POST['a_beneficios'] ?? ''),
            ],
            'plano_b' => [
                'nome'       => sanitize_text_field($_POST['b_nome'] ?? 'Destaque'),
                'duracao'    => sanitize_text_field($_POST['b_duracao'] ?? '60 dias'),
                'preco'      => floatval($_POST['b_preco'] ?? 49.90),
                'valor'      => 'R$ ' . number_format(floatval($_POST['b_preco'] ?? 49.90), 2, ',', '.'),
                'descricao'  => sanitize_textarea_field($_POST['b_descricao'] ?? ''),
                'beneficios' => sanitize_textarea_field($_POST['b_beneficios'] ?? ''),
            ],
            'plano_c' => [
                'nome'       => sanitize_text_field($_POST['c_nome'] ?? 'Premium'),
                'duracao'    => sanitize_text_field($_POST['c_duracao'] ?? '90 dias'),
                'preco'      => floatval($_POST['c_preco'] ?? 89.90),
                'valor'      => 'R$ ' . number_format(floatval($_POST['c_preco'] ?? 89.90), 2, ',', '.'),
                'descricao'  => sanitize_textarea_field($_POST['c_descricao'] ?? ''),
                'beneficios' => sanitize_textarea_field($_POST['c_beneficios'] ?? ''),
            ],
        ];
        update_option('cv_planos', $planos);
        wp_redirect(add_query_arg('cv_saved', 'planos', remove_query_arg(['cv_saved'])));
        exit;
    }

    // Salvar selos
    if (isset($_POST['salvar_selos']) && wp_verify_nonce($_POST['_cv_nonce_selos'], 'cv_salvar_selos')) {
        $selos = [];
        if (!empty($_POST['selo_id'])) {
            foreach ($_POST['selo_id'] as $i => $selo_id) {
                $selo_id = sanitize_key($selo_id);
                if (empty($selo_id)) continue;
                $selos[$selo_id] = [
                    'nome'       => sanitize_text_field($_POST['selo_nome'][$i] ?? ''),
                    'duracao'    => sanitize_text_field($_POST['selo_duracao'][$i] ?? '30 dias'),
                    'preco'      => floatval($_POST['selo_preco'][$i] ?? 0),
                    'tipo'       => sanitize_text_field($_POST['selo_tipo'][$i] ?? ''),
                    'descricao'  => sanitize_textarea_field($_POST['selo_descricao'][$i] ?? ''),
                    'beneficios' => sanitize_textarea_field($_POST['selo_beneficios'][$i] ?? ''),
                ];
            }
        }
        update_option('cv_selos', $selos);
        wp_redirect(add_query_arg('cv_saved', 'selos', remove_query_arg(['cv_saved'])));
        exit;
    }

    if (isset($_GET['cv_saved'])) {
        $tipo = sanitize_text_field($_GET['cv_saved']);
        if ($tipo === 'planos') $mensagem = '<div class="notice notice-success"><p>Planos atualizados com sucesso!</p></div>';
        if ($tipo === 'selos') $mensagem = '<div class="notice notice-success"><p>Selos atualizados com sucesso!</p></div>';
    }

    $planos = cv_get_planos();
    $selos = cv_get_selos();
    ?>
    <div class="wrap">
        <h1>Gerenciamento de Planos e Selos</h1>
        <?php echo $mensagem; ?>

        <h2 class="nav-tab-wrapper">
            <a href="#planos" class="nav-tab nav-tab-active" onclick="cvShowTab('planos',this)">Planos</a>
            <a href="#selos" class="nav-tab" onclick="cvShowTab('selos',this)">Selos / Adicionais</a>
        </h2>

        <!-- TAB PLANOS -->
        <div id="cv-tab-planos" class="cv-tab-content" style="display:block">
            <form method="post">
                <?php wp_nonce_field('cv_salvar_planos', '_cv_nonce'); ?>

                <?php
                $labels = ['a' => 'plano_a', 'b' => 'plano_b', 'c' => 'plano_c'];
                foreach ($labels as $prefix => $plano_id):
                    $p = $planos[$plano_id] ?? [];
                ?>
                <div class="cv-admin-card" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;">
                    <h3 style="margin-top:0;"><?php echo esc_html($p['nome'] ?? ucfirst($plano_id)); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th><label>Nome</label></th>
                            <td><input type="text" name="<?php echo $prefix; ?>_nome" value="<?php echo esc_attr($p['nome'] ?? ''); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label>Duração</label></th>
                            <td><input type="text" name="<?php echo $prefix; ?>_duracao" value="<?php echo esc_attr($p['duracao'] ?? ''); ?>" class="regular-text" placeholder="30 dias"></td>
                        </tr>
                        <tr>
                            <th><label>Preço (R$)</label></th>
                            <td><input type="number" step="0.01" name="<?php echo $prefix; ?>_preco" value="<?php echo esc_attr($p['preco'] ?? 0); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th><label>Descrição</label></th>
                            <td><textarea name="<?php echo $prefix; ?>_descricao" rows="2" class="large-text"><?php echo esc_textarea($p['descricao'] ?? ''); ?></textarea></td>
                        </tr>
                        <tr>
                            <th><label>Benefícios</label></th>
                            <td>
                                <textarea name="<?php echo $prefix; ?>_beneficios" rows="4" class="large-text" placeholder="Um benefício por linha"><?php echo esc_textarea($p['beneficios'] ?? ''); ?></textarea>
                                <p class="description">Um benefício por linha. Aparecerá no painel do anunciante.</p>
                            </td>
                        </tr>
                    </table>
                </div>
                <?php endforeach; ?>

                <?php submit_button('Salvar Planos', 'primary', 'salvar_planos'); ?>
            </form>
        </div>

        <!-- TAB SELOS -->
        <div id="cv-tab-selos" class="cv-tab-content" style="display:none">
            <form method="post">
                <?php wp_nonce_field('cv_salvar_selos', '_cv_nonce_selos'); ?>

                <div id="cv-selos-container">
                    <?php
                    $idx = 0;
                    foreach ($selos as $selo_id => $selo):
                    ?>
                    <div class="cv-admin-card cv-selo-item" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;position:relative;">
                        <button type="button" class="button cv-remove-selo" style="position:absolute;top:10px;right:10px;color:red;" onclick="this.parentElement.remove()">Remover</button>
                        <h3 style="margin-top:0;"><?php echo esc_html($selo['nome']); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th><label>ID do Selo</label></th>
                                <td><input type="text" name="selo_id[]" value="<?php echo esc_attr($selo_id); ?>" class="regular-text" readonly></td>
                            </tr>
                            <tr>
                                <th><label>Nome</label></th>
                                <td><input type="text" name="selo_nome[]" value="<?php echo esc_attr($selo['nome']); ?>" class="regular-text"></td>
                            </tr>
                            <tr>
                                <th><label>Duração</label></th>
                                <td><input type="text" name="selo_duracao[]" value="<?php echo esc_attr($selo['duracao']); ?>" class="regular-text" placeholder="30 dias"></td>
                            </tr>
                            <tr>
                                <th><label>Preço (R$)</label></th>
                                <td><input type="number" step="0.01" name="selo_preco[]" value="<?php echo esc_attr($selo['preco']); ?>" class="regular-text"></td>
                            </tr>
                            <tr>
                                <th><label>Tipo</label></th>
                                <td>
                                    <select name="selo_tipo[]" class="regular-text">
                                        <option value="verificado" <?php selected($selo['tipo'] ?? '', 'verificado'); ?>>Verificado</option>
                                        <option value="destaque_home" <?php selected($selo['tipo'] ?? '', 'destaque_home'); ?>>Destaque Home</option>
                                        <option value="selo_premium" <?php selected($selo['tipo'] ?? '', 'selo_premium'); ?>>Selo Premium</option>
                                        <option value="banner_patrocinado" <?php selected($selo['tipo'] ?? '', 'banner_patrocinado'); ?>>Banner Patrocinado</option>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <th><label>Descrição</label></th>
                                <td><textarea name="selo_descricao[]" rows="2" class="large-text"><?php echo esc_textarea($selo['descricao'] ?? ''); ?></textarea></td>
                            </tr>
                            <tr>
                                <th><label>Benefícios</label></th>
                                <td>
                                    <textarea name="selo_beneficios[]" rows="3" class="large-text" placeholder="Um benefício por linha"><?php echo esc_textarea($selo['beneficios'] ?? ''); ?></textarea>
                                    <p class="description">Um benefício por linha. Aparecerá no painel do anunciante.</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    <?php $idx++; endforeach; ?>
                </div>

                <p>
                    <button type="button" class="button button-secondary" id="cv-add-selo">+ Adicionar Novo Selo</button>
                </p>

                <?php submit_button('Salvar Selos', 'primary', 'salvar_selos'); ?>
            </form>
        </div>

        <script>
        function cvShowTab(tab, el) {
            document.querySelectorAll('.cv-tab-content').forEach(function(t){ t.style.display='none'; });
            document.querySelectorAll('.nav-tab').forEach(function(t){ t.classList.remove('nav-tab-active'); });
            document.getElementById('cv-tab-'+tab).style.display='block';
            el.classList.add('nav-tab-active');
        }

        document.getElementById('cv-add-selo').addEventListener('click', function() {
            var id = 'selo_' + Date.now();
            var html = '<div class="cv-admin-card cv-selo-item" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:8px;position:relative;">'
                + '<button type="button" class="button cv-remove-selo" style="position:absolute;top:10px;right:10px;color:red;" onclick="this.parentElement.remove()">Remover</button>'
                + '<h3 style="margin-top:0;">Novo Selo</h3>'
                + '<table class="form-table">'
                + '<tr><th>ID do Selo</th><td><input type="text" name="selo_id[]" value="' + id + '" class="regular-text"></td></tr>'
                + '<tr><th>Nome</th><td><input type="text" name="selo_nome[]" value="" class="regular-text"></td></tr>'
                + '<tr><th>Duração</th><td><input type="text" name="selo_duracao[]" value="30 dias" class="regular-text"></td></tr>'
                + '<tr><th>Preço (R$)</th><td><input type="number" step="0.01" name="selo_preco[]" value="0" class="regular-text"></td></tr>'
                + '<tr><th>Tipo</th><td><select name="selo_tipo[]" class="regular-text"><option value="verificado">Verificado</option><option value="destaque_home">Destaque Home</option><option value="selo_premium">Selo Premium</option><option value="banner_patrocinado">Banner Patrocinado</option></select></td></tr>'
                + '<tr><th>Descrição</th><td><textarea name="selo_descricao[]" rows="2" class="large-text"></textarea></td></tr>'
                + '<tr><th>Benefícios</th><td><textarea name="selo_beneficios[]" rows="3" class="large-text" placeholder="Um benefício por linha"></textarea></td></tr>'
                + '</table></div>';
            document.getElementById('cv-selos-container').insertAdjacentHTML('beforeend', html);
        });
        </script>
    </div>
    <?php
}
