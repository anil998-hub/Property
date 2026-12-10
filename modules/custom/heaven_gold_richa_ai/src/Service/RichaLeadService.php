<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\webform\Entity\WebformSubmission;
use Psr\Log\LoggerInterface;

/**
 * Enquiries and site-visit requests from the Richa chat.
 *
 * Two steps, so that nothing is sent without the visitor:
 * 1. prepare(): the AI (tool prepare_enquiry) describes the request:
 *    property, visit date and time of day, timeline, a short note. It is
 *    validated and kept as a draft for 30 minutes; the chat window then
 *    shows a form for name and mobile number.
 * 2. submit(): the visitor fills that form and presses Send. Name and
 *    mobile go straight to this server, never to the AI provider.
 *
 * The lead is saved as a submission of the existing listing enquiry form
 * (property_contact_form), so vendor routing, the office email, the Leads
 * page (/admin/leads) and its status tracking work as for any enquiry. A
 * site visit is a request: it stays "New" (pending confirmation) until the
 * team calls and sets "Visit booked".
 */
class RichaLeadService {

  const WEBFORM = 'property_contact_form';

  /**
   * Indian mobile number (same rule as the enquiry forms).
   */
  const MOBILE_PATTERN = '/^(\+?91[\s\-]?|0)?[6-9][0-9]{4}[\s\-]?[0-9]{5}$/';

  const TIMES = ['morning' => 'Morning (9am–12pm)', 'afternoon' => 'Afternoon (12–4pm)', 'evening' => 'Evening (4–7pm)'];
  const TIMELINES = ['now' => 'Ready to buy now', '1_3m' => 'In 1–3 months', '3_6m' => 'In 3–6 months', 'exploring' => 'Just exploring'];

  /**
   * Attribution fields copied from the visitor's browser (hg_leads).
   */
  const ATTRIBUTION = ['lead_source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'landing_page', 'referrer'];

  public function __construct(
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected KeyValueExpirableFactoryInterface $keyValue,
    protected PropertySearchService $search,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Validates a request from the AI and keeps it as a draft.
   *
   * @return array
   *   Either 'error' (a message for the AI), or 'draft' (id) and 'summary'
   *   (lines for the chat window and the AI).
   */
  public function prepare(int $conversation_id, array $a): array {
    $kind = ($a['kind'] ?? '') === 'site_visit' ? 'site_visit' : 'enquiry';
    $draft = ['kind' => $kind, 'conversation' => $conversation_id];

    $pid = (int) ($a['property_id'] ?? 0);
    if ($pid > 0) {
      $listing = $this->search->getDetails($pid);
      if (!$listing) {
        return ['error' => 'Listing id ' . $pid . ' does not exist or is not available. Call search_properties with the project name to get the right id, then call prepare_enquiry again. If the project is not found, ask the visitor which listing they mean.'];
      }
      $draft['property_id'] = $pid;
      $draft['property_title'] = $listing['title'];
      $draft['property_url'] = $listing['url'];
    }
    elseif ($kind === 'site_visit') {
      return ['error' => 'A site visit needs a property. Ask which listing the visitor wants to visit.'];
    }

    if ($kind === 'site_visit') {
      $date = (string) ($a['preferred_date'] ?? '');
      $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(date_default_timezone_get()));
      $today = new \DateTimeImmutable('today');
      if (!$d || $d->format('Y-m-d') !== $date) {
        return ['error' => 'Ask the visitor for the preferred visit date.'];
      }
      if ($d < $today || $d > $today->modify('+60 days')) {
        return ['error' => 'The visit date must be between today and 60 days from today (' . $today->format('j M Y') . ' – ' . $today->modify('+60 days')->format('j M Y') . '). Ask for another date.'];
      }
      $draft['date'] = $d->format('Y-m-d');
      $time = (string) ($a['preferred_time'] ?? '');
      $draft['time'] = isset(self::TIMES[$time]) ? $time : '';
    }
    if (isset(self::TIMELINES[$a['timeline'] ?? ''])) {
      $draft['timeline'] = $a['timeline'];
    }
    // The note goes to the office: keep it short and without contact details.
    $draft['note'] = mb_substr(ConversationStore::mask(trim((string) ($a['note'] ?? ''))), 0, 400);

    $id = bin2hex(random_bytes(8));
    $this->drafts()->setWithExpire($conversation_id . ':' . $id, $draft, 1800);
    return ['draft' => $id, 'kind' => $kind, 'summary' => $this->summary($draft)];
  }

  /**
   * Saves a draft as an enquiry, with the name and mobile from the form.
   *
   * @return array
   *   status: saved, duplicate or error; message: text for the visitor;
   *   sid: the submission (saved).
   */
  public function submit(array $conversation, string $draft_id, string $name, string $mobile, array $attribution, string $page, string $ip): array {
    if (!preg_match('/^[0-9a-f]{16}$/', $draft_id) || !($draft = $this->drafts()->get($conversation['id'] . ':' . $draft_id))) {
      return ['status' => 'error', 'message' => 'This form has expired. Please ask Richa again.'];
    }
    $name = trim(preg_replace('/\s+/u', ' ', strip_tags($name)));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/^[\p{L}\p{M} .\'-]+$/u', $name)) {
      return ['status' => 'error', 'field' => 'name', 'message' => 'Please enter your name.'];
    }
    $mobile = trim($mobile);
    if (!preg_match(self::MOBILE_PATTERN, $mobile)) {
      return ['status' => 'error', 'field' => 'mobile', 'message' => 'Please enter a valid 10-digit Indian mobile number, e.g. 98765 43210.'];
    }

    $visit_line = $draft['kind'] === 'site_visit'
      ? 'SITE VISIT REQUEST (pending confirmation): ' . date('D j M Y', strtotime($draft['date'])) . ($draft['time'] ? ', ' . self::TIMES[$draft['time']] : '') . '.'
      : '';
    // Same mobile, same property and (for a visit) same date and time in the
    // last 24 hours: already received. A changed visit date is a new lead.
    if ($sid = $this->recentDuplicate($mobile, $draft['property_id'] ?? NULL, $visit_line)) {
      $this->drafts()->delete($conversation['id'] . ':' . $draft_id);
      return ['status' => 'duplicate', 'sid' => $sid, 'message' => 'We already have your request from today. Our team will call you; you don\'t need to send it again.'];
    }

    $lines = ['Sent from the Richa AI chat.'];
    if ($visit_line !== '') {
      $lines[] = $visit_line;
    }
    if ($draft['note'] !== '') {
      $lines[] = 'Requirement: ' . $draft['note'];
    }
    $data = [
      'full_name' => $name,
      'mobile_number' => $mobile,
      'message' => implode("\n", $lines),
      'timeline' => $draft['timeline'] ?? '',
      'property_id' => $draft['property_id'] ?? '',
      'property_title' => $draft['property_title'] ?? '',
      'page_url' => mb_substr($page, 0, 255),
    ];
    foreach (self::ATTRIBUTION as $key) {
      if (isset($attribution[$key]) && is_string($attribution[$key])) {
        $data[$key] = mb_substr(strip_tags($attribution[$key]), 0, 255);
      }
    }

    $values = [
      'webform_id' => self::WEBFORM,
      'data' => $data,
      'remote_addr' => $ip,
      'uri' => mb_substr($page ?: '/', 0, 2000),
      'in_draft' => FALSE,
    ];
    if (!empty($draft['property_id'])) {
      $values['entity_type'] = 'node';
      $values['entity_id'] = (string) $draft['property_id'];
    }
    // The chat window sends the GA4 lead event itself (hg_leads would queue
    // it for the next page load, which may never come).
    $skip_ga = &drupal_static('hg_leads_skip_ga_event');
    $skip_ga = TRUE;
    try {
      $submission = WebformSubmission::create($values);
      $submission->save();
    }
    catch (\Throwable $e) {
      $this->logger->error('Richa lead not saved: @class.', ['@class' => get_class($e)]);
      return ['status' => 'error', 'message' => 'Sorry, your request could not be sent. Please call or WhatsApp our team.'];
    }
    $this->drafts()->delete($conversation['id'] . ':' . $draft_id);
    $this->database->update('richa_conversation')->fields(['lead_sid' => $submission->id()])->condition('id', $conversation['id'])->execute();

    $first = explode(' ', $name)[0];
    $message = $draft['kind'] === 'site_visit'
      ? sprintf('Thank you, %s! Your site visit request for %s on %s%s has been sent. It is pending confirmation: our team will call you to confirm the visit.', $first, $draft['property_title'], date('D j M', strtotime($draft['date'])), $draft['time'] ? ' (' . strtolower(strtok(self::TIMES[$draft['time']], ' ')) . ')' : '')
      : sprintf('Thank you, %s! Your enquiry%s has been sent. Our team will call you soon.', $first, !empty($draft['property_title']) ? ' about ' . $draft['property_title'] : '');
    return ['status' => 'saved', 'sid' => (int) $submission->id(), 'kind' => $draft['kind'], 'message' => $message];
  }

