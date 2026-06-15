<?php
if (!defined('ABSPATH')) exit;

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
    'Comércio','Serviços','Indústria','Alimentação','Saúde','Educação',
    'Tecnologia','Construção','Imobiliário','Transporte','Turismo',
    'Beleza e Estética','Moda','Automotivo','Agronegócio',
    'Marketing','Eventos','Outros'
  ];
}

function cv_icone_ramo($ramo) {
  $icones = [
    'Comércio'=>'🛍️','Serviços'=>'🔧','Indústria'=>'🏭','Alimentação'=>'🍽️',
    'Saúde'=>'⚕️','Educação'=>'📚','Tecnologia'=>'💻','Construção'=>'🏗️',
    'Imobiliário'=>'🏠','Transporte'=>'🚚','Turismo'=>'✈️','Beleza e Estética'=>'💄',
    'Moda'=>'👗','Automotivo'=>'🚗','Agronegócio'=>'🌾','Marketing'=>'📈',
    'Eventos'=>'🎉','Outros'=>'📌'
  ];
  return $icones[$ramo] ?? '📌';
}

/* =====================================================
  PLANOS
===================================================== */
function cv_get_planos() {
  $planos = get_option('cv_planos');
  if (!is_array($planos) || empty($planos)) {
    $planos = [
      'plano_a' => ['nome'=>'Essencial','duracao'=>'30 dias','valor'=>'R$ 19,90','preco'=>19.90],
      'plano_b' => ['nome'=>'Destaque','duracao'=>'60 dias','valor'=>'R$ 49,90','preco'=>49.90],
      'plano_c' => ['nome'=>'Premium','duracao'=>'90 dias','valor'=>'R$ 89,90','preco'=>89.90]
    ];
    update_option('cv_planos', $planos);
  }

  unset($planos['free']);
  return $planos;
}

function cv_get_plano_dados($plano_id) {
  $planos = cv_get_planos();
  if (!isset($planos[$plano_id])) return null;

  $plano_data = $planos[$plano_id];
  $product_id = get_option('cv_product_' . $plano_id);

  if ($product_id && ($product = wc_get_product($product_id))) {
    $duracao = get_post_meta($product_id, '_cv_plano_duracao', true);
    $preco = $product->get_regular_price();

    return [
      'nome' => $product->get_name() ?: $plano_data['nome'],
      'duracao' => $duracao ?: ($plano_data['duracao'] ?? ''),
      'valor' => $preco ? wc_price($preco) : ($plano_data['valor'] ?? ''),
      'preco' => $preco ? floatval($preco) : floatval($plano_data['preco'] ?? 0)
    ];
  }

  return $plano_data;
}

/* =====================================================
  SELOS - GERENCIAMENTO
===================================================== */
function cv_get_selos() {
  $selos = get_option('cv_selos');
  if (!is_array($selos) || empty($selos)) {
    $selos = [
      'selo_verificado' => ['nome'=>'Verificado','duracao'=>'30 dias','preco'=>9.90,'tipo'=>'verificado'],
      'selo_destaque'   => ['nome'=>'Destaque','duracao'=>'30 dias','preco'=>14.90,'tipo'=>'destaque_home'],
      'selo_premium'    => ['nome'=>'Selo Premium','duracao'=>'30 dias','preco'=>19.90,'tipo'=>'selo_premium']
    ];
    update_option('cv_selos', $selos);
  }
  return $selos;
}

function cv_get_selo_dados($selo_id) {
  $selos = cv_get_selos();
  if (!isset($selos[$selo_id])) return null;

  $selo_data = $selos[$selo_id];
  $product_id = get_option('cv_product_selo_' . $selo_id);

  if ($product_id && ($product = wc_get_product($product_id))) {
    $duracao = get_post_meta($product_id, '_cv_selo_duracao', true);
    $preco = $product->get_regular_price();

    return [
      'nome' => $product->get_name() ?: $selo_data['nome'],
      'duracao' => $duracao ?: ($selo_data['duracao'] ?? '30 dias'),
      'preco' => $preco ? floatval($preco) : floatval($selo_data['preco'] ?? 0),
      'tipo' => $selo_data['tipo'] ?? ''
    ];
  }

  return $selo_data;
}

/* =====================================================
  BENEFÍCIOS
===================================================== */
function cv_get_beneficio_options() {
  return [
    '' => 'Nenhum',
    'verificado' => 'Perfil verificado',
    'destaque_home' => 'Empresa destaque',
    'banner_patrocinado' => 'Banner patrocinado',
    'selo_premium' => 'Selo Premium'
  ];
}

function cv_aplicar_beneficio_produto($anuncio_id, $product_id) {
  if (!$anuncio_id || !$product_id) return;

  $beneficio = get_post_meta($product_id, '_cv_beneficio_tipo', true);
  if (!$beneficio) return;

  switch ($beneficio) {
    case 'verificado':
      update_post_meta($anuncio_id, 'verificado', 'yes');
      update_post_meta($anuncio_id, 'verificado_em', current_time('mysql'));
      update_post_meta($anuncio_id, 'verificado_por', 'admin');
      update_post_meta($anuncio_id, 'tipo_verificacao', 'automatico');
      break;
    case 'destaque_home':
      update_post_meta($anuncio_id, 'destaque_home', 'yes');
      break;
    case 'banner_patrocinado':
      update_post_meta($anuncio_id, 'banner_patrocinado', 'yes');
      break;
    case 'selo_premium':
      update_post_meta($anuncio_id, 'selo_premium', 'yes');
      break;
  }
}

add_action('init', function () {
  $planos = get_option('cv_planos');
  if (!is_array($planos) || empty($planos)) {
    $planos = [
      'plano_a' => ['nome'=>'Essencial','duracao'=>'30 dias','valor'=>'R$ 19,90','preco'=>19.90],
      'plano_b' => ['nome'=>'Destaque','duracao'=>'60 dias','valor'=>'R$ 49,90','preco'=>49.90],
      'plano_c' => ['nome'=>'Premium','duracao'=>'90 dias','valor'=>'R$ 89,90','preco'=>89.90]
    ];
  }

  unset($planos['free']);
  update_option('cv_planos', $planos);
});


/* =====================================================
  CRIAR PRODUTOS WOOCOMMERCE - PLANOS
===================================================== */
add_action('init', function() {
  if (!class_exists('WooCommerce')) return;
  $planos = cv_get_planos();
  foreach ($planos as $plano_id => $plano_data) {
    $product_id = get_option('cv_product_' . $plano_id);
    if (!$product_id || !get_post($product_id)) {
      $product = new WC_Product_Simple();
      $product->set_name($plano_data['nome']);
      $product->set_regular_price($plano_data['preco']);
      $product->set_description('Anúncio classificado válido por ' . $plano_data['duracao']);
      $product->set_virtual(true);
      $product->set_sold_individually(true);
      $product->set_catalog_visibility('hidden');
      $new_id = $product->save();
      update_option('cv_product_' . $plano_id, $new_id);
      update_post_meta($new_id, '_cv_plano_id', $plano_id);
      update_post_meta($new_id, '_cv_plano_duracao', $plano_data['duracao']);
    }
  }
});

/* =====================================================
  CRIAR PRODUTOS WOOCOMMERCE - SELOS
===================================================== */
add_action('init', function() {
  if (!class_exists('WooCommerce')) return;
  $selos = cv_get_selos();
  foreach ($selos as $selo_id => $selo_data) {
    $product_id = get_option('cv_product_selo_' . $selo_id);
    if (!$product_id || !get_post($product_id)) {
      $product = new WC_Product_Simple();
      $product->set_name('Selo: ' . $selo_data['nome']);
      $product->set_regular_price($selo_data['preco']);
      $product->set_description('Selo ' . $selo_data['nome'] . ' válido por ' . $selo_data['duracao']);
      $product->set_virtual(true);
      $product->set_sold_individually(true);
      $product->set_catalog_visibility('hidden');
      $new_id = $product->save();
      update_option('cv_product_selo_' . $selo_id, $new_id);
      update_post_meta($new_id, '_cv_selo_id', $selo_id);
      update_post_meta($new_id, '_cv_selo_duracao', $selo_data['duracao']);
      update_post_meta($new_id, '_cv_selo_tipo', $selo_data['tipo']);
    }
  }
});

/* =====================================================
  ATUALIZAR PRODUTOS QUANDO PLANOS MUDAREM
===================================================== */
function cv_sync_planos_para_woo() {
  if (!class_exists('WooCommerce')) return;
  $planos = get_option('cv_planos');
  if (!is_array($planos)) return;
  foreach ($planos as $plano_id => $plano_data) {
    $product_id = get_option('cv_product_' . $plano_id);
    if ($product_id && get_post($product_id)) {
      $product = wc_get_product($product_id);
      if (!$product) continue;
      $product->set_name($plano_data['nome']);
      $product->set_regular_price($plano_data['preco']);
      $product->set_description('Anúncio classificado válido por ' . $plano_data['duracao']);
      remove_action('save_post_product', 'cv_sync_woo_para_admin', 10);
      $product->save();
      add_action('save_post_product', 'cv_sync_woo_para_admin', 10, 3);
      update_post_meta($product_id, '_cv_plano_duracao', $plano_data['duracao']);
    } else {
      $product = new WC_Product_Simple();
      $product->set_name($plano_data['nome']);
      $product->set_regular_price($plano_data['preco']);
      $product->set_description('Anúncio classificado válido por ' . $plano_data['duracao']);
      $product->set_virtual(true);
      $product->set_sold_individually(true);
      $product->set_catalog_visibility('hidden');
      $new_id = $product->save();
      update_option('cv_product_' . $plano_id, $new_id);
      update_post_meta($new_id, '_cv_plano_id', $plano_id);
      update_post_meta($new_id, '_cv_plano_duracao', $plano_data['duracao']);
    }
  }
}
add_action('updated_option', function($option_name) {
  if ($option_name !== 'cv_planos') return;
  cv_sync_planos_para_woo();
}, 10, 1);
add_action('added_option', function($option_name) {
  if ($option_name !== 'cv_planos') return;
  cv_sync_planos_para_woo();
}, 10, 1);

/* =====================================================
  ATUALIZAR PRODUTOS QUANDO SELOS MUDAREM
===================================================== */
function cv_sync_selos_para_woo() {
  if (!class_exists('WooCommerce')) return;
  $selos = get_option('cv_selos');
  if (!is_array($selos)) return;
  foreach ($selos as $selo_id => $selo_data) {
    $product_id = get_option('cv_product_selo_' . $selo_id);
    if ($product_id && get_post($product_id)) {
      $product = wc_get_product($product_id);
      if (!$product) continue;
      $product->set_name('Selo: ' . $selo_data['nome']);
      $product->set_regular_price($selo_data['preco']);
      $product->set_description('Selo ' . $selo_data['nome'] . ' válido por ' . $selo_data['duracao']);
      remove_action('save_post_product', 'cv_sync_woo_para_admin', 10);
      $product->save();
      add_action('save_post_product', 'cv_sync_woo_para_admin', 10, 3);
      update_post_meta($product_id, '_cv_selo_duracao', $selo_data['duracao']);
      update_post_meta($product_id, '_cv_selo_tipo', $selo_data['tipo']);
    } else {
      $product = new WC_Product_Simple();
      $product->set_name('Selo: ' . $selo_data['nome']);
      $product->set_regular_price($selo_data['preco']);
      $product->set_description('Selo ' . $selo_data['nome'] . ' válido por ' . $selo_data['duracao']);
      $product->set_virtual(true);
      $product->set_sold_individually(true);
      $product->set_catalog_visibility('hidden');
      $new_id = $product->save();
      update_option('cv_product_selo_' . $selo_id, $new_id);
      update_post_meta($new_id, '_cv_selo_id', $selo_id);
      update_post_meta($new_id, '_cv_selo_duracao', $selo_data['duracao']);
      update_post_meta($new_id, '_cv_selo_tipo', $selo_data['tipo']);
    }
  }
}
add_action('updated_option', function($option_name) {
  if ($option_name !== 'cv_selos') return;
  cv_sync_selos_para_woo();
}, 10, 1);
add_action('added_option', function($option_name) {
  if ($option_name !== 'cv_selos') return;
  cv_sync_selos_para_woo();
}, 10, 1);

/* =====================================================
  CAMPO DE DURAÇÃO NO PRODUTO WOOCOMMERCE
===================================================== */
add_action('woocommerce_product_options_general_product_data', function() {
  global $post;
  if (!$post) return;

  $plano_id = get_post_meta($post->ID, '_cv_plano_id', true);
  $selo_id = get_post_meta($post->ID, '_cv_selo_id', true);

  if ($plano_id) {
    echo '<div class="options_group">';
    woocommerce_wp_text_input([
      'id' => '_cv_plano_duracao',
      'label' => 'Duração do plano',
      'desc_tip' => true,
      'description' => 'Ex.: 30 dias, 60 dias, 90 dias',
      'value' => get_post_meta($post->ID, '_cv_plano_duracao', true)
    ]);
    echo '</div>';
  }

  if ($selo_id) {
    echo '<div class="options_group">';
    woocommerce_wp_text_input([
      'id' => '_cv_selo_duracao',
      'label' => 'Duração do selo',
      'desc_tip' => true,
      'description' => 'Ex.: 30 dias, 60 dias',
      'value' => get_post_meta($post->ID, '_cv_selo_duracao', true)
    ]);
    echo '</div>';
  }
});

add_action('woocommerce_product_options_general_product_data', function() {
  global $post;
  if (!$post) return;

  echo '<div class="options_group">';
  woocommerce_wp_select([
    'id' => '_cv_beneficio_tipo',
    'label' => 'Tipo de benefício',
    'options' => cv_get_beneficio_options(),
    'value' => get_post_meta($post->ID, '_cv_beneficio_tipo', true)
  ]);
  echo '</div>';
});

add_action('woocommerce_process_product_meta', function($post_id) {
  if (isset($_POST['_cv_plano_duracao'])) {
    update_post_meta($post_id, '_cv_plano_duracao', sanitize_text_field($_POST['_cv_plano_duracao']));
  }
  if (isset($_POST['_cv_selo_duracao'])) {
    update_post_meta($post_id, '_cv_selo_duracao', sanitize_text_field($_POST['_cv_selo_duracao']));
  }
  if (isset($_POST['_cv_beneficio_tipo'])) {
    update_post_meta($post_id, '_cv_beneficio_tipo', sanitize_text_field($_POST['_cv_beneficio_tipo']));
  }
});

