<?php

namespace Drupal\Tests\heaven_gold_richa_ai\Unit;

use Drupal\heaven_gold_richa_ai\Service\ContentChunker;
use Drupal\heaven_gold_richa_ai\Service\KnowledgeIndexer;
use Drupal\heaven_gold_richa_ai\Service\KnowledgeRetriever;
use Drupal\heaven_gold_richa_ai\Service\ListingTextParser;
use Drupal\heaven_gold_richa_ai\Service\OpenAiClient;
use Drupal\heaven_gold_richa_ai\Service\QueryParser;
use Drupal\heaven_gold_richa_ai\Service\Transliterator;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the message and listing-text parsers.
 *
 * Cases: tests/fixtures/parser-cases.php (also run by
 * tests/run-parser-tests.php when PHPUnit is not installed).
 *
 * @group heaven_gold_richa_ai
 */
class ParserTest extends UnitTestCase {

  /**
   * The shared cases.
   */
  protected static function cases(string $group): array {
    return (require __DIR__ . '/../../fixtures/parser-cases.php')[$group];
  }

  /**
   * @dataProvider queryProvider
   */
  public function testQuery(string $message, array $expected): void {
    $actual = (new QueryParser())->parse($message);
    foreach ($expected as $key => $value) {
      $this->assertSame($value, $actual[$key] ?? NULL, "$key for \"$message\"");
    }
  }

  public static function queryProvider(): array {
    $out = [];
    foreach (self::cases('query') as $m => $e) {
      $out[$m] = [$m, $e];
    }
    return $out;
  }

  /**
   * Nothing is guessed from messages that do not say it.
   *
   * @dataProvider absentProvider
   */
  public function testNothingGuessed(string $message, array $keys): void {
    $this->assertSame([], array_values(array_intersect($keys, array_keys((new QueryParser())->parse($message)))));
  }

  public static function absentProvider(): array {
    $out = [];
    foreach (self::cases('query_absent') as $m => $k) {
      $out[$m] = [$m, $k];
    }
    return $out;
  }

  /**
   * @dataProvider sizeProvider
   */
  public function testSize(string $text, bool $plot, array $expected): void {
    $actual = (new ListingTextParser())->parseSize($text, $plot);
    foreach ($expected as $key => $value) {
      $this->assertSame($value, $actual[$key], "$key for \"$text\"");
    }
  }

  public static function sizeProvider(): array {
    $out = [];
    foreach (self::cases('size') as $c) {
      $out[$c[0]] = $c;
    }
    return $out;
  }

  /**
   * @dataProvider priceProvider
   */
  public function testPrice(string $text, array $expected): void {
    $actual = (new ListingTextParser())->parsePrice($text);
    foreach ($expected as $key => $value) {
      $this->assertSame($value, $actual[$key], "$key for \"$text\"");
    }
  }

  /**
   * Passages for retrieval (RAG).
   */
  public function testChunks(): void {
    $chunker = new ContentChunker();
    foreach (self::cases('chunk') as [$html, $context, $expected]) {
      $chunks = $chunker->chunk($chunker->htmlToLines($html), $context);
      $this->assertCount($expected['count'], $chunks);
      if (isset($expected['contains'])) {
        $this->assertStringContainsString($expected['contains'], $chunks[0]);
      }
    }
  }

  /**
   * Retrieval tokens, vector storage and similarity.
   */
  public function testTokensAndVectors(): void {
    foreach (self::cases('tokens') as $text => $expected) {
      $this->assertSame($expected, KnowledgeRetriever::tokens($text));
    }
    $back = KnowledgeIndexer::unpack(KnowledgeIndexer::pack(OpenAiClient::normalise([3.0, 4.0])));
    $this->assertEqualsWithDelta(0.6, $back[0], 1e-6);
    $this->assertEqualsWithDelta(1.0, KnowledgeRetriever::dot($back, $back), 1e-6);
  }

  /**
   * Hindi script is romanised for retrieval.
   */
  public function testTransliteration(): void {
    $tr = new Transliterator();
    foreach (self::cases('translit') as $hindi => $expected) {
      $this->assertSame($expected, $tr->toLatin($hindi));
    }
  }

  /**
   * Contact details are masked before chats are stored.
   */
  public function testMask(): void {
    foreach (self::cases('mask') as $in => $expected) {
      $this->assertSame($expected, \Drupal\heaven_gold_richa_ai\Service\ConversationStore::mask($in));
    }
  }

  /**
   * Requests to be contacted or to visit are recognised.
   */
  public function testContactIntent(): void {
    foreach (self::cases('contact_intent') as $msg => $expected) {
      $this->assertSame($expected, (bool) preg_match(\Drupal\heaven_gold_richa_ai\Service\ChatService::CONTACT_INTENT, $msg), $msg);
    }
  }

  public static function priceProvider(): array {
    $out = [];
    foreach (self::cases('price') as $t => $e) {
      $out[$t] = [$t, $e];
    }
    return $out;
  }

}
