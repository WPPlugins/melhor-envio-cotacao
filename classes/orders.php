<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
/**
 * Created by PhpStorm.
 * User: VHSoa
 * Date: 04/12/2017
 * Time: 15:30
 */

include_once WC_ABSPATH.'/includes/wc-order-functions.php';
include_once plugin_dir_path(__FILE__).'quotation.php';
include_once plugin_dir_path(__FILE__).'tracking.php';

function wpmelhorenvio_getJsonOrders() {
   
    $args = wpmelhorenvio_mountArgsGetOrders($_POST);

    $orders = wc_get_orders($args);
    $dp    = is_null( null ) ? wc_get_price_decimals() : 2 ;
    $datas = array();

    foreach($orders as $order){

        $wcOrder = new WC_Order($order->get_id());
    
        $data = array(
            'id'                         => $order->get_id(),
            'number'                     => $wcOrder->get_order_number(),
            'currency'                   => $wcOrder->get_currency(),
            'price'                      => $wcOrder->get_total(),
            'date_modified'              => wc_rest_prepare_date_response( $wcOrder->get_date_modified() ), // v1 API used UTC.
            'customer_id'                => $wcOrder->get_customer_id(),
            'customer_email'             => $wcOrder->get_billing_email(),
            'customer_phone'             => $wcOrder->get_billing_phone(),
            'customer_document'          => $wcOrder->billing_cpf,
            'customer_company_document'  => $wcOrder->billing_cnpj,
            'customer_state_register'    => $wcOrder->billing_ie,
            'cotacoes'                   => array(),
            'shipping'                   => $wcOrder->get_address('shipping'),
            'customer_note'              => $wcOrder->get_customer_note(),
            'date_completed'             => wc_rest_prepare_date_response( $wcOrder->get_date_completed(), false ), // v1 API used local time.
            'date_paid'                  => wc_rest_prepare_date_response( $wcOrder->get_date_paid(), false ), // v1 API used local time.
            'cart_hash'                  => $wcOrder->get_cart_hash(),
            'line_items'                 => array(),
        );

        // Add addresses.
        $data['shipping'] = $order->get_address( 'shipping' );
        // Add line items.
        if (!empty( $wcOrder->get_items())) {
            foreach ( $wcOrder->get_items() as $item_id => $item ) {

                $product      = $wcOrder->get_product_from_item( $item );

        
                $product_id   = 0;
                $variation_id = 0;
                $product_sku  = null;
                // Check if the product exists.
                if ( is_object( $product ) ) {

                    $product_id   = $item->get_product_id();
                    $variation_id = $item->get_variation_id();
                    $product_sku  = $product->get_sku();
                    $product_height = $product->get_height();
                    $product_width = $product->get_width();
                    $product_length = $product->get_length();
                    $product_weight = $product->get_weight();

                }
                $item_meta = array();
                $hideprefix = 'true' === false ? null : '_';
                foreach ( $item->get_formatted_meta_data( $hideprefix, true ) as $meta_key => $formatted_meta ) {
                    $item_meta[] = array(
                        'key'   => $formatted_meta->key,
                        'label' => $formatted_meta->display_key,
                        'value' => wc_clean( $formatted_meta->display_value ),
                    );
                }
                $line_item[] = array(
                    'id'           => $item_id,
                    'name'         => $item['name'],
                    'sku'          => $product_sku,
                    'product_id'   => (int) $product_id,
                    'height'       =>  max($product_height , 0),
                    'width'        =>  max($product_width,0),
                    'length'       =>  max($product_length,0),
                    'weight'       =>  max($product_weight,1),
                    'variation_id' => (int) $variation_id,
                    'quantity'     => wc_stock_amount( $item['qty'] ),
                    'tax_class'    => ! empty( $item['tax_class'] ) ? $item['tax_class'] : '',
                    'price'        => wc_format_decimal( $order->get_item_total( $item, false, false ), $dp ),
                );

            }
            $data['line_items'] = $line_item;
        }

        // Add shipping.
        foreach ( $wcOrder->get_shipping_methods() as $shipping_item_id => $shipping_item ) {
            $shipping_line[] = array(
                'id'           => $shipping_item_id,
                'method_title' => $shipping_item['name'],
                'method_id'    => $shipping_item['method_id'],
                'total'        => wc_format_decimal( $shipping_item['cost'], $dp ),
                'total_tax'    => wc_format_decimal( '', $dp ),
                'taxes'        => array(),
            );
            $data['shipping_lines'][] = $shipping_line; 
        }

        // Aqui pega a cotação na listagem de pedidos do admin.
        $data['cotacoes'] = json_decode(wpmelhorenvio_getCustomerCotacaoAPI($data));
        
        // Aqui adiciona os documentos (NF, chave NF, IE, CNPJ/CPF)
        $data['docs'] = wpmelhorenvio_getDocsOrder($order->get_id());

        // Aqui pega o nome da Loja para colocar no pedido
        $data['shop_name'] = get_option('blogname');
        
        // Aqui pega informações do agencia para colocar no pedido
        $data['agency'] = json_decode(str_replace("\\" ,"", get_option('wpmelhorenvio_address')));
        
        array_push($datas, $data);
    }
 
    return json_encode($datas);
}

