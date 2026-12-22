<?php
/**
 * Read-only output of stored Commerce orders, including unfinished carts.
 * Run only in the authorized server console. Contains submitted customer data.
 */
$storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
$ids = $storage->getQuery()->accessCheck(FALSE)->sort('order_id','DESC')->range(0,100)->execute();
$state_labels = ['draft'=>'Carrito pendiente','completed'=>'Completado','canceled'=>'Cancelado','fulfillment'=>'Por atender','validation'=>'Por validar','pending'=>'Pendiente'];
$delivery_labels = ['pickup'=>'Recojo por coordinar','delivery'=>'Envío por coordinar'];
$gateway_labels = ['alezak_demo_credit'=>'Crédito (registro interno)','alezak_demo_debit'=>'Débito (registro interno)','alezak_demo_yape'=>'Yape (registro interno)'];
echo "Últimos 100 pedidos y carritos guardados en MariaDB\n";
foreach ($storage->loadMultiple($ids) as $order) {
  $data = $order->getData('alezak_demo_purchase', []);
  $state = $order->getState()->getId();
  $total = $order->getTotalPrice();
  $items = [];
  foreach ($order->getItems() as $item) {
    $items[] = $item->label().' × '.(float)$item->getQuantity();
  }
  $receipt=$order->getData('alezak_receipt_v1', []);
  $row = [
    'ID'=> (string)$order->id(),
    'Pedido'=> $order->getOrderNumber() ?: 'Pendiente',
    'Recibo'=> $receipt['number'] ?? 'No emitido',
    'RUC emisor'=> $receipt['issuer']['ruc'] ?? '—',
    'Fecha recibo'=> isset($receipt['date']) ? $receipt['date'].' '.$receipt['time'] : '—',
    'Estado'=> $state_labels[$state] ?? $state,
    'Cliente'=> trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')),
    'Correo'=> $data['email'] ?? $order->getEmail(),
    'DNI'=> $data['dni'] ?? '—',
    'Entrega'=> $delivery_labels[$data['delivery'] ?? ''] ?? '—',
    'Pago'=> $gateway_labels[$data['gateway'] ?? ''] ?? '—',
    'Productos'=> implode('; ', $items),
    'Total'=> $total ? $total->getCurrencyCode().' '.$total->getNumber() : '—',
  ];
  foreach ($row as $label=>$value) {
    // Strip control characters to keep CLI output inert.
    echo $label.': '.preg_replace('/[\x00-\x1F\x7F]/u',' ',(string)$value).PHP_EOL;
  }
  echo str_repeat('-',50).PHP_EOL;
}
if (!$ids) echo "No hay pedidos o carritos almacenados.\n";
