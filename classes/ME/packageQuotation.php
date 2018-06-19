<?php

function wpmelhorenviopackage_getPackageInternal($package = [], $service, $ar = false, $mp = false){

    if (!isset($package['destination']['postcode']) || empty($package['destination']['postcode']) ) {
        return null;
    }
    
    global $woocommerce;

    $token = get_option('wpmelhorenvio_token');
    $client = new WP_Http();
    $products = [];
    $valorTotal = 0;
    $qtsCart = wpmelhorenvio_getQuantityProductsInCart();
    $packageDefault = wpmelhorenvio_getPackageDefault();
    $weight_unit = get_option('woocommerce_weight_unit');
    

    foreach ($package['contents'] as $item_id => $item) {

        $_product = $item['data'];

        $quantity = 1;
        if (!empty($qtsCart) && array_key_exists($_product->get_id(), $qtsCart)) {
           $quantity = $qtsCart[$_product->get_id()];
        }

        $price = round(($_product->get_price() * $quantity), 2);

        $weight = $_product->get_weight();
        if (empty($_product->get_weight())) {
            $weight = $packageDefault['weight']/1000;
        }

        if ($weight_unit != 'kg' && !empty($_product->get_weight())) {
            $weight = $weight / 1000;
        }

        $products[] = [
            'id'       => $_product->get_id(),
            'weight'   => $weight,
            'width'    => !empty($_product->get_width()) ? $_product->get_width() : $packageDefault['width'],
            'height'   => !empty($_product->get_height()) ? $_product->get_height() : $packageDefault['height'],
            'length'   => !empty($_product->get_length()) ? $_product->get_length() : $packageDefault['length'],
            'quantity'  => $quantity,
            'insurance_value' => $_product->get_price()
        ];

        $valorTotal = $valorTotal + $price;
    }

    $address = str_replace("\\" ,"", get_option('wpmelhorenvio_address'));
    
    $body = [
        "from" => [
            "postal_code" => json_decode($address)->postal_code
        ],
        'to' => [
            'postal_code' => $package['destination']['postcode']
        ],
        'products' => $products,
        'options' => [
            "insurance_value" => $valorTotal,
            "receipt"         => $ar, 
            "own_hand"        => $mp, 
            "collect"         => false 
        ],
        "services" => $service 
    ];

    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'body'  => json_encode($body),
        'timeout'=>10);

    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/calculate',$params);
    
    if (!is_wp_error($response)) {
        if ($response['response']['code'] == 200) {
            $resposta = json_decode($response['body']);
            if($resposta->error) {
                insertLogErrorMelhorEnvio($resposta);
                return null;
            }
            return $resposta;
        }
    }

    return null;
}

function wpmelhorenvio_getQuantityProductsInCart() {
    
    global $woocommerce;
    $items = $woocommerce->cart->get_cart();

    $response = [];
    foreach ( $items as $item) {
        $response[$item['product_id']] = $item['quantity'];
        $response[$item['variation_id']] = $item['quantity'];
    }

    return $response;  
}

function wpmelhorenvio_getPackageDefault() {

    $saved_optionals = json_decode(get_option('wpmelhorenvio_pluginconfig'));

    $package = [
        'width'  => $saved_optionals->comprimento_padrao,
        'height' => $saved_optionals->altura_padrao,
        'length' => $saved_optionals->largura_padrao,
        'weight' => $saved_optionals->peso_padrao
    ];

    return $package;
}


// add_filter('woocommerce_package_rates', 'wf_hide_shipping_method_based_on_shipping_class', 10, 2);
// function wf_hide_shipping_method_based_on_shipping_class($available_shipping_methods, $package)
// {
//     $hide_when_shipping_class_exist = array(
//         42 => array(
//             'free_shipping'
//         )
//     );
    
//     $hide_when_shipping_class_not_exist = array(
//         42 => array(
//             'wf_shipping_ups:03',
//             'wf_shipping_ups:02',
//              'wf_shipping_ups:01'
//         ),
//         43 => array(
//             'free_shipping'
//         )
//     );
    
//     $shipping_class_in_cart = array();
//     foreach(WC()->cart->get_cart_contents() as $key => $values) {
//        $shipping_class_in_cart[] = $values['data']->get_shipping_class_id();
//     }

//     foreach($hide_when_shipping_class_exist as $class_id => $methods) {
//         if(in_array($class_id, $shipping_class_in_cart)){
//             foreach($methods as & $current_method) {
//                 unset($available_shipping_methods[$current_method]);
//             }
//         }
//     }
//     foreach($hide_when_shipping_class_not_exist as $class_id => $methods) {
//         if(!in_array($class_id, $shipping_class_in_cart)){
//             foreach($methods as & $current_method) {
//                 unset($available_shipping_methods[$current_method]);
//             }
//         }
//     }
//     return $available_shipping_methods;
// }
