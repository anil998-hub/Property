<?php

namespace Drupal\hg_leads;

use Drupal\Core\Database\Connection;

/**
 * Sales status of leads (table hg_leads_status).
 *
 * A lead with no row is "new". The first time a lead leaves "new", the time
 * is stored in "contacted" (first response time).
 */
class LeadStatus {

  const STATUSES = [
    'new' => 'New',
    'contacted' => 'Contacted',
    'qualified' => 'Qualified',
    'visit_booked' => 'Visit booked',
    'visited' => 'Visited',
    'negotiation' => 'Negotiation',
    'won' => 'Won',
    'lost' => 'Lost',
  ];

  /**
   * Statuses that count as a qualified lead (genuine buyer, fits a listing).
   */
  const QUALIFIED = ['qualified', 'visit_booked', 'visited', 'negotiation', 'won'];

  /**
   * Statuses that count as a site visit booked or done.
   */
  const VISIT = ['visit_booked', 'visited', 'negotiation', 'won'];

  const LOST_REASONS = [
    '' => '-',
    'not_reachable' => 'Not reachable',
    'not_genuine' => 'Not genuine / spam',
    'budget' => 'Budget does not fit',
    'location' => 'Location / property does not fit',
    'bought_elsewhere' => 'Bought elsewhere',
    'just_exploring' => 'Just exploring',
    'other' => 'Other',
  ];

  public function __construct(protected Connection $database) {}

  /**
   * Status rows for the given submission IDs, keyed by sid.
   */
  public function load(array $sids): array {
    $rows = [];
    // Before `drush updatedb` has created the table, every lead is "new".
    if (!$sids || !$this->database->schema()->tableExists('hg_leads_status')) {
      return $rows;
    }
    foreach (array_chunk(array_map('intval', $sids), 500) as $chunk) {
      $result = $this->database->select('hg_leads_status', 's')->fields('s')->condition('sid', $chunk, 'IN')->execute();
      foreach ($result as $r) {
        $rows[$r->sid] = (array) $r;
      }
    }
    return $rows;
  }

  /**
   * Saves a lead's follow-up. Sets "contacted" the first time it leaves new.
   */
  public function save(int $sid, array $values): void {
    $current = $this->load([$sid])[$sid] ?? NULL;
    $status = isset(self::STATUSES[$values['status'] ?? '']) ? $values['status'] : 'new';
    $contacted = $current['contacted'] ?? NULL;
    if ($status !== 'new' && !$contacted) {
      $contacted = \Drupal::time()->getRequestTime();
    }
    $value = preg_replace('/\D+/', '', (string) ($values['value'] ?? ''));
    $this->database->merge('hg_leads_status')
      ->key('sid', $sid)
      ->fields([
        'status' => $status,
        'contacted' => $contacted,
        'value' => $value === '' ? NULL : (int) $value,
        'lost_reason' => $status === 'lost' && isset(self::LOST_REASONS[$values['lost_reason'] ?? '']) ? $values['lost_reason'] : '',
        'owner' => mb_substr(trim((string) ($values['owner'] ?? '')), 0, 64),
        'notes' => trim((string) ($values['notes'] ?? '')) ?: NULL,
        'changed' => \Drupal::time()->getRequestTime(),
      ])
      ->execute();
  }

  /**
   * Removes the status of deleted submissions.
   */
  public function delete(array $sids): void {
    if ($sids) {
      $this->database->delete('hg_leads_status')->condition('sid', $sids, 'IN')->execute();
    }
  }

}
