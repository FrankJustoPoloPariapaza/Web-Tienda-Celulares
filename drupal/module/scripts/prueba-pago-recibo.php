<?php
/**
 * End-to-end on the installed site: guest cart, rejected simulation, approved
 * simulation, Commerce payment, placed order, private PDF and duplicate submit.
 * Cleans up only the unique email/orders created by this test.
 */
use GuzzleHttp\Cookie\CookieJar;
use Drupal\alezak_shop\Receipt\ReceiptData;
$base='http://127.0.0.1';
$client=\Drupal::httpClient();
$jar=new CookieJar();
$opts=['cookies'=>$jar,'http_errors'=>FALSE,'allow_redirects'=>FALSE,'timeout'=>35];
$email='prueba-recibo-'.bin2hex(random_bytes(12)).'@correo.test';
$orderStorage=\Drupal::entityTypeManager()->getStorage('commerce_order');
$paymentStorage=\Drupal::entityTypeManager()->getStorage('commerce_payment');
$findForm=static function($html,$id) {
  $doc=new \DOMDocument();
  @$doc->loadHTML((string)$html);
  $xp=new \DOMXPath($doc);
  $form=$xp->query('//form[.//input[@name="form_id" and @value="'.$id.'"]]')->item(0);
  if (!$form) throw new \RuntimeException('No se encontró formulario: '.$id);
  $data=[];
  foreach ($xp->query('.//input[@type="hidden"]',$form) as $input) {
    if ($input->getAttribute('name')) $data[$input->getAttribute('name')]=$input->getAttribute('value');
  }
  $submit=$xp->query('.//input[@type="submit"]|.//button[@type="submit"]',$form)->item(0);
  if ($submit && $submit->getAttribute('name')) $data[$submit->getAttribute('name')]=$submit->getAttribute('value');
  $action=parse_url($form->getAttribute('action'),PHP_URL_PATH);
  if (!$action || !str_starts_with($action,'/')) throw new \RuntimeException('Ruta del formulario no válida.');
  return [$action,$data,$xp];
};
$getOrder=static function() use($orderStorage,$email) {
  $ids=$orderStorage->getQuery()->accessCheck(FALSE)->condition('mail',$email)->execute();
  if (count($ids)!==1) throw new \RuntimeException('La prueba no registró exactamente un pedido.');
  $id=reset($ids); $orderStorage->resetCache([$id]);
  return $orderStorage->load($id);
};
try {
  $home=$client->get($base.'/tienda',$opts);
  if ($home->getStatusCode()!==200) throw new \RuntimeException('No responde el catálogo.');
  [$action,$params,$xp]=$findForm((string)$home->getBody(),'alezak_quick_buy_form');
  $product=$xp->query('//*[@data-az-product]')->item(0);
  if (!$product) throw new \RuntimeException('Catálogo sin productos.');
  $params=array_replace($params,['product_id'=>$product->getAttribute('data-az-product'),'first_name'=>'Prueba','last_name'=>'Recibo','email'=>$email,'dni'=>'12345678','quantity'=>'1','delivery'=>'pickup','payment'=>'alezak_demo_yape','agree'=>'1']);
  $cartPost=$client->post($base.$action,$opts+['form_params'=>$params]);
  if (!in_array($cartPost->getStatusCode(),[302,303],TRUE)) throw new \RuntimeException('El formulario no agregó el producto al carrito.');
  $order=$getOrder();
  if ($order->getState()->getId()!=='draft') throw new \RuntimeException('El carrito inicial no quedó pendiente.');
  $checkout=$client->get($base.'/alezak/pago',$opts);
  [$payAction,$payParams]=$findForm((string)$checkout->getBody(),'alezak_demo_payment_form');
  $fill=[
    'buyer[first_name]'=>'Prueba','buyer[last_name]'=>'Recibo','buyer[dni]'=>'12345678','buyer[ruc]'=>'','buyer[email]'=>$email,
    'buyer[delivery]'=>'pickup','buyer[address]'=>'','payment_box[method]'=>'yape','payment_box[agree]'=>'1',
  ];
  $reject=$client->post($base.$payAction,$opts+['form_params'=>array_replace($payParams,$fill,['payment_box[scenario]'=>'reject'])]);
  $order=$getOrder();
  if ($order->getState()->getId()!=='draft' || $order->getData(ReceiptData::KEY) || $paymentStorage->loadByProperties(['order_id'=>$order->id()])) throw new \RuntimeException('Un pago rechazado no debe producir venta ni recibo.');
  if (!str_contains((string)$reject->getBody(),'Operación rechazada')) {
    // A redirect may be used by Drupal to display the message.
    if (!in_array($reject->getStatusCode(),[302,303],TRUE)) throw new \RuntimeException('No se mostró el resultado del rechazo.');
  }
  $checkout=$client->get($base.'/alezak/pago',$opts);
  [$payAction,$payParams]=$findForm((string)$checkout->getBody(),'alezak_demo_payment_form');
  $approvedParams=array_replace($payParams,$fill,['payment_box[scenario]'=>'approve']);
  $approved=$client->post($base.$payAction,$opts+['form_params'=>$approvedParams]);
  $order=$getOrder(); $id=(string)$order->id(); $receipt=$order->getData(ReceiptData::KEY,[]);
  if (in_array($order->getState()->getId(),['draft','canceled'],TRUE) || empty($receipt['number']) || $receipt['buyer']['email']!==$email || $receipt['method']!=='Yape') {
    throw new \RuntimeException('El pago aprobado no finalizó el pedido y el recibo.');
  }
  $payments=$paymentStorage->loadByProperties(['order_id'=>$id]);
  if (count($payments)!==1 || reset($payments)->getState()->getId()!=='completed') throw new \RuntimeException('No se registró el pago completado.');
  if (!in_array($approved->getStatusCode(),[302,303],TRUE) || !str_contains($approved->getHeaderLine('Location'),'/alezak/recibo/')) throw new \RuntimeException('No redirigió al recibo.');
  $page=$client->get($base.'/alezak/recibo/'.$id,$opts);
  if ($page->getStatusCode()!==200 || !str_contains((string)$page->getBody(),$receipt['number'])) throw new \RuntimeException('No se visualiza el recibo del cliente.');
  $pdf=$client->get($base.'/alezak/recibo/'.$id.'/pdf',$opts);
  if ($pdf->getStatusCode()!==200 || !str_starts_with((string)$pdf->getBody(),'%PDF-1.4') || !str_contains((string)$pdf->getBody(),'%%EOF')) throw new \RuntimeException('No se generó un PDF válido.');
  $other=$client->get($base.'/alezak/recibo/'.$id.'/pdf',['http_errors'=>FALSE,'allow_redirects'=>FALSE,'cookies'=>new CookieJar(),'timeout'=>20]);
  if (!in_array($other->getStatusCode(),[403,404],TRUE)) throw new \RuntimeException('El recibo no es privado.');
  $client->post($base.$payAction,$opts+['form_params'=>$approvedParams]);
  if (count($paymentStorage->loadByProperties(['order_id'=>$id]))!==1) throw new \RuntimeException('Se duplicó el pago.');
  echo "PRUEBA COMPLETA: Yape simulado rechazado sin venta; aprobado con pedido, pago, PDF privado y sin duplicación.\n";
}
finally {
  $ids=$orderStorage->getQuery()->accessCheck(FALSE)->condition('mail',$email)->execute();
  foreach ($ids as $id) {
    $payments=$paymentStorage->loadByProperties(['order_id'=>$id]);
    if ($payments) $paymentStorage->delete($payments);
    $orderStorage->resetCache([$id]);
    if ($order=$orderStorage->load($id)) $order->delete();
  }
  echo "Datos creados exclusivamente por la prueba eliminados.\n";
}
