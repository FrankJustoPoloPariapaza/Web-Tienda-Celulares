<?php
namespace Drupal\alezak_shop\Controller;

use Drupal\alezak_shop\Receipt\ReceiptData;
use Drupal\alezak_shop\Receipt\ReceiptPdf;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ReceiptController extends ControllerBase {
  private function receipt(string $order_id): array {
    // The URL alone never authorizes a guest to access private buyer data.
    $order = $this->entityTypeManager()->getStorage('commerce_order')->load($order_id);
    if (!$order) throw new NotFoundHttpException();
    $account = $this->currentUser();
    $allowed = $account->hasPermission('administer site configuration')
      || ($account->isAuthenticated() && (string)$order->getCustomerId() === (string)$account->id())
      || in_array($order_id, (array)\Drupal::request()->getSession()->get('alezak_receipt_ids', []), TRUE);
    if (!$allowed) throw new AccessDeniedHttpException();
    $receipt = $order->getData(ReceiptData::KEY, []);
    if (empty($receipt['number']) || ($receipt['simulation'] ?? FALSE) !== TRUE || in_array($order->getState()->getId(), ['draft','canceled'], TRUE)) throw new NotFoundHttpException();
    if (($receipt['issuer']['ruc'] ?? '') === 'Por configurar (prueba)') $receipt['issuer']['ruc'] = 'Por configurar';
    return $receipt;
  }
  public function view(string $order_id): array {
    return [
      '#theme'=>'alezak_receipt',
      '#receipt'=>$this->receipt($order_id),
      '#pdf_url'=>Url::fromRoute('alezak_shop.receipt_pdf',['order_id'=>$order_id])->toString(),
      '#store_url'=>Url::fromRoute('alezak_shop.store')->toString(),
      '#attached'=>['library'=>['alezak_shop/payments']],
      '#cache'=>['max-age'=>0],
    ];
  }
  public function download(string $order_id): Response {
    $receipt=$this->receipt($order_id);
    return new Response(ReceiptPdf::render($receipt), 200, [
      'Content-Type'=>'application/pdf',
      'Content-Disposition'=>'attachment; filename="'.$receipt['number'].'.pdf"',
      'Cache-Control'=>'private, no-store, max-age=0',
      'X-Content-Type-Options'=>'nosniff',
      'Referrer-Policy'=>'no-referrer',
    ]);
  }
  public function legacyCheckout(): RedirectResponse {
    return new RedirectResponse(Url::fromRoute('alezak_shop.payment')->toString());
  }
}