function wpmelhorenvio_mountArgsGetOrders($data) {
    
    $args['limit'] = 200;

    $statusWc = [
        'on-hold',
        'completed',
        'cancelled',
        'refunded',
        'failed'
    ];

    if (in_array($data['status'], $statusWc)) {
        $args['status'] = $data['status'];
    }

    if (isset($data['time'])) {
        $args['date_after'] = wpmelhorenvio_getDateInPast($data['time']);
    }

    return $args;
}

function wpmelhorenvio_getDateInPast($time) {

    if ($time == 'day') {
        return date('Y-m-d');
    }

    if ($time == 'week') {
        $date = new DateTime('-1 week');    
        return  $date->format('Y-m-d');
    }

    if ($time == 'month') {
        $date = new DateTime('-1 month');    
        return  $date->format('Y-m-d');
    }

    if ($time == 'year') {
        $date = new DateTime('-1 year');    
        return  $date->format('Y-m-d');
    }

    return 2010-10-10;
}

function wpmelhorenvio_buyShipment(){
    $shipment = new stdClass();

    if( isset($_POST['agency'])){
        $shipment->agency = (int) sanitize_text_field($_POST['agency']);
    }

    $shipment->service = (int) sanitize_text_field($_POST['service_id']);
    $shipment->from = wpmelhorenvio_getObjectFrom(); //semi-ok
    $shipment->to = wpmelhorenvio_getObjectTo(); //semi-ok
    $shipment->package = wpmelhorenvio_getObjectPackage();
    $shipment->options = wpmelhorenvio_getObjectOptions();
    $shipment->products = wpmelhorenvio_makeItemDeclaration();
    return $shipment;

}

function wpmelhorenvio_getFinalCotacao(){
    $pedido_id = sanitize_key($_POST['pedido_id']);
    $order = wc_get_order($pedido_id);
    echo wpmelhorenvio_getCustomerCotacaoAPI($order);
}

function wpmelhorenvio_getDocsOrder($order_id) {

    $docs = get_post_meta($order_id, 'wpme_info_order_docs');

    if (!isset($docs[0])) {
        return [
            'key_nf' => '',
            'nf' => '',
            'ie' => '',
            'cnpj' => ''
        ];
    }

    return $docs[0];
}