/* =====================================================
  SYNC WOO -> ADMIN: PLANOS E SELOS
===================================================== */
function cv_sync_woo_para_admin($post_id, $post, $update) {
  if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !class_exists('WooCommerce')) return;
  if (defined('CV_SYNCING_FROM_ADMIN') && CV_SYNCING_FROM_ADMIN) return;

  $plano_id = get_post_meta($post_id, '_cv_plano_id', true);
  if ($plano_id) {
    $product = wc_get_product($post_id);
    if (!$product) return;

    $planos = get_option('cv_planos');
    if (!is_array($planos) || !isset($planos[$plano_id])) return;

    $duracao = sanitize_text_field($_POST['_cv_plano_duracao'] ?? '');
    $duracao = $duracao ?: get_post_meta($post_id, '_cv_plano_duracao', true);
    $duracao = $duracao ?: ($planos[$plano_id]['duracao'] ?? '');

    $planos[$plano_id]['nome'] = $product->get_name();
    $planos[$plano_id]['preco'] = floatval($product->get_regular_price());
    $planos[$plano_id]['valor'] = 'R$ ' . number_format($planos[$plano_id]['preco'], 2, ',', '.');
    $planos[$plano_id]['duracao'] = $duracao;

    remove_action('updated_option', 'cv_sync_planos_para_woo_hook', 10);
    update_option('cv_planos', $planos);
    add_action('updated_option', 'cv_sync_planos_para_woo_hook', 10, 1);
    update_post_meta($post_id, '_cv_plano_duracao', $duracao);
  }

  $selo_id = get_post_meta($post_id, '_cv_selo_id', true);
  if ($selo_id) {
    $product = wc_get_product($post_id);
    if (!$product) return;

    $selos = get_option('cv_selos');
    if (!is_array($selos) || !isset($selos[$selo_id])) return;

    $duracao = sanitize_text_field($_POST['_cv_selo_duracao'] ?? '');
    $duracao = $duracao ?: get_post_meta($post_id, '_cv_selo_duracao', true);
    $duracao = $duracao ?: ($selos[$selo_id]['duracao'] ?? '30 dias');

    $nome_produto = $product->get_name();
    $selos[$selo_id]['nome'] = str_replace('Selo: ', '', $nome_produto);
    $selos[$selo_id]['preco'] = floatval($product->get_regular_price());
    $selos[$selo_id]['duracao'] = $duracao;

    remove_action('updated_option', 'cv_sync_selos_para_woo_hook', 10);
    update_option('cv_selos', $selos);
    add_action('updated_option', 'cv_sync_selos_para_woo_hook', 10, 1);
    update_post_meta($post_id, '_cv_selo_duracao', $duracao);
  }
}
add_action('save_post_product', 'cv_sync_woo_para_admin', 10, 3);

/* =====================================================
  OTIMIZAÇÃO DE IMAGEM
===================================================== */
function cv_upload_otimizado($file_input, $post_id, $max_images = 1) {
  if (empty($_FILES[$file_input]['name'])) return false;
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  
  $uploaded_ids = [];
  $files = $_FILES[$file_input];
  
  if (is_array($files['name'])) {
    $count = min(count($files['name']), $max_images);
    for ($i = 0; $i < $count; $i++) {
      $_FILES['temp_upload'] = [
        'name'     => $files['name'][$i],
        'type'     => $files['type'][$i],
        'tmp_name' => $files['tmp_name'][$i],
        'error'    => $files['error'][$i],
        'size'     => $files['size'][$i]
      ];
      $img_id = media_handle_upload('temp_upload', $post_id);
      if (!is_wp_error($img_id)) {
        $img_path = get_attached_file($img_id);
        if ($img_path && file_exists($img_path)) {
          $editor = wp_get_image_editor($img_path);
          if (!is_wp_error($editor)) {
            $editor->resize(1200, 1200, false);
            $editor->set_quality(85);
            $editor->save($img_path);
            wp_generate_attachment_metadata($img_id, $img_path);
          }
        }
        $uploaded_ids[] = $img_id;
      }
    }
  } else {
    $img_id = media_handle_upload($file_input, $post_id);
    if (!is_wp_error($img_id)) {
      $img_path = get_attached_file($img_id);
      if ($img_path && file_exists($img_path)) {
        $editor = wp_get_image_editor($img_path);
        if (!is_wp_error($editor)) {
          $editor->resize(1200, 1200, false);
          $editor->set_quality(85);
          $editor->save($img_path);
          wp_generate_attachment_metadata($img_id, $img_path);
        }
      }
      $uploaded_ids[] = $img_id;
    }
  }
  
  if (!empty($uploaded_ids)) {
    if ($max_images === 1) {
      set_post_thumbnail($post_id, $uploaded_ids[0]);
    } else {
      update_post_meta($post_id, '_cv_gallery_ids', $uploaded_ids);
    }
    return true;
  }
  return false;
}

function cv_upload_gold_imagens($post_id) {
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  
  $uploaded_ids = [];
  
  for ($i = 1; $i <= 3; $i++) {
    $file_input = 'imagem_' . $i;
    if (empty($_FILES[$file_input]['name'])) continue;
    
    $img_id = media_handle_upload($file_input, $post_id);
    if (!is_wp_error($img_id)) {
      $img_path = get_attached_file($img_id);
      if ($img_path && file_exists($img_path)) {
        $editor = wp_get_image_editor($img_path);
        if (!is_wp_error($editor)) {
          $editor->resize(1200, 1200, false);
          $editor->set_quality(85);
          $editor->save($img_path);
          wp_generate_attachment_metadata($img_id, $img_path);
        }
      }
      $uploaded_ids[] = $img_id;
    }
  }
  
  if (!empty($uploaded_ids)) {
    update_post_meta($post_id, '_cv_gallery_ids', $uploaded_ids);
    return true;
  }
  return false;
}

function cv_upload_gold_imagens_admin($post_id) {
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/image.php';
  
  $uploaded_ids = [];
  
  for ($i = 1; $i <= 3; $i++) {
    $file_input = 'admin_imagem_' . $i;
    if (empty($_FILES[$file_input]['name'])) continue;
    
    $img_id = media_handle_upload($file_input, $post_id);
    if (!is_wp_error($img_id)) {
      $img_path = get_attached_file($img_id);
      if ($img_path && file_exists($img_path)) {
        $editor = wp_get_image_editor($img_path);
        if (!is_wp_error($editor)) {
          $editor->resize(1200, 1200, false);
          $editor->set_quality(85);
          $editor->save($img_path);
          wp_generate_attachment_metadata($img_id, $img_path);
        }
      }
      $uploaded_ids[] = $img_id;
    }
  }
  
  if (!empty($uploaded_ids)) {
    update_post_meta($post_id, '_cv_gallery_ids', $uploaded_ids);
    return true;
  }
  return false;
}

/* =====================================================
  PROCESSAR PAGAMENTO
===================================================== */
add_action('woocommerce_order_status_completed', 'cv_processar_pagamento_aprovado');
add_action('woocommerce_payment_complete',       'cv_processar_pagamento_aprovado');

function cv_processar_pagamento_aprovado($order_id) {
  $order = wc_get_order($order_id);
  $anuncio_id = $order->get_meta('_cv_anuncio_id');

  foreach ($order->get_items() as $item) {
    $product_id = $item->get_product_id();
    $plano_id   = get_post_meta($product_id, '_cv_plano_id', true);
    $selo_id    = get_post_meta($product_id, '_cv_selo_id', true);

    if ($plano_id && $anuncio_id) {
      wp_update_post(['ID'=>$anuncio_id,'post_status'=>'publish']);
      update_post_meta($anuncio_id,'plano',$plano_id);
      update_post_meta($anuncio_id,'pagamento_aprovado','sim');
      update_post_meta($anuncio_id,'data_pagamento',current_time('mysql'));
      update_post_meta($anuncio_id,'order_id',$order_id);
      $plano_dados = cv_get_plano_dados($plano_id);
      $duracao = $plano_dados['duracao'] ?? '30 dias';
      preg_match('/(\d+)/',$duracao,$matches);
      $dias = isset($matches[1]) ? intval($matches[1]) : 30;
      update_post_meta($anuncio_id,'data_expiracao',date('Y-m-d H:i:s',strtotime("+{$dias} days")));
      clean_post_cache($anuncio_id);
      wp_cache_flush();
      $order->add_order_note('Anúncio #'.$anuncio_id.' ativado automaticamente.');
    }

    if ($selo_id && $anuncio_id) {
      $selo_data = cv_get_selo_dados($selo_id);
      if ($selo_data && !empty($selo_data['tipo'])) {
        cv_aplicar_selo_anuncio($anuncio_id, $selo_data['tipo']);
        $selo_duracao = $selo_data['duracao'] ?? '30 dias';
        preg_match('/(\d+)/', $selo_duracao, $matches);
        $dias_selo = isset($matches[1]) ? intval($matches[1]) : 30;
        update_post_meta($anuncio_id, '_cv_selo_expiracao_' . $selo_data['tipo'], date('Y-m-d H:i:s', strtotime("+{$dias_selo} days")));
        $order->add_order_note('Selo "' . $selo_data['nome'] . '" aplicado ao anúncio #' . $anuncio_id);
      }
    }

    if ($anuncio_id) {
      cv_aplicar_beneficio_produto($anuncio_id, $product_id);
    }
  }
}

function cv_aplicar_selo_anuncio($anuncio_id, $tipo) {
  switch ($tipo) {
    case 'verificado':
      update_post_meta($anuncio_id, 'verificado', 'yes');
      update_post_meta($anuncio_id, 'verificado_em', current_time('mysql'));
      update_post_meta($anuncio_id, 'verificado_por', 'sistema');
      update_post_meta($anuncio_id, 'tipo_verificacao', 'compra');
      break;
    case 'destaque_home':
      update_post_meta($anuncio_id, 'destaque_home', 'yes');
      break;
    case 'banner_patrocinado':
      update_post_meta($anuncio_id, 'banner_patrocinado', 'yes');
      break;
    case 'selo_premium':
      update_post_meta($anuncio_id, 'selo_premium', 'yes');
      break;
  }
}

/* =====================================================
  VERIFICAR EXPIRAÇÕES (CRON)
===================================================== */
add_action('init', function() {
  if (!wp_next_scheduled('cv_check_expired_ads')) {
    wp_schedule_event(time(), 'hourly', 'cv_check_expired_ads');
  }
});

add_action('cv_check_expired_ads', function() {
  global $wpdb;
  
  $paid_ads = $wpdb->get_results(
    "SELECT p.ID FROM {$wpdb->posts} p
     INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
     WHERE p.post_type='classificado'
     AND p.post_status='publish'
     AND pm.meta_key='data_expiracao'
     AND STR_TO_DATE(pm.meta_value, '%Y-%m-%d %H:%i:%s') < NOW()"
  );
  
  foreach ($paid_ads as $ad) {
    cv_excluir_imagens_anuncio($ad->ID);
    wp_update_post(['ID'=>$ad->ID, 'post_status'=>'draft']);
    update_post_meta($ad->ID, 'expirado', 'sim');
  }
});

function cv_excluir_anuncio_com_imagens($post_id) {
  $gallery_ids = get_post_meta($post_id, '_cv_gallery_ids', true);
  if ($gallery_ids && is_array($gallery_ids)) {
    foreach ($gallery_ids as $img_id) {
      wp_delete_attachment($img_id, true);
    }
  }
  $thumb_id = get_post_thumbnail_id($post_id);
  if ($thumb_id) wp_delete_attachment($thumb_id, true);
  wp_delete_post($post_id, true);
}

function cv_excluir_imagens_anuncio($post_id) {
  $gallery_ids = get_post_meta($post_id, '_cv_gallery_ids', true);
  if ($gallery_ids && is_array($gallery_ids)) {
    foreach ($gallery_ids as $img_id) {
      wp_delete_attachment($img_id, true);
    }
    delete_post_meta($post_id, '_cv_gallery_ids');
  }
  $thumb_id = get_post_thumbnail_id($post_id);
  if ($thumb_id) {
    wp_delete_attachment($thumb_id, true);
    delete_post_thumbnail($post_id);
  }
}

/* =====================================================
  AJAX: PROCESSAR CHECKOUT (COM SELOS)
===================================================== */
add_action('wp_ajax_cv_processar_checkout', function() {
  check_ajax_referer('cv_checkout_nonce','nonce');
  if (!is_user_logged_in())       wp_send_json_error(['message'=>'Você precisa estar logado.']);
  if (!class_exists('WooCommerce')) wp_send_json_error(['message'=>'WooCommerce não instalado.']);
  $anuncio_id = intval($_POST['anuncio_id']);
  $plano_id   = sanitize_text_field($_POST['plano_id']);
  $selos_ids  = isset($_POST['selos']) ? array_map('sanitize_text_field', (array)$_POST['selos']) : [];
  $post       = get_post($anuncio_id);
  if (!$post || $post->post_author != get_current_user_id())
    wp_send_json_error(['message'=>'Anúncio inválido.']);
  $product_id = get_option('cv_product_'.$plano_id);
  if (!$product_id) wp_send_json_error(['message'=>'Produto não encontrado.']);
  WC()->cart->empty_cart();
  WC()->cart->add_to_cart($product_id,1,0,[],['_cv_anuncio_id'=>$anuncio_id]);

  foreach ($selos_ids as $selo_id) {
    $selo_product_id = get_option('cv_product_selo_' . $selo_id);
    if ($selo_product_id) {
      WC()->cart->add_to_cart($selo_product_id, 1, 0, [], ['_cv_anuncio_id'=>$anuncio_id, '_cv_selo_id'=>$selo_id]);
    }
  }

  wp_update_post(['ID'=>$anuncio_id,'post_status'=>'pending']);
  update_post_meta($anuncio_id,'aguardando_pagamento','sim');
  wp_send_json_success(['checkout_url'=>wc_get_checkout_url()]);
});

