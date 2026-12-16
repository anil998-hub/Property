<?php

namespace Drupal\hg_leads;

use Drupal\Core\Database\Connection;

/**
 * Weekly email to the office: leads, follow-up and Richa chats of last week.
 *
 * Sent by cron on Monday morning (hg_leads_cron) for the previous Monday to
 * Sunday, to the addresses in hg_leads.settings:weekly_summary.recipients.
 * Plain text, so it reads the same in every mail app and on the phone.
 * Buyers' mobile numbers are left out (the Leads page has them).
 */
class WeeklySummary {

  /**
   * Live site address for links when the email is built outside a browser
   * request (drush) or on the live site.
   */
  const SITE = 'https://realestate.heavengoldinfotech.com';

  public function __construct(protected Connection $database) {}

  /**
   * The site timezone.
   */
  public static function timezone(): \DateTimeZone {
    return new \DateTimeZone(date_default_timezone_get());
  }

  /**
   * Monday 00:00 of the week before $now, and Monday 00:00 of $now's week.
   *
   * @return \DateTimeImmutable[]
   *   [from, to): to is exclusive.
   */
  public static function lastWeek(?\DateTimeImmutable $now = NULL): array {
    $now = ($now ?? new \DateTimeImmutable('now'))->setTimezone(self::timezone());
    $to = $now->modify('monday this week')->setTime(0, 0);
    return [$to->modify('-7 days'), $to];
  }

  /**
   * Base address for links in the email (no trailing slash).
   */
  public static function siteUrl(): string {
    $request = \Drupal::request();
    if (in_array($request->getHost(), ['localhost', '127.0.0.1'], TRUE)) {
      return rtrim($request->getSchemeAndHttpHost() . base_path(), '/');
    }
    return self::SITE;
  }

