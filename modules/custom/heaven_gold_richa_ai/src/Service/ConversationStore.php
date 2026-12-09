<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;

/**
 * Stores chat conversations (tables richa_conversation, richa_message).
 *
 * A conversation starts only after the visitor accepts the chat notice
 * (consent). The browser gets a random conversation ID and secret token;
 * only a hash of the token is stored, and every message must present both,
 * so nobody can read or continue someone else's chat. Phone numbers and
 * email addresses are masked before messages are stored. Conversations are
 * deleted after the retention period (cron).
 */
class ConversationStore {

  public function __construct(
    protected Connection $database,
    protected UuidInterface $uuid,
    protected TimeInterface $time,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Starts a conversation.
   *
   * @return array
   *   id (internal), uuid and token (give both to the browser, once).
   */
  public function start(string $ip, string $page): array {
    $uuid = $this->uuid->generate();
    $token = bin2hex(random_bytes(24));
    $now = $this->time->getRequestTime();
    $id = $this->database->insert('richa_conversation')->fields([
      'uuid' => $uuid,
      'token_hash' => hash('sha256', $token),
      'consent' => $now,
      'ip_hash' => $this->ipHash($ip),
      'page' => mb_substr($page, 0, 255),
      'language' => '',
      'message_count' => 0,
      'created' => $now,
      'changed' => $now,
    ])->execute();
    return ['id' => (int) $id, 'uuid' => $uuid, 'token' => $token];
  }

  /**
   * Loads a conversation if the token matches.
   *
   * @return array|null
   *   The conversation row, or NULL (unknown, wrong token or expired).
   */
  public function load(string $uuid, string $token): ?array {
    if (!preg_match('/^[0-9a-f-]{36}$/', $uuid) || !preg_match('/^[0-9a-f]{48}$/', $token)) {
      return NULL;
    }
    $row = $this->database->select('richa_conversation', 'c')->fields('c')->condition('uuid', $uuid)->execute()->fetchAssoc();
    if (!$row || !hash_equals($row['token_hash'], hash('sha256', $token))) {
      return NULL;
    }
    return $row;
  }

  /**
   * Adds a message (contact details masked).
   */
  public function addMessage(int $conversation_id, string $role, string $content, ?string $tool = NULL, ?array $data = NULL): void {
    $this->database->insert('richa_message')->fields([
      'conversation_id' => $conversation_id,
      'role' => $role,
      'content' => self::mask($content),
      'tool_name' => $tool,
      'tool_data' => $data !== NULL ? mb_substr(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 20000) : NULL,
      'created' => $this->time->getRequestTime(),
    ])->execute();
    if ($role === 'user') {
      $this->database->update('richa_conversation')
        ->expression('message_count', 'message_count + 1')
        ->fields(['changed' => $this->time->getRequestTime()])
        ->condition('id', $conversation_id)
        ->execute();
    }
  }

  /**
   * The last user/assistant messages, oldest first (for the AI context).
   */
  public function history(int $conversation_id, int $limit = 12): array {
    $rows = $this->database->select('richa_message', 'm')
      ->fields('m', ['role', 'content'])
      ->condition('conversation_id', $conversation_id)
      ->condition('role', ['user', 'assistant'], 'IN')
      ->orderBy('id', 'DESC')
      ->range(0, $limit)
      ->execute()->fetchAll(\PDO::FETCH_ASSOC);
    return array_reverse($rows);
  }

  /**
   * Records the language Richa last answered in.
   */
  public function setLanguage(int $conversation_id, string $language): void {
    $this->database->update('richa_conversation')->fields(['language' => mb_substr($language, 0, 12)])->condition('id', $conversation_id)->execute();
  }

  /**
   * Deletes conversations older than the retention period.
   *
   * @return int
   *   Conversations deleted.
   */
  public function purge(): int {
    $days = (int) ($this->configFactory->get('heaven_gold_richa_ai.settings')->get('chat.retention_days') ?: 90);
    $cutoff = $this->time->getRequestTime() - $days * 86400;
    $ids = $this->database->select('richa_conversation', 'c')->fields('c', ['id'])->condition('changed', $cutoff, '<')->execute()->fetchCol();
    foreach (array_chunk($ids, 500) as $chunk) {
      $this->database->delete('richa_message')->condition('conversation_id', $chunk, 'IN')->execute();
      $this->database->delete('richa_conversation')->condition('id', $chunk, 'IN')->execute();
    }
    return count($ids);
  }

  /**
   * Masks Indian phone numbers and email addresses.
   */
  public static function mask(string $text): string {
    $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
    return preg_replace('/(?<!\d)(?:\+?91[\s-]?|0)?[6-9]\d{4}[\s-]?\d{5}(?!\d)/', '[phone]', $text);
  }

  /**
   * A salted hash of the IP (for abuse checks, not tracking).
   */
  protected function ipHash(string $ip): string {
    return hash('sha256', \Drupal\Core\Site\Settings::getHashSalt() . '|' . $ip);
  }

}