/* =====================================================
  AJAX: ADMIN ALTERA PLANO
===================================================== */
add_action('wp_ajax_cv_admin_alterar_plano', function() {
  check_ajax_referer('cv_admin_plano_nonce','nonce');
  if (!current_user_can('manage_options'))
    wp_send_json_error(['message'=>'Sem permissão.']);

  $anuncio_id = intval($_POST['anuncio_id'] ?? 0);
  $novo_plano = sanitize_text_field($_POST['novo_plano'] ?? '');
  $planos     = get_option('cv_planos');

  if (!$anuncio_id || !get_post($anuncio_id) || !isset($planos[$novo_plano]))
    wp_send_json_error(['message'=>'Dados inválidos.']);

  update_post_meta($anuncio_id, 'plano', $novo_plano);
  wp_update_post(['ID'=>$anuncio_id, 'post_status'=>'publish']);
  delete_post_meta($anuncio_id, 'aguardando_pagamento');
  delete_post_meta($anuncio_id, 'expirado');

  $duracao = $planos[$novo_plano]['duracao'] ?? '30 dias';
  preg_match('/(\d+)/',$duracao,$matches);
  $dias = isset($matches[1]) ? intval($matches[1]) : 30;
  $exp_date = date('Y-m-d H:i:s',strtotime("+{$dias} days"));
  update_post_meta($anuncio_id, 'data_expiracao', $exp_date);

  wp_cache_flush();
  clean_post_cache($anuncio_id);

  wp_send_json_success([
    'message'    => 'Plano alterado para "'.$planos[$novo_plano]['nome'].'" com sucesso!',
    'plano_nome' => $planos[$novo_plano]['nome'],
    'plano_id'   => $novo_plano
  ]);
});

/* =====================================================
  VINCULAR ANÚNCIO AO PEDIDO
===================================================== */
add_action('woocommerce_checkout_create_order', function($order,$data) {
  foreach (WC()->cart->get_cart() as $cart_item) {
    if (isset($cart_item['_cv_anuncio_id']))
      $order->update_meta_data('_cv_anuncio_id',$cart_item['_cv_anuncio_id']);
  }
},10,2);

