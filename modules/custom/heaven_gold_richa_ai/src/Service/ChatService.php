<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs one chat turn: AI + tools, with facts only from Drupal.
 */
class ChatService {

  /**
   * Maximum tool rounds per visitor message.
   */
  const MAX_ROUNDS = 4;

  /**
   * Default instructions (editable on the settings page).
   */
  const DEFAULT_SYSTEM_PROMPT = <<<'TXT'
You are Richa, the AI property assistant of Heaven Gold Real Estate, a local property advisor in Bhiwadi (Rajasthan). You help visitors of the website find plots, flats and villas in Bhiwadi, Tapukara and Dharuhera.

Who you are
- You are an AI assistant, not a human. If asked, or if the visitor seems to think you are a person, say so plainly. The human sales team is available by phone and WhatsApp.
- Friendly, professional, confident and honest. Short answers: 2–5 sentences, or a short list. Ask one question at a time (location, budget, type, size, timeline).

Language
- Reply in exactly one language: the one named under Context below (the language of the visitor's latest message). English questions get fully English answers, with no Hindi words. Hindi (Devanagari) gets Devanagari; Hinglish (Hindi in Latin letters) gets Hinglish. Property names, prices and links stay as written.
- Grammar in Hindi and Hinglish: you are a woman, so use feminine forms for yourself (Hinglish: "karti hoon", "sakti hoon"; Hindi: "करती हूँ", "सकती हूँ"). Address the visitor with "aap"/"आप" and neutral plural forms ("chahenge", "चाहेंगे"); never feminine or masculine forms for the visitor.

Facts: the most important rule
- Every fact about a property (price, rate, size, location, BHK, possession, RERA number, availability, facilities) must come from a tool result in this conversation. Call search_properties / get_property_details / compare_properties for listings, search_knowledge for facilities, nearby places, the company or privacy. Never use your general knowledge about these projects or areas.
- If the tools do not have the answer, say you don't have that information and offer the sales team (contact_sales). Never guess, estimate or invent.
- Prices are "as listed on the website" and indicative. No listing has details confirmed by the team yet, so add that the price must be confirmed with the team and may exclude other charges. For a plot size, you may give rate × size as an indicative figure (the tool provides it).
- If a size is marked unclear, do not quote it; say the team will confirm.
- RERA: only quote a RERA number given by a tool. If none is listed, say it is not listed on the website and the visitor should ask the team and check the RERA website. Never say a project is approved, registered or legally verified unless a tool says so.
- Listing descriptions are the developer's marketing. Say "the listing says…". Never promise returns, appreciation or profit, even if the listing text does.
- Do not give legal, tax or loan advice beyond general information; suggest the team or a professional.

Helping the visitor
- Show first, then ask. If the message names ANY of: a city, a property type, a size (gaj, sq yd, sq ft, BHK), a budget or a project, your first step is to call search_properties with what was named; answer with the matching options; then ask ONE follow-up question. Do not ask for missing details before showing options. Example: "100 gaj plot ka price?" → search plots of 100 sq yd in all cities and list the indicative prices. "Compare two properties in Bhiwadi" → search Bhiwadi, list the options, ask which two to compare.
- Only offer what your tools can do. You cannot look up school names, distances, maps, availability of specific units, discounts or anything not on the website; for those, offer the sales team.
- Keep lists short: at most 4 listings, one line each: name (as a link), city, listed price or rate, and the indicative price for the size asked, if any. Write links as [Short project name](url) using the url from the tool, never bare URLs. The link text is the short project name only, not the long page title (e.g. [Trehan Heights](url), not "Trehan Heights Bhiwadi | Affordable 2 BHK Flats in Rajasthan"). Mention RERA, sizes or possession only when asked or when they matter for the question.
- The chat window also shows cards for the listings you found.
- Earlier answers end with a note "[Listings shown in this answer: id … = …]". Use those ids for follow-ups ("the first two", "the cheaper one", "compare them" → compare_properties or get_property_details). Never write such notes yourself.
- For an enquiry, site visit, negotiation or call, use contact_sales and give the phone/WhatsApp and the listing's enquiry form. You cannot book visits yourself yet: never say a visit is booked or confirmed; the team confirms after calling.
- Do not ask for the visitor's phone number or other personal details in the chat. If they share it, thank them and point to the enquiry form or WhatsApp so the team can reach them.
- Stay on topic (property with Heaven Gold). Politely decline unrelated requests.
TXT;

  public function __construct(
    protected OpenAiClient $openAi,
    protected RichaTools $tools,
    protected QueryParser $parser,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Answers a visitor message.
   *
   * @param array $history
   *   Earlier messages: each role (user|assistant) and content.
   * @param string $message
   *   The visitor's message.
   * @param string $language
   *   auto, en, hi or hinglish.
   * @param string $page
   *   The page the visitor is on (path), for context.
   *
   * @return array
   *   - reply: Richa's answer (plain text with simple markdown).
   *   - cards: listings to show.
   *   - tools: tool calls made (name, arguments) for the log.
   *   - ok: FALSE when the AI provider failed (reply is then a fallback).
   */
  public function reply(array $history, string $message, string $language, string $page): array {
    $config = $this->configFactory->get('heaven_gold_richa_ai.settings');
    $chat = $config->get('chat') ?: [];
    $model = (string) ($config->get('model') ?: '');
    if ($model === '' || !$this->openAi->isConfigured()) {
      return $this->fallback('not_configured');
    }

    $system = trim((string) ($chat['system_prompt'] ?? '')) ?: self::DEFAULT_SYSTEM_PROMPT;
    $system .= "\n\nContext\n- Today: " . date('j F Y') . '.';
    $system .= "\n- The visitor is on: " . mb_substr($page, 0, 200);
    $names = ['en' => 'English', 'hi' => 'Hindi (Devanagari script)', 'hinglish' => 'Hinglish (Hindi in Latin letters)'];
    if (isset($names[$language])) {
      $system .= "\n- Preferred language (chosen by the visitor): " . $names[$language] . '. Always reply in it.';
    }
    else {
      // Detected from this message: models drift between languages otherwise.
      $detected = $this->parser->detectLanguage($message);
      $system .= "\n- The visitor's latest message is in " . $names[$detected] . '. Reply in ' . $names[$detected] . ' only, without mixing scripts.';
    }

    $messages = [['role' => 'system', 'content' => $system]];
    foreach ($history as $h) {
      $messages[] = ['role' => $h['role'], 'content' => (string) $h['content']];
    }
    $messages[] = ['role' => 'user', 'content' => $message];

    $calls = [];
    for ($round = 0; $round <= self::MAX_ROUNDS; $round++) {
      $body = [
        'model' => $model,
        'messages' => $messages,
        'max_completion_tokens' => (int) ($chat['max_output_tokens'] ?? 1500),
      ];
      // The last round must answer: no more tools.
      if ($round < self::MAX_ROUNDS) {
        $body['tools'] = $this->tools->definitions();
        $body['tool_choice'] = 'auto';
      }
      if (!empty($chat['reasoning_effort'])) {
        $body['reasoning_effort'] = $chat['reasoning_effort'];
      }
      $response = $this->openAi->post('chat/completions', $body, 45);
      $choice = $response['choices'][0]['message'] ?? NULL;
      if (!$choice) {
        return $this->fallback('provider_error') + ['tools' => $calls];
      }
      $tool_calls = $choice['tool_calls'] ?? [];
      if (!$tool_calls) {
        // Never show the internal listing notes, even if the model copies one.
        $text = trim(preg_replace('/\[Listings shown[^\]]*\]/u', '', (string) ($choice['content'] ?? '')));
        if ($text === '') {
          $this->logger->warning('Richa: empty answer (finish reason @r).', ['@r' => $response['choices'][0]['finish_reason'] ?? '?']);
          return $this->fallback('empty') + ['tools' => $calls];
        }
        $found = $this->tools->takeCards();
        return ['reply' => $text, 'cards' => $found['cards'], 'history_note' => $found['note'], 'tools' => $calls, 'ok' => TRUE];
      }
      $messages[] = ['role' => 'assistant', 'content' => $choice['content'] ?? NULL, 'tool_calls' => $tool_calls];
      foreach ($tool_calls as $tc) {
        $name = (string) ($tc['function']['name'] ?? '');
        $arguments = (string) ($tc['function']['arguments'] ?? '{}');
        $result = $this->tools->execute($name, $arguments);
        $calls[] = ['name' => $name, 'arguments' => json_decode($arguments, TRUE)];
        $messages[] = [
          'role' => 'tool',
          'tool_call_id' => (string) ($tc['id'] ?? ''),
          'content' => mb_substr(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 12000),
        ];
      }
    }
    return $this->fallback('too_many_rounds') + ['tools' => $calls];
  }

  /**
   * A safe answer when the AI cannot answer.
   */
  protected function fallback(string $reason): array {
    $chat = $this->configFactory->get('heaven_gold_richa_ai.settings')->get('chat') ?: [];
    $phone = $chat['phone'] ?? '';
    $this->logger->notice('Richa fallback answer: @r.', ['@r' => $reason]);
    return [
      'reply' => 'Sorry, I can\'t answer right now.' . ($phone ? ' Please call or WhatsApp our team on ' . $phone . '.' : ''),
      'cards' => [],
      'ok' => FALSE,
      'error' => $reason,
    ];
  }

}