function wpmelhorenvio_getCustomerCotacaoAPI($order){

    $quotation = get_post_meta($order['id'], 'quotation_estimate');

    if (!empty($quotation)) {  
        return $quotation[0];
    }
    
    $client = new WP_Http();

    $pacote = wpmelhorenvio_getPackageInternal($order);

    $cep_origin = wpmelhorenvio_getFrom();

    $token = get_option('wpmelhorenvio_token');

    $cep_destination = $order['shipping']['postcode'];

    $opcionais = wpmelhorenvio_getOptionals();

    $seguro = wpmelhorenvio_getValueInsurance($pacote->value,$opcionais->VD);

    $params = array(
        'headers'           =>  ['Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'sslverify' => getSllVerify(),
        'body'  =>[
            'from'      => $cep_origin,
            'to'        => $cep_destination,
            'width'     => $pacote->width,
            'height'    => $pacote->height,
            'length'    => $pacote->length,
            'weight'    => $pacote->weight,
            'services'  => wpmelhorenvio_getSavedServices(),
            'receipt'   => $opcionais->AR,
            'own_hand'  => $opcionais->MP,
            'insurance_value' => $seguro
        ],
        'timeout'=>10);
    
    $response = $client->get("https://www.melhorenvio.com.br/api/v2/calculator",$params);

    add_post_meta($order['id'], 'quotation_estimate', wpmelhorenvio_normalizeData($response['body']));

    return is_array($response) ?  $response['body'] : [];
}

function wpmelhorenvio_normalizeData($data) {

    global $woocommerce;
   
    $chose = explode('_', $woocommerce->session->chosen_shipping_methods[0]);
    $chose = end($chose);

    if ($chose == 'Rodoviário') {
        $chose = 'Jamef';
    }

    $arrQuotation = json_decode($data);
    
    foreach (json_decode($data) as $index => $item) {

        if ($chose == 'Jamef' && $item->name == 'Rodoviário') {
            $arrQuotation[$index]->selected = true;
            $arrQuotation[$index]->name = 'Rodoviario';
        }

        if ($item->name == $chose) {
            $arrQuotation[$index]->selected = true;
        }
    }

    return json_encode($arrQuotation);
}

function wpmelhorenvio_getPackageInternal($package){

    $weight =0;
    $valor =0;
    $weightTotal =0;
    $pacote = new stdClass();

    $products = [];
    foreach ($package['line_items'] as $item){

        $weightProd = 1;
        if (wc_get_product($item['product_id'])->get_weight() > 0) {
            $weightProd = wc_get_product($item['product_id'])->get_weight();
        }

        $weightTotal = $weightTotal + $weightProd;

        $weight = $weight + $weightProd  * $item['quantity'];
        $valor = wc_get_product($item['product_id'])->get_price() * $item['quantity'];

        $products[] = [
            "id"       => $item['product_id'], 
            "weight"   =>  $weightProd,
            "width"    =>  wc_get_product($item['product_id'])->get_width(), 
            "height"   => wc_get_product($item['product_id'])->get_height(), 
            "length"   => wc_get_product($item['product_id'])->get_length(),
            "quantity" => $item['quantity'], 
            "insurance_value" => wc_get_product($item['product_id'])->get_price() * $item['quantity']
        ];

    }
    
    $token = get_option('wpmelhorenvio_token');
    $client = new WP_Http();

    $body = [
        "from" => [
            "postal_code" => "96020360",
            'address'     => 'Endereço do remetente',
            'number'      => '1'
        ],
        'to' => [
            'postal_code' => '96065710',
            'address'     => 'Endereço do destinatario',
            'number'      => '2'
        ],
        'products' => $products,
        'options' => [
            "insurance_value" => 0,
            "receipt"         => false, 
            "own_hand"        => false, 
            "collect"         => false 
        ],
        "services" => "1,2" 
    ];

    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'sslverify' => getSllVerify(),
        'body'  => json_encode($body),
        'timeout'=>10);

    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/calculate',$params);
    $resposta = json_decode($response['body']);

    $pacote->width  = $resposta[0]->packages[0]->dimensions->width >= 12  ? $resposta[0]->packages[0]->dimensions->width : 12;
    $pacote->height = $resposta[0]->packages[0]->dimensions->height >= 4   ? $resposta[0]->packages[0]->dimensions->height : 4;
    $pacote->length = $resposta[0]->packages[0]->dimensions->length >= 17  ? $resposta[0]->packages[0]->dimensions->length : 17;
    $pacote->weight = $weightTotal;
    $pacote->value = $valor;

    return $pacote;
}

