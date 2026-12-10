<?php

namespace Drupal\hg_leads\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hg_leads\LeadsReport;
use Drupal\hg_leads\LeadStatus;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leads report (/admin/reports/leads) and its CSV export.
 *
 * Counts the enquiries from the lead forms by channel, source / campaign,
 * week, form and landing page for a date range, and works out the cost per
 * lead from the ad spend typed into the filter. "Qualified" is not known
 * here: it comes from the sales lead sheet (match rows by reference HG-…).
 */
class LeadsReportController extends ControllerBase {

  public function __construct(protected LeadsReport $report) {}

  public static function create(ContainerInterface $container) {
    return new static(new LeadsReport($container->get('database')));
  }

  /**
   * Date range and ad spend from the query string.
   */
  protected function filters(Request $request): array {
    $tz = new \DateTimeZone(date_default_timezone_get());
    $date = static function ($value, string $fallback) use ($tz): \DateTimeImmutable {
      $d = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz) : FALSE;
      // Reject impossible dates such as 2026-13-45 (PHP would roll them over).
      return $d && $d->format('Y-m-d') === $value ? $d : new \DateTimeImmutable($fallback, $tz);
    };
    $to = $date($request->query->get('to'), 'today');
    $from = $date($request->query->get('from'), '-29 days midnight');
    if ($from > $to) {
      [$from, $to] = [$to, $from];
    }
    $spend = static fn($v) => is_numeric($v) && $v > 0 ? (float) $v : 0.0;
    return [
      'from' => $from,
      'to' => $to,
      'spend_search' => $spend($request->query->get('spend_search')),
      'spend_social' => $spend($request->query->get('spend_social')),
    ];
  }

  /**
   * The report page.
   */
  public function page(Request $request): array {
    $f = $this->filters($request);
    $rows = $this->report->load($f['from']->getTimestamp(), $f['to']->modify('+1 day')->getTimestamp());
    $buyer = array_filter($rows, static fn($r) => $r['type'] === 'Buyer lead');
    $listings = count($rows) - count($buyer);
    $webforms = $this->entityTypeManager()->getStorage('webform')->loadMultiple(array_keys(hg_leads_webform_events()));
    $form_label = static fn(string $id) => isset($webforms[$id]) ? $webforms[$id]->label() : $id;
    $pct = static fn(int $n, int $total) => $total ? round(100 * $n / $total) . '%' : '–';
    $money = static fn(float $v) => '₹' . number_format($v);

    $build['#attached']['library'][] = 'hg_leads/report';

    // Filter form (GET, so a report can be bookmarked or shared).
    $build['filters'] = [
      '#type' => 'inline_template',
      '#template' => '<form method="get" class="hg-report__filters">
        <div><label for="hg-from">From</label><input id="hg-from" type="date" name="from" value="{{ from }}"></div>
        <div><label for="hg-to">To</label><input id="hg-to" type="date" name="to" value="{{ to }}"></div>
        <div><label for="hg-ss">Google Ads spend (₹)</label><input id="hg-ss" type="number" min="0" step="1" name="spend_search" value="{{ ss }}" placeholder="optional"></div>
        <div><label for="hg-sm">Meta ads spend (₹)</label><input id="hg-sm" type="number" min="0" step="1" name="spend_social" value="{{ sm }}" placeholder="optional"></div>
        <div class="hg-report__actions"><button type="submit" class="button button--primary">Show</button>
        <a class="button" href="{{ csv }}">Download CSV</a></div>
      </form>
      <p class="hg-report__ranges">Quick ranges: {% for r in ranges %}<a href="{{ r.url }}">{{ r.label }}</a>{{ loop.last ? "" : " · " }}{% endfor %}</p>',
      '#context' => [
        'from' => $f['from']->format('Y-m-d'),
        'to' => $f['to']->format('Y-m-d'),
        'ss' => $f['spend_search'] ?: '',
        'sm' => $f['spend_social'] ?: '',
        'csv' => Url::fromRoute('hg_leads.report_csv', [], ['query' => ['from' => $f['from']->format('Y-m-d'), 'to' => $f['to']->format('Y-m-d')]])->toString(),
        'ranges' => array_map(static fn($label, $days) => [
          'label' => $label,
          'url' => Url::fromRoute('hg_leads.report', [], ['query' => ['from' => (new \DateTimeImmutable("-$days days"))->format('Y-m-d'), 'to' => (new \DateTimeImmutable('today'))->format('Y-m-d')]])->toString(),
        ], ['Last 30 days', 'Last 90 days (quarter review)', 'Last 12 months'], [29, 89, 364]),
      ],
    ];

    $loan = count(array_filter($buyer, static fn($r) => in_array('home_loan', $r['partner_help'], TRUE)));
    $legal = count(array_filter($buyer, static fn($r) => in_array('legal_check', $r['partner_help'], TRUE)));
    $vendor = count(array_filter($buyer, static fn($r) => $r['routed_to'] !== '' && $r['routed_to'] !== 'HQ only'));
    $not_recorded = count(array_filter($buyer, static fn($r) => $r['channel'] === 'Not recorded'));
    // Sales follow-up from the Leads page.
    $qualified = count(array_filter($buyer, static fn($r) => in_array($r['status'], LeadStatus::QUALIFIED, TRUE)));
    $visits = count(array_filter($buyer, static fn($r) => in_array($r['status'], LeadStatus::VISIT, TRUE)));
    $won = array_filter($rows, static fn($r) => $r['status'] === 'won');
    $revenue = array_sum(array_map(static fn($r) => (int) $r['value'], $won));
    $responses = array_values(array_map(static fn($r) => $r['contacted'] - $r['created'], array_filter($rows, static fn($r) => $r['contacted'])));
    sort($responses);
    $median = $responses ? $responses[intdiv(count($responses), 2)] : NULL;
    $build['summary'] = [
      '#theme' => 'item_list',
      '#attributes' => ['class' => ['hg-report__totals']],
      '#items' => [
        ['#markup' => '<strong>' . count($buyer) . '</strong> buyer leads'],
        ['#markup' => '<strong>' . $listings . '</strong> properties offered (list your property)'],
        ['#markup' => '<strong>' . $vendor . '</strong> sent to vendors'],
        ['#markup' => '<strong>' . $loan . '</strong> want a home loan, <strong>' . $legal . '</strong> a legal check'],
        ['#markup' => '<strong>' . $qualified . '</strong> qualified, <strong>' . $visits . '</strong> site visits, <strong>' . count($won) . '</strong> won'],
        ['#markup' => '<strong>' . ($revenue ? $money($revenue) : '₹0') . '</strong> deal value won'],
        ['#markup' => '<strong>' . ($median === NULL ? '–' : \Drupal::service('date.formatter')->formatInterval($median, 2)) . '</strong> median first response'],
      ],
      '#prefix' => '<h2>' . $this->t('@from to @to', ['@from' => $f['from']->format('j M Y'), '@to' => $f['to']->format('j M Y')]) . '</h2>',
    ];
    // Featured listings pilot (independent of the date filter above).
    $featured_rows = [];
    foreach ($this->report->featured($f['from']->getTimezone()) as $r) {
      $featured_rows[] = [
        ['data' => ['#type' => 'link', '#title' => trim(strip_tags($r['node']->label())), '#url' => $r['node']->toUrl()]],
        $r['start']->format('j M Y') . ' – ' . $r['end']->format('j M Y'),
        $r['days'] ? ($r['active'] ? $this->t('Running, day @d', ['@d' => $r['days']]) : $this->t('Ended (@d days)', ['@d' => $r['days']])) : $this->t('Not started'),
        $r['during'] ?? '–',
        $r['before'] ?? '–',
        $r['during'] === NULL ? '' : ($r['before'] ? sprintf('%+d%%', round(100 * ($r['during'] - $r['before']) / $r['before'])) : ($r['during'] ? $this->t('new enquiries') : '0')),
      ];
    }
    if ($featured_rows) {
      $build['featured'] = [
        '#type' => 'table',
        '#caption' => $this->t('Featured listings pilot'),
        '#header' => [$this->t('Listing'), $this->t('Featured period'), $this->t('Status'), $this->t('Enquiries while featured'), $this->t('Same number of days before'), $this->t('Change')],
        '#rows' => $featured_rows,
        '#suffix' => '<p class="hg-report__note">' . $this->t('Enquiries sent from the form on the listing\'s own page (not from landing or city pages). Compare with page views in GA4 for the same dates. A few enquiries either way is noise: judge the pilot on all featured listings together.') . '</p>',
      ];
    }

    if (!$rows) {
      $build['empty'] = ['#markup' => '<p>' . $this->t('No enquiries in this period.') . '</p>'];
      return $build;
    }

    // By channel, with cost per lead for the paid channels.
    $by = [];
    foreach ($buyer as $r) {
      $by[$r['channel']] = ($by[$r['channel']] ?? 0) + 1;
    }
    arsort($by);
    $spend = ['Paid search' => $f['spend_search'], 'Paid social' => $f['spend_social']];
    foreach ($spend as $channel => $amount) {
      if ($amount && !isset($by[$channel])) {
        $by[$channel] = 0;
      }
    }
    $channel_rows = [];
    foreach ($by as $channel => $n) {
      $amount = $spend[$channel] ?? 0;
      $in = array_filter($buyer, static fn($r) => $r['channel'] === $channel);
      $q = count(array_filter($in, static fn($r) => in_array($r['status'], LeadStatus::QUALIFIED, TRUE)));
      $v = count(array_filter($in, static fn($r) => in_array($r['status'], LeadStatus::VISIT, TRUE)));
      $w = array_filter($in, static fn($r) => $r['status'] === 'won');
      $value = array_sum(array_map(static fn($r) => (int) $r['value'], $w));
      $channel_rows[] = [
        $channel,
        $n,
        $pct($n, count($buyer)),
        $q,
        $v,
        count($w),
        $value ? $money($value) : '',
        $amount ? $money($amount) : '',
        $amount ? ($n ? $money($amount / $n) : 'no leads') : '',
        $amount ? ($q ? $money($amount / $q) : 'none qualified') : '',
      ];
    }
    $build['channels'] = [
      '#type' => 'table',
      '#caption' => $this->t('Buyer leads by channel'),
      '#header' => [$this->t('Channel'), $this->t('Leads'), $this->t('Share'), $this->t('Qualified'), $this->t('Visits'), $this->t('Won'), $this->t('Deal value'), $this->t('Ad spend'), $this->t('Cost per lead'), $this->t('Cost per qualified lead')],
      '#rows' => $channel_rows,
      '#suffix' => '<p class="hg-report__note">' . $this->t('Qualified, visits and won come from the <a href=":url">Leads page</a>, where the sales team updates each lead. Keep it up to date for these numbers to be right.', [':url' => Url::fromRoute('hg_leads.manage')->toString()]) . ($not_recorded ? ' ' . $this->t('"Not recorded": enquiries sent before source tracking was added, or from browsers that block scripts.') : '') . '</p>',
    ];

    // Lead quality by channel: how soon buyers plan to buy (optional
    // question on the enquiry form, required on the requirement form).
    $quality = [];
    foreach ($buyer as $r) {
      $quality[$r['channel']][$r['timeline'] ?: 'Not answered'] = ($quality[$r['channel']][$r['timeline'] ?: 'Not answered'] ?? 0) + 1;
    }
    $columns = array_merge(array_values(LeadsReport::TIMELINES), ['Not answered']);
    $quality_rows = [];
    foreach ($quality as $channel => $counts) {
      $total = array_sum($counts) - ($counts['Not answered'] ?? 0);
      $soon = ($counts['Immediately'] ?? 0) + ($counts['In 1–3 months'] ?? 0);
      $quality_rows[] = array_merge([$channel], array_map(static fn($c) => $counts[$c] ?? 0, $columns), [$pct($soon, $total)]);
    }
    usort($quality_rows, static fn($a, $b) => array_sum(array_slice($b, 1, 5)) <=> array_sum(array_slice($a, 1, 5)));
    $build['quality'] = [
      '#type' => 'table',
      '#caption' => $this->t('Buyer leads by channel and buying timeline'),
      '#header' => array_merge([$this->t('Channel')], $columns, [$this->t('Buying within 3 months')]),
      '#rows' => $quality_rows,
      '#suffix' => '<p class="hg-report__note">' . $this->t('A channel whose leads mostly plan to buy within 3 months brings better leads than one with the same number of "just exploring" leads. "Buying within 3 months" counts only leads who answered.') . '</p>',
    ];

    // By source / medium and campaign.
    $by = [];
    foreach ($buyer as $r) {
      $key = ($r['source'] ?: '(not recorded)') . "\t" . $r['campaign'];
      $by[$key] = ($by[$key] ?? 0) + 1;
    }
    arsort($by);
    $build['sources'] = [
      '#type' => 'table',
      '#caption' => $this->t('Buyer leads by source and campaign'),
      '#header' => [$this->t('Source / medium'), $this->t('Campaign'), $this->t('Leads')],
      '#rows' => array_map(static fn($k, $n) => array_merge(explode("\t", $k), [$n]), array_keys(array_slice($by, 0, 30, TRUE)), array_slice($by, 0, 30, TRUE)),
    ];

    // By month, for the quarter review (only when the range spans months).
    $months = [];
    foreach ($rows as $r) {
      $m = (new \DateTimeImmutable('@' . $r['created']))->setTimezone($f['from']->getTimezone())->format('Y-m');
      $months[$m] ??= ['buyer' => 0, 'paid' => 0, 'soon' => 0, 'answered' => 0, 'listings' => 0, 'loan' => 0];
      if ($r['type'] !== 'Buyer lead') {
        $months[$m]['listings']++;
        continue;
      }
      $months[$m]['buyer']++;
      $months[$m]['paid'] += in_array($r['channel'], ['Paid search', 'Paid social', 'Other paid'], TRUE) ? 1 : 0;
      if ($r['timeline'] !== '') {
        $months[$m]['answered']++;
        $months[$m]['soon'] += in_array($r['timeline'], ['Immediately', 'In 1–3 months'], TRUE) ? 1 : 0;
      }
      $months[$m]['loan'] += in_array('home_loan', $r['partner_help'], TRUE) ? 1 : 0;
    }
    if (count($months) > 1) {
      ksort($months);
      $build['months'] = [
        '#type' => 'table',
        '#caption' => $this->t('By month'),
        '#header' => [$this->t('Month'), $this->t('Buyer leads'), $this->t('of which paid'), $this->t('Buying within 3 months'), $this->t('Properties offered'), $this->t('Want a home loan')],
        '#rows' => array_map(static fn($m, $c) => [
          (new \DateTimeImmutable($m . '-01'))->format('F Y'), $c['buyer'], $c['paid'],
          $c['answered'] ? round(100 * $c['soon'] / $c['answered']) . '%' : '–', $c['listings'], $c['loan'],
        ], array_keys($months), $months),
      ];
    }

    // By week (Monday to Sunday).
    $weeks = [];
    foreach ($rows as $r) {
      $monday = (new \DateTimeImmutable('@' . $r['created']))->setTimezone($f['from']->getTimezone())->modify('monday this week')->format('Y-m-d');
      $weeks[$monday][$r['type']] = ($weeks[$monday][$r['type']] ?? 0) + 1;
      if ($r['type'] === 'Buyer lead' && in_array($r['channel'], ['Paid search', 'Paid social', 'Other paid'], TRUE)) {
        $weeks[$monday]['paid'] = ($weeks[$monday]['paid'] ?? 0) + 1;
      }
    }
    ksort($weeks);
    $build['weeks'] = [
      '#type' => 'table',
      '#caption' => $this->t('By week'),
      '#header' => [$this->t('Week starting'), $this->t('Buyer leads'), $this->t('of which paid'), $this->t('Properties offered')],
      '#rows' => array_map(static fn($w, $c) => [(new \DateTimeImmutable($w))->format('D j M Y'), $c['Buyer lead'] ?? 0, $c['paid'] ?? 0, $c['Listing (supply)'] ?? 0], array_keys($weeks), $weeks),
    ];

    // By form and by landing page.
    $by = [];
    foreach ($rows as $r) {
      $by[$r['webform']] = ($by[$r['webform']] ?? 0) + 1;
    }
    arsort($by);
    $build['forms'] = [
      '#type' => 'table',
      '#caption' => $this->t('By form'),
      '#header' => [$this->t('Form'), $this->t('Submissions')],
      '#rows' => array_map(static fn($id, $n) => [$form_label($id), $n], array_keys($by), $by),
    ];
    $by = [];
    foreach ($buyer as $r) {
      $by[$r['landing'] ?: '(not recorded)'] = ($by[$r['landing'] ?: '(not recorded)'] ?? 0) + 1;
    }
    arsort($by);
    $build['landing'] = [
      '#type' => 'table',
      '#caption' => $this->t('Buyer leads by first page visited (landing page)'),
      '#header' => [$this->t('Landing page'), $this->t('Leads')],
      '#rows' => array_map(static fn($p, $n) => [$p, $n], array_keys(array_slice($by, 0, 15, TRUE)), array_slice($by, 0, 15, TRUE)),
    ];
    return $build;
  }

  /**
   * CSV of every lead in the range, one row per submission.
   */
  public function csv(Request $request): Response {
    $f = $this->filters($request);
    $rows = $this->report->load($f['from']->getTimestamp(), $f['to']->modify('+1 day')->getTimestamp());
    $labels = [];
    foreach ($this->entityTypeManager()->getStorage('webform')->loadMultiple(array_keys(hg_leads_webform_events())) as $id => $w) {
      $labels[$id] = $w->label();
    }
    $out = fopen('php://temp', 'r+');
    // UTF-8 BOM so Excel shows ₹ and Hindi names correctly.
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Reference', 'Date', 'Time', 'Type', 'Form', 'Channel', 'Source / medium', 'Campaign', 'Keyword', 'Landing page', 'Property', 'Sent to vendor', 'Buying timeline', 'Home loan', 'Legal check', 'Name', 'Mobile', 'Status', 'First response (minutes)', 'Deal value', 'Lost reason', 'Assigned to', 'Notes',
      // Added December 2026, at the end so existing spreadsheets keep working.
      'Via Richa chat', 'Site visit requested', 'Message']);
    $tz = $f['from']->getTimezone();
    foreach ($rows as $r) {
      $at = (new \DateTimeImmutable('@' . $r['created']))->setTimezone($tz);
      $line = [
        'HG-' . $r['sid'], $at->format('Y-m-d'), $at->format('H:i'), $r['type'], $labels[$r['webform']] ?? $r['webform'],
        $r['channel'], $r['source'], $r['campaign'], implode(', ', $r['data']['utm_term'] ?? []), $r['landing'],
        $r['property'], $r['routed_to'], $r['timeline'],
        in_array('home_loan', $r['partner_help'], TRUE) ? 'yes' : '',
        in_array('legal_check', $r['partner_help'], TRUE) ? 'yes' : '',
        $r['name'], $r['mobile'],
        LeadStatus::STATUSES[$r['status']] ?? $r['status'],
        $r['contacted'] ? (string) round(($r['contacted'] - $r['created']) / 60) : '',
        $r['value'] === NULL ? '' : (string) $r['value'],
        $r['lost_reason'] !== '' ? (LeadStatus::LOST_REASONS[$r['lost_reason']] ?? $r['lost_reason']) : '',
        $r['owner'], $r['notes'],
        !empty($r['via_richa']) ? 'yes' : '', $r['visit'] ?? '', $r['message'] ?? '',
      ];
      // Values typed by visitors must not run as spreadsheet formulas.
      $line = array_map(static fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $line);
      fputcsv($out, $line);
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    $name = 'leads-' . $f['from']->format('Y-m-d') . '-to-' . $f['to']->format('Y-m-d') . '.csv';
    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="' . $name . '"',
      'Cache-Control' => 'private, no-store',
    ]);
  }

}
