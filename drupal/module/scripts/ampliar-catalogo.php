<?php
/**
 * Add new phones without replacing existing SKUs, products, orders or images.
 * Prices, capacities and pictures are illustrative catalog data.
 */
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;

$etm = \Drupal::entityTypeManager();
$stores = $etm->getStorage('commerce_store')->loadByProperties(['name'=>'ALEZAK Celulares']);
$store = reset($stores);
if (!$store) throw new \RuntimeException('No se encontró la tienda ALEZAK.');
$products = $etm->getStorage('commerce_product');
$variations = $etm->getStorage('commerce_product_variation');
$items = [
  ['AZ-101','Samsung','Samsung Galaxy A06','64 GB · 4 GB RAM','449.00','a16.png'],
  ['AZ-102','Samsung','Samsung Galaxy A25 5G','128 GB · 6 GB RAM','849.00','a16.png'],
  ['AZ-103','Samsung','Samsung Galaxy A55 5G','256 GB · 8 GB RAM','1499.00','a56.png'],
  ['AZ-104','Samsung','Samsung Galaxy S25','256 GB · 12 GB RAM','2999.00','a56.png'],
  ['AZ-105','Samsung','Samsung Galaxy S25+','256 GB · 12 GB RAM','3699.00','a56.png'],
  ['AZ-106','Samsung','Samsung Galaxy S25 Ultra','512 GB · 12 GB RAM','5299.00','a56.png'],
  ['AZ-107','Xiaomi','Redmi A5','128 GB · 4 GB RAM','399.00','redmi.png'],
  ['AZ-108','Xiaomi','Redmi Note 13','256 GB · 8 GB RAM','729.00','redmi.png'],
  ['AZ-109','Xiaomi','Redmi Note 14 Pro+ 5G','512 GB · 12 GB RAM','1899.00','redmi.png'],
  ['AZ-110','Xiaomi','POCO F6','256 GB · 8 GB RAM','1549.00','poco.png'],
  ['AZ-111','Xiaomi','Xiaomi 14T','256 GB · 12 GB RAM','1999.00','redmi.png'],
  ['AZ-112','Xiaomi','Xiaomi 15','512 GB · 12 GB RAM','3499.00','poco.png'],
  ['AZ-113','Motorola','Moto G15','128 GB · 4 GB RAM','549.00','moto.png'],
  ['AZ-114','Motorola','Moto G54 5G','256 GB · 8 GB RAM','699.00','moto.png'],
  ['AZ-115','Motorola','Moto G75 5G','256 GB · 8 GB RAM','1099.00','moto.png'],
  ['AZ-116','Motorola','Motorola Edge 50 Neo','256 GB · 8 GB RAM','1429.00','edge.png'],
  ['AZ-117','Motorola','Motorola Edge 60 Fusion','256 GB · 8 GB RAM','1599.00','edge.png'],
  ['AZ-118','Motorola','Motorola Edge 60 Pro','512 GB · 12 GB RAM','2399.00','edge.png'],
  ['AZ-119','HONOR','HONOR X6b','128 GB · 4 GB RAM','499.00','honor.png'],
  ['AZ-120','HONOR','HONOR X8b','256 GB · 8 GB RAM','829.00','honor.png'],
  ['AZ-121','HONOR','HONOR X9c','256 GB · 8 GB RAM','1399.00','honor.png'],
  ['AZ-122','HONOR','HONOR 200','256 GB · 8 GB RAM','1699.00','honor.png'],
  ['AZ-123','HONOR','HONOR 400','256 GB · 8 GB RAM','1899.00','honor.png'],
  ['AZ-124','HONOR','HONOR Magic7 Pro','512 GB · 12 GB RAM','4399.00','honor.png'],
  ['AZ-125','Apple','iPhone 14','128 GB','2299.00','iphone.png'],
  ['AZ-126','Apple','iPhone 14 Plus','128 GB','2799.00','iphone.png'],
  ['AZ-127','Apple','iPhone 15 Plus','256 GB','3499.00','iphone.png'],
  ['AZ-128','Apple','iPhone 16e','128 GB','2599.00','iphone.png'],
  ['AZ-129','Apple','iPhone 16 Pro','256 GB','4799.00','iphone.png'],
  ['AZ-130','Apple','iPhone 16 Pro Max','512 GB','5999.00','iphone.png'],
];
$added = 0;
foreach ($items as [$sku,$brand,$title,$specs,$price,$img]) {
  // A store may already have a manually entered copy of a model.
  if ($variations->loadByProperties(['sku'=>$sku]) || $products->loadByProperties(['title'=>$title])) continue;
  $transaction = \Drupal::database()->startTransaction();
  try {
    $v = ProductVariation::create(['type'=>'default','sku'=>$sku,'title'=>$title,'status'=>TRUE,'price'=>new Price($price,'PEN')]);
    $v->save();
    $values = ['type'=>'default','title'=>$title,'stores'=>[$store->id()],'variations'=>[$v->id()],'status'=>TRUE,'field_phone_brand'=>$brand,'field_phone_specs'=>$specs];
    $files = $etm->getStorage('file')->loadByProperties(['uri'=>'public://alezak/'.$img]);
    if ($file=reset($files)) $values['field_phone_image']=['target_id'=>$file->id(),'alt'=>'Imagen referencial de '.$title];
    $product=Product::create($values);
    if ($product->hasField('body')) $product->set('body',['value'=>'Consulta las características del equipo, su precio y la modalidad de entrega. Imagen y precio referenciales.','format'=>'plain_text']);
    $product->save();
    unset($transaction);
    $added++;
  }
  catch (\Throwable $e) {
    $transaction->rollBack();
    throw $e;
  }
}
// Refresh only the exact original seeded descriptions, leaving user edits intact.
$old = [
  'Equipo de nuestro catálogo de demostración. Consulta las características y confirma disponibilidad antes de realizar el pago.',
  'Equipo de catálogo demostrativo. Imagen y precio referenciales. La compra seguirá una simulación académica; no se realizan cargos reales.',
];
foreach ($products->loadMultiple($products->getQuery()->accessCheck(FALSE)->execute()) as $product) {
  if ($product->hasField('body') && in_array((string)$product->get('body')->value, $old, TRUE)) {
    $product->set('body',['value'=>'Consulta las características del equipo. Imagen y precio referenciales.','format'=>'plain_text']);
    $product->save();
  }
}
echo "Celulares nuevos: $added\n";
echo "Celulares publicados: ".$products->getQuery()->accessCheck(FALSE)->condition('status',1)->count()->execute().PHP_EOL;