  /**
   * A recent enquiry from the same mobile about the same property, if any.
   */
  protected function recentDuplicate(string $mobile, ?int $property_id, string $visit_line = ''): ?int {
    $digits = substr(preg_replace('/\D/', '', $mobile), -10);
    $q = $this->database->select('webform_submission', 's');
    $q->join('webform_submission_data', 'm', "m.sid = s.sid AND m.name = 'mobile_number'");
    $q->leftJoin('webform_submission_data', 'p', "p.sid = s.sid AND p.name = 'property_id'");
    $q->leftJoin('webform_submission_data', 'x', "x.sid = s.sid AND x.name = 'message'");
    $q->fields('s', ['sid'])->fields('m', ['value'])->addField('p', 'value', 'pid');
    $q->addField('x', 'value', 'message');
    $rows = $q->condition('s.webform_id', self::WEBFORM)
      ->condition('s.created', $this->time->getRequestTime() - 86400, '>')
      ->execute()->fetchAll();
    foreach ($rows as $r) {
      $same_visit = $visit_line === '' ? !str_contains((string) $r->message, 'SITE VISIT REQUEST') : str_contains((string) $r->message, $visit_line);
      if (substr(preg_replace('/\D/', '', (string) $r->value), -10) === $digits && (int) $r->pid === (int) $property_id && $same_visit) {
        return (int) $r->sid;
      }
    }
    return NULL;
  }

  /**
   * Summary lines of a draft (shown above the form).
   */
  protected function summary(array $d): array {
    $lines = [$d['kind'] === 'site_visit' ? 'Site visit request' : 'Enquiry'];
    if (!empty($d['property_title'])) {
      $lines[] = 'Property: ' . $d['property_title'];
    }
    if ($d['kind'] === 'site_visit') {
      $lines[] = 'Preferred: ' . date('D j M Y', strtotime($d['date'])) . (!empty($d['time']) ? ', ' . self::TIMES[$d['time']] : '');
    }
    if (!empty($d['timeline'])) {
      $lines[] = 'Timeline: ' . self::TIMELINES[$d['timeline']];
    }
    if ($d['note'] !== '') {
      $lines[] = 'Note: ' . $d['note'];
    }
    return $lines;
  }

  /**
   * Drafts expire after 30 minutes.
   */
  protected function drafts() {
    return $this->keyValue->get('heaven_gold_richa_ai.lead_drafts');
  }

}
