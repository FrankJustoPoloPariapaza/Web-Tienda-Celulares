<?php
namespace Drupal\alezak_shop\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\alezak_shop\Receipt\ReceiptData;

/** Merchant identity for internal receipt snapshots; no payment credentials. */
final class ReceiptSettingsForm extends FormBase {
  public function getFormId() { return 'alezak_receipt_settings_form'; }
  public function buildForm(array $form, FormStateInterface $form_state) {
    $issuer = ReceiptData::issuer();
    $form['notice'] = ['#markup'=>'<p>Configura el emisor de los recibos internos. No se validará el RUC en SUNAT. Los recibos ya emitidos conservan sus datos originales.</p>'];
    $form['issuer_name'] = ['#type'=>'textfield','#title'=>'Razón social / nombre comercial','#required'=>TRUE,'#maxlength'=>120,'#default_value'=>$issuer['name']];
    $form['issuer_ruc'] = ['#type'=>'textfield','#title'=>'RUC del emisor','#maxlength'=>11,'#default_value'=>preg_match('/^[0-9]{11}$/D',$issuer['ruc']) ? $issuer['ruc'] : '', '#description'=>'Opcional; si lo ingresas, debe contener 11 dígitos.'];
    $form['submit'] = ['#type'=>'submit','#value'=>'Guardar configuración'];
    return $form;
  }
  public function validateForm(array &$form, FormStateInterface $state) {
    $ruc=trim((string)$state->getValue('issuer_ruc'));
    if ($ruc !== '' && !preg_match('/^[0-9]{11}$/D',$ruc)) $state->setErrorByName('issuer_ruc','El RUC debe contener 11 dígitos.');
  }
  public function submitForm(array &$form, FormStateInterface $state) {
    \Drupal::state()->set('alezak_receipt.issuer_name',trim((string)$state->getValue('issuer_name')));
    \Drupal::state()->set('alezak_receipt.issuer_ruc',trim((string)$state->getValue('issuer_ruc')));
    $this->messenger()->addStatus('Datos del emisor guardados.');
    $state->setRedirect('alezak_shop.sales');
  }
}
