<?php

namespace Drupal\hg_leads\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hg_leads\ListingChecks;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Listings page (/admin/listings): key details of every listing in one table,
 * with what is missing and what looks contradictory.
 */
class ListingsManageForm extends FormBase {

  /**
   * Editable fields: label, size, longest value.
   */
  const FIELDS = [
    'field_money' => ['Price (as shown)', 14, 255],
    'field_price_from' => ['Starting price (₹)', 10, 12],
    'field_sqft' => ['Size', 14, 255],
    'field_price_per_unit' => ['Price per unit', 14, 64],
    'field_possession' => ['Possession', 12, 64],
    'field_locality' => ['Locality', 14, 128],
    'field_rera_number' => ['RERA no.', 14, 64],
  ];

  protected $entityTypeManager;

  protected $dateFormatter;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->dateFormatter = $container->get('date.formatter');
    return $instance;
  }

  public function getFormId() {
    return 'hg_leads_listings_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'luxury_listings')->sort('status', 'DESC')->sort('title')->execute();
    $nodes = array_filter($storage->loadMultiple($nids), static fn(NodeInterface $n) => $n->access('update'));

    $form['#attached']['library'][] = 'hg_leads/report';
    $form['#cache']['max-age'] = 0;
    if (!$nodes) {
      $form['empty'] = ['#markup' => '<p>' . $this->t('No listings here.') . '</p>'];
      return $form;
    }
    $header = [$this->t('Listing'), $this->t('To check')];
    foreach (self::FIELDS as [$label]) {
      $header[] = $label;
    }
    $header[] = $this->t('Confirmed');
    $header[] = $this->t('Sold');
    $table = ['#type' => 'table', '#header' => $header, '#attributes' => ['class' => ['hg-listings__table']], '#tree' => TRUE];
    $complete = $flagged = 0;
    foreach ($nodes as $nid => $node) {
      $missing = ListingChecks::missing($node);
      $warnings = ListingChecks::warnings($node);
      $complete += $missing ? 0 : 1;
      $flagged += $warnings ? 1 : 0;
      $check = '';
      if ($warnings) {
        $check .= '<ul class="hg-listings__warn"><li>' . implode('</li><li>', array_map([Html::class, 'escape'], $warnings)) . '</li></ul>';
      }
      if ($missing) {
        $check .= '<small>' . $this->t('Missing: @list', ['@list' => implode(', ', $missing)]) . '</small>';
      }
      $city = $node->get('field_city')->entity ? $node->get('field_city')->entity->label() : '';
      $type = $node->get('field_properties')->entity ? $node->get('field_properties')->entity->label() : '';
      $row = [
        '#attributes' => ['class' => [$warnings ? 'hg-listings__row--warn' : 'hg-listings__row']],
        'listing' => ['#markup' => '<a href="' . $node->toUrl('edit-form')->toString() . '">' . Html::escape($node->label()) . '</a><br><small>'
          . Html::escape(implode(' · ', array_filter([$type, $city, $node->isPublished() ? '' : (string) $this->t('Unpublished')]))) . '</small>'],
        'check' => ['#markup' => $check ?: '<small>' . $this->t('OK') . '</small>'],
      ];
      $original = [];
      foreach (self::FIELDS as $field => [$label, $size, $max]) {
        $value = ListingChecks::value($node, $field);
        $original[$field] = $value;
        $row[$field] = [
          '#type' => 'textfield',
          '#title' => $label . ': ' . $node->label(),
          '#title_display' => 'invisible',
          '#size' => $size,
          '#maxlength' => $max,
          '#default_value' => $value,
        ];
      }
      $confirmed = ListingChecks::value($node, 'field_confirmed');
      $row['confirm'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Confirmed today'),
        '#description' => $confirmed ? $this->t('Last: @date', ['@date' => $this->dateFormatter->format(strtotime($confirmed . ' 12:00:00'), 'custom', 'j M Y')]) : $this->t('Never'),
        // Ticked boxes must not come back after saving.
        '#default_value' => 0,
      ];
      $sold = ListingChecks::value($node, 'field_sold_on');
      $original['sold'] = $sold;
      $row['sold'] = [
        '#type' => 'date',
        '#title' => $this->t('Sold on: @title', ['@title' => $node->label()]),
        '#title_display' => 'invisible',
        '#default_value' => $sold,
      ];
      if ($sold !== '') {
        $row['#attributes']['class'][] = 'hg-listings__row--sold';
      }
      $row['original'] = ['#type' => 'value', '#value' => $original];
      // Hidden input, not a value: the form is rebuilt on submit, and this must
      // be the revision the person was looking at.
      $row['loaded'] = ['#type' => 'hidden', '#default_value' => $node->getRevisionId()];
      $table[$nid] = $row;
    }
    $form['summary'] = [
      '#markup' => '<p>' . $this->t('@total listings · @complete with all details · @flagged with something to check.', ['@total' => count($nodes), '@complete' => $complete, '@flagged' => $flagged]) . '</p>',
    ];
    $form['wrap'] = ['#type' => 'container', '#attributes' => ['class' => ['hg-listings__scroll']]];
    $form['wrap']['listings'] = $table + ['#parents' => ['listings']];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save changes'), '#button_type' => 'primary'];
    $form['help'] = ['#markup' => '<p class="hg-report__note">' . $this->t('"To check" compares the price with amounts in the listing text and SEO text: it is a hint, so a base price next to an all-inclusive price can be correct. Tick "Confirmed today" only after checking price and availability with the seller; visitors see that date. A sold date takes the listing out of all lists and search; its page stays and says "Sold". Clear the date to undo. Leave the RERA no. empty if the property does not need registration.') . '</p>'];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    foreach ((array) $form_state->getValue('listings') as $nid => $v) {
      $from = trim((string) ($v['field_price_from'] ?? ''));
      if ($from !== '' && !preg_match('/^[\d,\s]+$/', $from)) {
        $form_state->setErrorByName("listings][$nid][field_price_from", $this->t('Starting price must be rupees in digits, e.g. 2600000.'));
      }
      $sold = trim((string) ($v['sold'] ?? ''));
      if ($sold !== '' && $sold > date('Y-m-d')) {
        $form_state->setErrorByName("listings][$nid][sold", $this->t('The sold date cannot be in the future.'));
      }
      if (trim((string) ($v['field_money'] ?? '')) === '' && ($v['original']['field_money'] ?? '') !== '') {
        $form_state->setErrorByName("listings][$nid][field_money", $this->t('The price cannot be emptied here.'));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $storage = $this->entityTypeManager->getStorage('node');
    $saved = 0;
    foreach ((array) $form_state->getValue('listings') as $nid => $v) {
      $original = $v['original'] ?? [];
      $changes = [];
      foreach (array_keys(self::FIELDS) as $field) {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($v[$field] ?? ''))));
        if ($field === 'field_price_from') {
          $value = preg_replace('/\D+/', '', $value);
        }
        if ($value !== (string) ($original[$field] ?? '')) {
          $changes[$field] = $value;
        }
      }
      $sold = trim((string) ($v['sold'] ?? ''));
      $sold_changed = $sold !== (string) ($original['sold'] ?? '');
      if (!$changes && empty($v['confirm']) && !$sold_changed) {
        continue;
      }
      $node = $storage->load($nid);
      if (!$node || !$node->access('update')) {
        continue;
      }
      // Someone else saved this listing while the form was open.
      if ((int) $node->getRevisionId() !== (int) ($v['loaded'] ?? 0)) {
        $this->messenger()->addWarning($this->t('%title was changed by someone else meanwhile and was not saved here. Check it and save again.', ['%title' => $node->label()]));
        continue;
      }
      foreach ($changes as $field => $value) {
        if ($value === '') {
          $node->set($field, NULL);
        }
        else {
          $item = $node->get($field)->first() ?: $node->get($field)->appendItem();
          // Keeps the text format of formatted fields.
          $item->set('value', $value);
        }
      }
      if (!empty($v['confirm'])) {
        $node->set('field_confirmed', $this->dateFormatter->format(\Drupal::time()->getRequestTime(), 'custom', 'Y-m-d'));
      }
      if ($sold_changed && $node->hasField('field_sold_on')) {
        $node->set('field_sold_on', $sold === '' ? NULL : $sold);
      }
      $node->setNewRevision(TRUE);
      $node->setRevisionUserId($this->currentUser()->id());
      $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
      $node->setRevisionLogMessage('Listings page: ' . implode(', ', array_merge(array_keys($changes), empty($v['confirm']) ? [] : ['confirmed'], $sold_changed ? [$sold === '' ? 'not sold' : 'sold'] : [])));
      if ($node->hasField('path')) {
        $node->path->pathauto = 0;
      }
      $node->save();
      $saved++;
    }
    $this->messenger()->addStatus($saved ? $this->formatPlural($saved, 'Saved 1 listing.', 'Saved @count listings.') : $this->t('No changes.'));
  }

}
