<?php

namespace Drupal\hg_leads;

use Drupal\Core\Database\Connection;

/**
 * Loads lead form submissions for the leads report and classifies them.
 *
 * Reads the tables directly (no entity loading) so a few thousand
 * submissions stay fast. Lead forms and their type come from
 * hg_leads_webform_events(): "generate_lead" forms are buyer leads,
 * "submit_listing" is supply (owners and agents listing a property).
 */
class LeadsReport {

  /**
   * Submission values used by the report and the CSV.
   */
  const FIELDS = [
    'lead_source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term',
    'gclid', 'fbclid', 'landing_page', 'property_title', 'routed_to',
    'partner_help', 'timeline', 'full_name', 'name', 'mobile_number', 'mobile', 'phone_number',
    // Read for the Richa chat labels (via chat, requested site visit,
    // requirement) and the CSV "Message" column (buyer form: notes).
    'message', 'notes',
  ];

  /**
   * Buying timeline labels (property_contact_form and buyer_requirement).
   */
  const TIMELINES = [
    'now' => 'Immediately',
    '1_3m' => 'In 1–3 months',
    '3_6m' => 'In 3–6 months',
    'exploring' => 'Just exploring',
  ];

  public function __construct(protected Connection $database) {}

  /**
   * Leads created in [$from, $to), oldest first.
   *
   * @return array
   *   Rows keyed by submission ID: sid, created, webform, type, channel,
   *   source (the "source / medium" label), campaign, landing (path without
   *   query), plus the raw values in 'data'.
   */
  public function load(int $from, int $to): array {
    $query = $this->database->select('webform_submission', 's')
      ->fields('s', ['sid', 'webform_id', 'created'])
      ->condition('s.webform_id', array_keys(hg_leads_webform_events()), 'IN')
      ->condition('s.in_draft', 0)
      ->condition('s.created', [$from, $to - 1], 'BETWEEN')
      ->orderBy('s.created');
    return $this->build($query);
  }

  /**
   * The given leads (submission IDs), in the given order.
   */
  public function loadBySids(array $sids): array {
    if (!$sids) {
      return [];
    }
    $query = $this->database->select('webform_submission', 's')
      ->fields('s', ['sid', 'webform_id', 'created'])
      ->condition('s.sid', $sids, 'IN');
    $rows = $this->build($query);
    $ordered = [];
    foreach ($sids as $sid) {
      if (isset($rows[$sid])) {
        $ordered[$sid] = $rows[$sid];
      }
    }
    return $ordered;
  }

  /**
   * Builds report rows from a webform_submission query (sid, webform_id,
   * created), including the sales status from the Leads page.
   */
  protected function build($query): array {
    $types = hg_leads_webform_events();
    $rows = [];
    foreach ($query->execute() as $r) {
      $rows[$r->sid] = [
        'sid' => (int) $r->sid,
        'created' => (int) $r->created,
        'webform' => $r->webform_id,
        'type' => $types[$r->webform_id] === 'submit_listing' ? 'Listing (supply)' : 'Buyer lead',
        'data' => [],
      ];
    }
    if (!$rows) {
      return [];
    }
    foreach (array_chunk(array_keys($rows), 500) as $sids) {
      $data = $this->database->select('webform_submission_data', 'd')
        ->fields('d', ['sid', 'name', 'value'])
        ->condition('d.sid', $sids, 'IN')
        ->condition('d.name', self::FIELDS, 'IN')
        ->execute();
      foreach ($data as $d) {
        // Checkboxes (partner_help) have one row per ticked option.
        $rows[$d->sid]['data'][$d->name][] = (string) $d->value;
      }
    }
    foreach ($rows as &$row) {
      $v = static fn(string $k) => implode(', ', array_filter($row['data'][$k] ?? []));
      $row['source'] = $v('lead_source');
      $row['channel'] = self::channel($row['source'], $v('gclid'), $v('fbclid'));
      $row['campaign'] = $v('utm_campaign');
      $landing = $v('landing_page');
      // Path only (no query string), without the install folder (local).
      $landing = (string) parse_url($landing, PHP_URL_PATH);
      $base = rtrim(base_path(), '/');
      if ($base !== '' && str_starts_with($landing, $base . '/')) {
        $landing = substr($landing, strlen($base));
      }
      $row['landing'] = $landing;
      $row['name'] = $v('full_name') ?: $v('name');
      $row['mobile'] = $v('mobile_number') ?: ($v('mobile') ?: $v('phone_number'));
      $row['property'] = $v('property_title');
      $row['routed_to'] = $v('routed_to');
      $row['partner_help'] = $row['data']['partner_help'] ?? [];
      $row['timeline'] = self::TIMELINES[$v('timeline')] ?? '';
      // Leads sent from the Richa AI chat (heaven_gold_richa_ai) start their
      // message with this line, and site-visit requests carry the date.
      $message = $v('message');
      $row['via_richa'] = str_starts_with($message, 'Sent from the Richa AI chat.');
      // The visitor's message (contact and listing forms) or notes (buyer form).
      $row['message'] = $message !== '' ? $message : $v('notes');
      // Richa leads: the one-line requirement the chat wrote for the team.
      $row['requirement'] = $row['via_richa'] && preg_match('/^Requirement: (.+)$/mu', $message, $rm) ? trim($rm[1]) : '';
      $row['visit'] = preg_match('/SITE VISIT REQUEST \(pending confirmation\): ([^\n]+?)\.?(\n|$)/u', $message, $vm) ? $vm[1] : '';
    }
    unset($row);
    // Sales follow-up (Leads page); no row = new.
    $statuses = (new LeadStatus($this->database))->load(array_keys($rows));
    foreach ($rows as $sid => &$row) {
      $st = $statuses[$sid] ?? [];
      $row['status'] = $st['status'] ?? 'new';
      $row['contacted'] = isset($st['contacted']) ? (int) $st['contacted'] : NULL;
      $row['value'] = isset($st['value']) ? (int) $st['value'] : NULL;
      $row['lost_reason'] = $st['lost_reason'] ?? '';
      $row['owner'] = $st['owner'] ?? '';
      $row['notes'] = $st['notes'] ?? '';
    }
    return $rows;
  }

