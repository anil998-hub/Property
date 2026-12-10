<?php

namespace Drupal\heaven_gold_richa_ai\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Admin pages to read Richa's chats (/admin/reports/richa).
 *
 * Everything visitors typed is shown as plain text (escaped). Phone numbers
 * and emails were masked before storage. Chats are deleted automatically
 * after the retention period; a single chat can be deleted on request.
 */
class ConversationsController extends ControllerBase {

  const PER_PAGE = 50;

  public function __construct(
    protected Connection $database,
    protected DateFormatterInterface $dateFormatter,
    protected StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('database'),
      $container->get('date.formatter'),
      $container->get('state'),
    );
  }

  /**
   * The list of chats, with filters and totals.
   */
  public function list(Request $request): array {
    $period = in_array($request->query->get('period'), ['7', '30', 'all'], TRUE) ? $request->query->get('period') : '30';
    $leads_only = (bool) $request->query->get('leads');
    $search = trim(mb_substr((string) $request->query->get('q', ''), 0, 80));
    $since = $period === 'all' ? 0 : \Drupal::time()->getRequestTime() - (int) $period * 86400;

    $build = ['#attached' => ['library' => ['hg_leads/report', 'heaven_gold_richa_ai/admin']]];
    $build['totals'] = $this->totals($since);
    $build['filters'] = $this->filters($period, $leads_only, $search);

    $q = $this->database->select('richa_conversation', 'c')->extend('Drupal\Core\Database\Query\PagerSelectExtender')->limit(self::PER_PAGE);
    $q->fields('c', ['id', 'created', 'changed', 'page', 'language', 'message_count', 'lead_sid']);
    $q->condition('c.created', $since, '>=');
    // Chats where the visitor wrote something (not just opened the chat).
    $q->condition('c.message_count', 0, '>');
    if ($leads_only) {
      $q->isNotNull('c.lead_sid');
    }
    if ($search !== '') {
      $sub = $this->database->select('richa_message', 'm')->fields('m', ['conversation_id'])
        ->condition('m.role', 'user')
        ->condition('m.content', '%' . $this->database->escapeLike($search) . '%', 'LIKE');
      $q->condition('c.id', $sub, 'IN');
    }
    $rows = $q->orderBy('c.created', 'DESC')->execute()->fetchAllAssoc('id', \PDO::FETCH_ASSOC);

    // First visitor message and tools of each chat (two queries, not one per row).
    $first = $tools = [];
    if ($rows) {
      $ids = array_keys($rows);
      $res = $this->database->select('richa_message', 'm')->fields('m', ['conversation_id', 'role', 'content', 'tool_name'])
        ->condition('m.conversation_id', $ids, 'IN')
        ->condition('m.role', ['user', 'tool'], 'IN')
        ->orderBy('m.id')->execute();
      foreach ($res as $m) {
        if ($m->role === 'user' && !isset($first[$m->conversation_id])) {
          $first[$m->conversation_id] = $m->content;
        }
        if ($m->role === 'tool' && $m->tool_name) {
          $tools[$m->conversation_id][$m->tool_name] = TRUE;
        }
      }
    }

    $languages = ['en' => 'English', 'hi' => 'Hindi', 'hinglish' => 'Hinglish'];
    $table = [
      '#type' => 'table',
      '#header' => [$this->t('Started'), $this->t('First question'), $this->t('Messages'), $this->t('Page'), $this->t('Result')],
      '#empty' => $this->t('No chats in this period.'),
      '#attributes' => ['class' => ['richa-admin__list']],
    ];
    foreach ($rows as $id => $r) {
      $view = Url::fromRoute('heaven_gold_richa_ai.conversation', ['id' => $id]);
      $result = [];
      if ($r['lead_sid']) {
        $result[] = ['#type' => 'link', '#title' => $this->t('Lead HG-@sid', ['@sid' => $r['lead_sid']]), '#url' => Url::fromRoute('hg_leads.manage'), '#attributes' => ['class' => ['richa-admin__lead']]];
      }
      elseif (isset($tools[$id]['prepare_enquiry'])) {
        $result[] = ['#markup' => '<span class="richa-admin__muted">' . $this->t('Form shown, not sent') . '</span>'];
      }
      if (isset($tools[$id]['contact_sales'])) {
        $result[] = ['#markup' => ' <span class="richa-admin__muted">' . $this->t('Asked for contact') . '</span>'];
      }
      $table[$id] = [
        'started' => ['#markup' => $this->dateFormatter->format($r['created'], 'custom', 'j M Y, H:i') . ($r['language'] ? '<br><small>' . ($languages[$r['language']] ?? $r['language']) . '</small>' : '')],
        'first' => [
          '#type' => 'link',
          '#title' => mb_strimwidth((string) ($first[$id] ?? '(no message)'), 0, 110, '…'),
          '#url' => $view,
        ],
        'messages' => ['#plain_text' => (string) $r['message_count']],
        'page' => ['#plain_text' => $r['page'] ?: '-'],
        'result' => $result ?: ['#markup' => '-'],
      ];
    }
    $build['table'] = $table;
    $build['pager'] = ['#type' => 'pager'];
    $build['note'] = ['#markup' => '<p class="richa-admin__muted">' . $this->t('Phone numbers and emails typed in chats are stored as [phone] / [email]. Chats are deleted automatically after @d days.', ['@d' => (int) ($this->config('heaven_gold_richa_ai.settings')->get('chat.retention_days') ?: 90)]) . '</p>'];
    $build['#cache']['max-age'] = 0;
    return $build;
  }

  /**
   * One chat: messages, tools used, lead.
   */
  public function view(int $id): array {
    $c = $this->database->select('richa_conversation', 'c')->fields('c')->condition('id', $id)->execute()->fetchAssoc();
    if (!$c) {
      throw new NotFoundHttpException();
    }
    $languages = ['en' => 'English', 'hi' => 'Hindi', 'hinglish' => 'Hinglish'];
    $build = ['#attached' => ['library' => ['hg_leads/report', 'heaven_gold_richa_ai/admin']], '#cache' => ['max-age' => 0]];
    $facts = [
      $this->t('Started @d', ['@d' => $this->dateFormatter->format($c['created'], 'custom', 'j M Y, H:i')]),
      $this->t('Last message @d', ['@d' => $this->dateFormatter->format($c['changed'], 'custom', 'j M Y, H:i')]),
      $this->t('On page @p', ['@p' => $c['page'] ?: '-']),
      $this->t('@n visitor messages', ['@n' => $c['message_count']]),
    ];
    if ($c['language']) {
      $facts[] = $this->t('Language chosen: @l', ['@l' => $languages[$c['language']] ?? $c['language']]);
    }
    $build['facts'] = ['#theme' => 'item_list', '#items' => $facts, '#attributes' => ['class' => ['richa-admin__facts']]];
    if ($c['lead_sid']) {
      $build['lead'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['messages', 'messages--status']],
        'text' => ['#markup' => $this->t('This chat produced lead <strong>HG-@sid</strong>.', ['@sid' => $c['lead_sid']]) . ' '],
        'link' => ['#type' => 'link', '#title' => $this->t('Open the Leads page'), '#url' => Url::fromRoute('hg_leads.manage')],
        'sub' => ['#markup' => ' · '],
        'sublink' => ['#type' => 'link', '#title' => $this->t('the enquiry'), '#url' => Url::fromRoute('entity.webform_submission.canonical', ['webform' => 'property_contact_form', 'webform_submission' => $c['lead_sid']])],
      ];
    }

    $tool_labels = [
      'search_properties' => $this->t('Searched listings'),
      'get_property_details' => $this->t('Opened listing details'),
      'compare_properties' => $this->t('Compared listings'),
      'search_knowledge' => $this->t('Searched website text'),
      'contact_sales' => $this->t('Gave sales contacts'),
      'prepare_enquiry' => $this->t('Showed the enquiry form'),
      'lead_saved' => $this->t('Visitor sent the form → lead saved'),
      'lead_duplicate' => $this->t('Visitor sent the form → already received (not sent again)'),
    ];
    $log = ['#type' => 'container', '#attributes' => ['class' => ['richa-admin__log']]];
    $res = $this->database->select('richa_message', 'm')->fields('m')->condition('conversation_id', $id)->orderBy('id')->execute();
    foreach ($res as $i => $m) {
      $time = $this->dateFormatter->format($m->created, 'custom', 'H:i');
      if ($m->role === 'tool') {
        $args = json_decode((string) $m->tool_data, TRUE) ?: [];
        $args = array_filter($args, fn($v) => $v !== NULL && $v !== '' && $v !== []);
        $detail = $args ? ' ' . mb_strimwidth(json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 220, '…') : '';
        $log[$i] = ['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['class' => ['richa-admin__tool']], '#value' => $time . ' · ' . ($tool_labels[$m->tool_name] ?? $m->tool_name) . htmlspecialchars($detail)];
        continue;
      }
      $text = (string) $m->content;
      $shown = '';
      if (preg_match('/\n*\[Listings shown in this answer: ([^\]]*)\]\s*$/u', $text, $lm)) {
        $text = trim(substr($text, 0, -strlen($lm[0])));
        $shown = preg_replace('/id \d+ = /', '', $lm[1]);
      }
      $data = json_decode((string) $m->tool_data, TRUE) ?: [];
      $log[$i] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['richa-admin__msg', 'richa-admin__msg--' . $m->role, !empty($data['error']) ? 'richa-admin__msg--failed' : '']],
        'who' => ['#markup' => '<div class="richa-admin__who">' . ($m->role === 'user' ? $this->t('Visitor') : $this->t('Richa')) . ' · ' . $time . (!empty($data['error']) ? ' · ' . $this->t('AI failed (@e), fallback answer', ['@e' => $data['error']]) : '') . '</div>'],
        'text' => ['#type' => 'html_tag', '#tag' => 'div', '#attributes' => ['class' => ['richa-admin__text']], '#value' => nl2br(htmlspecialchars($text))],
        'shown' => $shown !== '' ? ['#markup' => '<div class="richa-admin__shown">' . $this->t('Listings shown: @l', ['@l' => $shown]) . '</div>'] : [],
      ];
    }
    $build['log'] = $log;
    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['richa-admin__actions']],
      'back' => ['#type' => 'link', '#title' => $this->t('Back to all chats'), '#url' => Url::fromRoute('heaven_gold_richa_ai.conversations'), '#attributes' => ['class' => ['button']]],
      'delete' => ['#type' => 'link', '#title' => $this->t('Delete this chat'), '#url' => Url::fromRoute('heaven_gold_richa_ai.conversation_delete', ['id' => $id]), '#attributes' => ['class' => ['button', 'button--danger']]],
    ];
    return $build;
  }

  /**
   * Title of a chat page.
   */
  public function title(int $id) {
    return $this->t('Chat #@id', ['@id' => $id]);
  }

  /**
   * Totals for the period.
   */
  protected function totals(int $since): array {
    $q = $this->database->select('richa_conversation', 'c');
    $q->condition('c.created', $since, '>=')->condition('c.message_count', 0, '>');
    $q->addExpression('COUNT(*)', 'chats');
    $q->addExpression('SUM(c.message_count)', 'messages');
    $q->addExpression('SUM(CASE WHEN c.lead_sid IS NOT NULL THEN 1 ELSE 0 END)', 'leads');
    $t = (array) $q->execute()->fetchAssoc();
    $failed = $this->database->select('richa_message', 'm');
    $failed->join('richa_conversation', 'c', 'c.id = m.conversation_id');
    $failed = (int) $failed->condition('c.created', $since, '>=')->condition('m.role', 'assistant')->condition('m.tool_data', '%"error"%', 'LIKE')->countQuery()->execute()->fetchField();
    $daily = $this->state->get('heaven_gold_richa_ai.daily');
    $today = ($daily['date'] ?? '') === date('Y-m-d') ? (int) $daily['count'] : 0;
    $cap = (int) ($this->config('heaven_gold_richa_ai.settings')->get('chat.daily_cap') ?: 1500);
    $chats = (int) ($t['chats'] ?? 0);
    $leads = (int) ($t['leads'] ?? 0);
    return [
      '#theme' => 'item_list',
      '#attributes' => ['class' => ['hg-report__totals']],
      '#items' => [
        ['#markup' => '<strong>' . $chats . '</strong> ' . $this->t('chats')],
        ['#markup' => '<strong>' . (int) ($t['messages'] ?? 0) . '</strong> ' . $this->t('visitor messages')],
        ['#markup' => '<strong>' . $leads . '</strong> ' . $this->t('leads from chat') . ($chats ? ' (' . round(100 * $leads / $chats) . '%)' : '')],
        ['#markup' => '<strong>' . $failed . '</strong> ' . $this->t('answers failed')],
        ['#markup' => '<strong>' . $today . ' / ' . $cap . '</strong> ' . $this->t('AI answers today')],
      ],
    ];
  }

  /**
   * Filter form (GET).
   */
  protected function filters(string $period, bool $leads_only, string $search): array {
    $options = ['7' => $this->t('Last 7 days'), '30' => $this->t('Last 30 days'), 'all' => $this->t('All')];
    // The dropdown is built in the template: markup in #markup would be
    // filtered (form fields are not allowed there).
    return [
      '#type' => 'inline_template',
      '#template' => '<form method="get" class="hg-report__filters"><div><label for="richa-period">{{ "Period"|t }}</label><select name="period" id="richa-period">{% for key, label in options %}<option value="{{ key }}"{{ key == period ? " selected" }}>{{ label }}</option>{% endfor %}</select></div><div><label for="richa-q">{{ "Visitor wrote"|t }}</label><input type="search" id="richa-q" name="q" value="{{ search }}" maxlength="80"></div><div><label><input type="checkbox" name="leads" value="1"{{ leads ? " checked" }}> {{ "Only chats with a lead"|t }}</label></div><div class="hg-report__actions"><button type="submit" class="button button--primary">{{ "Filter"|t }}</button></div></form>',
      '#context' => ['options' => $options, 'period' => $period, 'search' => $search, 'leads' => $leads_only],
    ];
  }

}
