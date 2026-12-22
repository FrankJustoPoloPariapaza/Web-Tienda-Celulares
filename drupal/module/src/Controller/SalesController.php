<?php

namespace Drupal\alezak_shop\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * Read-only sales summary; access is restricted by the route.
 */
class SalesController extends ControllerBase {

  private function priceText($price): string {
    if (!$price) return '—';
    return ($price->getCurrencyCode() === 'PEN' ? 'S/ ' : $price->getCurrencyCode() . ' ') . number_format((float) $price->getNumber(), 2, '.', ',');
  }

  public function dashboard(): array {
    $storage = $this->entityTypeManager()->getStorage('commerce_order');
    $registered = $storage->getQuery()->accessCheck(TRUE)->condition('state', ['draft','canceled'], 'NOT IN')->count()->execute();
    $drafts = $storage->getQuery()->accessCheck(TRUE)->condition('state', 'draft')->count()->execute();
    $cancelled = $storage->getQuery()->accessCheck(TRUE)->condition('state', 'canceled')->count()->execute();
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('state', 'draft', '<>')->sort('order_id', 'DESC')->range(0, 30)->execute();
    $rows = [];
    $issued = 0;
    $simulatedTotal = '0.00';
    $labels = ['draft'=>'Borrador','completed'=>'Completado','canceled'=>'Cancelado','fulfillment'=>'Por atender','validation'=>'Por validar','pending'=>'Pendiente'];
    foreach ($storage->loadMultiple($ids) as $order) {
      $state = $order->getState()->getId();
      $total = $order->getTotalPrice();
      $paid = method_exists($order, 'getTotalPaid') ? $order->getTotalPaid() : NULL;
      $title = $order->getOrderNumber() ?: '#' . $order->id();
      $gateway = $order->hasField('payment_gateway') && !$order->get('payment_gateway')->isEmpty() ? $order->get('payment_gateway')->entity : NULL;
      $isDemo = $gateway && str_starts_with($gateway->id(), 'alezak_demo_');
      $method = $gateway ? $gateway->label() : 'No seleccionado';
      $demo = $order->getData('alezak_demo_purchase', []);
      $receipt = $order->getData('alezak_receipt_v1', []);
      $receiptLink = 'Sin recibo';
      if (!empty($receipt['number']) && $state !== 'canceled') {
        $issued++;
        $simulatedTotal = bcadd($simulatedTotal, (string)$receipt['total'], 2);
        $receiptLink = ['data'=>['#type'=>'container','view'=>Link::fromTextAndUrl($receipt['number'],Url::fromRoute('alezak_shop.receipt',['order_id'=>$order->id()]))->toRenderable(),'pdf'=>Link::fromTextAndUrl('PDF',Url::fromRoute('alezak_shop.receipt_pdf',['order_id'=>$order->id()]))->toRenderable()]];
      }
      $delivery = ['pickup' => 'Recojo por coordinar', 'delivery' => 'Envío por coordinar'][$demo['delivery'] ?? ''] ?? '—';
      $rows[] = [
        ['data' => Link::fromTextAndUrl($title, $order->toUrl('canonical'))->toRenderable()],
        $labels[$state] ?? $state,
        $this->priceText($total),
        $this->priceText($paid) . ($isDemo ? ' (sin cargo bancario)' : ''),
        $method,
        $delivery,
        ['data'=>['#plain_text'=>trim(($demo['first_name'] ?? '').' '.($demo['last_name'] ?? '')) ?: '—']],
        ['data'=>['#plain_text'=>$demo['email'] ?? $order->getEmail() ?? '—']],
        ['data'=>['#plain_text'=>$demo['dni'] ?? '—']],
        isset($receipt['date']) ? $receipt['date'].' '.$receipt['time'] : \Drupal::service('date.formatter')->format((int) $order->get('created')->value, 'short'),
        $receiptLink,
      ];
    }
    $cards = [];
    foreach (['Pedidos registrados' => $registered, 'Carritos en borrador' => $drafts, 'Recibos recientes' => $issued, 'Importe registrado reciente' => 'S/ '.number_format((float)$simulatedTotal,2,'.',',')] as $label => $value) {
      $cards[] = [
        '#type' => 'container', '#attributes' => ['class'=>['az-sales-card']],
        'label' => ['#type'=>'container', '#attributes'=>['class'=>['az-sales-label']], 'text'=>['#plain_text'=>$label]],
        'value' => ['#type'=>'container', '#attributes'=>['class'=>['az-sales-value']], 'text'=>['#plain_text'=>(string) $value]],
      ];
    }
    $build = [
      '#type' => 'container', '#attributes' => ['class'=>['az-sales-dashboard']],
      '#attached' => ['library'=>['alezak_shop/sales']],
      '#cache' => ['max-age'=>0],
      'intro'=>['#markup'=>'<div class="az-admin-head"><div><h2>Administración ALEZAK</h2><p>Gestiona el catálogo, los pedidos y los recibos.</p></div><span>Registro interno · Sin cargos bancarios</span></div>'],
      'overview' => ['#type'=>'container', '#attributes'=>['class'=>['az-sales-overview']], 'cards'=>$cards],
      'links' => ['#type'=>'container', '#attributes'=>['class'=>['az-sales-links']],
        'orders'=>['#type'=>'link','#title'=>'Administrar pedidos','#url'=>Url::fromUserInput('/admin/commerce/orders')],
        'products'=>['#type'=>'link','#title'=>'Administrar productos y agregar celulares','#url'=>Url::fromUserInput('/admin/commerce/products')],
        'receipt_settings'=>['#type'=>'link','#title'=>'Configurar emisor y RUC','#url'=>Url::fromRoute('alezak_shop.receipt_settings')],
        'payments'=>['#type'=>'link','#title'=>'Métodos de pago','#url'=>Url::fromUserInput('/admin/commerce/config/payment-gateways')],
        'store'=>['#type'=>'link','#title'=>'Ver tienda','#url'=>Url::fromRoute('alezak_shop.store')],
        'logout'=>['#type'=>'link','#title'=>'Cerrar sesión','#url'=>Url::fromRoute('user.logout')],
      ],
      'caption'=>['#markup'=>'<h2>Pedidos recientes</h2><p>Últimos 30 pedidos fuera del carrito. Puedes abrir y descargar los recibos emitidos. Los importes registrados no representan ingresos bancarios reales.</p>'],
      'orders'=>['#type'=>'table','#header'=>['Pedido','Estado','Importe','Total pagado','Método de pago','Entrega','Cliente','Correo','DNI','Fecha y hora','Recibo'],'#rows'=>$rows,'#empty'=>'Todavía no hay pedidos registrados.'],
    ];
    // Use the real Commerce add-product route when available in this version.
    try {
      \Drupal::service('router.route_provider')->getRouteByName('entity.commerce_product.add_form');
      $add_url = Url::fromRoute('entity.commerce_product.add_form',['commerce_product_type'=>'default']);
      $add_url->toString(); // Validate required route parameters before rendering.
      $build['links']['add_product'] = ['#type'=>'link','#title'=>'Agregar celular','#url'=>$add_url];
    }
    catch (\Throwable $e) {
      // The product listing always provides the authorized creation action.
    }
    return $build;
  }
}