  /**
   * Marketing channel from the "source / medium" label set by attribution.js.
   */
  public static function channel(string $source, string $gclid = '', string $fbclid = ''): string {
    if ($source === '') {
      return 'Not recorded';
    }
    [$src, $medium] = array_map('trim', explode('/', strtolower($source), 2) + [1 => '']);
    $paid = (bool) preg_match('/^(cpc|ppc|paid.*|cpm|display|ads?)$/', $medium);
    $social_src = (bool) preg_match('/(facebook|instagram|^fb$|^ig$|meta|whatsapp|^wa$|youtube|linkedin|twitter|^x$|^t$)/', $src);
    if ($medium === 'paid-or-social') {
      return 'Facebook / Instagram (paid or organic)';
    }
    if ($paid || $gclid !== '') {
      if ($social_src) {
        return 'Paid social';
      }
      return preg_match('/(google|bing|yahoo)/', $src) || $gclid !== '' ? 'Paid search' : 'Other paid';
    }
    if ($medium === 'organic') {
      return 'Organic search';
    }
    if ($medium === 'social' || $social_src) {
      return 'Organic social';
    }
    if ($medium === 'email') {
      return 'Email';
    }
    if ($src === '(direct)') {
      return 'Direct';
    }
    if ($medium === 'referral') {
      return 'Referral';
    }
    return 'Other';
  }


  /**
   * Enquiries about one listing (listing enquiry form) in [$from, $to).
   */
  public function listingEnquiries(int $nid, int $from, int $to): int {
    $query = $this->database->select('webform_submission', 's');
    $query->join('webform_submission_data', 'd', 'd.sid = s.sid AND d.name = :name', [':name' => 'property_id']);
    return (int) $query
      ->condition('s.webform_id', 'property_contact_form')
      ->condition('s.in_draft', 0)
      ->condition('d.value', (string) $nid)
      ->condition('s.created', [$from, $to - 1], 'BETWEEN')
      ->countQuery()->execute()->fetchField();
  }

  /**
   * Featured pilot: each listing with a featured period, with its enquiries
   * during the period so far and in the same number of days just before.
   *
   * @return array
   *   Rows: title, url, start, end, days, during, before, active.
   */
  public function featured(\DateTimeZone $tz): array {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('type', 'luxury_listings')
      ->exists('field_featured.value')
      ->sort('field_featured.value', 'DESC')
      ->execute();
    $today = new \DateTimeImmutable('today', $tz);
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $item = $node->get('field_featured')->first();
      $start = new \DateTimeImmutable($item->value, $tz);
      $end = new \DateTimeImmutable($item->end_value ?: $item->value, $tz);
      if ($start > $today) {
        $rows[] = ['node' => $node, 'start' => $start, 'end' => $end, 'days' => 0, 'during' => NULL, 'before' => NULL, 'active' => FALSE];
        continue;
      }
      // Days counted so far: start .. min(end, today), inclusive.
      $last = $end < $today ? $end : $today;
      $days = (int) $start->diff($last)->days + 1;
      $during = $this->listingEnquiries((int) $node->id(), $start->getTimestamp(), $last->modify('+1 day')->getTimestamp());
      $before = $this->listingEnquiries((int) $node->id(), $start->modify("-$days days")->getTimestamp(), $start->getTimestamp());
      $rows[] = ['node' => $node, 'start' => $start, 'end' => $end, 'days' => $days, 'during' => $during, 'before' => $before, 'active' => $end >= $today];
    }
    return $rows;
  }

}
