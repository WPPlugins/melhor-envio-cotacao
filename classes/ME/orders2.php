<?php

//include_once WC_ABSPATH.'/includes/wc-order-functions.php';

function wpmelhorenvio_getJsonOrders2() {
    echo 'teste';die;
    $orders = get_posts(['post_type' => 'shop_order']);

    var_dump($orders);die;
    // $query = new WC_Order_Query();
    // $orders = $query->get_orders();

    // $response = [];
    // foreach ($orders as $order) {

    //     $response[] = [
    //         'id' => $order->get_id(),
    //         'price' => 99.46
    //     ];
    // }

    // var_dump($response);
}