function wpmelhorenvio_ticketAcquirementAPI(){
    $object = wpmelhorenvio_buyShipment();
    $token = get_option('wpmelhorenvio_token');
    $client = new WP_Http();
    $json_object = json_encode($object);
    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'sslverify' => getSllVerify(),
        'body'  => $json_object,
        'timeout'=>10);
    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/cart',$params);
    return $response['body'];
}

function wpmelhorenvio_payTicket(){
    $client = new WP_Http();
    $token = get_option('wpmelhorenvio_token');

    $object = new stdClass();
    $object->orders     = $_POST['orders'];

    if($_POST['gateway'] != "99"){
        $object->gateway =  sanitize_key($_POST['gateway']);
    }


    $json_object = json_encode($object);
    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'sslverify' => getSllVerify(),
        'timeout'=>10);

    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/checkout',$params);
    echo $response['body'];

}

function wpmelhorenvio_cancelTicketAPI(){
    $trk = wp_filter_nohtml_kses(sanitize_text_field($_POST['tracking']));
    $client = new WP_Http();
    $token = get_option('wpmelhorenvio_token');

    $object[0] = new stdClass();
    $object[0]->id = $trk;
    $object[0]->reason_id = 2;
    $object[0]->description = 'Cancelado via Plugin';

    $json_object = json_encode($object);
    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'body'  => $json_object,
        'sslverify' => getSllVerify(),
        'timeout'=>10);
    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/cancel',$params);
    return $response['body'];
}

function wpmelhorenvio_getObjectFrom(){
    $from = wpmelhorenvio_getFrom();
    $address = json_decode(str_replace("\\" ,"", get_option('wpmelhorenvio_address')));
    $return = new stdClass();
    $return->name = sanitize_text_field($_POST['from_name']);
    $return->phone = get_option('wpmelhorenvio_phone');
    $return->email = sanitize_email(get_option('wpmelhorenvio_email'));
    $return->document = get_option('wpmelhorenvio_document');
    $return->company_document = sanitize_key($_POST['company_document']);
    $return->state_register = sanitize_key($_POST['company_state_register']);
    $return->address = $address->address;
    $return->complement = ''; $address->complement;
    $return->number = $address->number;
    $return->district = $address->district;
    $return->city = $address->city->city;
    $return->state_abbr = $address->city->state->state_abbr;
    $return->country_id = 'BR';
    $return->postal_code = $address->postal_code;
    $return->note = '';

    return $return;
}

function wpmelhorenvio_getObjectTo(){
    $return = new stdClass();
    $return->name = sanitize_text_field($_POST['to_name']);
    $return->phone = str_replace("-","",str_replace(")","",str_replace("(","",$_POST['to_phone'])));
    $return->email = sanitize_email($_POST['to_email']);
    $return->document = sanitize_key($_POST['to_document']);
    $return->company_document = sanitize_key($_POST['to_company_document']);
    $return->state_register = sanitize_key($_POST['to_state_register']);
    $return->address = sanitize_text_field($_POST['to_address']);
    $return->complement =  sanitize_text_field($_POST['to_complement']);
    $return->number = sanitize_key($_POST['to_number']);
    $return->district = sanitize_text_field($_POST['to_district']);
    $return->city = sanitize_text_field($_POST['to_city']);
    $return->state_abbr = sanitize_text_field($_POST['to_state_abbr']);
    $return->country_id = sanitize_key($_POST['to_country_id']);
    $return->postal_code = sanitize_key($_POST['to_postal_code']);
    $return->note = '';

    return $return;
}

