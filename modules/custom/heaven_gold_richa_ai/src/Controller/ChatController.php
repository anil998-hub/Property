<?php

namespace Drupal\heaven_gold_richa_ai\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\State\StateInterface;
use Drupal\heaven_gold_richa_ai\Service\ChatService;
use Drupal\heaven_gold_richa_ai\Service\ConversationStore;
use Drupal\heaven_gold_richa_ai\Service\RichaLeadService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Chat API: POST /api/richa/chat/start and POST /api/richa/chat.
 *
 * Protection (anonymous visitors have no Drupal session, so no CSRF token):
 * - same-site only: JSON body, custom X-Richa-Client header (a cross-site
 *   page cannot send it without a CORS preflight, which is refused) and an
 *   Origin/Referer check;
 * - a conversation needs its secret token (ConversationStore);
 * - rate limits per IP and per conversation (flood), a daily cap on AI
 *   calls (cost guard), and a maximum message length.
 * Errors are short and never reveal internals.
 */
class ChatController extends ControllerBase {

  public function __construct(
    protected ChatService $chat,
    protected ConversationStore $store,
    protected FloodInterface $flood,
    protected StateInterface $state,
    protected RichaLeadService $leads,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('heaven_gold_richa_ai.chat'),
      $container->get('heaven_gold_richa_ai.conversation_store'),
      $container->get('flood'),
      $container->get('state'),
      $container->get('heaven_gold_richa_ai.leads'),
    );
  }

  /**
   * POST /api/richa/chat/start: the visitor accepted the notice.
   */
  public function start(Request $request): JsonResponse {
    if ($error = $this->checkRequest($request)) {
      return $error;
    }
    $data = json_decode($request->getContent(), TRUE) ?: [];
    if (($data['consent'] ?? NULL) !== TRUE) {
      return $this->error('consent_required', 'Please accept the notice to start the chat.', 400);
    }
    $ip = (string) $request->getClientIp();
    if (!$this->flood->isAllowed('richa_ai.start', 10, 3600, $ip)) {
      return $this->error('rate_limited', 'Too many new chats. Please try again later.', 429);
    }
    $this->flood->register('richa_ai.start', 3600, $ip);
    $page = is_string($data['page'] ?? NULL) ? $data['page'] : '';
    $conversation = $this->store->start($ip, $page);
    $welcome = (string) $this->config('heaven_gold_richa_ai.settings')->get('welcome_message');
    $this->store->addMessage($conversation['id'], 'assistant', $welcome);
    return new JsonResponse([
      'conversation' => $conversation['uuid'],
      'token' => $conversation['token'],
      'reply' => $welcome,
    ]);
  }

  /**
   * POST /api/richa/chat: one visitor message, one answer.
   */
  public function message(Request $request): JsonResponse {
    if ($error = $this->checkRequest($request)) {
      return $error;
    }
    $data = json_decode($request->getContent(), TRUE) ?: [];
    $conversation = $this->store->load((string) ($data['conversation'] ?? ''), (string) ($data['token'] ?? ''));
    if (!$conversation) {
      return $this->error('no_conversation', 'This chat has ended. Please start a new chat.', 404);
    }
    $message = trim((string) ($data['message'] ?? ''));
    if ($message === '') {
      return $this->error('empty', 'Please type a message.', 400);
    }
    if (mb_strlen($message) > 1000) {
      return $this->error('too_long', 'Please keep your message under 1000 characters.', 400);
    }

    $settings = $this->config('heaven_gold_richa_ai.settings')->get('chat') ?: [];
    $ip = (string) $request->getClientIp();
    $per_hour = (int) ($settings['per_ip_per_hour'] ?? 40);
    if (!$this->flood->isAllowed('richa_ai.message', $per_hour, 3600, $ip) || !$this->flood->isAllowed('richa_ai.burst', 6, 60, $ip)) {
      return $this->error('rate_limited', 'You are sending messages very fast. Please wait a moment.', 429);
    }
    if ((int) $conversation['message_count'] >= (int) ($settings['max_messages_per_chat'] ?? 40)) {
      return $this->error('chat_limit', 'This chat is long. Please call or WhatsApp our team, or start a new chat.', 429);
    }
    if (!$this->underDailyCap((int) ($settings['daily_cap'] ?? 1500))) {
      return $this->error('busy', 'Richa is resting for today. Please call or WhatsApp our team.', 503);
    }
    $this->flood->register('richa_ai.message', 3600, $ip);
    $this->flood->register('richa_ai.burst', 60, $ip);

    // The AI can take a while (tool rounds).
    @set_time_limit(120);
    $language = in_array($data['language'] ?? 'auto', ['auto', 'en', 'hi', 'hinglish'], TRUE) ? $data['language'] : 'auto';
    $page = is_string($data['page'] ?? NULL) ? mb_substr($data['page'], 0, 200) : (string) $conversation['page'];
    $history = $this->store->history((int) $conversation['id'], 12);

    $result = $this->chat->reply($history, $message, $language, $page, (int) $conversation['id']);

    $this->store->addMessage((int) $conversation['id'], 'user', $message);
    foreach ($result['tools'] ?? [] as $call) {
      $this->store->addMessage((int) $conversation['id'], 'tool', '', $call['name'], $call['arguments'] ?? []);
    }
    // The stored answer keeps the note of listing ids (for follow-ups); the
    // visitor gets the answer without it.
    $stored = $result['reply'] . (!empty($result['history_note']) ? "\n\n" . $result['history_note'] : '');
    $this->store->addMessage((int) $conversation['id'], 'assistant', $stored, NULL, empty($result['ok']) ? ['error' => $result['error'] ?? 'unknown'] : NULL);
    if ($language !== 'auto') {
      $this->store->setLanguage((int) $conversation['id'], $language);
    }

    return new JsonResponse([
      'reply' => $result['reply'],
      'cards' => $result['cards'] ?? [],
      // The enquiry form to show (prepare_enquiry): draft id and summary.
      'form' => $result['form'] ?? NULL,
      'ok' => !empty($result['ok']),
    ]);
  }

  /**
   * POST /api/richa/leads: the visitor pressed Send on the enquiry form.
   *
   * Name and mobile come from the form in the chat window, never through
   * the AI. Consent (the tick box) is required.
   */
  public function lead(Request $request): JsonResponse {
    if ($error = $this->checkRequest($request)) {
      return $error;
    }
    $data = json_decode($request->getContent(), TRUE) ?: [];
    $conversation = $this->store->load((string) ($data['conversation'] ?? ''), (string) ($data['token'] ?? ''));
    if (!$conversation) {
      return $this->error('no_conversation', 'This chat has ended. Please start a new chat.', 404);
    }
    if (($data['consent'] ?? NULL) !== TRUE) {
      return new JsonResponse(['status' => 'error', 'field' => 'consent', 'message' => 'Please tick the box so our team may contact you.'], 400);
    }
    $ip = (string) $request->getClientIp();
    // Up to 5 leads an hour per connection. Only sent leads count, so a
    // visitor correcting a typo is never blocked.
    if (!$this->flood->isAllowed('richa_ai.lead', 5, 3600, $ip)) {
      return $this->error('rate_limited', 'Too many requests. Please call or WhatsApp our team.', 429);
    }
    $attribution = is_array($data['attribution'] ?? NULL) ? $data['attribution'] : [];
    $page = is_string($data['page'] ?? NULL) ? $data['page'] : '';
    $result = $this->leads->submit($conversation, (string) ($data['draft'] ?? ''), (string) ($data['name'] ?? ''), (string) ($data['mobile'] ?? ''), $attribution, $page, $ip);

    if ($result['status'] === 'saved') {
      $this->flood->register('richa_ai.lead', 3600, $ip);
    }
    if ($result['status'] !== 'error') {
      $this->store->addMessage((int) $conversation['id'], 'tool', '', 'lead_' . $result['status'], ['sid' => $result['sid'] ?? NULL]);
      $this->store->addMessage((int) $conversation['id'], 'assistant', $result['message']);
    }
    return new JsonResponse($result, $result['status'] === 'error' ? 400 : 200);
  }
  /**
   * Same-site JSON request with the client header, Richa switched on.
   */
  protected function checkRequest(Request $request): ?JsonResponse {
    if ($request->headers->get('X-Richa-Client') !== '1' || !str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
      return $this->error('bad_request', 'Bad request.', 400);
    }
    $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer');
    if (!$origin || parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
      return $this->error('bad_origin', 'Bad request.', 403);
    }
    return NULL;
  }

  /**
   * Counts today's AI calls; FALSE when the daily cap is reached.
   */
  protected function underDailyCap(int $cap): bool {
    $today = date('Y-m-d');
    $count = $this->state->get('heaven_gold_richa_ai.daily');
    $count = ($count['date'] ?? '') === $today ? $count : ['date' => $today, 'count' => 0];
    if ($count['count'] >= $cap) {
      return FALSE;
    }
    $count['count']++;
    $this->state->set('heaven_gold_richa_ai.daily', $count);
    return TRUE;
  }

  /**
   * A JSON error.
   */
  protected function error(string $code, string $message, int $status): JsonResponse {
    return new JsonResponse(['error' => $code, 'message' => $message], $status);
  }

}