  /**
   * The email for the week [$from, $to).
   *
   * @return array
   *   'subject' and 'body' (plain text).
   */
  public function build(\DateTimeImmutable $from, \DateTimeImmutable $to): array {
    $tz = $from->getTimezone();
    $site = self::siteUrl();
    $report = new LeadsReport($this->database);
    $rows = $report->load($from->getTimestamp(), $to->getTimestamp());
    $before = $report->load($from->modify('-7 days')->getTimestamp(), $from->getTimestamp());
    $is_buyer = static fn($r) => $r['type'] === 'Buyer lead';
    $buyer = array_filter($rows, $is_buyer);
    $buyer_before = count(array_filter($before, $is_buyer));
    $offered = count($rows) - count($buyer);
    $date = static fn(int $ts, string $format = 'j M') => (new \DateTimeImmutable('@' . $ts))->setTimezone($tz)->format($format);
    $project = static fn(string $title) => trim(explode('|', $title)[0]);
    $counts = static function (array $values): string {
      $values = array_filter($values, static fn($v) => $v !== '');
      if (!$values) {
        return '-';
      }
      $c = array_count_values($values);
      arsort($c);
      return implode(', ', array_map(static fn($k, $n) => "$k $n", array_keys($c), $c));
    };
    $webforms = \Drupal::entityTypeManager()->getStorage('webform')->loadMultiple(array_keys(hg_leads_webform_events()));
    $form_label = static fn(string $id) => isset($webforms[$id]) ? $webforms[$id]->label() : $id;

    $last_day = $to->modify('-1 day');
    $range = $from->format('D j M') . ' to ' . $last_day->format('D j M Y');
    $lines = [];
    $lines[] = 'Heaven Gold Real Estate: week of ' . $range;
    $lines[] = '';

    // Leads.
    $richa = array_filter($buyer, static fn($r) => $r['via_richa']);
    $visits = array_filter($rows, static fn($r) => $r['visit'] !== '');
    $lines[] = 'LEADS';
    $lines[] = '- Buyer leads: ' . count($buyer) . ' (week before: ' . $buyer_before . ')';
    $lines[] = '- Properties offered (List your property): ' . $offered;
    $lines[] = '- From the Richa chat: ' . count($richa) . (count($visits) ? ', site visits requested: ' . count($visits) : '');
    if ($buyer) {
      $lines[] = '- By channel: ' . $counts(array_column($buyer, 'channel'));
      $lines[] = '- By form: ' . $counts(array_map(static fn($r) => $form_label($r['webform']), $buyer));
      $lines[] = '- Most enquired: ' . $counts(array_map(static fn($r) => $project($r['property']), $buyer));
    }
    $lines[] = '';

    // Follow-up.
    $lines[] = 'FOLLOW-UP';
    if ($rows) {
      $lines[] = '- Status of this week\'s leads: ' . $counts(array_map(static fn($r) => LeadStatus::STATUSES[$r['status']] ?? $r['status'], $rows));
      $responses = array_values(array_map(static fn($r) => $r['contacted'] - $r['created'], array_filter($rows, static fn($r) => $r['contacted'])));
      sort($responses);
      if ($responses) {
        $lines[] = '- Median first response: ' . \Drupal::service('date.formatter')->formatInterval(max(60, $responses[intdiv(count($responses), 2)]), 2);
      }
    }
    $won = $this->won($from, $to);
    if ($won['count']) {
      $lines[] = '- Marked won this week: ' . $won['count'] . ($won['value'] ? ' (deal value Rs ' . self::inr($won['value']) . ')' : '');
    }
    // Not contacted yet: the last 30 days, oldest first.
    $open = array_filter($report->load($to->modify('-30 days')->getTimestamp(), $to->getTimestamp()), static fn($r) => $r['status'] === 'new');
    if ($open) {
      $lines[] = '- Not contacted yet (last 30 days): ' . count($open) . ', oldest first:';
      foreach (array_slice($open, 0, 15) as $r) {
        $what = $r['property'] !== '' ? $project($r['property']) : ($r['requirement'] !== '' ? $r['requirement'] : $form_label($r['webform']));
        $lines[] = '    HG-' . $r['sid'] . '  ' . $date($r['created']) . '  ' . ($r['name'] !== '' ? $r['name'] : '(no name)') . ': ' . self::shorten($what, 60);
      }
      if (count($open) > 15) {
        $lines[] = '    and ' . (count($open) - 15) . ' more';
      }
    }
    elseif (!$rows) {
      $lines[] = '- No leads this week.';
    }
    else {
      $lines[] = '- Every lead of the last 30 days has been contacted.';
    }
    $lines[] = '  Leads page: ' . $site . '/admin/leads';
    $lines[] = '';

    if ($visits) {
      $lines[] = 'SITE VISITS REQUESTED (please confirm with the buyer)';
      foreach ($visits as $r) {
        $lines[] = '    HG-' . $r['sid'] . '  ' . ($r['name'] !== '' ? $r['name'] : '(no name)') . ': ' . $r['visit'] . ($r['property'] !== '' ? ', ' . $project($r['property']) : '');
      }
      $lines[] = '';
    }

    // Richa chat (only when the module is installed).
    if ($this->database->schema()->tableExists('richa_conversation')) {
      $chat = $this->chats($from, $to);
      $chat_before = $this->chats($from->modify('-7 days'), $from);
      $lines[] = 'RICHA CHAT';
      $lines[] = '- Chats: ' . $chat['chats'] . ' (week before: ' . $chat_before['chats'] . '), visitor messages: ' . $chat['messages'];
      if ($chat['chats']) {
        $lines[] = '- Became a lead: ' . $chat['leads'] . ' (' . round(100 * $chat['leads'] / $chat['chats']) . '%)';
        $lines[] = '- Language: ' . $counts($chat['languages']);
        $lines[] = '- Answers that failed: ' . $chat['failed'];
      }
      $lines[] = '  Read the chats: ' . $site . '/admin/reports/richa';
      $lines[] = '';
    }

    $lines[] = 'Full report: ' . $site . '/admin/reports/leads?from=' . $from->format('Y-m-d') . '&to=' . $last_day->format('Y-m-d');
    $lines[] = '';
    $lines[] = '--';
    $lines[] = 'Sent every Monday morning by the website. Change who gets it, or switch it off:';
    $lines[] = $site . '/admin/reports/leads/weekly-email';

    $subject = 'Weekly summary: ' . count($buyer) . ' ' . (count($buyer) === 1 ? 'lead' : 'leads')
      . (isset($chat) ? ', ' . $chat['chats'] . ' ' . ($chat['chats'] === 1 ? 'chat' : 'chats') : '')
      . ' (' . $from->format('j M') . ' to ' . $last_day->format('j M') . ')';
    return ['subject' => $subject, 'body' => implode("\n", $lines)];
  }

