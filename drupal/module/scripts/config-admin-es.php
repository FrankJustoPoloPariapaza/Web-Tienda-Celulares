<?php
// Only translate known UI configuration labels, preserving all site content.
$map = [
 'Content'=>'Contenido','Content type'=>'Tipo de contenido','Published status'=>'Estado de publicación','Language'=>'Idioma',
 'Title'=>'Título','Product'=>'Producto','Products'=>'Productos','Product type'=>'Tipo de producto','Product title'=>'Nombre del producto',
 'Orders'=>'Pedidos','Order number'=>'Número de pedido','Order state'=>'Estado','Customer'=>'Cliente','Total paid'=>'Total pagado',
 'Order total'=>'Total del pedido','Placed'=>'Registrado','Created'=>'Creado','Updated'=>'Actualizado','Store'=>'Tienda',
 'Status'=>'Estado','Operations'=>'Acciones','Published'=>'Publicado','Unpublished'=>'No publicado','Payments'=>'Pagos',
 'Apply'=>'Aplicar','Filter'=>'Filtrar','Reset'=>'Restablecer','Items'=>'Productos','Item'=>'Producto','Quantity'=>'Cantidad','Price'=>'Precio',
 'Payment gateway'=>'Pasarela de pago','Payment method'=>'Método de pago','- Any -'=>'- Cualquiera -',
];
$translate = function(array $data) use (&$translate,$map): array {
  foreach($data as $key=>$value) {
    if (is_array($value)) $data[$key]=$translate($value);
    elseif (is_string($value) && in_array($key,['label','title','text','content','submit_button','reset_button','expose_label'],TRUE) && isset($map[$value])) $data[$key]=$map[$value];
  }
  return $data;
};
$factory=\Drupal::configFactory();
foreach ($factory->listAll('views.view.') as $name) {
  if (!str_contains($name,'commerce_') && $name !== 'views.view.content') continue;
  $c=$factory->getEditable($name);
  $old=$c->getRawData(); $new=$translate($old);
  if ($old!==$new) $c->setData($new)->save();
}
$admin=\Drupal\user\Entity\User::load(1);
if ($admin && $admin->hasField('preferred_admin_langcode')) {
  $admin->set('preferred_admin_langcode','es');
  $admin->save();
}
echo "Etiquetas principales de administración traducidas.\n";