function wpmelhorenvio_getObjectPackage(){

    $return = new stdClass();
    $volume =0;
    $weight =0;
    $total  =0;
    $pacote = new stdClass();
    if(is_array($_POST['line_items'])){
        foreach ( $_POST['line_items'] as $item){
            $width =  sanitize_text_field($item['width']);
            $height = sanitize_text_field($item['height']);
            $length = sanitize_text_field($item['length']);
            $weight = sanitize_text_field($item['weight'])  * sanitize_text_field($item['quantity']);
            $valor = wc_get_product($item['product_id'])->get_price() * sanitize_text_field($item['quantity']);
            $volume  = $volume +  (int) ($width * $length * $height)  * sanitize_text_field($item['quantity']);
            $total += $valor ;
        }
    }
    $side   =  ceil(pow($volume,1/3));
    $return->width =  $side > 12 ? $side : 12;
    $return->height = $side > 4 ? $side : 4;
    $return->length = $side > 17 ? $side : 17;
    $return->weight = $weight > 1 ? $weight :1;

    return $return;
}

function wpmelhorenvio_getObjectOptions(){
    $options = wpmelhorenvio_getPostOptionals();
    $return = new stdClass();
    if($options->VD){
        $return->insurance_value = wpmelhorenvio_getValueInsurance(wpmelhorenvio_getPackageInternal($_POST)->value,$options->VD);
    }
    $return->receipt = $options->AR;
    $return->own_hand = $options->MP;
    $return->collect = false;
    $return->reverse = false;
    $return->non_commercial = true; //rever
    $return->invoice = new stdClass();
    if($_POST['nf'] != null){
        $return->invoice->number = sanitize_key($_POST['nf']); //rever
        $return->invoice->key = sanitize_key($_POST['key_nf']); //rever
    }
    $return->reminder = ''; //rever
    $return->platform= "WooCommerce";
    return $return;
}

function wpmelhorenvio_addTrackingAPI(){
    $order_id = sanitize_key($_POST['order_id']);
    $tracking = sanitize_key($_POST['tracking']);
    $service  = sanitize_key($_POST['service']);
    echo json_encode(wpmelhorenvio_data_insertTracking($order_id, $tracking,$service));
}

function wpmelhorenvio_updateTrackingData(){
    $tracking_code = sanitize_key($_POST['tracking_code']);
    $status = sanitize_text_field($_POST['status']);
    echo json_encode(wpmelhorenvio_data_updateTracking($tracking_code,$status));
}

function wpmelhorenvio_getTrackingsData(){
    $order_id = sanitize_key($_POST['order_id']);
    echo json_encode(wpmelhorenvio_data_getTracking($order_id));
}

function wpmelhorenvio_ticketPrintingAPI(){
    $trk = array();
    if(is_array($_POST['tracking']) && count($_POST['tracking']) < 11) {
        foreach ($_POST['tracking'] as $tracking_code){
            $tracking_code = sanitize_key($tracking_code);
            array_push($trk,$tracking_code);
        }
    }
    $client = new WP_Http();
    $token = get_option('wpmelhorenvio_token');
    $object = new stdClass();
    $object->orders = $trk;

    $json_object = json_encode($object);
    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'body'  => $json_object,
        'sslverify' => getSllVerify(),
        'timeout'=>10);
    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/preview?pretty',$params);
    return $response['body'];

}

function wpmelhorenvio_getTrackingAPI(){
    $body = new stdClass();
    $tracking_codes = array();
    if(is_array($_POST['tracking_codes'])){
        foreach ($_POST['tracking_codes'] as $tracking_code){
            array_push($tracking_codes,sanitize_key($tracking_code));
        }
    }

    $body->orders = json_encode($tracking_codes);
    $token = get_option('wpmelhorenvio_token');
    $client = new WP_Http();
    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'body'  => $body,
        'sslverify' => getSllVerify(),
        'timeout'=>10);
    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/tracking',$params);
    echo json_encode($response);

}

function wpmelhorenvio_getBalanceAPI(){
    $token = get_option('wpmelhorenvio_token');
    $params = array('headers'=>[
        'Content-Type' => 'application/json',
        'Accept'=>'application/json',
        'Authorization' => 'Bearer '.$token],
        'sslverify' => getSllVerify(),
    );
    $client = new WP_Http();
    $response = $client->get('https://www.melhorenvio.com.br/api/v2/me/balance',$params);
    if( $response instanceof WP_Error){
        return false;
    }else{
        return $response['body'];
    }
}

