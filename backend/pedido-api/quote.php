<?php
require __DIR__ . '/services.php';
pedido_run('POST', function () {
    $data=pedido_json(); $order=pedido_order($data['order']??null); $delivery=pedido_delivery($data['delivery']??['kind'=>''],false);
    return ['ok'=>true,'quote'=>pedido_quote($order,$delivery['kind']),'checkoutReady'=>pedido_checkout_ready(),'version'=>279];
});
