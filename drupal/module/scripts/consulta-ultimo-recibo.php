<?php
// Administrator-only CLI. Reads the saved receipt snapshot; does not change data.
use Drupal\alezak_shop\Receipt\ReceiptData;
$storage=\Drupal::entityTypeManager()->getStorage('commerce_order');
$last=0;
do {
  $query=$storage->getQuery()->accessCheck(FALSE)->condition('state',['draft','canceled'],'NOT IN')->sort('order_id','DESC')->range(0,100);
  if ($last) $query->condition('order_id',$last,'<');
  $ids=$query->execute();
  foreach ($storage->loadMultiple($ids) as $order) {
    $receipt=$order->getData(ReceiptData::KEY,[]);
    if (!empty($receipt['number'])) {
      echo json_encode($receipt,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
      return;
    }
  }
  if ($ids) $last=(int)min($ids);
} while (count($ids)===100);
echo "Todavía no hay un recibo interno registrado. Completa una compra primero.\n";
