<?php

namespace Drupal\hg_leads\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\hg_leads\LeadsReport;
use Drupal\hg_leads\LeadStatus;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Leads page (/admin/leads): every enquiry, newest first, with its sales
 * follow-up (status, value, lost reason, owner, notes). Replaces the lead
 * sheet; the leads report reads the same statuses.
 */
class LeadsManageForm extends FormBase {

  const PER_PAGE = 50;

  /**
   * Open = still being worked on.
   */
  const OPEN = ['new', 'contacted', 'qualified', 'visit_booked', 'visited', 'negotiation'];

  protected LeadsReport $report;

  protected LeadStatus $statuses;

  protected $entityTypeManager;

  public static function create(ContainerInterface $container) {
    $instance = new static();
    $db = $container->get('database');
    $instance->report = new LeadsReport($db);
    $instance->statuses = new LeadStatus($db);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  public function getFormId() {
    return 'hg_leads_manage_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $request = $this->getRequest();
    $filter = (string) $request->query->get('status', 'open');
    $webform_filter = (string) $request->query->get('form', '');
    $events = hg_leads_webform_events();
    $labels = [];
    foreach ($this->entityTypeManager->getStorage('webform')->loadMultiple(array_keys($events)) as $id => $w) {
      $labels[$id] = $w->label();
    }

    $form['#attached']['library'][] = 'hg_leads/report';
    $form['#cache']['max-age'] = 0;

    // Filters (links keep the URL shareable).
    $links = [];
    foreach (['open' => 'Open', 'all' => 'All'] + LeadStatus::STATUSES as $key => $label) {
      $url = Url::fromRoute('hg_leads.manage', [], ['query' => array_filter(['status' => $key, 'form' => $webform_filter])]);
      $links[] = $key === $filter ? '<strong>' . $label . '</strong>' : '<a href="' . $url->toString() . '">' . $label . '</a>';
    }
    $form['filters'] = [
      '#markup' => '<p class="hg-leads__filters">' . $this->t('Show:') . ' ' . implode(' · ', $links)
        . ' &nbsp;|&nbsp; <a href="' . Url::fromRoute('hg_leads.report')->toString() . '">' . $this->t('Leads report') . '</a></p>',
    ];

    // Lead IDs for this page (newest first).
    $query = $this->getDatabase()->select('webform_submission', 's')
      ->fields('s', ['sid'])
      ->condition('s.webform_id', array_keys($events), 'IN')
      ->condition('s.in_draft', 0)
      ->orderBy('s.created', 'DESC');
    if ($webform_filter !== '' && isset($events[$webform_filter])) {
      $query->condition('s.webform_id', $webform_filter);
    }
    $has_table = $this->getDatabase()->schema()->tableExists('hg_leads_status');
    if ($has_table) {
      $query->leftJoin('hg_leads_status', 'st', 'st.sid = s.sid');
    }
    if ($filter === 'open' || isset(LeadStatus::STATUSES[$filter])) {
      $wanted = $filter === 'open' ? self::OPEN : [$filter];
      if (!$has_table) {
        // No follow-up saved yet anywhere: every lead is new.
        if (!in_array('new', $wanted, TRUE)) {
          $query->alwaysFalse();
        }
      }
      elseif (in_array('new', $wanted, TRUE)) {
        $query->condition($query->orConditionGroup()->isNull('st.status')->condition('st.status', $wanted, 'IN'));
      }
      else {
        $query->condition('st.status', $wanted, 'IN');
      }
    }
    $pager = $query->extend('Drupal\Core\Database\Query\PagerSelectExtender')->limit(self::PER_PAGE);
    $sids = array_map('intval', $pager->execute()->fetchCol());
    $rows = $this->report->loadBySids($sids);
    // Leads from the Richa chat link to the chat (when the Richa module is
    // installed and the user may read chats).
    $chats = [];
    if ($sids && \Drupal::database()->schema()->tableExists('richa_conversation') && \Drupal::currentUser()->hasPermission('view richa conversations')) {
      $chats = \Drupal::database()->select('richa_conversation', 'c')->fields('c', ['lead_sid', 'id'])->condition('lead_sid', $sids, 'IN')->execute()->fetchAllKeyed();
    }

    if (!$rows) {
      $form['empty'] = ['#markup' => '<p>' . $this->t('No leads here.') . '</p>'];
      // The last lead may have left the list while the page was open: without
      // a button the save would be ignored silently.
      if ($this->getRequest()->isMethod('POST')) {
        $form['actions'] = ['#type' => 'actions'];
        $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save changes'), '#button_type' => 'primary'];
      }
      return $form;
    }

    $form['leads'] = [
      '#type' => 'table',
      '#header' => [$this->t('Received'), $this->t('Lead'), $this->t('About'), $this->t('Source'), $this->t('Status'), $this->t('Deal value (₹)'), $this->t('Lost reason'), $this->t('Assigned to'), $this->t('Notes')],
      '#attributes' => ['class' => ['hg-leads__table']],
      '#tree' => TRUE,
    ];
    $tz = new \DateTimeZone(date_default_timezone_get());
    $now = \Drupal::time()->getRequestTime();
    foreach ($rows as $sid => $r) {
      $at = (new \DateTimeImmutable('@' . $r['created']))->setTimezone($tz);
      $digits = preg_replace('/\D+/', '', $r['mobile']);
      $phone = preg_match('/^(?:91|0)?([6-9]\d{9})$/', $digits, $m) ? $m[1] : '';
      $contact = '<strong>' . htmlspecialchars($r['name'] ?: '(no name)') . '</strong>';
      if ($phone) {
        $contact .= '<br><a href="tel:+91' . $phone . '">' . $phone . '</a> · <a href="https://wa.me/91' . $phone . '" target="_blank" rel="noopener">WhatsApp</a>';
      }
      elseif ($r['mobile'] !== '') {
        $contact .= '<br>' . htmlspecialchars($r['mobile']);
      }
      $about = htmlspecialchars(trim(explode('|', $r['property'])[0]) ?: ($labels[$r['webform']] ?? $r['webform']));
      $extra = array_filter([
        !empty($r['visit']) ? $this->t('<strong>Site visit requested: @d</strong>', ['@d' => $r['visit']]) : '',
        !empty($r['requirement']) ? $this->t('Wants: @r', ['@r' => mb_strimwidth($r['requirement'], 0, 140, '…')]) : '',
        !empty($r['via_richa']) ? (isset($chats[$sid]) ? $this->t('<a href=":url">Via Richa chat</a>', [':url' => Url::fromRoute('heaven_gold_richa_ai.conversation', ['id' => $chats[$sid]])->toString()]) : $this->t('Via Richa chat')) : '',
        $r['timeline'] ? $this->t('Buys: @t', ['@t' => $r['timeline']]) : '',
        in_array('home_loan', $r['partner_help'], TRUE) ? $this->t('Wants home loan') : '',
        in_array('legal_check', $r['partner_help'], TRUE) ? $this->t('Wants legal check') : '',
        $r['type'] !== 'Buyer lead' ? $this->t('Property offered') : '',
      ]);
      $response = '';
      if ($r['contacted']) {
        $response = $this->t('Replied in @t', ['@t' => \Drupal::service('date.formatter')->formatDiff($r['created'], $r['contacted'], ['granularity' => 2])]);
      }
      elseif ($r['status'] === 'new') {
        $response = $this->t('Waiting @t', ['@t' => \Drupal::service('date.formatter')->formatDiff($r['created'], $now, ['granularity' => 1])]);
      }
      $view = Url::fromRoute('entity.webform_submission.canonical', ['webform' => $r['webform'], 'webform_submission' => $sid]);

      $form['leads'][$sid] = [
        '#attributes' => ['class' => ['hg-leads__row', 'hg-leads__row--' . $r['status']]],
        'received' => ['#markup' => $at->format('j M, H:i') . '<br><small>' . $response . '</small><br><a href="' . $view->toString() . '">HG-' . $sid . '</a>'],
        'lead' => ['#markup' => $contact],
        'about' => ['#markup' => $about . ($extra ? '<br><small>' . implode(' · ', array_map('strval', $extra)) . '</small>' : '')],
        'source' => ['#markup' => htmlspecialchars($r['channel']) . ($r['campaign'] ? '<br><small>' . htmlspecialchars($r['campaign']) . '</small>' : '')],
        'status' => [
          '#type' => 'select',
          '#title' => $this->t('Status'),
          '#title_display' => 'invisible',
          '#options' => LeadStatus::STATUSES,
          '#default_value' => $r['status'],
        ],
        'value' => [
          '#type' => 'textfield',
          '#title' => $this->t('Deal value'),
          '#title_display' => 'invisible',
          '#size' => 9,
          '#default_value' => $r['value'] ?? '',
          '#attributes' => ['inputmode' => 'numeric', 'placeholder' => 'e.g. 50000'],
        ],
        'lost_reason' => [
          '#type' => 'select',
          '#title' => $this->t('Lost reason'),
          '#title_display' => 'invisible',
          '#options' => LeadStatus::LOST_REASONS,
          '#default_value' => $r['lost_reason'],
        ],
        'owner' => [
          '#type' => 'textfield',
          '#title' => $this->t('Assigned to'),
          '#title_display' => 'invisible',
          '#size' => 10,
          '#maxlength' => 64,
          '#default_value' => $r['owner'],
        ],
        'notes' => [
          '#type' => 'textarea',
          '#title' => $this->t('Notes'),
          '#title_display' => 'invisible',
          '#rows' => 2,
          '#cols' => 24,
          '#default_value' => $r['notes'],
        ],
      ];
      // Remember what was loaded, to save only changed rows.
      $form['leads'][$sid]['original'] = [
        '#type' => 'value',
        '#value' => [
          'status' => $r['status'],
          'value' => (string) ($r['value'] ?? ''),
          'lost_reason' => $r['lost_reason'],
          'owner' => $r['owner'],
          'notes' => (string) $r['notes'],
        ],
      ];
      // Hidden input, not a value: the form is rebuilt on submit, and this must
      // be the lead as the person saw it.
      $form['leads'][$sid]['loaded'] = [
        '#type' => 'hidden',
        '#default_value' => self::fingerprint($form['leads'][$sid]['original']['#value']),
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save changes'), '#button_type' => 'primary'];
    $form['pager'] = ['#type' => 'pager'];
    $form['help'] = [
      '#markup' => '<p class="hg-report__note">' . $this->t('Qualified = a genuine buyer whose budget and needs fit what we can offer. The first time a lead leaves "New", the response time is recorded. For a won deal, enter your commission or deal value. Choose a lost reason for lost leads.') . '</p>',
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    foreach ((array) $form_state->getValue('leads') as $sid => $v) {
      $value = trim((string) ($v['value'] ?? ''));
      if ($value !== '' && !preg_match('/^[\d,\s]+$/', $value)) {
        $form_state->setErrorByName("leads][$sid][value", $this->t('HG-@sid: deal value must be a number in rupees, e.g. 50000.', ['@sid' => $sid]));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    if (!$this->getDatabase()->schema()->tableExists('hg_leads_status')) {
      $this->messenger()->addError($this->t('Run database updates (drush updatedb) first.'));
      return;
    }
    $saved = 0;
    $skipped = [];
    $submitted = (array) $form_state->getValue('leads');
    // Leads that left this list meanwhile (someone changed their status, or new
    // leads moved them to the next page): not in the rebuilt form.
    $input = $form_state->getUserInput()['leads'] ?? [];
    foreach (is_array($input) ? $input : [] as $sid => $v) {
      if (!isset($submitted[$sid]) && is_array($v) && isset($v['loaded']) && self::fingerprint($v) !== $v['loaded']) {
        $skipped[] = 'HG-' . (int) $sid;
      }
    }
    foreach ($submitted as $sid => $v) {
      $original = $v['original'] ?? [];
      $loaded = (string) ($v['loaded'] ?? '');
      unset($v['original'], $v['loaded']);
      // Someone else saved this lead while the page was open.
      if ($loaded !== self::fingerprint($original)) {
        if (self::fingerprint($v) !== $loaded) {
          $skipped[] = 'HG-' . $sid;
        }
        continue;
      }
      $v['value'] = preg_replace('/\D+/', '', (string) $v['value']);
      $changed = FALSE;
      foreach (['status', 'value', 'lost_reason', 'owner', 'notes'] as $key) {
        if (trim(str_replace("\r\n", "\n", (string) ($v[$key] ?? ''))) !== trim(str_replace("\r\n", "\n", (string) ($original[$key] ?? '')))) {
          $changed = TRUE;
        }
      }
      if ($changed) {
        $this->statuses->save((int) $sid, $v);
        $saved++;
      }
    }
    if ($skipped) {
      $this->messenger()->addWarning($this->formatPlural(count($skipped), '@leads was changed by someone else, or moved out of this list, while your page was open. Your change to it was not saved. Check it and save again.', '@leads were changed by someone else, or moved out of this list, while your page was open. Your changes to them were not saved. Check them and save again.', ['@leads' => implode(', ', $skipped)]));
    }
    if ($saved || !$skipped) {
      $this->messenger()->addStatus($saved ? $this->formatPlural($saved, 'Saved 1 lead.', 'Saved @count leads.') : $this->t('No changes.'));
    }
  }

  /**
   * Fingerprint of a lead's follow-up, to notice changes by someone else.
   */
  protected static function fingerprint(array $values): string {
    $parts = [];
    foreach (['status', 'value', 'lost_reason', 'owner', 'notes'] as $key) {
      $value = $values[$key] ?? '';
      $value = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';
      $parts[] = $key === 'value' ? preg_replace('/\D+/', '', $value) : $value;
    }
    return hash('sha256', json_encode($parts));
  }

  /**
   * The database connection.
   */
  protected function getDatabase() {
    return \Drupal::database();
  }

}