function wpmelhorenvio_getLimitsAPI(){
    $token = get_option('wpmelhorenvio_token');
    $params = array('headers'=>[
        'Content-Type' => 'application/json',
        'Accept'=>'application/json',
        'Authorization' => 'Bearer '.$token
        ],'body'  => $json_object,
        'sslverify' => getSllVerify()
    );
    $client = new WP_Http();
    $response = $client->get('https://www.melhorenvio.com.br/api/v2/me/limits',$params);
    if( $response instanceof WP_Error){
        return false;
    }else{
        return $response['body'];
    }
}

function wpmelhorenvio_getCustomerInfoAPI(){
    $customer = new stdClass();
    $customer->firstname = get_option("wpmelhorenvio_firstname");
    $customer->lastname = get_option("wpmelhorenvio_lastname");
    $customer->thumbnail = get_option("wpmelhorenvio_picture");

    echo json_encode($customer);

}

function wpmelhorenvio_cancelTicketData(){
        $trk = sanitize_key($_POST['tracking']);
        return wpmelhorenvio_data_deleteTracking($trk);
}

function wpmelhorenvio_removeFromCart()
{
    $curl = curl_init();
    $token = get_option('wpmelhorenvio_token');
    $tracking = '';
        $tracking = sanitize_key($_POST['tracking']);


    curl_setopt_array($curl, array(
        CURLOPT_URL => "https://www.melhorenvio.com.br/api/v2/me/cart/" . $tracking,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => "",
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => "DELETE",
        CURLOPT_HTTPHEADER => array(
            "accept: application/json",
            "authorization: Bearer " . $token,
            "cache-control: no-cache",
            "postman-token: a3c50b4f-eea7-b391-9acb-cf7780a53983"
        ),
    ));

    $response = curl_exec($curl);
    $err = curl_error($curl);

    curl_close($curl);

    if ($err) {
        echo "cURL Error #:" . $err;
    } else {
        wpmelhorenvio_data_deleteTracking($tracking);
        return '{"succcess":true}';
    }
}

function wpmelhorenvio_makeItemDeclaration(){
    $items = array();
    foreach ($_POST['line_items'] as $line_item){
        $item = new stdClass();
        $item->name = sanitize_text_field($line_item['name']);
        $item->quantity = (int) sanitize_text_field($line_item['quantity']);
        $item->unitary_value =  (float) sanitize_text_field($line_item['price']);
        $item->weight = (float) sanitize_text_field($line_item['weight']);
        array_push($items, $item);
    }
    return $items;
}

function addOrUpdateQuotation() {

    global $woocommerce;

    $companiesServices = getIdServices();

    $data = calculateQuotationCart();

    if (!isset($woocommerce->session->order_awaiting_payment) || $woocommerce->session->order_awaiting_payment == NULL) {
        return false;
    }

    $post_meta = get_post_meta($woocommerce->session->order_awaiting_payment, 'quotation_estimate');

    if (!empty($post_meta)) {
        update_post_meta($woocommerce->session->order_awaiting_payment, 'quotation_estimate', wpmelhorenvio_normalizeData($data));
    } else {
        add_post_meta($woocommerce->session->order_awaiting_payment, 'quotation_estimate', wpmelhorenvio_normalizeData($data));
    }
}   
    
function getIdServices() {

    $client = new WP_Http();
    $companies = $client->get('https://www.melhorenvio.com.br/api/v2/me/shipment/companies?pretty');
    
    $companiesApi = json_decode($companies['body']);
    $companiesServices = [];
    foreach ($companiesApi as $item) {
        foreach ($item->services as $service) {
            if ($service->name == 'Rodoviário') {
                $companiesServices[$service->id] = 'Jamef';
            } else  {
                $companiesServices[$service->id] = $service->name;
            }
        }
    }

    return $companiesServices;
}

