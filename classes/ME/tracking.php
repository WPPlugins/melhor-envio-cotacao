<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

function wpmelhorenvio_data_getTracking($id){
    global $wpdb;
    $sql = $wpdb->prepare("SELECT * FROM {$wpdb->prefix}tracking_codes_wpme where order_id = '%d'",$id);
    return $wpdb->get_results($sql);
}

function wpmelhorenvio_data_getAllTrackings(){
    global $wpdb;
    $sql = "SELECT * FROM {$wpdb->prefix}tracking_codes_wpme limit 3000";
    return $wpdb->get_results($sql);
}

function wpmelhorenvio_data_getAllTrackingsStatusId($orders){

    $ordersId = '';
    foreach ($orders as $order) {
        $ordersId = $ordersId . $order->get_id() . ',';
    }
    $ordersId = rtrim($ordersId,",");

    global $wpdb;
    $sql = "SELECT * FROM {$wpdb->prefix}tracking_codes_wpme WHERE order_id IN (" . $ordersId. ") limit 3000";
    $results = $wpdb->get_results($sql);

    $response = [];
    foreach ($results as $item) {
        $response[] = $item->order_id;
    }
    return $response;
}

function wpmelhorenvio_data_getAllTrackingsStatus() {
    global $wpdb;
    $sql = "SELECT * FROM {$wpdb->prefix}tracking_codes_wpme limit 3000";
    $results = $wpdb->get_results($sql);

    $response = [];
    foreach ($results as $item) {

        if ($item->status == 'removed') {
            continue;
        }
        
        $response[$item->order_id] = $item->status;
    }
    return $response;
}

function wpmelhorenvio_data_getAllTrackingsTrackingId($orders) {

    $ordersId = '';
    foreach ($orders as $order) {
        $ordersId = $ordersId . $order->get_id() . ',';
    }
    $ordersId = rtrim($ordersId,",");

    global $wpdb;
    $sql = "SELECT * FROM {$wpdb->prefix}tracking_codes_wpme WHERE order_id IN (" . $ordersId. ") limit 3000";
    $results = $wpdb->get_results($sql);

    $response = [];
    foreach ($results as $item) {
        $response[$item->order_id] = $item->tracking_id;
    }

    return $response;
}

function wpmelhorenvio_data_getAllTrackingsIds(){
    global $wpdb;
    $sql = "SELECT * FROM {$wpdb->prefix}tracking_codes_wpme limit 3000";
    $result =  $wpdb->get_results($sql);

    $ids = [];
    foreach ($result as $item) {
        $ids[] = intval($item->order_id);
    }
    
    return $ids;
}

function wpmelhorenvio_data_insertTracking($id,$tracking,$service){
    global $wpdb;
    $sql = $wpdb->prepare("INSERT INTO {$wpdb->prefix}tracking_codes_wpme (order_id,tracking_id,service_id,status) VALUES ('%d','%s','%s','cart')",$id,$tracking,$service);
    return $wpdb->query($sql);
}

function wpmelhorenvio_data_deleteTracking($tracking){
    global $wpdb;
    return $wpdb->delete($wpdb->prefix.'tracking_codes_wpme' , array('tracking_id' => $tracking));
}

function wpmelhorenvio_data_updateTracking($order_id, $tracking_id, $status){

    global $wpdb;

    $find = $wpdb->prepare("SELECT * {$wpdb->prefix}tracking_codes_wpme WHERE order_id = '%s'",$order_id);
    $result = $wpdb->query($find);

    if (!$result) {
        $insert = $wpdb->prepare("INSERT INTO {$wpdb->prefix}tracking_codes_wpme (order_id, tracking_id, status) VALUES ('%d', '%s', '%s')",$order_id, $tracking_id, $status);
        return $wpdb->query($insert);
    }

    $sql = $wpdb->prepare("UPDATE {$wpdb->prefix}tracking_codes_wpme SET status='%s' WHERE tracking_id = '%s'",$status,$tracking);
    return $wpdb->query($sql);
}