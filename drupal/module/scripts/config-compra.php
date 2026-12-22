<?php
use Drupal\commerce_payment\Entity\PaymentGateway;

$etm = \Drupal::entityTypeManager();
$flow = $etm->getStorage('commerce_checkout_flow')->load('default');
if (!$flow) throw new \RuntimeException('No se encontró el flujo de compra predeterminado.');
foreach (['alezak_demo_credit','alezak_demo_debit','alezak_demo_yape'] as $id) {
  $gateway = PaymentGateway::load($id);
  $label = ['alezak_demo_credit'=>'Tarjeta de crédito','alezak_demo_debit'=>'Tarjeta de débito','alezak_demo_yape'=>'Yape'][$id];
  if (!$gateway && $id === 'alezak_demo_yape') {
    $gateway = PaymentGateway::create(['id'=>$id,'label'=>$label,'plugin'=>'alezak_demo_card','status'=>TRUE,'weight'=>-21]);
  }
  if (!$gateway || !$gateway->status()) throw new \RuntimeException('Falta configurar la pasarela: '.$id);
  $gateway->set('label', $label);
  $plugin = $gateway->getPlugin();
  $settings = $plugin->getConfiguration();
  $settings['display_label'] = $label;
  $settings['mode'] = 'n/a';
  $settings['instructions'] = ['value'=>'Pedido registrado. No se realizó ningún cargo bancario.','format'=>'plain_text'];
  $plugin->setConfiguration($settings);
  $gateway->save();
}
// This academic installation emits an internal PDF only, rather than mailing
// receipts to addresses which have not been verified.
$orderType = $etm->getStorage('commerce_order_type')->load('default');
if ($orderType && method_exists($orderType,'setSendReceipt')) {
  $orderType->setSendReceipt(FALSE);
  $orderType->save();
}
// Keep checkout without registration.
$config = $flow->get('configuration');
$config['panes']['login'] = array_replace($config['panes']['login'] ?? [], ['step'=>'_disabled', 'allow_guest_checkout'=>TRUE, 'allow_registration'=>FALSE]);
if (isset($config['panes']['completion_register'])) {
  $config['panes']['completion_register']['step'] = '_disabled';
}
$flow->set('configuration', $config)->save();
\Drupal::configFactory()->getEditable('user.settings')->set('register', 'admin_only')->save();

// Translate native cart views, including stored configuration labels (not
// covered by interface translation). Only exact known strings are changed.
$map = [
  'Shopping cart' => 'Carrito de compras', 'Cart' => 'Carrito', 'Product' => 'Producto',
  'Title' => 'Producto', 'Item' => 'Producto', 'Price' => 'Precio', 'Order item' => 'Producto', 'Order items' => 'Productos', 'Edit' => 'Editar', 'Operations' => 'Acciones', 'Subtotal' => 'Subtotal', 'Continue shopping' => 'Seguir comprando', 'Continue to checkout' => 'Finalizar compra', 'Quantity' => 'Cantidad', 'Unit price' => 'Precio unitario',
  'Total price' => 'Importe', 'Total' => 'Total', 'Remove' => 'Eliminar',
  'Remove button' => 'Eliminar', 'Update cart' => 'Actualizar carrito',
  'Checkout' => 'Finalizar compra', 'Order total' => 'Total del pedido',
  'Your shopping cart is empty.' => 'Tu carrito está vacío.',
  'Your cart is empty.' => 'Tu carrito está vacío.',
];
$translate = function (array $data) use (&$translate, $map): array {
  foreach ($data as $key => $value) {
    if (is_array($value)) $data[$key] = $translate($value);
    elseif (is_string($value) && in_array($key, ['label','title','empty','content','text'], TRUE) && isset($map[$value])) $data[$key] = $map[$value];
  }
  return $data;
};
foreach (['views.view.commerce_cart_form','views.view.commerce_cart_block','views.view.commerce_checkout_order_summary'] as $name) {
  $view = \Drupal::configFactory()->getEditable($name);
  if (!$view->isNew()) {
    $data = $view->getRawData();
    $next = $translate($data);
    if ($next !== $data) $view->setData($next)->save();
  }
}
// Clean only the two original, unmodified seeded product texts.
$oldDescriptions = [
  'Equipo de nuestro catálogo de demostración. Consulta las características y confirma disponibilidad antes de realizar el pago.',
  'Equipo de catálogo demostrativo. Imagen y precio referenciales. La compra seguirá una simulación académica; no se realizan cargos reales.',
];
$productStorage = $etm->getStorage('commerce_product');
foreach ($productStorage->loadMultiple($productStorage->getQuery()->accessCheck(FALSE)->execute()) as $product) {
  if ($product->hasField('body') && in_array((string)$product->get('body')->value, $oldDescriptions, TRUE)) {
    $product->set('body',['value'=>'Consulta las características del equipo. Imagen y precio referenciales.','format'=>'plain_text']);
    $product->save();
  }
}
echo "Compra como invitado configurada. Registro público desactivado; usuarios y administrador conservados.\n";
