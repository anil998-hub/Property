<?php

namespace Drupal\hg_leads\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Emails a listing enquiry to the listing's vendor (builder / agent / owner).
 *
 * The listing comes from the submission's "property_id" value; its vendor is
 * the "Vendor" field (field_vendor, a term in the "vendor" vocabulary). The
 * vendor gets the buyer's name, mobile and message; replies go to HQ. Nothing
 * is sent when the listing has no vendor, the vendor's "Send enquiries"
 * option is off, or it has no email address. HQ keeps getting its own copy
 * from the form's email handler, which shows who the lead went to
 * ("routed_to").
 *
 * @WebformHandler(
 *   id = "hg_vendor_routing",
 *   label = @Translation("Send to listing vendor"),
 *   category = @Translation("Notification"),
 *   description = @Translation("Emails the enquiry to the vendor of the listing it is about (copy stays with HQ)."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_OPTIONAL,
 * )
 */
class VendorRoutingHandler extends WebformHandlerBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return ['reply_to' => 'realestate.heavengoldinfotech@gmail.com'];
  }

  /**
   * {@inheritdoc}
   */
  public function getSummary() {
    return ['#markup' => $this->t('Vendor replies go to: @email', ['@email' => $this->configuration['reply_to']])];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['reply_to'] = [
      '#type' => 'email',
      '#title' => $this->t('Reply-To for vendor emails'),
      '#description' => $this->t('When a vendor replies to a lead email, the reply goes to this HQ address.'),
      '#default_value' => $this->configuration['reply_to'],
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    $this->configuration['reply_to'] = $form_state->getValue('reply_to');
  }

  /**
   * {@inheritdoc}
   *
   * Records who the lead is sent to, so the HQ email and the results table
   * show it. Always overwritten: the hidden field cannot be set by the visitor.
   */
  public function preSave(WebformSubmissionInterface $webform_submission) {
    if (!$webform_submission->isNew()) {
      return;
    }
    $vendor = hg_leads_listing_vendor($webform_submission->getElementData('property_id'));
    $webform_submission->setElementData('routed_to', $vendor
      ? $vendor->label() . ' (' . implode(', ', hg_leads_vendor_emails($vendor)) . ')'
      : 'HQ only');
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE) {
    if ($update) {
      return;
    }
    $listing_id = $webform_submission->getElementData('property_id');
    $vendor = hg_leads_listing_vendor($listing_id);
    if (!$vendor) {
      return;
    }
    $listing = \Drupal::entityTypeManager()->getStorage('node')->load($listing_id);
    $params = [
      'contact' => trim((string) $vendor->get('field_vendor_contact')->value) ?: $vendor->label(),
      'listing_title' => trim(strip_tags($listing->label())),
      'listing_url' => $listing->toUrl('canonical', ['absolute' => TRUE])->toString(),
      'name' => (string) $webform_submission->getElementData('full_name'),
      'mobile' => (string) $webform_submission->getElementData('mobile_number'),
      'message' => (string) $webform_submission->getElementData('message'),
      'sid' => $webform_submission->id(),
    ];
    $result = \Drupal::service('plugin.manager.mail')->mail(
      'hg_leads',
      'vendor_lead',
      implode(', ', hg_leads_vendor_emails($vendor)),
      \Drupal::languageManager()->getDefaultLanguage()->getId(),
      $params,
      $this->configuration['reply_to'],
    );
    $this->getLogger('hg_leads')->info('Enquiry @sid about "@listing" sent to vendor @vendor: @result.', [
      '@sid' => $webform_submission->id(),
      '@listing' => $params['listing_title'],
      '@vendor' => $vendor->label(),
      '@result' => !empty($result['result']) ? 'sent' : 'FAILED',
    ]);
  }

}
