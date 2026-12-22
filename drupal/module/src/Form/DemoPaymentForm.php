<?php
namespace Drupal\alezak_shop\Form;

use Drupal\alezak_shop\Payment\DemoAuthorizer;
use Drupal\alezak_shop\Payment\DemoCheckout;
use Drupal\alezak_shop\Receipt\ReceiptData;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/** Checkout review and simulated payment, with Commerce order as source of truth. */
final class DemoPaymentForm extends FormBase {
  public function getFormId() { return 'alezak_demo_payment_form'; }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#cache']['max-age'] = 0;
    $cart = DemoCheckout::cart();
    if (!$cart) {
      $form['empty'] = ['#markup'=>'<p>No tienes un carrito activo. Elige un celular para iniciar la compra.</p>'];
      $form['back'] = ['#type'=>'link','#title'=>'Explorar catálogo','#url'=>Url::fromRoute('alezak_shop.store'),'#attributes'=>['class'=>['az-pay-button']]];
      return $form;
    }
    try {
      $snapshot = ReceiptData::snapshot($cart);
      $fingerprint = ReceiptData::fingerprint($cart);
    }
    catch (\Throwable $e) {
      $form['error'] = ['#markup'=>'<p>Revisa el contenido y las cantidades de tu carrito antes de continuar.</p>'];
      return $form;
    }
    $data = $cart->getData('alezak_demo_purchase', []);
    $pref = array_search($data['gateway'] ?? '', DemoAuthorizer::GATEWAYS, TRUE) ?: 'yape';
    $form['#attributes']['class'][] = 'az-final-payment';
    $form['#attached']['library'][] = 'alezak_shop/payments';
    $form['order_id'] = ['#type'=>'hidden','#value'=>(string)$cart->id()];
    $form['fingerprint'] = ['#type'=>'hidden','#default_value'=>$fingerprint];
    // Each form field is top-level, while grouping is done by fieldsets.
    $form['buyer'] = ['#type'=>'fieldset','#title'=>'1. Datos del cliente','#tree'=>TRUE,'#attributes'=>['class'=>['az-pay-section','az-pay-buyer']]];
    foreach (['first_name'=>['Nombres',60], 'last_name'=>['Apellidos',80], 'dni'=>['DNI',8], 'ruc'=>['RUC del cliente (opcional)',11]] as $key=>[$label,$max]) {
      $form['buyer'][$key] = ['#type'=>'textfield','#title'=>$label,'#maxlength'=>$max,'#required'=>$key !== 'ruc','#default_value'=>$data[$key] ?? '', '#attributes'=>['autocomplete'=>'off']];
    }
    $form['buyer']['dni']['#attributes']['inputmode'] = 'numeric';
    $form['buyer']['ruc']['#attributes']['inputmode'] = 'numeric';
    $form['buyer']['email'] = ['#type'=>'email','#title'=>'Correo electrónico','#required'=>TRUE,'#maxlength'=>100,'#default_value'=>$data['email'] ?? $cart->getEmail() ?? '', '#attributes'=>['autocomplete'=>'off']];
    $form['buyer']['delivery'] = ['#type'=>'radios','#title'=>'Modalidad de entrega','#required'=>TRUE,'#options'=>['pickup'=>'Recojo por coordinar','delivery'=>'Envío por coordinar'],'#default_value'=>$data['delivery'] ?? 'pickup'];
    $form['buyer']['address'] = ['#type'=>'textfield','#title'=>'Dirección de entrega (si corresponde)','#maxlength'=>160,'#default_value'=>$data['address'] ?? '', '#attributes'=>['autocomplete'=>'off']];
    $form['payment_box'] = ['#type'=>'fieldset','#title'=>'2. Forma de pago','#tree'=>TRUE,'#attributes'=>['class'=>['az-pay-section','az-pay-method']]];
    $form['payment_box']['method'] = ['#type'=>'radios','#title'=>'Selecciona cómo pagar','#required'=>TRUE,'#default_value'=>$pref,'#options'=>DemoAuthorizer::METHODS];
    $form['payment_box']['notice'] = ['#markup'=>'<div class="az-pay-notice"><strong>Información del pago:</strong> no se realizará ningún cargo bancario. No ingreses números de tarjeta, CVV, claves, códigos de Yape ni datos personales reales.</div>'];
    $form['payment_box']['scenario'] = ['#type'=>'select','#title'=>'Resultado de la operación (selección manual)','#options'=>['approve'=>'Pago aprobado','reject'=>'Pago rechazado'],'#default_value'=>'approve','#description'=>'Una operación rechazada no genera recibo.'];
    $form['payment_box']['agree'] = ['#type'=>'checkbox','#title'=>'Confirmo el pedido y autorizo su registro sin cargo bancario.','#required'=>TRUE];

