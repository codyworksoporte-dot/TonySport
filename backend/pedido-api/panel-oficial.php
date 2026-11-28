<?php
declare(strict_types=1);

/** Project a validated, persisted order into the Tony storefront's Panel JSON. */
function pedido_official_panel_payload(array $record): array {
    $order = $record['order'];
    $design = $order['design'];
    $quote = $record['quote'];
    $payment = $record['payment'];
    if (!preg_match('/^TONY-([A-F0-9]{24})$/D', $record['id'], $reference)) {
        pedido_fail('panel_reference_mismatch', 'La referencia del pedido no es válida para el panel.', 502);
    }
    $paid = $payment['method'] === 'wompi' && $payment['status'] === 'deposit_paid';
    $product = $order['product'] === 'uniform' ? 'Uniformes Full Sublimados' : 'Camisas Full Sublimadas';
    $elements = $uploads = $texts = [];
    foreach ($design['layers'] as $layer) {
        if (!$layer['visible']) continue;
        $index = count($elements) + 1;
        $element = $layer;
        unset($element['data']); // The receiver saves upload data URIs from assets and retains editor metadata separately.
        $element['index'] = $index;
        $elements[] = $element;
        if (!empty($layer['data'])) $uploads[] = [
            'index' => $index, 'label' => $layer['type'], 'name' => $layer['name'],
            'type' => $layer['type'], 'side' => $layer['side'], 'data' => $layer['data'],
        ];
        if ($layer['type'] === 'Texto') $texts[] = ['side' => $layer['side'], 'name' => $layer['text'] ?? $layer['name']];
    }
    $playerRow = static function (array $player, int $index): array {
        return ['row' => $index + 1, 'name' => $player['name'], 'number' => $player['number'], 'size' => $player['size']];
    };
    $keeper = $order['goalkeepers'][0] ?? null;
    $extras = array_slice($order['goalkeepers'], 1);
    $delivery = $record['delivery'];
    $delivery['type'] = $delivery['kind'];
    unset($delivery['kind']);
    $config = $order['config'];
    $config['gender'] = $order['gender'];
    $config['brandFinish'] = $config['brand3d'] ? '3D' : 'Sublimado';
    $config['teamLogoFinish'] = $config['crest3d'] ? '3D' : 'Sublimado';
    $designData = [
        'teamName' => $order['teamName'], 'designNotes' => $order['notes'],
        'players' => array_map($playerRow, $order['players'], array_keys($order['players'])),
        'keeper' => $keeper ?? (object)[], 'extraKeepers' => array_map($playerRow, $extras, array_keys($extras)),
        'editorElements' => $elements, 'texts' => $texts,
    ];
    // Album photos are identified in designNotes as well: no invented mockup or remote-file attachment.
    $album = pedido_album($order);
    if ($album) $designData['albumReference'] = $album;
    return [
        'id' => 'TS-' . $reference[1], 'orderReference' => $record['id'],
        'createdAt' => $record['createdAt'], 'status' => 'nuevo',
        'product' => $product, 'label' => $product, 'qty' => $order['quantity'],
        'total' => $quote['totalCents'] / 100, 'teamName' => $order['teamName'],
        'customer' => $record['buyer'], 'config' => $config, 'players' => $order['players'],
        'keeper' => $keeper ?? (object)[], 'extraKeepers' => $extras, 'shortsNumber' => $order['shortsNumber'],
        'socks' => $order['socks'], 'sponsors' => $quote['sponsorCount'],
        'designNotes' => $order['notes'], 'designData' => $designData, 'delivery' => $delivery,
        'payment' => [
            'method' => $payment['method'] === 'wompi' ? 'Wompi' : 'Transferencia bancaria',
            'paid' => $paid, 'amount' => $payment['amountCents'] / 100,
            'reference' => $payment['reference'] ?? $record['id'],
            'transactionId' => $paid ? $payment['transactionId'] : '', 'status' => $payment['status'],
            'bank' => $payment['bank'] ?? '',
        ],
        'assets' => [
            'mockupFront' => $design['finalFront'] ?? '', 'mockupBack' => $design['finalBack'] ?? '',
            'signature' => $record['signature'], 'receipt' => $payment['receiptData'] ?? '', 'uploads' => $uploads,
        ],
        'termsVersion' => $record['termsVersion'], 'termsAccepted' => $record['termsAccepted'],
    ];
}