  /**
   * Sends the email for [$from, $to) to the configured recipients.
   *
   * @return bool
   *   TRUE if the mail system accepted it.
   */
  public function send(\DateTimeImmutable $from, \DateTimeImmutable $to): bool {
    $recipients = self::recipients();
    if (!$recipients) {
      return FALSE;
    }
    $email = $this->build($from, $to);
    $result = \Drupal::service('plugin.manager.mail')->mail('hg_leads', 'weekly_summary', implode(', ', $recipients), 'en', $email);
    $ok = !empty($result['result']);
    \Drupal::logger('hg_leads')->{$ok ? 'info' : 'error'}('Weekly summary for @range @state to @n recipient(s).', [
      '@range' => $from->format('j M') . '-' . $to->modify('-1 day')->format('j M Y'),
      '@state' => $ok ? 'sent' : 'NOT sent',
      '@n' => count($recipients),
    ]);
    return $ok;
  }

  /**
   * Valid recipient addresses from the settings.
   */
  public static function recipients(): array {
    $list = preg_split('/[\s,;]+/', (string) \Drupal::config('hg_leads.settings')->get('weekly_summary.recipients'), -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_unique(array_filter($list, static fn($m) => \Drupal::service('email.validator')->isValid($m))));
  }

  /**
   * Leads whose status was last set to "won" during [$from, $to).
   */
  protected function won(\DateTimeImmutable $from, \DateTimeImmutable $to): array {
    if (!$this->database->schema()->tableExists('hg_leads_status')) {
      return ['count' => 0, 'value' => 0];
    }
    $q = $this->database->select('hg_leads_status', 's')
      ->condition('s.status', 'won')
      ->condition('s.changed', [$from->getTimestamp(), $to->getTimestamp() - 1], 'BETWEEN');
    $q->addExpression('COUNT(*)', 'count');
    $q->addExpression('SUM(s.value)', 'value');
    $r = (array) $q->execute()->fetchAssoc();
    return ['count' => (int) ($r['count'] ?? 0), 'value' => (int) ($r['value'] ?? 0)];
  }

  /**
   * Richa chats started in [$from, $to) (same counts as Reports > Richa chats).
   */
  protected function chats(\DateTimeImmutable $from, \DateTimeImmutable $to): array {
    $range = [$from->getTimestamp(), $to->getTimestamp() - 1];
    $rows = $this->database->select('richa_conversation', 'c')
      ->fields('c', ['message_count', 'lead_sid', 'language'])
      ->condition('c.created', $range, 'BETWEEN')
      ->condition('c.message_count', 0, '>')
      ->execute()->fetchAll();
    $names = ['en' => 'English', 'hi' => 'Hindi', 'hinglish' => 'Hinglish'];
    $failed = $this->database->select('richa_message', 'm');
    $failed->join('richa_conversation', 'c', 'c.id = m.conversation_id');
    $failed = (int) $failed->condition('c.created', $range, 'BETWEEN')
      ->condition('m.role', 'assistant')
      ->condition('m.tool_data', '%"error"%', 'LIKE')
      ->countQuery()->execute()->fetchField();
    return [
      'chats' => count($rows),
      'messages' => array_sum(array_map(static fn($r) => (int) $r->message_count, $rows)),
      'leads' => count(array_filter($rows, static fn($r) => $r->lead_sid !== NULL)),
      'languages' => array_map(static fn($r) => $r->language === '' ? 'Not detected' : ($names[$r->language] ?? $r->language), $rows),
      'failed' => $failed,
    ];
  }

  /**
   * Indian number format: 45,00,000.
   */
  public static function inr(int $n): string {
    $s = (string) $n;
    if (strlen($s) <= 3) {
      return $s;
    }
    $last3 = substr($s, -3);
    $rest = substr($s, 0, -3);
    return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3;
  }

  /**
   * Cuts text to $max characters at a word boundary.
   */
  protected static function shorten(string $text, int $max): string {
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (mb_strlen($text) <= $max) {
      return $text;
    }
    return rtrim(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, $max), ' ') ?: $max), ' ,.;:') . '…';
  }

}
