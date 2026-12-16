<?php

namespace Drupal\hg_leads\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hg_leads\WeeklySummary;

/**
 * Weekly leads email: on/off, recipients, preview and "send now".
 */
class WeeklySummaryForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'hg_leads_weekly_summary';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['hg_leads.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('hg_leads.settings');
    [$from, $to] = WeeklySummary::lastWeek();
    $sent = \Drupal::state()->get('hg_leads.weekly_summary_sent');

    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Every Monday morning the website emails a summary of the previous week (Monday to Sunday): leads by channel and form, leads not contacted yet, site visits requested in the Richa chat and chat figures. Buyers\' mobile numbers are not included; open the Leads page for those.') . '</p>'
        . '<p>' . ($sent
          ? $this->t('Last sent automatically: for the week starting @d.', ['@d' => (new \DateTimeImmutable($sent))->modify('-7 days')->format('j M Y')])
          : $this->t('Not sent automatically yet.')) . '</p>',
    ];
    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send the weekly email'),
      '#default_value' => (bool) $config->get('weekly_summary.enabled'),
    ];
    $form['recipients'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Send to'),
      '#description' => $this->t('One or more email addresses, separated by commas.'),
      '#default_value' => (string) $config->get('weekly_summary.recipients'),
      '#maxlength' => 512,
    ];
    $form = parent::buildForm($form, $form_state);
    $form['actions']['send_now'] = [
      '#type' => 'submit',
      '#value' => $this->t("Save and send last week's email now"),
      '#submit' => ['::submitForm', '::sendNow'],
    ];

    $email = (new WeeklySummary(\Drupal::database()))->build($from, $to);
    $form['preview'] = [
      '#type' => 'details',
      '#title' => $this->t("Preview: last week's email"),
      '#open' => TRUE,
      '#weight' => 100,
      'subject' => ['#markup' => '<p><strong>' . $this->t('Subject:') . '</strong> ' . htmlspecialchars($email['subject'], ENT_QUOTES, 'UTF-8') . '</p>'],
      'body' => ['#markup' => '<pre style="white-space:pre-wrap;font-size:13px;line-height:1.5">' . htmlspecialchars($email['body'], ENT_QUOTES, 'UTF-8') . '</pre>'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $list = preg_split('/[\s,;]+/', (string) $form_state->getValue('recipients'), -1, PREG_SPLIT_NO_EMPTY);
    $bad = array_filter($list, static fn($m) => !\Drupal::service('email.validator')->isValid($m));
    if ($bad) {
      $form_state->setErrorByName('recipients', $this->t('Not a valid email address: @list', ['@list' => implode(', ', $bad)]));
    }
    elseif (!$list && $form_state->getValue('enabled')) {
      $form_state->setErrorByName('recipients', $this->t('Enter at least one email address, or switch the weekly email off.'));
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $list = preg_split('/[\s,;]+/', (string) $form_state->getValue('recipients'), -1, PREG_SPLIT_NO_EMPTY);
    $this->config('hg_leads.settings')
      ->set('weekly_summary.enabled', (bool) $form_state->getValue('enabled'))
      ->set('weekly_summary.recipients', implode(', ', array_unique($list)))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Sends last week's email now (does not change the Monday schedule).
   */
  public function sendNow(array &$form, FormStateInterface $form_state) {
    [$from, $to] = WeeklySummary::lastWeek();
    if (!WeeklySummary::recipients()) {
      $this->messenger()->addError($this->t('Enter at least one email address first.'));
      return;
    }
    if ((new WeeklySummary(\Drupal::database()))->send($from, $to)) {
      $this->messenger()->addStatus($this->t('Sent to @list.', ['@list' => implode(', ', WeeklySummary::recipients())]));
    }
    else {
      $this->messenger()->addError($this->t('The email could not be sent. See Reports > Recent log messages.'));
    }
  }

}