function calculateQuotationCart() {

    global $woocommerce;

    $cep_destination = str_replace('-', '', $woocommerce->customer->shipping['postcode']);
    $cep_origin = wpmelhorenvio_getFrom();

    $response = getProductsInCart();

    $token = get_option('wpmelhorenvio_token');
    $client = new WP_Http();

    $body = [
        "from" => [
            "postal_code" => $cep_origin,
        ],
        'to' => [
            'postal_code' => $cep_destination,
        ],
        'products' => $response['products'],
        'options' => [
            "insurance_value" => $response['valor'],
            "receipt"         => false, 
            "own_hand"        => false, 
            "collect"         => false 
        ],
        "services" => "1,2,3,4,7" 
    ];

    $params = array(
        'headers'           =>  [
            'Content-Type'  => 'application/json',
            'Accept'        =>  'application/json',
            'Authorization' =>  'Bearer '.$token
        ],
        'body'  => json_encode($body),
        'sslverify' => getSllVerifyQuotation(),
        'timeout'=>10);

    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/calculate',$params);

    return $response['body'];

}

function getProductsInCart() {

    global $woocommerce;

    $response  = [];

    $items = $woocommerce->cart->get_cart();

    $weight =0;
    $valor =0;
    $pacote = new stdClass();
    $total = 0;

    $products = [];
    foreach($items as $key => $item) { 

        $weightProd = 1;
        if (wc_get_product($item['product_id'])->get_weight() > 0) {
            $weightProd = wc_get_product($item['product_id'])->get_weight();
        }

        $weight = $weightProd * $item['quantity'];
        $valor = floatval(wc_get_product($item['product_id'])->get_price() * $item['quantity']);

        $total = $total + $valor;

        $products[] = [
            "id"       => $item['product_id'], 
            "weight"   =>  $weightProd, 
            "width"    =>  wc_get_product($item['product_id'])->get_width(), 
            "height"   => wc_get_product($item['product_id'])->get_height(), 
            "length"   => wc_get_product($item['product_id'])->get_length(),
            "quantity" => $item['quantity'], 
            "insurance_value" => wc_get_product($item['product_id'])->get_price() * $item['quantity']
        ];
    } 

    return  [
        'products' => $products,
        'weight'   => $weight,
        'valor'    => $total
    ];
}

function wpmelhorenvio_updateInfoOrder($data) {

    $id = $data['id'];

    unset($data['action']);
    unset($data['security']);

    $info = get_post_meta($data['id'], 'wpme_info_order_docs');

    if (empty($info)) {
        add_post_meta($data['id'], 'wpme_info_order_docs', $data);
    } else {
        update_post_meta($data['id'], 'wpme_info_order_docs', $data);
    }

    return json_encode($data);
}

function wpmelhorenvio_updateStatusTracking(){
    $trackings = wpmelhorenvio_data_getAllTrackings();

    $update_request = array();

    foreach ($trackings as $tracking){
        array_push($update_request,$tracking->tracking_id);
    }
    $object = new stdClass();
    $object->orders = $update_request;
    $token = get_option('wpmelhorenvio_token');
    $params = array(
        'headers'=>
            [
                'Content-Type' => 'application/json',
                'Accept'=>'application/json',
                'Authorization' => 'Bearer '.$token
            ],
            'sslverify' => getSllVerify(),
        'body' => json_encode($object)
    );
    $client = new WP_Http();
    $response = $client->post('https://www.melhorenvio.com.br/api/v2/me/shipment/tracking',$params);
    if( $response instanceof WP_Error){
        return false;
    }else{
        $resposta = json_decode($response['body']);
        foreach ($resposta as $index => $rastreio){
            if($rastreio->status != 'pending'){
                if($rastreio->status == 'released' || $rastreio->status == 'delivered'){
                    wpmelhorenvio_data_updateTracking($index,'paid');
                }else{
                    if($rastreio->status == 'canceled' ){
                        wpmelhorenvio_data_deleteTracking($index);
                    }
                }
            }
        }
        echo $response['body'];
    }
}

function getSllVerify() {

    $response = json_decode(get_option('wpmelhorenvio_pluginconfig'));
    
    if (!$response) {
        return false;
    }

    if (!isset($response->SSL)) {
        return false;
    }

    return $response->SSL;
}