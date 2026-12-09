<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Server-side OpenAI API calls (embeddings now, chat in phase 3).
 *
 * The key comes from settings.php ($settings['richa_ai_openai_api_key']) or
 * the OPENAI_API_KEY environment variable: never from configuration, never
 * sent to the browser, never logged. Request and response bodies are not
 * logged either (they may hold visitor messages).
 */
class OpenAiClient {

  const BASE_URL = 'https://api.openai.com/v1/';

  public function __construct(
    protected ClientInterface $httpClient,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Whether a key is available.
   */
  public function isConfigured(): bool {
    return $this->apiKey() !== '';
  }

  /**
   * The embedding model from settings.
   */
  public function embeddingModel(): string {
    return (string) ($this->configFactory->get('heaven_gold_richa_ai.settings')->get('rag.embedding_model') ?: 'text-embedding-3-small');
  }

  /**
   * Embeds texts.
   *
   * @param string[] $texts
   *   Up to 100 texts.
   *
   * @return array|null
   *   One float vector (unit length) per text, in the same order, or NULL
   *   when the key is missing or the request failed (logged).
   */
  public function embed(array $texts): ?array {
    if (!$texts || !$this->isConfigured()) {
      return NULL;
    }
    $data = $this->post('embeddings', [
      'model' => $this->embeddingModel(),
      'input' => array_values(array_map(fn($t) => mb_substr((string) $t, 0, 8000), $texts)),
    ], 30);
    if (!isset($data['data']) || count($data['data']) !== count($texts)) {
      return NULL;
    }
    $vectors = [];
    foreach ($data['data'] as $row) {
      $vectors[(int) $row['index']] = self::normalise(array_map('floatval', $row['embedding']));
    }
    ksort($vectors);
    return array_values($vectors);
  }

  /**
   * POSTs JSON to the API.
   *
   * @return array|null
   *   The decoded response, or NULL on any error (logged without content).
   */
  public function post(string $endpoint, array $body, int $timeout = 30): ?array {
    try {
      $response = $this->httpClient->request('POST', self::BASE_URL . $endpoint, [
        'headers' => [
          'Authorization' => 'Bearer ' . $this->apiKey(),
          'Content-Type' => 'application/json',
        ],
        'json' => $body,
        'timeout' => $timeout,
        'connect_timeout' => 10,
        'http_errors' => FALSE,
      ]);
      $status = $response->getStatusCode();
      if ($status !== 200) {
        $this->logger->warning('OpenAI @endpoint failed: HTTP @status.', ['@endpoint' => $endpoint, '@status' => $status]);
        return NULL;
      }
      return json_decode((string) $response->getBody(), TRUE) ?: NULL;
    }
    catch (\Throwable $e) {
      $this->logger->warning('OpenAI @endpoint failed: @class.', ['@endpoint' => $endpoint, '@class' => get_class($e)]);
      return NULL;
    }
  }

  /**
   * Scales a vector to unit length (so similarity is a dot product).
   */
  public static function normalise(array $v): array {
    $n = sqrt(array_sum(array_map(fn($x) => $x * $x, $v)));
    return $n > 0 ? array_map(fn($x) => $x / $n, $v) : $v;
  }

  /**
   * The API key, or ''.
   */
  protected function apiKey(): string {
    return trim((string) (Settings::get('richa_ai_openai_api_key') ?: getenv('OPENAI_API_KEY')));
  }

}