    $rows = [];
    foreach ($snapshot['items'] as $item) $rows[] = [['data'=>['#plain_text'=>$item['concept']]],$item['qty'],'S/ '.$item['unit'],'S/ '.$item['subtotal']];
    $form['summary'] = ['#type'=>'container','#attributes'=>['class'=>['az-pay-summary']],
      'heading'=>['#markup'=>'<h2>Resumen de tu pedido</h2>'],
      'items'=>['#type'=>'table','#header'=>['Producto','Cant.','Precio','Subtotal'],'#rows'=>$rows],
      'subtotal'=>['#plain_text'=>'Subtotal: S/ '.$snapshot['subtotal']],
      'adjustments'=>['#plain_text'=>bccomp($snapshot['adjustments'],'0',2) !== 0 ? 'Ajustes: S/ '.$snapshot['adjustments'] : ''],
      'total'=>['#type'=>'container','#attributes'=>['class'=>['az-pay-total']],'value'=>['#plain_text'=>'Total: S/ '.$snapshot['total']]],
      'actions'=>['#type'=>'actions','pay'=>['#type'=>'submit','#value'=>'Confirmar pedido','#attributes'=>['class'=>['az-pay-button']]]],
      'back'=>['#type'=>'link','#title'=>'Volver al carrito','#url'=>Url::fromRoute('commerce_cart.page')],
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    if (!isset($form['buyer'])) { $form_state->setErrorByName('', 'No hay un carrito activo.'); return; }
    $buyer = $form_state->getValue('buyer', []);
    foreach (['first_name','last_name'] as $key) {
      if (!preg_match("/^[\\p{L}][\\p{L}\\p{M} .'-]{0,79}$/uD", trim((string)($buyer[$key] ?? '')))) $form_state->setErrorByName('buyer]['.$key, 'Escribe un nombre o apellido válido.');
    }
    if (!preg_match('/^[0-9]{8}$/D', trim((string)($buyer['dni'] ?? '')))) $form_state->setErrorByName('buyer][dni', 'El DNI debe tener 8 dígitos.');
    $ruc = trim((string)($buyer['ruc'] ?? ''));
    if ($ruc !== '' && !preg_match('/^[0-9]{11}$/D', $ruc)) $form_state->setErrorByName('buyer][ruc', 'El RUC debe tener 11 dígitos.');
    if (!\Drupal::service('email.validator')->isValid(trim((string)($buyer['email'] ?? '')))) $form_state->setErrorByName('buyer][email', 'Escribe un correo válido.');
    if (!in_array($buyer['delivery'] ?? '', ['pickup','delivery'], TRUE)) $form_state->setErrorByName('buyer][delivery','Selecciona la modalidad de entrega.');
    if (($buyer['delivery'] ?? '') === 'delivery' && trim((string)($buyer['address'] ?? '')) === '') $form_state->setErrorByName('buyer][address','Escribe una dirección ficticia para registrar la entrega.');
    $cart = DemoCheckout::cart();
    try {
      if (!$cart || (string)$cart->id() !== (string)$form_state->getValue('order_id') || !hash_equals(ReceiptData::fingerprint($cart), (string)$form_state->getValue('fingerprint'))) {
        $form_state->setErrorByName('fingerprint', 'El carrito cambió. Regresa al carrito y vuelve a revisar tu pedido.');
      }
    } catch (\Throwable $e) { $form_state->setErrorByName('fingerprint','No se puede validar el carrito.'); }
    if (!isset(DemoAuthorizer::METHODS[$form_state->getValue(['payment_box','method'])])) $form_state->setErrorByName('payment_box][method','Selecciona una forma de pago.');
    if (!in_array($form_state->getValue(['payment_box','scenario']), ['approve','reject'], TRUE)) $form_state->setErrorByName('payment_box][scenario','Selecciona el resultado de la operación.');
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $buyer = [];
    foreach (['first_name','last_name','email','dni','ruc','address','delivery'] as $key) $buyer[$key] = trim((string)$form_state->getValue(['buyer',$key]));
    $buyer['email'] = strtolower($buyer['email']);
    try {
      $result = DemoCheckout::settle((string)$form_state->getValue('order_id'), (string)$form_state->getValue('fingerprint'), $buyer, (string)$form_state->getValue(['payment_box','method']), (string)$form_state->getValue(['payment_box','scenario']));
      if (!$result['approved']) {
        $this->messenger()->addError('Operación rechazada. Tu carrito sigue pendiente; no se emitió ningún recibo.');
        $form_state->setRebuild(TRUE);
        return;
      }
      $session = \Drupal::request()->getSession();
      $ids = (array)$session->get('alezak_receipt_ids', []);
      $ids[] = (string)$result['order_id'];
      $session->set('alezak_receipt_ids', array_slice(array_values(array_unique($ids)), -40));
      $form_state->setRedirect('alezak_shop.receipt', ['order_id'=>$result['order_id']]);
    }
    catch (\Throwable $e) {
      \Drupal::logger('alezak_shop')->warning('No se completó el pago simulado (tipo @type).', ['@type'=>get_class($e)]);
      $this->messenger()->addError('No se pudo finalizar el pedido. Revisa tu carrito y vuelve a intentar; no se realizó ningún cargo bancario.');
      $form_state->setRedirect('alezak_shop.payment');
    }
  }
}