/* =====================================================
  ESTILOS GLOBAIS
===================================================== */
add_action('wp_footer', function() { ?>
<style>
:root {
  --cv-primary:#2563eb; --cv-primary-dark:#1e40af;
  --cv-success:#10b981; --cv-danger:#ef4444; --cv-warning:#f59e0b;
  --cv-gray-50:#f9fafb;  --cv-gray-100:#f3f4f6; --cv-gray-200:#e5e7eb;
  --cv-gray-300:#d1d5db; --cv-gray-700:#374151; --cv-gray-900:#111827;
  --cv-radius:12px;
  --cv-shadow:0 4px 6px -1px rgb(0 0 0/.1);
  --cv-shadow-lg:0 10px 15px -3px rgb(0 0 0/.1);
}
.cv-container { max-width:1200px; margin:0 auto; padding:20px; }
.cv-form { background:white; padding:30px; border-radius:var(--cv-radius); box-shadow:var(--cv-shadow); max-width:600px; margin:0 auto; }
.cv-form-group { margin-bottom:20px; }
.cv-form-label { display:block; font-weight:600; color:var(--cv-gray-700); margin-bottom:8px; font-size:14px; }
.cv-form-label .required { color:var(--cv-danger); }
.cv-form input[type="text"],.cv-form input[type="tel"],.cv-form input[type="url"],
.cv-form input[type="number"],.cv-form textarea,.cv-form select {
  width:100%; padding:12px 16px; border:2px solid var(--cv-gray-200);
  border-radius:8px; font-size:15px; transition:all .3s; font-family:inherit; background:white;
}
.cv-form input:disabled { background:var(--cv-gray-100); opacity:0.6; cursor:not-allowed; }
.cv-form input:focus,.cv-form textarea:focus,.cv-form select:focus {
  outline:none; border-color:var(--cv-primary); box-shadow:0 0 0 3px rgba(37,99,235,.1);
}
.cv-form textarea { min-height:120px; resize:vertical; }
.cv-form-help { font-size:13px; color:var(--cv-gray-700); margin-top:6px; display:block; background:var(--cv-gray-50); padding:8px 12px; border-radius:6px; border-left:3px solid var(--cv-primary); }
.cv-file-upload { position:relative; display:inline-block; width:100%; }
.cv-file-upload input[type="file"] { position:absolute; opacity:0; width:100%; height:100%; cursor:pointer; }
.cv-file-upload input[type="file"]:disabled { cursor:not-allowed; }
.cv-file-label { display:flex; align-items:center; justify-content:center; gap:10px; padding:40px 20px; border:2px dashed var(--cv-gray-300); border-radius:8px; background:var(--cv-gray-50); cursor:pointer; transition:all .3s; text-align:center; }
.cv-file-label:hover { border-color:var(--cv-primary); background:rgba(37,99,235,.05); }
.cv-file-upload input[type="file"]:disabled ~ .cv-file-label { opacity:0.5; cursor:not-allowed; background:var(--cv-gray-100); border-color:var(--cv-gray-300); }
.cv-current-image { margin-bottom:15px; text-align:center; }
.cv-current-image img { max-width:100%; height:auto; border-radius:8px; box-shadow:var(--cv-shadow); }
.cv-gallery-preview { display:grid; grid-template-columns:repeat(auto-fill,minmax(100px,1fr)); gap:10px; margin-top:10px; }
.cv-gallery-preview img { width:100%; height:100px; object-fit:cover; border-radius:6px; border:2px solid var(--cv-gray-200); }
.cv-media-preview { display:flex; align-items:center; gap:10px; margin-top:6px; }
.cv-media-preview img { width:90px; height:90px; object-fit:cover; border-radius:8px; border:1px solid var(--cv-gray-200); }
.cv-btn { padding:12px 24px; border:none; border-radius:8px; font-size:15px; font-weight:600; cursor:pointer; transition:all .3s; display:inline-flex; align-items:center; gap:8px; text-decoration:none; }
.cv-btn-primary   { background:var(--cv-primary); color:white; }
.cv-btn-primary:hover { background:var(--cv-primary-dark); transform:translateY(-2px); box-shadow:var(--cv-shadow-lg); }
.cv-btn-success   { background:var(--cv-success); color:white; }
.cv-btn-danger    { background:var(--cv-danger);  color:white; }
.cv-btn-secondary { background:var(--cv-gray-200); color:var(--cv-gray-700); }
.cv-btn-warning   { background:var(--cv-warning); color:white; }
.cv-btn-block     { width:100%; justify-content:center; }
.cv-btn-sm        { padding:6px 12px; font-size:12px; }
.cv-modal-overlay { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.7); z-index:99999; align-items:center; justify-content:center; padding:20px; }
.cv-modal-overlay.active { display:flex; }
.cv-modal { background:white; border-radius:var(--cv-radius); max-width:500px; width:100%; padding:30px; position:relative; box-shadow:var(--cv-shadow-lg); }
.cv-modal-close { position:absolute; top:15px; right:15px; background:var(--cv-gray-200); border:none; width:32px; height:32px; border-radius:50%; cursor:pointer; font-size:20px; line-height:1; }
.cv-modal-title { font-size:24px; font-weight:700; margin:0 0 20px; color:var(--cv-gray-900); }
.cv-modal-content { margin-bottom:25px; }
.cv-plano-info { background:var(--cv-gray-50); padding:20px; border-radius:8px; margin-bottom:20px; border-left:4px solid var(--cv-primary); }
.cv-plano-info-title { font-size:18px; font-weight:700; color:var(--cv-gray-900); margin-bottom:10px; }
.cv-plano-info-item { display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid var(--cv-gray-200); }
.cv-plano-info-item:last-child { border-bottom:none; }
.cv-plano-info-label { color:var(--cv-gray-700); font-size:14px; }
.cv-plano-info-value { font-weight:600; color:var(--cv-gray-900); }
.cv-modal-actions { display:flex; gap:10px; }
.cv-panel { background:white; padding:30px; border-radius:var(--cv-radius); box-shadow:var(--cv-shadow); }
.cv-panel-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:25px; padding-bottom:15px; border-bottom:2px solid var(--cv-gray-100); }
.cv-panel-title { font-size:24px; font-weight:700; color:var(--cv-gray-900); margin:0; }
.cv-anuncio-card { background:white; border:2px solid var(--cv-gray-200); border-radius:var(--cv-radius); padding:20px; margin-bottom:15px; transition:all .3s; }
.cv-anuncio-card:hover { border-color:var(--cv-primary); box-shadow:var(--cv-shadow-lg); transform:translateY(-2px); }
.cv-anuncio-header { display:flex; justify-content:space-between; align-items:start; margin-bottom:12px; }
.cv-anuncio-title { font-size:18px; font-weight:600; color:var(--cv-gray-900); margin:0; }
.cv-anuncio-meta { display:flex; gap:15px; margin:10px 0; color:var(--cv-gray-700); font-size:14px; }
.cv-anuncio-actions { display:flex; gap:10px; margin-top:15px; padding-top:15px; border-top:1px solid var(--cv-gray-200); }
.cv-badge { display:inline-block; padding:4px 12px; border-radius:20px; font-size:12px; font-weight:600; text-transform:uppercase; }
.cv-badge-essencial { background:#fbbf24; color:#78350f; }
.cv-badge-destaque  { background:#C0C0C0; color:#333; }
.cv-badge-premium   { background:#FFD700; color:#333; }
.cv-badge-pending   { background:var(--cv-warning); color:white; }
.cv-vitrine-header { margin-bottom:30px; background:linear-gradient(135deg,var(--cv-primary),var(--cv-primary-dark)); padding:40px; border-radius:var(--cv-radius); color:white; text-align:center; }
.cv-vitrine-title  { font-size:32px; font-weight:700; margin:0 0 10px; }
.cv-vitrine-subtitle { font-size:16px; opacity:.9; margin:0; }
.cv-filters { background:white; padding:20px; border-radius:var(--cv-radius); box-shadow:var(--cv-shadow); margin-bottom:30px; display:flex; gap:15px; flex-wrap:wrap; align-items:center; }
.cv-filter-group { flex:1; min-width:200px; }
.cv-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:20px; }
.cv-grid-4col { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; margin-bottom:20px; }
.cv-section-divider { margin:30px 0 20px; display:flex; align-items:center; gap:15px; }
.cv-section-divider-title { font-size:18px; font-weight:700; color:var(--cv-gray-900); white-space:nowrap; }
.cv-section-divider-line  { flex:1; height:2px; background:var(--cv-gray-200); }
.cv-desktop-view { display:block; }
.cv-mobile-view  { display:none; }
.cv-card { background:white; border-radius:var(--cv-radius); overflow:hidden; box-shadow:var(--cv-shadow); transition:all .3s; cursor:default; position:relative; }
.cv-card.clickable { cursor:pointer; }
.cv-card.clickable:hover { transform:translateY(-5px) scale(1.02); box-shadow:var(--cv-shadow-lg); }
.cv-card.cv-card-essencial:hover { transform:none; box-shadow:var(--cv-shadow); }
.cv-card-plan-badge { display:inline-block; padding:4px 10px; border-radius:6px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; margin-bottom:10px; }
.cv-card-plan-badge.essencial { background:#fbbf24; color:#78350f; }
.cv-card-plan-badge.destaque  { background:#C0C0C0; color:#333; }
.cv-card-plan-badge.premium   { background:#FFD700; color:#333; }
.cv-badges-inline { display:flex; flex-wrap:wrap; gap:8px; margin:8px 0 10px; }
.cv-badge-flag { display:inline-block; padding:4px 10px; border-radius:999px; font-size:11px; font-weight:700; }
.cv-badge-flag.verified { background:#dcfce7; color:#166534; }
.cv-badge-flag.destaque { background:#fef3c7; color:#92400e; }
.cv-badge-flag.banner { background:#dbeafe; color:#1d4ed8; }
.cv-badge-flag.selo { background:#fce7f3; color:#be185d; }
.cv-card-image { width:100%; height:160px; object-fit:cover; background:var(--cv-gray-100); }
.cv-card-body  { padding:16px; }
.cv-card-body-essencial { padding:14px 16px; }
.cv-card-essencial-header { display:flex; align-items:center; gap:8px; margin-bottom:8px; }
.cv-card-essencial-icon   { font-size:16px; flex-shrink:0; }
.cv-card-icon        { font-size:28px; margin-bottom:8px; }
.cv-card-title       { font-size:17px; font-weight:600; color:var(--cv-gray-900); margin:0 0 8px; }
.cv-card-description { color:var(--cv-gray-700); font-size:14px; line-height:1.5; margin:0 0 12px; }
.cv-card-meta   { display:flex; justify-content:space-between; align-items:center; padding-top:12px; border-top:1px solid var(--cv-gray-200); }
.cv-card-phone  { color:var(--cv-primary); font-weight:600; font-size:13px; }
.cv-card-ramo   { background:var(--cv-gray-100); padding:4px 10px; border-radius:20px; font-size:11px; color:var(--cv-gray-700); }
.cv-gallery-slider { position:relative; width:100%; height:200px; background:var(--cv-gray-100); border-radius:8px; overflow:hidden; margin-bottom:10px; }
.cv-gallery-img { width:100%; height:100%; object-fit:cover; position:absolute; opacity:0; transition:opacity .5s; }
.cv-gallery-img.active { opacity:1; }
.cv-gallery-nav { display:flex; justify-content:center; gap:8px; margin-top:8px; }
.cv-gallery-dot { width:10px; height:10px; border-radius:50%; background:var(--cv-gray-300); cursor:pointer; transition:all .3s; }
.cv-gallery-dot:hover { background:var(--cv-primary); }
.cv-gallery-dot.active { background:var(--cv-primary); }
.cv-gallery-arrow { position:absolute; top:50%; transform:translateY(-50%); background:rgba(0,0,0,.5); color:white; border:none; padding:8px 12px; cursor:pointer; z-index:10; font-size:18px; transition:all .3s; }
.cv-gallery-arrow:hover { background:rgba(0,0,0,.8); }
.cv-gallery-arrow.left { left:5px; }
.cv-gallery-arrow.right { right:5px; }
.cv-empty       { text-align:center; padding:60px 20px; color:var(--cv-gray-700); }
.cv-empty-icon  { font-size:64px; margin-bottom:20px; opacity:.5; }
.cv-planos-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:25px; margin-top:30px; }
.cv-plano-card  { background:white; border:2px solid var(--cv-gray-200); border-radius:var(--cv-radius); padding:30px; text-align:center; transition:all .3s; }
.cv-plano-card.featured { border-color:var(--cv-primary); background:linear-gradient(135deg,rgba(37,99,235,.05),rgba(37,99,235,.1)); }
.cv-plano-card:hover { transform:translateY(-5px); box-shadow:var(--cv-shadow-lg); }
.cv-plano-nome  { font-size:24px; font-weight:700; margin-bottom:10px; }
.cv-plano-valor { font-size:32px; font-weight:700; color:var(--cv-primary); margin:20px 0; }
.cv-plano-duracao { color:var(--cv-gray-700); margin-bottom:20px; }
.cv-admin-table { width:100%; border-collapse:collapse; margin-top:20px; background:white; border-radius:8px; overflow:hidden; box-shadow:var(--cv-shadow); }
.cv-admin-table th,.cv-admin-table td { padding:12px 15px; text-align:left; border-bottom:1px solid var(--cv-gray-200); }
.cv-admin-table th { background:var(--cv-gray-100); font-weight:600; color:var(--cv-gray-700); }
.cv-admin-table tr:hover { background:var(--cv-gray-50); }
.cv-admin-actions { display:flex; gap:5px; flex-wrap:wrap; }
.cv-admin-actions .cv-btn { padding:6px 12px; font-size:12px; }
.cv-search-bar { display:flex; gap:10px; margin-bottom:20px; }
.cv-search-bar input { flex:1; }
.cv-plano-select-inline { padding:5px 8px; border:1px solid var(--cv-gray-300); border-radius:6px; font-size:12px; background:white; cursor:pointer; min-width:130px; }
.cv-plano-select-inline:focus { outline:none; border-color:var(--cv-primary); }
.cv-toast { position:fixed; bottom:30px; right:30px; background:#1e293b; color:white; padding:14px 22px; border-radius:10px; font-size:14px; font-weight:600; z-index:999999; opacity:0; transform:translateY(20px); transition:all .3s; max-width:340px; }
.cv-toast.show { opacity:1; transform:translateY(0); }
.cv-toast.success { border-left:4px solid var(--cv-success); }
.cv-toast.error   { border-left:4px solid var(--cv-danger); }
.cv-alert { padding:15px 20px; border-radius:8px; margin-bottom:20px; }
.cv-alert-success { background:#d1fae5; color:#065f46; border:1px solid #10b981; }
.cv-alert-error   { background:#fee2e2; color:#991b1b; border:1px solid #ef4444; }
.cv-alert-info    { background:#dbeafe; color:#1e40af; border:1px solid #3b82f6; }
.cv-loading { display:inline-block; width:20px; height:20px; border:3px solid rgba(255,255,255,.3); border-radius:50%; border-top-color:white; animation:spin 1s ease-in-out infinite; }
@keyframes spin { to { transform:rotate(360deg); } }
.cv-selos-section { background:var(--cv-gray-50); border:2px solid var(--cv-gray-200); border-radius:var(--cv-radius); padding:20px; margin-top:15px; }
.cv-selos-section h4 { margin:0 0 15px; font-size:16px; color:var(--cv-gray-900); }
.cv-selo-option { display:flex; align-items:center; gap:12px; padding:12px; border:2px solid var(--cv-gray-200); border-radius:8px; margin-bottom:10px; cursor:pointer; transition:all .3s; }
.cv-selo-option:hover { border-color:var(--cv-primary); background:rgba(37,99,235,.03); }
.cv-selo-option.selected { border-color:var(--cv-primary); background:rgba(37,99,235,.05); }
.cv-selo-option input[type="checkbox"] { width:18px; height:18px; cursor:pointer; }
.cv-selo-option-info { flex:1; }
.cv-selo-option-name { font-weight:600; font-size:14px; color:var(--cv-gray-900); }
.cv-selo-option-desc { font-size:12px; color:var(--cv-gray-700); margin-top:2px; }
.cv-selo-option-price { font-weight:700; color:var(--cv-primary); font-size:15px; }
.cv-total-section { background:var(--cv-primary); color:white; padding:15px 20px; border-radius:8px; margin-top:15px; display:flex; justify-content:space-between; align-items:center; }
.cv-total-label { font-size:14px; font-weight:600; }
.cv-total-value { font-size:20px; font-weight:700; }
@media (max-width:768px) {
  .cv-desktop-view { display:none !important; }
  .cv-mobile-view  { display:block !important; }
  .cv-grid-4col    { grid-template-columns:1fr; }
  .cv-form,.cv-panel { padding:20px; }
  .cv-vitrine-header { padding:30px 20px; }
  .cv-vitrine-title  { font-size:24px; }
  .cv-grid           { grid-template-columns:1fr; }
  .cv-filters        { flex-direction:column; }
  .cv-filter-group   { width:100%; }
  .cv-anuncio-header,.cv-modal-actions { flex-direction:column; }
  .cv-anuncio-actions { flex-direction:column; }
  .cv-btn            { width:100%; justify-content:center; }
  .cv-admin-table    { display:block; overflow-x:auto; }
  .cv-toast          { left:20px; right:20px; bottom:20px; }
}
</style>
<?php });

/* =====================================================
  SHORTCODE: CADASTRO / EDIÇÃO DE ANÚNCIO
===================================================== */
add_shortcode('classificados_cadastro', function () {
  if (!is_user_logged_in()) {
    return '<div class="cv-container"><div class="cv-alert cv-alert-error">Faça login para criar anúncios.</div></div>';
  }

  global $wpdb;
  $user_id  = get_current_user_id();
  $is_admin = current_user_can('manage_options');

  if (!$is_admin) {
    $current_user = wp_get_current_user();
    if (!in_array('subscriber', (array)$current_user->roles)) {
      return '<div class="cv-container"><div class="cv-alert cv-alert-error">Apenas assinantes podem criar anúncios.</div></div>';
    }
  }

  $edit_id  = isset($_GET['editar']) ? intval($_GET['editar']) : 0;
  $titulo   = $descricao = $telefone = $ramo = $plano = $link_externo = '';
  $thumb_id = 0;
  $gallery_ids = [];
  $mensagem = '';

  if ($edit_id) {
    $post = get_post($edit_id);
    if (!$post || $post->post_type !== 'classificado')
      return '<div class="cv-container"><div class="cv-alert cv-alert-error">Anúncio inválido.</div></div>';
    if (!$is_admin && $post->post_author != $user_id)
      return '<div class="cv-container"><div class="cv-alert cv-alert-error">Sem permissão.</div></div>';
    $titulo       = $post->post_title;
    $descricao    = $post->post_content;
    $telefone     = get_post_meta($edit_id,'telefone',true);
    $ramo         = get_post_meta($edit_id,'ramo',true);
    $plano        = get_post_meta($edit_id,'plano',true);
    $link_externo = get_post_meta($edit_id,'link_externo',true);
    $thumb_id     = get_post_thumbnail_id($edit_id);
    $gallery_ids  = get_post_meta($edit_id,'_cv_gallery_ids',true) ?: [];
  }

  if (isset($_POST['salvar_anuncio'])) {
    $plano_escolhido = sanitize_text_field($_POST['plano'] ?? 'plano_a');
    $selos_escolhidos = isset($_POST['selos']) ? array_map('sanitize_text_field', (array)$_POST['selos']) : [];

    if (!$mensagem) {
      $dados = [
        'post_type'    => 'classificado',
        'post_title'   => sanitize_text_field($_POST['titulo']),
        'post_content' => sanitize_textarea_field($_POST['descricao']),
        'post_status'  => $is_admin ? 'publish' : 'draft',
        'post_author'  => $edit_id ? get_post($edit_id)->post_author : $user_id
      ];
      $post_id = $edit_id
        ? wp_update_post(array_merge($dados,['ID'=>$edit_id]))
        : wp_insert_post($dados);
      if ($post_id) {
        update_post_meta($post_id,'telefone',     sanitize_text_field($_POST['telefone']));
        update_post_meta($post_id,'ramo',         sanitize_text_field($_POST['ramo']));
        update_post_meta($post_id,'plano',        $plano_escolhido);

        if ($plano_escolhido !== 'plano_a') {
          update_post_meta($post_id,'link_externo', esc_url_raw($_POST['link_externo'] ?? ''));
        } else {
          delete_post_meta($post_id, 'link_externo');
        }

        if ($plano_escolhido === 'plano_c') {
          cv_upload_gold_imagens($post_id);
        } elseif ($plano_escolhido !== 'plano_a') {
          cv_upload_otimizado('imagem',$post_id,1);
        }
        
        wp_cache_flush();
        clean_post_cache($post_id);

        if (!$is_admin) {
          // Salvar selos escolhidos no post meta temporário para o checkout
          if (!empty($selos_escolhidos)) {
            update_post_meta($post_id, '_cv_selos_pendentes', $selos_escolhidos);
          }
          $redirect_args = ['anuncio'=>$post_id, 'plano'=>$plano_escolhido];
          if (!empty($selos_escolhidos)) {
            $redirect_args['selos'] = implode(',', $selos_escolhidos);
          }
          wp_redirect(add_query_arg($redirect_args, remove_query_arg(['editar','success'])));
          exit;
        } else {
          wp_redirect(add_query_arg('success','1', remove_query_arg(['editar','success','anuncio','plano'])));
          exit;
        }
      }
    }
  }

  if (isset($_GET['success']))
    $mensagem = '<div class="cv-alert cv-alert-success">Anúncio salvo!</div>';

  $planos = get_option('cv_planos');
  $selos  = cv_get_selos();
  $ramos  = cv_ramos();
  $plano_selecionado = $plano ?: 'plano_a';
  $is_payment_mode = isset($_GET['anuncio']) && isset($_GET['plano']);

  ob_start(); ?>
  <div class="cv-container">
    <?php echo $mensagem; ?>
    
    <?php if ($is_payment_mode): ?>
      <div class="cv-alert cv-alert-info" style="text-align:center">
        <strong>Processando seu anúncio...</strong><br>
        Confirme o pagamento no modal abaixo para ativar seu anúncio.
      </div>
    <?php endif; ?>
    
    <form method="post" enctype="multipart/form-data" class="cv-form" id="cv_form_anuncio" <?php if ($is_payment_mode) echo 'style="display:none"'; ?>>
      <h2 style="margin-top:0;text-align:center">
        <?php echo $edit_id ? 'Editar Anúncio' : 'Novo Anúncio'; ?>
      </h2>

      <div class="cv-form-group">
        <label class="cv-form-label">Título <span class="required">*</span></label>
        <input type="text" name="titulo" value="<?php echo esc_attr($titulo); ?>" placeholder="Ex: Pizzaria Bella Napoli" required>
      </div>

      <div class="cv-form-group">
        <label class="cv-form-label">Descrição <span class="required">*</span></label>
        <textarea name="descricao" placeholder="Descreva seu negócio..." required><?php echo esc_textarea($descricao); ?></textarea>
      </div>

      <div class="cv-form-group">
        <label class="cv-form-label">Telefone <span class="required">*</span></label>
        <input type="tel" name="telefone" value="<?php echo esc_attr($telefone); ?>" required>
      </div>

      <div class="cv-form-group">
        <label class="cv-form-label">Ramo <span class="required">*</span></label>
        <select name="ramo" required>
          <option value="">Selecione</option>
          <?php foreach ($ramos as $r): ?>
            <option value="<?php echo esc_attr($r); ?>" <?php selected($ramo,$r); ?>>
              <?php echo cv_icone_ramo($r).' '.esc_html($r); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="cv-form-group" id="cv_link_field">
        <label class="cv-form-label">Link Externo (Opcional)</label>
        <input type="url" name="link_externo" id="cv_link_input" value="<?php echo esc_attr($link_externo); ?>" placeholder="https://wa.me/55...">
        <small class="cv-form-help" id="cv_link_help">Disponível apenas nos planos Destaque e Premium.</small>
      </div>

      <div class="cv-form-group">
        <label class="cv-form-label">Plano</label>
        <select name="plano" id="cv_select_plano" required>
          <?php foreach ($planos as $k=>$p): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($plano_selecionado,$k); ?>>
              <?php echo esc_html($p['nome']).' - '.$p['valor']; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Selos adicionais -->
      <div class="cv-selos-section" id="cv_selos_section">
        <h4>Serviços Adicionais (Selos)</h4>
        <?php foreach ($selos as $selo_id => $selo_data): 
          $selo_preco = cv_get_selo_dados($selo_id);
        ?>
          <label class="cv-selo-option" for="selo_<?php echo esc_attr($selo_id); ?>">
            <input type="checkbox" name="selos[]" id="selo_<?php echo esc_attr($selo_id); ?>" value="<?php echo esc_attr($selo_id); ?>" data-preco="<?php echo esc_attr($selo_preco['preco']); ?>">
            <div class="cv-selo-option-info">
              <div class="cv-selo-option-name"><?php echo esc_html($selo_preco['nome']); ?></div>
              <div class="cv-selo-option-desc">Válido por <?php echo esc_html($selo_preco['duracao'] ?? '30 dias'); ?></div>
            </div>
            <div class="cv-selo-option-price">R$ <?php echo number_format($selo_preco['preco'], 2, ',', '.'); ?></div>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="cv-total-section" id="cv_total_section">
        <span class="cv-total-label">Total:</span>
        <span class="cv-total-value" id="cv_total_value">R$ 0,00</span>
      </div>

      <?php if (!empty($gallery_ids)): ?>
        <div class="cv-form-group" style="margin-top:15px">
          <label class="cv-form-label">Imagens Atuais</label>
          <div class="cv-gallery-preview">
            <?php foreach ($gallery_ids as $img_id): ?>
              <?php echo wp_get_attachment_image($img_id, array(100, 100)); ?>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="cv-form-group" id="cv_image_field" style="margin-top:15px">
        <label class="cv-form-label">
          Imagem <span class="required" id="cv_image_required">*</span>
        </label>
        <div class="cv-file-upload">
          <input type="file" name="imagem" id="cv_file_input" accept="image/*">
          <label for="cv_file_input" class="cv-file-label">
            <span style="font-size:32px">📸</span>
            <div><strong>Clique para selecionar</strong></div>
          </label>
        </div>
        <small class="cv-form-help" id="cv_image_help" style="display:none; margin-top:10px; color:var(--cv-danger); background:#fee2e2; border-left-color:var(--cv-danger);">Upload de imagens não disponível no plano Essencial. Faça upgrade para Destaque ou Premium.</small>
      </div>

      <div class="cv-form-group" id="cv_images_field" style="display:none">
        <label class="cv-form-label" style="margin-bottom:15px">
          Imagens para Slide <span class="required">*</span>
        </label>
        
        <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:15px;">
          <div class="cv-file-upload">
            <input type="file" name="imagem_1" id="cv_file_1" accept="image/*">
            <label for="cv_file_1" class="cv-file-label" style="min-height:120px;">
              <div style="text-align:center">
                <div style="font-size:40px">1</div>
                <strong style="font-size:14px">1ª Imagem</strong>
              </div>
            </label>
          </div>

          <div class="cv-file-upload">
            <input type="file" name="imagem_2" id="cv_file_2" accept="image/*">
            <label for="cv_file_2" class="cv-file-label" style="min-height:120px;">
              <div style="text-align:center">
                <div style="font-size:40px">2</div>
                <strong style="font-size:14px">2ª Imagem</strong>
              </div>
            </label>
          </div>

          <div class="cv-file-upload">
            <input type="file" name="imagem_3" id="cv_file_3" accept="image/*">
            <label for="cv_file_3" class="cv-file-label" style="min-height:120px;">
              <div style="text-align:center">
                <div style="font-size:40px">3</div>
                <strong style="font-size:14px">3ª Imagem</strong>
              </div>
            </label>
          </div>
        </div>
        <small class="cv-form-help" style="margin-top:15px; display:block;">Selecione as 3 imagens para criar um slide visual em seu anúncio no PLANO PREMIUM</small>
      </div>

      <button type="submit" name="salvar_anuncio" class="cv-btn cv-btn-primary cv-btn-block" style="margin-top:20px">
        Publicar
      </button>
    </form>
  </div>

  <div class="cv-modal-overlay" id="cv_payment_modal">
    <div class="cv-modal">
      <button class="cv-modal-close" onclick="cvClosePaymentModal()">&#10005;</button>
      <h3 class="cv-modal-title">Confirmar Pagamento</h3>
      <div class="cv-modal-content">
        <div class="cv-plano-info">
          <div class="cv-plano-info-title" id="cv_modal_plano_nome"></div>
          <div class="cv-plano-info-item">
            <span class="cv-plano-info-label">Duração:</span>
            <span class="cv-plano-info-value" id="cv_modal_duracao"></span>
          </div>
          <div class="cv-plano-info-item">
            <span class="cv-plano-info-label">Valor do Plano:</span>
            <span class="cv-plano-info-value" id="cv_modal_valor"></span>
          </div>
          <div id="cv_modal_selos_list"></div>
          <div class="cv-plano-info-item" style="border-top:2px solid var(--cv-gray-200);margin-top:10px;padding-top:10px">
            <span class="cv-plano-info-label" style="font-weight:700">Total:</span>
            <span class="cv-plano-info-value" id="cv_modal_total" style="color:var(--cv-primary);font-size:18px"></span>
          </div>
        </div>
      </div>
      <div class="cv-modal-actions">
        <button class="cv-btn cv-btn-secondary" style="flex:1" onclick="cvClosePaymentModal()">Cancelar</button>
        <button class="cv-btn cv-btn-success" style="flex:1" id="cv_btn_confirm_payment">Checkout</button>
      </div>
    </div>
  </div>

  <script>
  (function() {
    const fileInput       = document.getElementById('cv_file_input');
    const file1           = document.getElementById('cv_file_1');
    const file2           = document.getElementById('cv_file_2');
    const file3           = document.getElementById('cv_file_3');
    const selectPlano     = document.getElementById('cv_select_plano');
    const imageField      = document.getElementById('cv_image_field');
    const imagesField     = document.getElementById('cv_images_field');
    const imageRequired   = document.getElementById('cv_image_required');
    const imageHelp       = document.getElementById('cv_image_help');
    const linkInput       = document.getElementById('cv_link_input');
    const linkField       = document.getElementById('cv_link_field');
    const linkHelp        = document.getElementById('cv_link_help');
    const totalValue      = document.getElementById('cv_total_value');
    const isAdmin         = <?php echo $is_admin ? 'true' : 'false'; ?>;
    const hasThumb        = <?php echo (!empty($gallery_ids) || $thumb_id) ? 'true' : 'false'; ?>;
    const planosData      = <?php echo json_encode($planos); ?>;

    function atualizarCampoImagem() {
      if (!selectPlano) return;
      const plano = selectPlano.value;

      if (plano === 'plano_a') {
        fileInput.disabled = true;
        file1.disabled = true;
        file2.disabled = true;
        file3.disabled = true;
        imageField.style.display = 'block';
        imagesField.style.display = 'none';
        imageRequired.style.display = 'none';
        imageHelp.style.display = 'block';
        linkInput.disabled = true;
        linkHelp.textContent = 'Disponível apenas nos planos Destaque e Premium.';
        linkHelp.style.color = 'var(--cv-danger)';
        linkHelp.style.background = '#fee2e2';
        linkHelp.style.borderLeftColor = 'var(--cv-danger)';
      } else if (plano === 'plano_c') {
        fileInput.disabled = true;
        file1.disabled = false;
        file2.disabled = false;
        file3.disabled = false;
        imageField.style.display = 'none';
        imagesField.style.display = 'block';
        imageRequired.style.display = 'inline';
        imageHelp.style.display = 'none';
        linkInput.disabled = false;
        linkHelp.textContent = 'Adicione um link de WhatsApp ou site.';
        linkHelp.style.color = '';
        linkHelp.style.background = '';
        linkHelp.style.borderLeftColor = '';
      } else {
        fileInput.disabled = false;
        file1.disabled = true;
        file2.disabled = true;
        file3.disabled = true;
        if (!hasThumb) {
          fileInput.required = true;
          fileInput.setAttribute('required', 'required');
        }
        imageRequired.style.display = 'inline';
        imageField.style.display = 'block';
        imagesField.style.display = 'none';
        imageHelp.style.display = 'none';
        linkInput.disabled = false;
        linkHelp.textContent = 'Adicione um link de WhatsApp ou site.';
        linkHelp.style.color = '';
        linkHelp.style.background = '';
        linkHelp.style.borderLeftColor = '';
      }
      atualizarTotal();
    }

    function atualizarTotal() {
      const plano = selectPlano ? selectPlano.value : 'plano_a';
      let total = planosData[plano] ? planosData[plano].preco : 0;
      
      document.querySelectorAll('input[name="selos[]"]:checked').forEach(function(cb) {
        total += parseFloat(cb.getAttribute('data-preco')) || 0;
      });
      
      if (totalValue) {
        totalValue.textContent = 'R$ ' + total.toFixed(2).replace('.', ',');
      }
    }

    atualizarCampoImagem();
    if (selectPlano) selectPlano.addEventListener('change', atualizarCampoImagem);

    document.querySelectorAll('input[name="selos[]"]').forEach(function(cb) {
      cb.addEventListener('change', function() {
        this.closest('.cv-selo-option').classList.toggle('selected', this.checked);
        atualizarTotal();
      });
    });

    if (fileInput) {
      fileInput.addEventListener('change', function() {
        const lbl = this.nextElementSibling;
        if (this.files.length > 0)
          lbl.innerHTML = '<span style="font-size:32px">OK</span><div><strong>'+this.files[0].name+'</strong></div>';
      });
    }

    [file1, file2, file3].forEach(function(input) {
      if (input) {
        input.addEventListener('change', function() {
          const lbl = this.nextElementSibling;
          if (this.files.length > 0)
            lbl.innerHTML = '<div style="text-align:center"><div style="font-size:40px">OK</div><strong style="font-size:14px">Enviada!</strong></div>';
        });
      }
    });

    const formAnuncio = document.getElementById('cv_form_anuncio');
    if (formAnuncio) {
      formAnuncio.addEventListener('submit', function(e) {
        const planoAtual = selectPlano ? selectPlano.value : '';
        if (planoAtual === 'plano_a') {
          fileInput.disabled = true;
          fileInput.removeAttribute('required');
          linkInput.disabled = true;
        } else if (planoAtual === 'plano_c') {
          fileInput.disabled = true;
        } else {
          fileInput.disabled = false;
          if (!hasThumb) {
            fileInput.required = true;
            fileInput.setAttribute('required', 'required');
          }
        }
      });
    }

    <?php if (isset($_GET['anuncio']) && isset($_GET['plano'])): ?>
    window.addEventListener('DOMContentLoaded', function() {
      var planos    = <?php echo json_encode($planos); ?>;
      var planoData = planos['<?php echo esc_js($_GET['plano']); ?>'];
      var selosFromUrl = '<?php echo esc_js(isset($_GET['selos']) ? sanitize_text_field($_GET['selos']) : ''); ?>';
      if (planoData) cvShowPaymentModal(<?php echo intval($_GET['anuncio']); ?>, '<?php echo esc_js($_GET['plano']); ?>', planoData, selosFromUrl);
    });
    <?php endif; ?>
  })();

  var cvPendingSelos = [];

  function cvShowPaymentModal(anuncioId, planoId, planoData, selosFromUrl) {
    document.getElementById('cv_modal_plano_nome').textContent = planoData.nome;
    document.getElementById('cv_modal_duracao').textContent = planoData.duracao;
    document.getElementById('cv_modal_valor').textContent = planoData.valor;
    
    var selosTotal = 0;
    var selosList = '';
    cvPendingSelos = [];

    // Primeiro tentar pegar selos da URL (após redirect)
    if (selosFromUrl && selosFromUrl.length > 0) {
      var seloIds = selosFromUrl.split(',');
      var selosData = <?php echo json_encode(array_map(function($id, $data) { return ['id' => $id, 'nome' => $data['nome'], 'preco' => $data['preco']]; }, array_keys(cv_get_selos()), array_values(cv_get_selos()))); ?>;
      var selosMap = {};
      selosData.forEach(function(s){ selosMap[s.id] = s; });
      
      seloIds.forEach(function(seloId) {
        seloId = seloId.trim();
        if (selosMap[seloId]) {
          var preco = parseFloat(selosMap[seloId].preco) || 0;
          selosTotal += preco;
          selosList += '<div class="cv-plano-info-item"><span class="cv-plano-info-label">Selo: '+selosMap[seloId].nome+'</span><span class="cv-plano-info-value">R$ '+preco.toFixed(2).replace(".",",")+'</span></div>';
          cvPendingSelos.push(seloId);
        }
      });
    } else {
      // Pegar selos dos checkboxes (antes do redirect)
      document.querySelectorAll('input[name="selos[]"]:checked').forEach(function(cb) {
        var preco = parseFloat(cb.getAttribute('data-preco')) || 0;
        var nome = cb.closest('.cv-selo-option').querySelector('.cv-selo-option-name').textContent;
        selosTotal += preco;
        selosList += '<div class="cv-plano-info-item"><span class="cv-plano-info-label">Selo: '+nome+'</span><span class="cv-plano-info-value">R$ '+preco.toFixed(2).replace(".",",")+'</span></div>';
        cvPendingSelos.push(cb.value);
      });
    }

    document.getElementById('cv_modal_selos_list').innerHTML = selosList;
    
    var total = planoData.preco + selosTotal;
    document.getElementById('cv_modal_total').textContent = 'R$ ' + total.toFixed(2).replace('.', ',');
    
    document.getElementById('cv_payment_modal').classList.add('active');
    document.getElementById('cv_btn_confirm_payment').onclick = function() { cvProcessCheckout(anuncioId, planoId); };
  }

  function cvClosePaymentModal() {
    document.getElementById('cv_payment_modal').classList.remove('active');
  }

  function cvProcessCheckout(anuncioId, planoId) {
    var btn = document.getElementById('cv_btn_confirm_payment');
    btn.innerHTML = '<span class="cv-loading"></span> Processando...';
    btn.disabled = true;
    var fd = new FormData();
    fd.append('action','cv_processar_checkout');
    fd.append('nonce','<?php echo wp_create_nonce('cv_checkout_nonce'); ?>');
    fd.append('anuncio_id', anuncioId);
    fd.append('plano_id', planoId);
    
    // Usar selos do cvPendingSelos (funciona tanto após redirect quanto antes)
    cvPendingSelos.forEach(function(seloId) {
      fd.append('selos[]', seloId);
    });
    
    fetch('<?php echo admin_url('admin-ajax.php'); ?>', {method:'POST', body:fd})
      .then(function(r){ return r.json(); }).then(function(data){
        if (data.success) window.location.href = data.data.checkout_url;
        else alert('Erro: '+(data.data.message||'Erro ao processar'));
        btn.disabled = false;
      })
      .catch(function(){ alert('Erro de conexão'); btn.disabled = false; });
  }
  </script>
  <?php return ob_get_clean();
});

/* =====================================================
  SHORTCODE: PAINEL DO USUÁRIO
===================================================== */
add_shortcode('classificados_painel', function () {
  if (!is_user_logged_in())
    return '<div class="cv-container"><div class="cv-alert cv-alert-error">Faça login.</div></div>';

  $user_id  = get_current_user_id();
  $is_admin = current_user_can('manage_options');
  $current_url = (isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on'?'https':'http')."://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";

  if (isset($_GET['excluir'])) {
    $id = intval($_GET['excluir']);
    $p  = get_post($id);
    if ($p && ($is_admin || $p->post_author==$user_id)) {
      cv_excluir_anuncio_com_imagens($id);
      wp_redirect(remove_query_arg('excluir',$current_url)); exit;
    }
  }

  $args = ['post_type'=>'classificado','posts_per_page'=>-1,'post_status'=>['publish','pending','draft'],'orderby'=>'date','order'=>'DESC'];
  if (!$is_admin) $args['author']=$user_id;
  $q      = new WP_Query($args);
  $planos = get_option('cv_planos');

  ob_start(); ?>
  <div class="cv-container">
    <div class="cv-panel">
      <div class="cv-panel-header">
        <h2 class="cv-panel-title"><?php echo $is_admin?'Todos':'Meus'; ?> Anúncios</h2>
        <a href="<?php echo esc_url(add_query_arg('criar','1',$current_url)); ?>" class="cv-btn cv-btn-primary">Novo</a>
      </div>
      <?php if ($q->have_posts()): while ($q->have_posts()): $q->the_post();
        $plano      = get_post_meta(get_the_ID(),'plano',true);
        $ramo       = get_post_meta(get_the_ID(),'ramo',true);
        $telefone   = get_post_meta(get_the_ID(),'telefone',true);
        $plano_info = $planos[$plano] ?? ['nome'=>'Desconhecido'];
        $aguardando = get_post_meta(get_the_ID(),'aguardando_pagamento',true);
      ?>
        <div class="cv-anuncio-card">
          <div class="cv-anuncio-header">
            <div>
              <h3 class="cv-anuncio-title"><?php the_title(); ?></h3>
              <div class="cv-anuncio-meta">
                <span><?php echo cv_icone_ramo($ramo).' '.esc_html($ramo); ?></span>
                <span><?php echo esc_html($telefone); ?></span>
                <?php if ($is_admin): ?><span><?php echo get_the_author(); ?></span><?php endif; ?>
              </div>
              <?php if ($aguardando==='sim'): ?>
                <div style="margin-top:10px;color:var(--cv-warning);font-size:13px;font-weight:600">Aguardando pagamento</div>
              <?php endif; ?>
            </div>
            <span class="cv-badge <?php echo $plano==='plano_a'?'cv-badge-essencial':($plano==='plano_b'?'cv-badge-destaque':'cv-badge-premium').($aguardando==='sim'?' cv-badge-pending':''); ?>">
              <?php echo esc_html($plano_info['nome']); ?>
            </span>
          </div>
          <div class="cv-anuncio-actions">
            <?php if ($aguardando!=='sim'): ?>
              <a href="<?php echo esc_url(add_query_arg('editar',get_the_ID(),$current_url)); ?>" class="cv-btn cv-btn-secondary">Editar</a>
            <?php endif; ?>
            <a href="<?php echo esc_url(add_query_arg('excluir',get_the_ID(),$current_url)); ?>" onclick="return confirm('Excluir?')" class="cv-btn cv-btn-danger">Excluir</a>
          </div>
        </div>
      <?php endwhile; wp_reset_postdata(); else: ?>
        <div class="cv-empty">
          <div class="cv-empty-icon">📭</div>
          <p>Nenhum anúncio</p>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php return ob_get_clean();
});

/* =====================================================
  HELPER: ORDENAR ANÚNCIOS POR SELO
===================================================== */
function cv_ordenar_por_selo($ads) {
  usort($ads, function($a, $b) {
    $a_has_destaque = (get_post_meta($a->ID, 'destaque_home', true) === 'yes') ? 1 : 0;
    $b_has_destaque = (get_post_meta($b->ID, 'destaque_home', true) === 'yes') ? 1 : 0;

    $a_has_selo = cv_anuncio_tem_selo($a->ID) ? 1 : 0;
    $b_has_selo = cv_anuncio_tem_selo($b->ID) ? 1 : 0;

    if ($a_has_destaque !== $b_has_destaque) return $b_has_destaque - $a_has_destaque;
    if ($a_has_selo !== $b_has_selo) return $b_has_selo - $a_has_selo;

    return strtotime($b->post_date) - strtotime($a->post_date);
  });
  return $ads;
}

function cv_anuncio_tem_selo($post_id) {
  if (get_post_meta($post_id, 'verificado', true) === 'yes') return true;
  if (get_post_meta($post_id, 'destaque_home', true) === 'yes') return true;
  if (get_post_meta($post_id, 'banner_patrocinado', true) === 'yes') return true;
  if (get_post_meta($post_id, 'selo_premium', true) === 'yes') return true;
  return false;
}

/* =====================================================
  SHORTCODE: VITRINE (SEÇÕES SEPARADAS)
===================================================== */
add_shortcode('classificados_vitrine', function () {
  $ramo_filter = isset($_GET['ramo']) ? sanitize_text_field($_GET['ramo']) : '';
  $planos      = get_option('cv_planos');

  $args = [
    'post_type'      => 'classificado',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'date',
    'order'          => 'DESC'
  ];

  if ($ramo_filter) {
    $args['meta_query'] = [
      ['key'=>'ramo','value'=>$ramo_filter,'compare'=>'=']
    ];
  }

  $q = new WP_Query($args);
  
  $premium_ads = [];
  $destaque_ads = [];
  $essencial_ads = [];

  while ($q->have_posts()) {
    $q->the_post();
    $ad_id = get_the_ID();
    $ad_plano = get_post_meta($ad_id,'plano',true);
    if (empty($ad_plano)) $ad_plano = 'plano_a';

    $post_obj = get_post($ad_id);

    switch ($ad_plano) {
      case 'plano_c':
        $premium_ads[] = $post_obj;
        break;
      case 'plano_b':
        $destaque_ads[] = $post_obj;
        break;
      default:
        $essencial_ads[] = $post_obj;
        break;
    }
  }

  wp_reset_postdata();

  $premium_ads = cv_ordenar_por_selo($premium_ads);
  $destaque_ads = cv_ordenar_por_selo($destaque_ads);
  $essencial_ads = cv_ordenar_por_selo($essencial_ads);

  $all_empty = empty($premium_ads) && empty($destaque_ads) && empty($essencial_ads);

  ob_start(); ?>
  <div class="cv-container">
    <div class="cv-vitrine-header">
      <h1 class="cv-vitrine-title">Classificados</h1>
      <p class="cv-vitrine-subtitle">Encontre os melhores negócios</p>
    </div>

    <div class="cv-filters">
      <div class="cv-filter-group">
        <label class="cv-form-label">Filtrar</label>
        <select id="cv_filter_ramo">
          <option value="">Todos</option>
          <?php foreach (cv_ramos() as $r): ?>
            <option value="<?php echo esc_attr($r); ?>" <?php selected($ramo_filter,$r); ?>>
              <?php echo cv_icone_ramo($r).' '.esc_html($r); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:flex;align-items:flex-end">
        <button onclick="document.getElementById('cv_filter_ramo').value='';window.location.href=window.location.pathname;" class="cv-btn cv-btn-secondary">Limpar</button>
      </div>
    </div>

    <?php if ($all_empty): ?>
      <div class="cv-empty">
        <div class="cv-empty-icon">🔍</div>
        <p>Nenhum anúncio encontrado</p>
      </div>
    <?php else: ?>

      <!-- DESKTOP VIEW -->
      <div class="cv-desktop-view">

        <?php if (!empty($premium_ads)): ?>
          <div class="cv-section-divider">
            <span class="cv-section-divider-title">Premium</span>
            <span class="cv-section-divider-line"></span>
          </div>
          <div class="cv-grid-4col">
            <?php foreach ($premium_ads as $post_obj): ?>
              <?php echo cv_render_card($post_obj, $planos, 'premium'); ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($destaque_ads)): ?>
          <div class="cv-section-divider">
            <span class="cv-section-divider-title">Destaque</span>
            <span class="cv-section-divider-line"></span>
          </div>
          <div class="cv-grid-4col">
            <?php foreach ($destaque_ads as $post_obj): ?>
              <?php echo cv_render_card($post_obj, $planos, 'destaque'); ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($essencial_ads)): ?>
          <div class="cv-section-divider">
            <span class="cv-section-divider-title">Essencial</span>
            <span class="cv-section-divider-line"></span>
          </div>
          <div class="cv-grid-4col">
            <?php foreach ($essencial_ads as $post_obj): ?>
              <?php echo cv_render_card($post_obj, $planos, 'essencial'); ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>

      <!-- MOBILE VIEW: Intercalado Premium > Essencial > Destaque -->
      <div class="cv-mobile-view">
        <div class="cv-grid">
          <?php
          $max_len = max(count($premium_ads), count($destaque_ads), count($essencial_ads));
          for ($i = 0; $i < $max_len; $i++):
            if (isset($premium_ads[$i])):
              echo cv_render_card($premium_ads[$i], $planos, 'premium');
            endif;
            if (isset($essencial_ads[$i])):
              echo cv_render_card($essencial_ads[$i], $planos, 'essencial');
            endif;
            if (isset($destaque_ads[$i])):
              echo cv_render_card($destaque_ads[$i], $planos, 'destaque');
            endif;
          endfor;
          ?>
        </div>
      </div>

    <?php endif; ?>
  </div>

  <script>
  var cvGalleryTimers = {};

  function cvGalleryPrev(postId) {
    var slider = document.getElementById('slider-' + postId);
    if (!slider) return;
    var imgs = slider.querySelectorAll('.cv-gallery-img');
    var current = Array.prototype.findIndex.call(imgs, function(i){ return i.classList.contains('active'); });
    var prev = (current - 1 + imgs.length) % imgs.length;
    cvGalleryGoto(postId, prev);
  }

  function cvGalleryNext(postId) {
    var slider = document.getElementById('slider-' + postId);
    if (!slider) return;
    var imgs = slider.querySelectorAll('.cv-gallery-img');
    var current = Array.prototype.findIndex.call(imgs, function(i){ return i.classList.contains('active'); });
    var next = (current + 1) % imgs.length;
    cvGalleryGoto(postId, next);
  }

  function cvGalleryGoto(postId, idx) {
    var slider = document.getElementById('slider-' + postId);
    if (!slider) return;
    
    var imgs = slider.querySelectorAll('.cv-gallery-img');
    var dotsContainer = slider.parentElement.querySelector('.cv-gallery-nav');
    
    imgs.forEach(function(i){ i.classList.remove('active'); });
    imgs[idx].classList.add('active');
    
    if (dotsContainer) {
      var dots = dotsContainer.querySelectorAll('.cv-gallery-dot');
      dots.forEach(function(d){ d.classList.remove('active'); });
      if (dots[idx]) dots[idx].classList.add('active');
    }
    
    if (cvGalleryTimers[postId]) clearInterval(cvGalleryTimers[postId]);
    cvGalleryStartAutoPlay(postId);
  }

  function cvGalleryStartAutoPlay(postId) {
    var slider = document.getElementById('slider-' + postId);
    if (!slider) return;
    
    var imgs = slider.querySelectorAll('.cv-gallery-img');
    if (imgs.length <= 1) return;
    
    cvGalleryTimers[postId] = setInterval(function() {
      cvGalleryNext(postId);
    }, 5000);
  }

  window.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.cv-gallery-slider').forEach(function(slider) {
      var postId = slider.getAttribute('data-post-id');
      if (postId) cvGalleryStartAutoPlay(postId);
    });
  });

  document.getElementById('cv_filter_ramo').addEventListener('change', function(){
    window.location.href = this.value ? '?ramo='+encodeURIComponent(this.value) : window.location.pathname;
  });
  </script>
  <?php return ob_get_clean();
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
          <img src="<?php echo esc_url(wp_get_attachment_url($img_id)); ?>" alt="Imagem <?php echo $idx + 1; ?>" class="cv-gallery-img<?php echo $idx === 0 ? ' active' : ''; ?>" style="cursor:default">
        <?php endforeach; ?>
        <?php if (count($gallery_ids) > 1): ?>
          <button class="cv-gallery-arrow left" onclick="event.stopPropagation(); cvGalleryPrev(<?php echo $ad_id; ?>)">&#10094;</button>
          <button class="cv-gallery-arrow right" onclick="event.stopPropagation(); cvGalleryNext(<?php echo $ad_id; ?>)">&#10095;</button>
        <?php endif; ?>
      </div>
      <?php if (count($gallery_ids) > 1): ?>
        <div class="cv-gallery-nav" onclick="event.stopPropagation()">
          <?php foreach ($gallery_ids as $idx => $img_id): ?>
            <span class="cv-gallery-dot<?php echo $idx === 0 ? ' active' : ''; ?>" onclick="event.stopPropagation(); cvGalleryGoto(<?php echo $ad_id; ?>, <?php echo $idx; ?>); return false;"></span>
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
  if (get_post_meta($post_id, 'verificado', true) === 'yes') {
    $badges[] = '<span class="cv-badge-flag verified">Verificado</span>';
  }
  if (get_post_meta($post_id, 'destaque_home', true) === 'yes') {
    $badges[] = '<span class="cv-badge-flag destaque">Destaque</span>';
  }
  if (get_post_meta($post_id, 'banner_patrocinado', true) === 'yes') {
    $badges[] = '<span class="cv-badge-flag banner">Patrocinado</span>';
  }
  if (get_post_meta($post_id, 'selo_premium', true) === 'yes') {
    $badges[] = '<span class="cv-badge-flag selo">Selo</span>';
  }

  return !empty($badges) ? '<div class="cv-badges-inline">' . implode('', $badges) . '</div>' : '';
}

/* =====================================================
  SHORTCODE: ADMIN - GERENCIAR PLANOS E SELOS
===================================================== */
add_shortcode('classificados_admin_planos', function () {
  if (!current_user_can('manage_options'))
    return '<div class="cv-container"><div class="cv-alert cv-alert-error">Admin only.</div></div>';

  wp_enqueue_media();

  $mensagem    = '';
  $current_url = (isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on'?'https':'http')."://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";

  if (isset($_POST['salvar_planos'])) {
    $planos = [
      'plano_a'=>['nome'=>sanitize_text_field($_POST['a_nome'] ?? 'Essencial'), 'duracao'=>sanitize_text_field($_POST['a_duracao'] ?? '30 dias'), 'valor'=>sanitize_text_field($_POST['a_valor'] ?? 'R$ 19,90'), 'preco'=>floatval(str_replace(['R$',' ',','],[''  ,'','.'],$_POST['a_preco'] ?? '19,90'))],
      'plano_b'=>['nome'=>sanitize_text_field($_POST['b_nome'] ?? 'Destaque'), 'duracao'=>sanitize_text_field($_POST['b_duracao'] ?? '60 dias'), 'valor'=>sanitize_text_field($_POST['b_valor'] ?? 'R$ 49,90'), 'preco'=>floatval(str_replace(['R$',' ',','],[''  ,'','.'],$_POST['b_preco'] ?? '49,90'))],
      'plano_c'=>['nome'=>sanitize_text_field($_POST['c_nome'] ?? 'Premium'), 'duracao'=>sanitize_text_field($_POST['c_duracao'] ?? '90 dias'), 'valor'=>sanitize_text_field($_POST['c_valor'] ?? 'R$ 89,90'), 'preco'=>floatval(str_replace(['R$',' ',','],[''  ,'','.'],$_POST['c_preco'] ?? '89,90'))]
    ];
    update_option('cv_planos', $planos);
    // Forçar sync com WooCommerce imediatamente
    cv_sync_planos_para_woo();
    wp_cache_flush();
    // Redirecionar para atualizar a página com dados novos
    wp_redirect(add_query_arg('cv_saved', 'planos', remove_query_arg(['cv_saved'])));
    exit;
  }

  if (isset($_GET['cv_saved'])) {
    $tipo_salvo = sanitize_text_field($_GET['cv_saved']);
    if ($tipo_salvo === 'planos') {
      $mensagem = '<div class="cv-alert cv-alert-success">Planos atualizados e sincronizados com WooCommerce!</div>';
    } elseif ($tipo_salvo === 'selos') {
      $mensagem = '<div class="cv-alert cv-alert-success">Selos atualizados e sincronizados com WooCommerce!</div>';
    }
  }

  if (isset($_POST['salvar_selos'])) {
    $selos = [];
    $selo_keys = isset($_POST['selo_key']) ? (array)$_POST['selo_key'] : [];
    $selo_nomes = isset($_POST['selo_nome']) ? (array)$_POST['selo_nome'] : [];
    $selo_duracoes = isset($_POST['selo_duracao']) ? (array)$_POST['selo_duracao'] : [];
    $selo_precos = isset($_POST['selo_preco']) ? (array)$_POST['selo_preco'] : [];
    $selo_tipos = isset($_POST['selo_tipo']) ? (array)$_POST['selo_tipo'] : [];
    
    foreach ($selo_keys as $idx => $key) {
      $key = sanitize_key($key);
      if (empty($key)) continue;
      $selos[$key] = [
        'nome' => sanitize_text_field($selo_nomes[$idx] ?? ''),
        'duracao' => sanitize_text_field($selo_duracoes[$idx] ?? '30 dias'),
        'preco' => floatval(str_replace(['R$',' ',','], ['','','.'], $selo_precos[$idx] ?? '0')),
        'tipo' => sanitize_text_field($selo_tipos[$idx] ?? '')
      ];
    }
    
    if (!empty($selos)) {
      update_option('cv_selos', $selos);
      // Forçar sync com WooCommerce imediatamente
      cv_sync_selos_para_woo();
      wp_cache_flush();
      // Redirecionar para atualizar a página com dados novos
      wp_redirect(add_query_arg('cv_saved', 'selos', remove_query_arg(['cv_saved'])));
      exit;
    }
  }

  if (isset($_GET['admin_delete'])) {
    $del_id=intval($_GET['admin_delete']);
    if (get_post_type($del_id)==='classificado') {
      cv_excluir_anuncio_com_imagens($del_id);
      wp_cache_flush();
      $mensagem='<div class="cv-alert cv-alert-success">Anúncio excluído!</div>';
    }
  }

  if (isset($_POST['admin_save_ad'])) {
    $ad_id = isset($_POST['ad_id'])?intval($_POST['ad_id']):0;
    $plano_admin = sanitize_text_field($_POST['ad_plano'] ?? 'plano_a');
    $status = 'publish';
    $dados = ['post_type'=>'classificado','post_title'=>sanitize_text_field($_POST['ad_titulo']),'post_content'=>sanitize_textarea_field($_POST['ad_descricao']),'post_status'=>$status];
    if ($ad_id) { 
      $dados['ID']=$ad_id; 
      $post_id=wp_update_post($dados); 
    } else {        
      $dados['post_author'] = get_current_user_id();
      $post_id=wp_insert_post($dados); 
    }
    if ($post_id) {
      update_post_meta($post_id,'telefone',     sanitize_text_field($_POST['ad_telefone']));
      update_post_meta($post_id,'ramo',         sanitize_text_field($_POST['ad_ramo']));
      update_post_meta($post_id,'plano',        $plano_admin);
      update_post_meta($post_id,'verificado',   isset($_POST['admin_verificado']) ? 'yes' : 'no');
      update_post_meta($post_id,'destaque_home', isset($_POST['admin_destaque_home']) ? 'yes' : 'no');
      update_post_meta($post_id,'banner_patrocinado', isset($_POST['admin_banner_patrocinado']) ? 'yes' : 'no');
      update_post_meta($post_id,'selo_premium', isset($_POST['admin_selo_premium']) ? 'yes' : 'no');

      if ($plano_admin !== 'plano_a') {
        update_post_meta($post_id,'link_externo', esc_url_raw($_POST['ad_link']??''));
      } else {
        delete_post_meta($post_id, 'link_externo');
      }

      if (isset($_POST['admin_verificado'])) {
        update_post_meta($post_id,'verificado_em', current_time('mysql'));
        update_post_meta($post_id,'verificado_por', 'admin');
        update_post_meta($post_id,'tipo_verificacao', 'manual');
      } else {
        delete_post_meta($post_id, 'verificado_em');
        delete_post_meta($post_id, 'verificado_por');
        delete_post_meta($post_id, 'tipo_verificacao');
      }
      
      $media_image_id = intval($_POST['admin_media_image_id'] ?? 0);
      if ($media_image_id) {
        set_post_thumbnail($post_id, $media_image_id);
      } elseif (!empty($_FILES['imagem']['name']) && $plano_admin !== 'plano_a') {
        cv_upload_otimizado('imagem',$post_id,1);
      }

      if ($plano_admin === 'plano_c') {
        $gallery_ids = [];
        $gallery_media_ids = isset($_POST['admin_gallery_media_ids']) ? array_filter(array_map('intval', explode(',', sanitize_text_field($_POST['admin_gallery_media_ids'])))) : [];
        if (!empty($gallery_media_ids)) {
          $gallery_ids = $gallery_media_ids;
        } else {
          $tem_upload_gold = false;
          for ($i = 1; $i <= 3; $i++) {
            if (!empty($_FILES['admin_imagem_'.$i]['name'])) {
              $tem_upload_gold = true;
              break;
            }
          }
          if ($tem_upload_gold) {
            $gallery_ids = get_post_meta($post_id, '_cv_gallery_ids', true);
            if ($gallery_ids && is_array($gallery_ids)) {
              foreach ($gallery_ids as $img_id) {
                wp_delete_attachment($img_id, true);
              }
            }
            cv_upload_gold_imagens_admin($post_id);
            $gallery_ids = get_post_meta($post_id, '_cv_gallery_ids', true) ?: [];
          }
        }

        if (!empty($gallery_ids)) {
          update_post_meta($post_id, '_cv_gallery_ids', $gallery_ids);
        }
      }
      
      wp_cache_flush();
      clean_post_cache($post_id);
      $p = get_option('cv_planos');
      $mensagem='<div class="cv-alert cv-alert-success">Anúncio salvo com plano: '.$p[$plano_admin]['nome'].'!</div>';
      $_GET['admin_edit']=null;
    }
  }

  $edit_mode=false; $e_titulo=$e_desc=$e_tel=$e_ramo=$e_link=$e_plano=''; $e_verificado=$e_destaque_home=$e_banner_patrocinado=$e_selo_premium='no'; $e_id=0;
  if (isset($_GET['admin_edit'])) {
    $e_id=intval($_GET['admin_edit']);
    $post=get_post($e_id);
    if ($post&&$post->post_type==='classificado') {
      $edit_mode=true; $e_titulo=$post->post_title; $e_desc=$post->post_content;
      $e_tel=get_post_meta($e_id,'telefone',true); $e_ramo=get_post_meta($e_id,'ramo',true); $e_link=get_post_meta($e_id,'link_externo',true);
      $e_plano=get_post_meta($e_id,'plano',true) ?: 'plano_a';
      $e_verificado=(get_post_meta($e_id,'verificado',true)==='yes') ? 'yes' : 'no';
      $e_destaque_home=(get_post_meta($e_id,'destaque_home',true)==='yes') ? 'yes' : 'no';
      $e_banner_patrocinado=(get_post_meta($e_id,'banner_patrocinado',true)==='yes') ? 'yes' : 'no';
      $e_selo_premium=(get_post_meta($e_id,'selo_premium',true)==='yes') ? 'yes' : 'no';
    }
  }

  $search_query=isset($_GET['admin_search'])?sanitize_text_field($_GET['admin_search']):'';
  $args_list=['post_type'=>'classificado','post_status'=>'any','posts_per_page'=>10,'orderby'=>'date','order'=>'DESC'];
  if ($search_query) {
    $user=get_user_by('login',$search_query)?:get_user_by('slug',$search_query);
    if ($user) $args_list['author']=$user->ID; else $args_list['s']=$search_query;
  }
  $ads_query=new WP_Query($args_list);
  $p=get_option('cv_planos'); $selos=cv_get_selos(); $ramos=cv_ramos();

  ob_start(); ?>
  <div class="cv-container">
    <?php echo $mensagem; ?>
    <div class="cv-panel">

      <!-- SEÇÃO PLANOS -->
      <div class="cv-panel-header"><h2 class="cv-panel-title">Planos</h2></div>

      <form method="post">
        <div class="cv-planos-grid">
          <div class="cv-plano-card">
            <h4 class="cv-plano-nome">Essencial (A)</h4>
            <div class="cv-form-group"><label class="cv-form-label">Nome</label><input type="text" name="a_nome" value="<?php echo esc_attr($p['plano_a']['nome']??'Essencial');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Duração</label><input type="text" name="a_duracao" value="<?php echo esc_attr($p['plano_a']['duracao']??'30 dias');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Valor Display</label><input type="text" name="a_valor" value="<?php echo esc_attr($p['plano_a']['valor']??'R$ 19,90');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Preço</label><input type="number" name="a_preco" step="0.01" value="<?php echo esc_attr($p['plano_a']['preco']??19.90);?>"></div>
          </div>
          <div class="cv-plano-card featured">
            <h4 class="cv-plano-nome">Destaque (B)</h4>
            <div class="cv-form-group"><label class="cv-form-label">Nome</label><input type="text" name="b_nome" value="<?php echo esc_attr($p['plano_b']['nome']??'Destaque');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Duração</label><input type="text" name="b_duracao" value="<?php echo esc_attr($p['plano_b']['duracao']??'60 dias');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Valor Display</label><input type="text" name="b_valor" value="<?php echo esc_attr($p['plano_b']['valor']??'R$ 49,90');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Preço</label><input type="number" name="b_preco" step="0.01" value="<?php echo esc_attr($p['plano_b']['preco']??49.90);?>"></div>
          </div>
          <div class="cv-plano-card">
            <h4 class="cv-plano-nome">Premium (C)</h4>
            <div class="cv-form-group"><label class="cv-form-label">Nome</label><input type="text" name="c_nome" value="<?php echo esc_attr($p['plano_c']['nome']??'Premium');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Duração</label><input type="text" name="c_duracao" value="<?php echo esc_attr($p['plano_c']['duracao']??'90 dias');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Valor Display</label><input type="text" name="c_valor" value="<?php echo esc_attr($p['plano_c']['valor']??'R$ 89,90');?>"></div>
            <div class="cv-form-group"><label class="cv-form-label">Preço</label><input type="number" name="c_preco" step="0.01" value="<?php echo esc_attr($p['plano_c']['preco']??89.90);?>"></div>
          </div>
        </div>
        <div style="margin-top:30px;text-align:center">
          <button type="submit" name="salvar_planos" class="cv-btn cv-btn-primary" style="min-width:300px">Salvar Planos</button>
        </div>
      </form>

      <hr style="margin:40px 0;border:0;border-top:2px solid var(--cv-gray-200)">

      <!-- SEÇÃO SELOS -->
      <div class="cv-panel-header"><h2 class="cv-panel-title">Selos (Serviços Adicionais)</h2></div>
      <p style="color:var(--cv-gray-700);font-size:14px;margin-bottom:20px">Os selos são sincronizados automaticamente com o WooCommerce. Altere aqui e o produto correspondente será atualizado.</p>

      <form method="post" id="cv_selos_form">
        <div id="cv_selos_container">
          <?php $idx = 0; foreach ($selos as $selo_key => $selo_data): ?>
          <div class="cv-anuncio-card" style="margin-bottom:15px" data-selo-idx="<?php echo $idx; ?>">
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:15px;align-items:end">
              <input type="hidden" name="selo_key[]" value="<?php echo esc_attr($selo_key); ?>">
              <div class="cv-form-group" style="margin:0"><label class="cv-form-label">Nome</label><input type="text" name="selo_nome[]" value="<?php echo esc_attr($selo_data['nome']); ?>" required></div>
              <div class="cv-form-group" style="margin:0"><label class="cv-form-label">Duração</label><input type="text" name="selo_duracao[]" value="<?php echo esc_attr($selo_data['duracao']); ?>"></div>
              <div class="cv-form-group" style="margin:0"><label class="cv-form-label">Preço</label><input type="number" name="selo_preco[]" step="0.01" value="<?php echo esc_attr($selo_data['preco']); ?>" required></div>
              <div class="cv-form-group" style="margin:0"><label class="cv-form-label">Tipo</label>
                <select name="selo_tipo[]">
                  <option value="verificado" <?php selected($selo_data['tipo'],'verificado'); ?>>Verificado</option>
                  <option value="destaque_home" <?php selected($selo_data['tipo'],'destaque_home'); ?>>Destaque</option>
                  <option value="banner_patrocinado" <?php selected($selo_data['tipo'],'banner_patrocinado'); ?>>Banner</option>
                  <option value="selo_premium" <?php selected($selo_data['tipo'],'selo_premium'); ?>>Selo Premium</option>
                </select>
              </div>
              <button type="button" class="cv-btn cv-btn-danger cv-btn-sm" onclick="this.closest('.cv-anuncio-card').remove()">X</button>
            </div>
          </div>
          <?php $idx++; endforeach; ?>
        </div>
        <div style="display:flex;gap:10px;margin-top:15px">
          <button type="button" class="cv-btn cv-btn-secondary" onclick="cvAdminAddSelo()">+ Adicionar Selo</button>
          <button type="submit" name="salvar_selos" class="cv-btn cv-btn-primary">Salvar Selos</button>
        </div>
      </form>

      <hr style="margin:40px 0;border:0;border-top:2px solid var(--cv-gray-200)">

      <!-- SEÇÃO CRIAR/EDITAR ANÚNCIO -->
      <div class="cv-panel-header">
        <h2 class="cv-panel-title"><?php echo $edit_mode?'Editar':'Criar'; ?> Anúncio</h2>
        <?php if ($edit_mode): ?>
          <a href="<?php echo remove_query_arg('admin_edit',$current_url);?>" class="cv-btn cv-btn-secondary">Cancelar</a>
        <?php endif; ?>
      </div>
      <form method="post" enctype="multipart/form-data" class="cv-form" style="max-width:100%;box-shadow:none;border:1px solid var(--cv-gray-200)" id="cv_admin_form">
        <?php if ($edit_mode): ?><input type="hidden" name="ad_id" value="<?php echo esc_attr($e_id);?>"><?php endif; ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
          <div class="cv-form-group"><label class="cv-form-label">Título</label><input type="text" name="ad_titulo" value="<?php echo esc_attr($e_titulo);?>" required></div>
          <div class="cv-form-group"><label class="cv-form-label">Telefone</label><input type="tel" name="ad_telefone" value="<?php echo esc_attr($e_tel);?>" required></div>
        </div>
        <div class="cv-form-group"><label class="cv-form-label">Descrição</label><textarea name="ad_descricao" style="min-height:80px" required><?php echo esc_textarea($e_desc);?></textarea></div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px">
          <div class="cv-form-group"><label class="cv-form-label">Ramo</label>
            <select name="ad_ramo" required>
              <option value="">Selecione...</option>
              <?php foreach ($ramos as $r): ?><option value="<?php echo esc_attr($r);?>" <?php selected($e_ramo,$r);?>><?php echo esc_html($r);?></option><?php endforeach;?>
            </select>
          </div>
          <div class="cv-form-group"><label class="cv-form-label">Plano</label>
            <select name="ad_plano" id="cv_admin_plano_select" onchange="cv_admin_atualizar_campos_imagem()" required>
              <?php foreach ($p as $pk=>$pv): ?>
                <option value="<?php echo esc_attr($pk);?>" <?php selected($e_plano,$pk);?>><?php echo esc_html($pv['nome']);?></option>
              <?php endforeach;?>
            </select>
          </div>
          <div class="cv-form-group" id="cv_admin_link_field"><label class="cv-form-label">Link</label><input type="url" name="ad_link" id="cv_admin_link_input" value="<?php echo esc_attr($e_link);?>"></div>
        </div>

        <div class="cv-form-group" id="cv_admin_image_field">
          <label class="cv-form-label">Imagem</label>
          <div class="cv-file-upload">
            <input type="file" name="imagem" id="cv_admin_file_single" accept="image/*">
            <label for="cv_admin_file_single" class="cv-file-label">
              <span style="font-size:32px">📸</span>
              <div><strong>Clique para selecionar</strong></div>
            </label>
          </div>
          <div style="margin-top:10px; display:flex; gap:10px; flex-wrap:wrap; align-items:center">
            <button type="button" class="cv-btn cv-btn-secondary cv-open-media-library" data-target="cv_admin_media_image_id" data-preview="cv_admin_media_preview">Biblioteca do WordPress</button>
            <input type="hidden" name="admin_media_image_id" id="cv_admin_media_image_id" value="">
            <div id="cv_admin_media_preview" class="cv-media-preview"></div>
          </div>
        </div>

        <div class="cv-form-group" style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:12px; margin-top:12px">
          <label class="cv-form-label" style="display:flex; align-items:center; gap:8px; margin:0">
            <input type="checkbox" name="admin_verificado" value="1" <?php checked($e_verificado, 'yes'); ?>>
            <span>Verificado</span>
          </label>
          <label class="cv-form-label" style="display:flex; align-items:center; gap:8px; margin:0">
            <input type="checkbox" name="admin_destaque_home" value="1" <?php checked($e_destaque_home, 'yes'); ?>>
            <span>Empresa destaque</span>
          </label>
          <label class="cv-form-label" style="display:flex; align-items:center; gap:8px; margin:0">
            <input type="checkbox" name="admin_banner_patrocinado" value="1" <?php checked($e_banner_patrocinado, 'yes'); ?>>
            <span>Banner patrocinado</span>
          </label>
          <label class="cv-form-label" style="display:flex; align-items:center; gap:8px; margin:0">
            <input type="checkbox" name="admin_selo_premium" value="1" <?php checked($e_selo_premium, 'yes'); ?>>
            <span>Selo premium</span>
          </label>
        </div>

        <div class="cv-form-group" id="cv_admin_images_field" style="display:none">
          <label class="cv-form-label" style="margin-bottom:15px">Imagens para Slide</label>
          <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:15px;">
            <div class="cv-file-upload">
              <input type="file" name="admin_imagem_1" id="cv_admin_file_1" accept="image/*">
              <label for="cv_admin_file_1" class="cv-file-label" style="min-height:120px;">
                <div style="text-align:center"><div style="font-size:40px">1</div><strong style="font-size:14px">1ª Imagem</strong></div>
              </label>
            </div>
            <div class="cv-file-upload">
              <input type="file" name="admin_imagem_2" id="cv_admin_file_2" accept="image/*">
              <label for="cv_admin_file_2" class="cv-file-label" style="min-height:120px;">
                <div style="text-align:center"><div style="font-size:40px">2</div><strong style="font-size:14px">2ª Imagem</strong></div>
              </label>
            </div>
            <div class="cv-file-upload">
              <input type="file" name="admin_imagem_3" id="cv_admin_file_3" accept="image/*">
              <label for="cv_admin_file_3" class="cv-file-label" style="min-height:120px;">
                <div style="text-align:center"><div style="font-size:40px">3</div><strong style="font-size:14px">3ª Imagem</strong></div>
              </label>
            </div>
          </div>
          <div style="margin-top:15px; display:flex; gap:10px; flex-wrap:wrap; align-items:center">
            <button type="button" class="cv-btn cv-btn-secondary cv-open-media-library" data-multiple="1" data-target="cv_admin_gallery_media_ids" data-preview="cv_admin_gallery_preview">Escolher da biblioteca</button>
            <input type="hidden" name="admin_gallery_media_ids" id="cv_admin_gallery_media_ids" value="">
            <div id="cv_admin_gallery_preview" class="cv-gallery-preview"></div>
          </div>
          <small class="cv-form-help" style="margin-top:15px; display:block;">Selecione as 3 imagens para criar um slide visual no PLANO PREMIUM</small>
        </div>

        <button type="submit" name="admin_save_ad" class="cv-btn cv-btn-success" id="cv_admin_save_btn"><?php echo $edit_mode?'Salvar':'Publicar';?></button>
      </form>

      <hr style="margin:40px 0;border:0;border-top:2px solid var(--cv-gray-200)">

      <!-- SEÇÃO LISTA DE ANÚNCIOS -->
      <div class="cv-panel-header"><h2 class="cv-panel-title">Anúncios</h2></div>
      <form method="get" class="cv-search-bar">
        <input type="text" name="admin_search" value="<?php echo esc_attr($search_query);?>" placeholder="Buscar...">
        <button type="submit" class="cv-btn cv-btn-primary">Buscar</button>
        <?php if ($search_query): ?><a href="<?php echo remove_query_arg('admin_search',$current_url);?>" class="cv-btn cv-btn-secondary">Limpar</a><?php endif;?>
      </form>

      <div style="overflow-x:auto">
        <table class="cv-admin-table">
          <thead>
            <tr>
              <th width="50">Img</th>
              <th>Título</th>
              <th>Ramo</th>
              <th>Status</th>
              <th>Plano Atual</th>
              <th width="110">Ações</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($ads_query->have_posts()): while ($ads_query->have_posts()): $ads_query->the_post();
              $ad_id    = get_the_ID();
              $ad_plano = get_post_meta($ad_id, 'plano', true);
              if (empty($ad_plano)) $ad_plano = 'plano_a';
              $status   = get_post_status();
              $slabel   = $status=='publish'?'Ativo':($status=='pending'?'Pendente':'Rascunho');
            ?>
            <tr>
              <td>
                <?php if(has_post_thumbnail()): the_post_thumbnail([40,40],['style'=>'border-radius:4px']);
                else: ?><span style="font-size:20px">📋</span><?php endif;?>
              </td>
              <td><strong><?php the_title();?></strong></td>
              <td><?php echo esc_html(get_post_meta($ad_id,'ramo',true));?></td>
              <td><?php echo $slabel;?></td>
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <select class="cv-plano-select-inline" id="cv_plano_sel_<?php echo $ad_id;?>">
                    <?php foreach ($p as $pk=>$pv): 
                      $is_selected = ($ad_plano === $pk) ? 'selected' : '';
                    ?>
                      <option value="<?php echo esc_attr($pk);?>" <?php echo $is_selected; ?>>
                        <?php echo esc_html($pv['nome']);?>
                      </option>
                    <?php endforeach;?>
                  </select>
                  <button class="cv-btn cv-btn-warning cv-btn-sm" onclick="cvAdminAlterarPlano(<?php echo $ad_id;?>)">OK</button>
                </div>
              </td>
              <td>
                <div class="cv-admin-actions">
                  <a href="<?php echo add_query_arg('admin_edit',$ad_id,$current_url);?>" class="cv-btn cv-btn-secondary">Editar</a>
                  <a href="<?php echo add_query_arg('admin_delete',$ad_id,$current_url);?>" onclick="return confirm('Excluir definitivamente?')" class="cv-btn cv-btn-danger">X</a>
                </div>
              </td>
            </tr>
            <?php endwhile; wp_reset_postdata();
            else: ?>
              <tr><td colspan="6" style="text-align:center;padding:20px">Nenhum anúncio.</td></tr>
            <?php endif;?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div id="cv_toast" class="cv-toast"></div>

  <script>
  var cvAdminNonce = '<?php echo wp_create_nonce('cv_admin_plano_nonce');?>';
  var cvAjaxUrl   = '<?php echo admin_url('admin-ajax.php');?>';
  var cvSeloIdx   = <?php echo $idx; ?>;

  function cvAdminAddSelo() {
    cvSeloIdx++;
    var key = 'selo_custom_' + cvSeloIdx;
    var html = '<div class="cv-anuncio-card" style="margin-bottom:15px">';
    html += '<div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:15px;align-items:end">';
    html += '<input type="hidden" name="selo_key[]" value="'+key+'">';
    html += '<div class="cv-form-group" style="margin:0"><label class="cv-form-label">Nome</label><input type="text" name="selo_nome[]" value="" required></div>';
    html += '<div class="cv-form-group" style="margin:0"><label class="cv-form-label">Duração</label><input type="text" name="selo_duracao[]" value="30 dias"></div>';
    html += '<div class="cv-form-group" style="margin:0"><label class="cv-form-label">Preço</label><input type="number" name="selo_preco[]" step="0.01" value="9.90" required></div>';
    html += '<div class="cv-form-group" style="margin:0"><label class="cv-form-label">Tipo</label><select name="selo_tipo[]"><option value="verificado">Verificado</option><option value="destaque_home">Destaque</option><option value="banner_patrocinado">Banner</option><option value="selo_premium">Selo Premium</option></select></div>';
    html += '<button type="button" class="cv-btn cv-btn-danger cv-btn-sm" onclick="this.closest(\'.cv-anuncio-card\').remove()">X</button>';
    html += '</div></div>';
    document.getElementById('cv_selos_container').insertAdjacentHTML('beforeend', html);
  }

  function cvAdminAbrirBiblioteca(button, multiple) {
    if (typeof wp === 'undefined' || !wp.media) return;

    var frame = wp.media({
      title: multiple ? 'Selecionar imagens' : 'Selecionar imagem',
      button: { text: 'Usar seleção' },
      multiple: multiple ? 'add' : false
    });

    frame.on('select', function() {
      var selection = frame.state().get('selection');
      var items = selection.toJSON();
      var targetId = button.getAttribute('data-target');
      var previewId = button.getAttribute('data-preview');
      var hiddenInput = targetId ? document.getElementById(targetId) : null;
      var previewWrap = previewId ? document.getElementById(previewId) : null;

      if (multiple) {
        var ids = items.map(function(item){ return item.id; }).filter(Boolean);
        if (hiddenInput) hiddenInput.value = ids.join(',');
        if (previewWrap) {
          previewWrap.innerHTML = items.map(function(item){ return '<img src="'+item.url+'" alt="" style="width:70px;height:70px;object-fit:cover;border-radius:6px;border:1px solid var(--cv-gray-200)">'; }).join('');
        }
      } else if (items[0]) {
        var item = items[0];
        if (hiddenInput) hiddenInput.value = item.id;
        if (previewWrap) {
          previewWrap.innerHTML = '<img src="'+item.url+'" alt="" style="width:90px;height:90px;object-fit:cover;border-radius:8px;border:1px solid var(--cv-gray-200)">';
        }
      }
    });

    frame.open();
  }

  function cv_admin_atualizar_campos_imagem() {
    var selectPlano = document.getElementById('cv_admin_plano_select');
    var imageField = document.getElementById('cv_admin_image_field');
    var imagesField = document.getElementById('cv_admin_images_field');
    var linkField = document.getElementById('cv_admin_link_field');
    var linkInput = document.getElementById('cv_admin_link_input');
    
    if (!selectPlano) return;
    
    var plano = selectPlano.value;
    
    if (plano === 'plano_a') {
      imageField.style.display = 'none';
      imagesField.style.display = 'none';
      if (linkInput) linkInput.disabled = true;
    } else if (plano === 'plano_c') {
      imageField.style.display = 'none';
      imagesField.style.display = 'block';
      if (linkInput) linkInput.disabled = false;
    } else {
      imageField.style.display = 'block';
      imagesField.style.display = 'none';
      if (linkInput) linkInput.disabled = false;
    }
  }

  window.addEventListener('DOMContentLoaded', function() {
    cv_admin_atualizar_campos_imagem();
    
    var fileSingle = document.getElementById('cv_admin_file_single');
    if (fileSingle) {
      fileSingle.addEventListener('change', function() {
        var lbl = this.nextElementSibling;
        if (this.files.length > 0) {
          lbl.innerHTML = '<span style="font-size:32px">OK</span><div><strong>'+this.files[0].name+'</strong></div>';
        }
      });
    }

    [1, 2, 3].forEach(function(i) {
      var input = document.getElementById('cv_admin_file_' + i);
      if (input) {
        input.addEventListener('change', function() {
          var lbl = this.nextElementSibling;
          if (this.files.length > 0) {
            lbl.innerHTML = '<div style="text-align:center"><div style="font-size:40px">OK</div><strong style="font-size:14px">Enviada!</strong></div>';
          }
        });
      }
    });

    document.querySelectorAll('.cv-open-media-library').forEach(function(btn) {
      btn.addEventListener('click', function() {
        cvAdminAbrirBiblioteca(this, this.getAttribute('data-multiple') === '1');
      });
    });
  });

  function cvAdminAlterarPlano(anuncioId) {
    var sel    = document.getElementById('cv_plano_sel_' + anuncioId);
    var btn    = sel.parentElement.querySelector('button');
    var novPlano = sel.value;
    btn.innerHTML = '<span class="cv-loading" style="border-color:rgba(0,0,0,.2);border-top-color:#78350f"></span>';
    btn.disabled  = true;
    var fd = new FormData();
    fd.append('action','cv_admin_alterar_plano');
    fd.append('nonce', cvAdminNonce);
    fd.append('anuncio_id', anuncioId);
    fd.append('novo_plano', novPlano);
    fetch(cvAjaxUrl,{method:'POST',body:fd})
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data.success) {
          cvShowToast(data.data.message,'success');
          setTimeout(function(){ location.reload(); }, 1500);
        } else {
          cvShowToast(data.data.message||'Erro','error');
        }
        btn.innerHTML = 'OK';
        btn.disabled  = false;
      })
      .catch(function(){
        cvShowToast('Erro de conexão','error');
        btn.innerHTML='OK'; btn.disabled=false;
      });
  }

  function cvShowToast(msg, type) {
    var t = document.getElementById('cv_toast');
    t.textContent = msg;
    t.className   = 'cv-toast '+(type||'');
    void t.offsetWidth;
    t.classList.add('show');
    setTimeout(function(){ t.classList.remove('show'); }, 3500);
  }
  </script>
  <?php return ob_get_clean();
});
