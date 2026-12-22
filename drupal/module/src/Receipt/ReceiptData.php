<?php
namespace Drupal\alezak_shop\Receipt;

use Drupal\commerce_order\Entity\OrderInterface;

/** Builds an immutable, two-decimal snapshot of the order at payment time. */
final class ReceiptData {
  public const KEY = 'alezak_receipt_v1';

  public static function money($price): string {
    if (!$price || $price->getCurrencyCode() !== 'PEN') {
      throw new \DomainException('Solo se admiten pedidos en soles (PEN).');
    }
    $n = (string) $price->getNumber();
    if (!preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', $n) || bccomp($n, bcadd($n, '0', 2), 6) !== 0) {
      throw new \DomainException('El pedido contiene un importe no expresable en céntimos.');
    }
    return bcadd($n, '0', 2);
  }

  public static function snapshot(OrderInterface $order): array {
    $items = [];
    $subtotal = '0.00';
    foreach ($order->getItems() as $item) {
      $qty = (string) $item->getQuantity();
      if (!preg_match('/^[1-9][0-9]*(?:\.0+)?$/D', $qty) || bccomp($qty, '1000', 0) > 0) throw new \DomainException('Revisa las cantidades del carrito.');
      $qty = (string)(int)$qty;
      $unit = self::money($item->getUnitPrice());
      $line = self::money($item->getTotalPrice());
      if (bccomp($line, bcmul($unit, $qty, 2), 2) !== 0) throw new \DomainException('Revisa los importes del carrito.');
      $items[] = ['id'=>(string)$item->id(), 'concept'=>mb_substr((string)$item->label(), 0, 240), 'unit'=>$unit, 'qty'=>$qty, 'subtotal'=>$line];
      $subtotal = bcadd($subtotal, $line, 2);
    }
    $total = self::money($order->getTotalPrice());
    if (!$items || bccomp($total, '0', 2) <= 0) throw new \DomainException('El carrito está vacío o su total no es válido.');
    return ['items'=>$items, 'subtotal'=>$subtotal, 'adjustments'=>bcsub($total, $subtotal, 2), 'total'=>$total, 'currency'=>'PEN'];
  }

  public static function fingerprint(OrderInterface $order): string {
    $payload = json_encode(['id'=>(string)$order->id(), 'snapshot'=>self::snapshot($order)], JSON_THROW_ON_ERROR);
    return hash_hmac('sha256', $payload, \Drupal\Core\Site\Settings::getHashSalt());
  }

  public static function issuer(): array {
    $name = (string) \Drupal::state()->get('alezak_receipt.issuer_name', 'ALEZAK Celulares');
    $ruc = (string) \Drupal::state()->get('alezak_receipt.issuer_ruc', '');
    return ['name'=>$name ?: 'ALEZAK Celulares', 'ruc'=>preg_match('/^[0-9]{11}$/D', $ruc) ? $ruc : 'Por configurar'];
  }

  public static function create(OrderInterface $order, array $snapshot, array $buyer, array $result, string $paymentId): array {
    if (($result['approved'] ?? FALSE) !== TRUE || ($result['simulation'] ?? FALSE) !== TRUE) throw new \LogicException('No hay una operación aprobada.');
    $now = \Drupal::time()->getCurrentTime();
    $date = (new \DateTimeImmutable('@'.$now))->setTimezone(new \DateTimeZone('America/Lima'));
    return $snapshot + [
      'number'=>'RI-' . str_pad((string)$order->id(), 8, '0', STR_PAD_LEFT),
      'order_id'=>(string)$order->id(),
      'order_number'=>(string)($order->getOrderNumber() ?: $order->id()),
      'issuer'=>self::issuer(),
      'buyer'=>$buyer,
      'method'=>\Drupal\alezak_shop\Payment\DemoAuthorizer::METHODS[$result['method']],
      'reference'=>$result['reference'],
      'payment_id'=>$paymentId,
      'timestamp'=>$now,
      'date'=>$date->format('d/m/Y'),
      'time'=>$date->format('H:i:s'),
      'timezone'=>'America/Lima',
      'simulation'=>TRUE,
      'document_type'=>'Recibo interno',
    ];
  }
}
