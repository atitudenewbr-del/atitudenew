<?php
if (!defined('ABSPATH')) exit;

/* =====================================================
   TEMPLATE - CHECKOUT PROFISSIONAL
   Design moderno SaaS/Marketplace
===================================================== */

function cv_render_checkout($atts = []) {
    $planos = cv_get_planos();
    $selos = cv_get_selos();
    $config = cv_get_pagbank_config();
    $gateway_config = cv_get_gateway_config();

    // Dados pré-preenchidos do usuário logado
    $current_user = wp_get_current_user();
    $user_nome = $current_user->display_name ?? '';
    $user_email = $current_user->user_email ?? '';

    ob_start();
    ?>
    <div id="cv-checkout-app" class="cv-checkout-wrapper">
        <!-- HEADER -->
        <div class="cv-checkout-header">
            <img src="https://assinante.atitudenew.com/wp-content/uploads/2026/01/logo-atitudenew-portal-3D.png" alt="AtitudeNew" class="cv-checkout-logo">
            <h1 class="cv-checkout-title">Publique seu anuncio e alcance novos clientes.</h1>
            <p class="cv-checkout-subtitle">Escolha seu plano, preencha seus dados e comece a anunciar agora mesmo.</p>
        </div>

        <!-- INDICADOR DE ETAPAS -->
        <div class="cv-checkout-steps">
            <div class="cv-step active" data-step="1">
                <span class="cv-step-number">1</span>
                <span class="cv-step-label">Dados</span>
            </div>
            <div class="cv-step-line"></div>
            <div class="cv-step" data-step="2">
                <span class="cv-step-number">2</span>
                <span class="cv-step-label">Anuncio</span>
            </div>
            <div class="cv-step-line"></div>
            <div class="cv-step" data-step="3">
                <span class="cv-step-number">3</span>
                <span class="cv-step-label">Plano</span>
            </div>
            <div class="cv-step-line"></div>
            <div class="cv-step" data-step="4">
                <span class="cv-step-number">4</span>
                <span class="cv-step-label">Pagamento</span>
            </div>
        </div>

        <form id="cv-checkout-form" class="cv-checkout-form" method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('cv_checkout_nonce', '_cv_checkout_nonce'); ?>

            <!-- ETAPA 1: DADOS DO ANUNCIANTE -->
            <div class="cv-checkout-section cv-section-active" id="cv-section-1">
                <h2 class="cv-section-title">Dados do Anunciante</h2>

                <div class="cv-form-row">
                    <div class="cv-form-group cv-full">
                        <label class="cv-label">Nome Completo <span class="cv-required">*</span></label>
                        <input type="text" name="nome" id="cv_nome" class="cv-input" required value="<?php echo esc_attr($user_nome); ?>" placeholder="Seu nome completo">
                        <span class="cv-field-error" id="cv_nome_error"></span>
                    </div>
                </div>

                <div class="cv-form-row cv-row-2">
                    <div class="cv-form-group">
                        <label class="cv-label">CPF <span class="cv-required">*</span></label>
                        <input type="text" name="cpf" id="cv_cpf" class="cv-input" required placeholder="000.000.000-00" maxlength="14">
                        <span class="cv-field-error" id="cv_cpf_error"></span>
                    </div>
                    <div class="cv-form-group">
                        <label class="cv-label">E-mail <span class="cv-required">*</span></label>
                        <input type="email" name="email" id="cv_email" class="cv-input" required value="<?php echo esc_attr($user_email); ?>" placeholder="seu@email.com">
                        <span class="cv-field-error" id="cv_email_error"></span>
                    </div>
                </div>

                <div class="cv-form-row cv-row-2">
                    <div class="cv-form-group">
                        <label class="cv-label">Telefone <span class="cv-required">*</span></label>
                        <input type="tel" name="telefone" id="cv_telefone" class="cv-input" required placeholder="(00) 00000-0000" maxlength="15">
                        <span class="cv-field-error" id="cv_telefone_error"></span>
                    </div>
                    <div class="cv-form-group">
                        <label class="cv-label">CEP</label>
                        <input type="text" name="cep" id="cv_cep" class="cv-input" placeholder="00000-000" maxlength="9">
                    </div>
                </div>

                <div class="cv-form-row cv-row-2">
                    <div class="cv-form-group">
                        <label class="cv-label">Cidade</label>
                        <input type="text" name="cidade" id="cv_cidade" class="cv-input" placeholder="Sua cidade">
                    </div>
                    <div class="cv-form-group">
                        <label class="cv-label">Estado</label>
                        <select name="estado" id="cv_estado" class="cv-input">
                            <option value="">Selecione</option>
                            <option value="AC">AC</option><option value="AL">AL</option><option value="AP">AP</option>
                            <option value="AM">AM</option><option value="BA">BA</option><option value="CE">CE</option>
                            <option value="DF">DF</option><option value="ES">ES</option><option value="GO">GO</option>
                            <option value="MA">MA</option><option value="MT">MT</option><option value="MS">MS</option>
                            <option value="MG">MG</option><option value="PA">PA</option><option value="PB">PB</option>
                            <option value="PR">PR</option><option value="PE">PE</option><option value="PI">PI</option>
                            <option value="RJ">RJ</option><option value="RN">RN</option><option value="RS">RS</option>
                            <option value="RO">RO</option><option value="RR">RR</option><option value="SC">SC</option>
                            <option value="SP">SP</option><option value="SE">SE</option><option value="TO">TO</option>
                        </select>
                    </div>
                </div>

                <div class="cv-form-actions">
                    <button type="button" class="cv-btn cv-btn-primary cv-btn-next" onclick="cvNextStep(2)">
                        Continuar <span class="cv-btn-arrow">&rarr;</span>
                    </button>
                </div>
            </div>

            <!-- ETAPA 2: DADOS DO ANÚNCIO -->
            <div class="cv-checkout-section" id="cv-section-2">
                <h2 class="cv-section-title">Dados do Anuncio</h2>

                <div class="cv-form-row">
                    <div class="cv-form-group cv-full">
                        <label class="cv-label">Titulo do Anuncio <span class="cv-required">*</span></label>
                        <input type="text" name="titulo" id="cv_titulo" class="cv-input" required placeholder="Ex: Restaurante Italiano no Centro">
                    </div>
                </div>

                <div class="cv-form-row">
                    <div class="cv-form-group cv-full">
                        <label class="cv-label">Descricao <span class="cv-required">*</span></label>
                        <textarea name="descricao" id="cv_descricao" class="cv-input cv-textarea" required placeholder="Descreva seu negócio ou serviço..." rows="4"></textarea>
                    </div>
                </div>

                <div class="cv-form-row cv-row-2">
                    <div class="cv-form-group">
                        <label class="cv-label">Categoria <span class="cv-required">*</span></label>
                        <select name="categoria" id="cv_categoria" class="cv-input" required>
                            <option value="">Selecione a categoria</option>
                            <?php foreach (cv_ramos() as $ramo): ?>
                                <option value="<?php echo esc_attr($ramo); ?>"><?php echo cv_icone_ramo($ramo) . ' ' . esc_html($ramo); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="cv-form-group">
                        <label class="cv-label">Telefone Comercial</label>
                        <input type="tel" name="telefone_comercial" id="cv_tel_comercial" class="cv-input" placeholder="(00) 0000-0000">
                    </div>
                </div>

                <div class="cv-form-row cv-row-2">
                    <div class="cv-form-group">
                        <label class="cv-label">Link Externo</label>
                        <input type="url" name="link_externo" id="cv_link" class="cv-input" placeholder="https://seusite.com">
                        <span class="cv-field-hint" id="cv_link_hint"></span>
                    </div>
                    <div class="cv-form-group">
                        <label class="cv-label">Imagem do Anuncio</label>
                        <input type="file" name="imagem" id="cv_imagem" class="cv-input-file" accept="image/*">
                        <span class="cv-field-hint" id="cv_imagem_hint"></span>
                    </div>
                </div>

                <div class="cv-form-actions">
                    <button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(1)">
                        <span class="cv-btn-arrow">&larr;</span> Voltar
                    </button>
                    <button type="button" class="cv-btn cv-btn-primary cv-btn-next" onclick="cvNextStep(3)">
                        Continuar <span class="cv-btn-arrow">&rarr;</span>
                    </button>
                </div>
            </div>

            <!-- ETAPA 3: ESCOLHA DO PLANO -->
            <div class="cv-checkout-section" id="cv-section-3">
                <h2 class="cv-section-title">Escolha seu Plano</h2>

                <div class="cv-planos-grid">
                    <?php foreach ($planos as $plano_id => $plano): ?>
                    <label class="cv-plano-card" data-plano="<?php echo esc_attr($plano_id); ?>">
                        <input type="radio" name="plano" value="<?php echo esc_attr($plano_id); ?>" class="cv-plano-radio" data-preco="<?php echo esc_attr($plano['preco']); ?>" data-nome="<?php echo esc_attr($plano['nome']); ?>">
                        <div class="cv-plano-card-inner">
                            <?php if ($plano_id === 'plano_c'): ?>
                            <span class="cv-plano-badge">Mais Popular</span>
                            <?php endif; ?>
                            <h3 class="cv-plano-nome"><?php echo esc_html($plano['nome']); ?></h3>
                            <div class="cv-plano-preco">
                                <span class="cv-preco-cifrao">R$</span>
                                <span class="cv-preco-valor"><?php echo number_format($plano['preco'], 2, ',', '.'); ?></span>
                            </div>
                            <div class="cv-plano-duracao"><?php echo esc_html($plano['duracao']); ?></div>
                            <?php if (!empty($plano['descricao'])): ?>
                            <p class="cv-plano-desc"><?php echo esc_html($plano['descricao']); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($plano['beneficios'])): ?>
                            <ul class="cv-plano-beneficios">
                                <?php foreach (explode("\n", $plano['beneficios']) as $beneficio):
                                    $beneficio = trim($beneficio);
                                    if (empty($beneficio)) continue;
                                ?>
                                <li><?php echo esc_html($beneficio); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                            <?php if ($plano_id === 'plano_a'): ?>
                            <ul class="cv-plano-beneficios cv-plano-restricoes">
                                <li class="cv-restricao">Sem upload de imagem</li>
                                <li class="cv-restricao">Sem link externo</li>
                            </ul>
                            <?php endif; ?>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>

                <!-- SELOS ADICIONAIS -->
                <?php if (!empty($selos)): ?>
                <div class="cv-selos-section">
                    <h3 class="cv-selos-title">Servicos Adicionais (Opcionais)</h3>
                    <p class="cv-selos-subtitle">Potencialize seu anuncio com selos exclusivos.</p>

                    <div class="cv-selos-grid">
                        <?php foreach ($selos as $selo_id => $selo): ?>
                        <label class="cv-selo-card">
                            <input type="checkbox" name="selos[]" value="<?php echo esc_attr($selo_id); ?>" class="cv-selo-check" data-preco="<?php echo esc_attr($selo['preco']); ?>" data-nome="<?php echo esc_attr($selo['nome']); ?>">
                            <div class="cv-selo-card-inner">
                                <div class="cv-selo-header">
                                    <span class="cv-selo-nome"><?php echo esc_html($selo['nome']); ?></span>
                                    <span class="cv-selo-preco">R$ <?php echo number_format($selo['preco'], 2, ',', '.'); ?></span>
                                </div>
                                <div class="cv-selo-duracao"><?php echo esc_html($selo['duracao']); ?></div>
                                <?php if (!empty($selo['descricao'])): ?>
                                <p class="cv-selo-desc"><?php echo esc_html($selo['descricao']); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($selo['beneficios'])): ?>
                                <ul class="cv-selo-beneficios">
                                    <?php foreach (explode("\n", $selo['beneficios']) as $b):
                                        $b = trim($b);
                                        if (empty($b)) continue;
                                    ?>
                                    <li><?php echo esc_html($b); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php endif; ?>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="cv-form-actions">
                    <button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(2)">
                        <span class="cv-btn-arrow">&larr;</span> Voltar
                    </button>
                    <button type="button" class="cv-btn cv-btn-primary cv-btn-next" onclick="cvNextStep(4)">
                        Continuar <span class="cv-btn-arrow">&rarr;</span>
                    </button>
                </div>
            </div>

            <!-- ETAPA 4: RESUMO E PAGAMENTO -->
            <div class="cv-checkout-section" id="cv-section-4">
                <h2 class="cv-section-title">Resumo e Pagamento</h2>

                <div class="cv-resumo-box">
                    <div class="cv-resumo-item">
                        <span>Plano</span>
                        <strong id="cv_resumo_plano">-</strong>
                    </div>
                    <div class="cv-resumo-item" id="cv_resumo_selos_container" style="display:none;">
                        <span>Servicos Adicionais</span>
                        <div id="cv_resumo_selos_list"></div>
                    </div>
                    <div class="cv-resumo-divider"></div>
                    <div class="cv-resumo-item cv-resumo-subtotal">
                        <span>Subtotal Plano</span>
                        <span id="cv_resumo_subtotal_plano">R$ 0,00</span>
                    </div>
                    <div class="cv-resumo-item cv-resumo-subtotal" id="cv_resumo_subtotal_selos_row" style="display:none;">
                        <span>Subtotal Selos</span>
                        <span id="cv_resumo_subtotal_selos">R$ 0,00</span>
                    </div>
                    <div class="cv-resumo-divider"></div>
                    <div class="cv-resumo-item cv-resumo-total">
                        <span>Total</span>
                        <strong id="cv_resumo_total">R$ 0,00</strong>
                    </div>
                </div>

                <!-- Método de pagamento -->
                <div class="cv-pagamento-metodos">
                    <h3>Forma de Pagamento</h3>
                    <?php if (in_array('pix', $gateway_config['metodos_pagamento'])): ?>
                    <label class="cv-metodo-card cv-metodo-active">
                        <input type="radio" name="metodo_pagamento" value="pix" checked>
                        <div class="cv-metodo-inner">
                            <span class="cv-metodo-icon">◼</span>
                            <span class="cv-metodo-nome">PIX</span>
                            <span class="cv-metodo-desc">Pagamento instantaneo</span>
                        </div>
                    </label>
                    <?php endif; ?>
                    <?php if (in_array('cartao', $gateway_config['metodos_pagamento'])): ?>
                    <label class="cv-metodo-card">
                        <input type="radio" name="metodo_pagamento" value="cartao" <?php if (!in_array('pix', $gateway_config['metodos_pagamento'])) echo 'checked'; ?>>
                        <div class="cv-metodo-inner">
                            <span class="cv-metodo-icon">💳</span>
                            <span class="cv-metodo-nome">Cartao de Credito</span>
                            <span class="cv-metodo-desc">Ate 12x</span>
                        </div>
                    </label>
                    <?php endif; ?>
                </div>

                <!-- Dados do cartão (exibido condicionalmente) -->
                <div id="cv-cartao-dados" style="display:none;">
                    <div class="cv-form-row">
                        <div class="cv-form-group cv-full">
                            <label class="cv-label">Numero do Cartao</label>
                            <input type="text" id="cv_card_number" class="cv-input" placeholder="0000 0000 0000 0000" maxlength="19">
                        </div>
                    </div>
                    <div class="cv-form-row cv-row-3">
                        <div class="cv-form-group">
                            <label class="cv-label">Validade</label>
                            <input type="text" id="cv_card_expiry" class="cv-input" placeholder="MM/AA" maxlength="5">
                        </div>
                        <div class="cv-form-group">
                            <label class="cv-label">CVV</label>
                            <input type="text" id="cv_card_cvv" class="cv-input" placeholder="123" maxlength="4">
                        </div>
                        <div class="cv-form-group">
                            <label class="cv-label">Nome no Cartao</label>
                            <input type="text" id="cv_card_holder" class="cv-input" placeholder="NOME IMPRESSO">
                        </div>
                    </div>
                </div>

                <div class="cv-form-actions cv-form-actions-final">
                    <button type="button" class="cv-btn cv-btn-outline" onclick="cvPrevStep(3)">
                        <span class="cv-btn-arrow">&larr;</span> Voltar
                    </button>
                    <button type="button" class="cv-btn cv-btn-success cv-btn-large" id="cv_btn_publicar" onclick="cvProcessarPagamento()">
                        PUBLICAR E PAGAR
                    </button>
                </div>
            </div>
        </form>

        <!-- Modal de processamento -->
        <div id="cv-processing-modal" class="cv-modal-overlay" style="display:none;">
            <div class="cv-modal-content cv-modal-processing">
                <div class="cv-processing-spinner"></div>
                <h3 id="cv_processing_title">Processando pagamento...</h3>
                <p id="cv_processing_message">Aguarde enquanto processamos seu pagamento.</p>
            </div>
        </div>

        <!-- Modal PIX -->
        <div id="cv-pix-modal" class="cv-modal-overlay" style="display:none;">
            <div class="cv-modal-content cv-modal-pix">
                <h3>Pagamento PIX</h3>
                <p>Escaneie o QR Code ou copie o codigo abaixo:</p>
                <div id="cv_pix_qrcode" class="cv-pix-qrcode"></div>
                <div class="cv-pix-copy">
                    <input type="text" id="cv_pix_code" readonly class="cv-input">
                    <button type="button" class="cv-btn cv-btn-primary" onclick="cvCopyPix()">Copiar</button>
                </div>
                <p class="cv-pix-info">Apos o pagamento, seu anuncio sera liberado automaticamente.</p>
                <div class="cv-pix-status">
                    <span class="cv-pix-status-icon">⏳</span>
                    <span id="cv_pix_status_text">Aguardando pagamento...</span>
                </div>
            </div>
        </div>

        <!-- Sucesso -->
        <div id="cv-success-section" class="cv-checkout-section" style="display:none;">
            <div class="cv-success-content">
                <div class="cv-success-icon">✓</div>
                <h2>Anuncio Publicado com Sucesso!</h2>
                <p>Seu anuncio foi ativado e ja esta visivel para todos.</p>
                <div class="cv-success-protocolo">
                    <span>Protocolo:</span>
                    <strong id="cv_success_protocolo"></strong>
                </div>
                <a href="<?php echo home_url('/'); ?>" class="cv-btn cv-btn-primary">Ver Classificados</a>
            </div>
        </div>
    </div>

    <script>
    var cvCheckoutData = {
        ajaxUrl: '<?php echo admin_url("admin-ajax.php"); ?>',
        nonce: '<?php echo wp_create_nonce("cv_checkout_nonce"); ?>',
        publicKey: '<?php echo esc_js($config["public_key"]); ?>',
        planos: <?php echo wp_json_encode($planos); ?>,
        selos: <?php echo wp_json_encode($selos); ?>
    };
    </script>
    <?php
    return ob_get_clean();
}
