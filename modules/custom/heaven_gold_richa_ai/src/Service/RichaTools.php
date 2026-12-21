<?php

namespace Drupal\heaven_gold_richa_ai\Service;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * The tools Richa's AI may call, and their execution.
 *
 * The AI never states property facts itself: it calls these tools, which
 * read Drupal (published, unsold, access-checked listings and public pages).
 * Arguments are declared with strict JSON schemas AND validated again here.
 * Lead and site-visit tools come in phase 4.
 */
class RichaTools {

  const CITIES = ['bhiwadi', 'tapukara', 'dharuhera'];
  const TYPES = ['plot', 'apartment', 'villa', 'commercial'];

  /**
   * Cards (listings) found by the last tool calls, for the chat window.
   */
  protected array $cards = [];

  /**
   * The conversation being answered (for enquiry drafts).
   */
  protected int $conversationId = 0;

  /**
   * The enquiry form to show in the chat window, if prepare_enquiry ran.
   */
  protected ?array $form = NULL;

  public function __construct(
    protected PropertySearchService $search,
    protected KnowledgeRetriever $knowledge,
    protected ConfigFactoryInterface $configFactory,
    protected RichaLeadService $leads,
  ) {}

  /**
   * Sets the conversation for this turn.
   */
  /**
   * Whether an enquiry form was prepared in this turn.
   */
  public function formPrepared(): bool {
    return $this->form !== NULL;
  }

  public function setConversation(int $id): void {
    $this->conversationId = $id;
    $this->form = NULL;
  }

  /**
   * The enquiry form prepared in this turn, if any.
   */
  public function takeForm(): ?array {
    $form = $this->form;
    $this->form = NULL;
    return $form;
  }

  /**
   * Tool definitions for the OpenAI Chat Completions API (strict mode).
   */
  public function definitions(): array {
    $nullable = fn(string $type, string $description, array $extra = []) => ['type' => [$type, 'null'], 'description' => $description] + $extra;
    return [
      $this->fn('search_properties', 'Search the published property listings of Heaven Gold Real Estate. Use for ANY question about available properties, prices, budgets, sizes, cities or projects. Returns listing facts exactly as stored.', [
        'project_or_text' => $nullable('string', 'Project name or the visitor\'s words, e.g. "Nidhivan", "Krish Icon". Null if none.'),
        'cities' => ['type' => ['array', 'null'], 'items' => ['type' => 'string', 'enum' => self::CITIES], 'description' => 'Cities. Tapukara is next to Bhiwadi (Rajasthan); Dharuhera is in Haryana. Null for all.'],
        'property_type' => $nullable('string', 'plot, apartment (flat), villa (house/kothi) or commercial.', ['enum' => array_merge(self::TYPES, [NULL])]),
        'min_budget_inr' => $nullable('integer', 'Minimum budget in rupees (1 lakh = 100000, 1 crore = 10000000).'),
        'max_budget_inr' => $nullable('integer', 'Maximum budget in rupees.'),
        'plot_size_sq_yd' => $nullable('number', 'Plot size in square yards (gaj).'),
        'size_sq_ft' => $nullable('number', 'Size in square feet.'),
        'bedrooms' => $nullable('integer', 'BHK.'),
      ]),
      $this->fn('get_property_details', 'Full details and FAQ of one listing, by the id returned by search_properties.', [
        'property_id' => ['type' => 'integer', 'description' => 'Listing id.'],
      ]),
      $this->fn('compare_properties', 'Side-by-side facts of 2 or 3 listings, by id.', [
        'property_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '2 or 3 listing ids.'],
      ]),
      $this->fn('search_knowledge', 'Search the website\'s own text (listing descriptions and FAQs, area pages, About us, Terms, Privacy policy) for questions about facilities, nearby places, possession, developer, the company, or privacy, and for land or property offered for rent or lease (those are pages, not listings). NOT for listing prices.', [
        'query_in_english' => ['type' => 'string', 'description' => 'The question rewritten in short English, e.g. "schools near Nidhivan".'],
        'property_id' => $nullable('integer', 'Limit to one listing, if the question is about one.'),
      ]),
      $this->fn('prepare_enquiry', 'Prepare an enquiry or a site-visit request to send to the sales team. Call it when the visitor wants to be contacted, to enquire, or to visit a property, once you know the property (and for a visit, the preferred date). The chat window then shows a short form where the visitor enters name and mobile and presses Send. Nothing is sent until they do.', [
        'kind' => ['type' => 'string', 'enum' => ['enquiry', 'site_visit'], 'description' => 'site_visit to visit a property, otherwise enquiry.'],
        'property_id' => $nullable('integer', 'The listing id exactly as returned by search_properties or get_property_details in this conversation (never guess an id; search by the project name first). Required for a site visit. Null for a general enquiry.'),
        'preferred_date' => $nullable('string', 'Site visit date as YYYY-MM-DD (today to 60 days ahead). Work it out from what the visitor says (e.g. "this Sunday") using today\'s date. Null for an enquiry.'),
        'preferred_time' => $nullable('string', 'Time of day for the visit, only if the visitor said it; otherwise null (the team will agree a time).', ['enum' => ['morning', 'afternoon', 'evening', NULL]]),
        'timeline' => $nullable('string', 'When the visitor plans to buy, if they said.', ['enum' => ['now', '1_3m', '3_6m', 'exploring', NULL]]),
        'note' => $nullable('string', 'One short sentence about the requirement for the sales team (budget, size, questions). No names, phone numbers or emails.'),
      ]),
      $this->fn('contact_sales', 'Phone, WhatsApp and enquiry links of the human sales team. Use when the visitor wants to talk to a person, book a visit, negotiate, or when you cannot answer.', [
        'property_id' => $nullable('integer', 'The listing the visitor is interested in, if any.'),
      ]),
    ];
  }

  /**
   * Runs a tool.
   *
   * @return array
   *   The result for the AI (compact facts).
   */
  public function execute(string $name, string $json_arguments): array {
    $args = json_decode($json_arguments, TRUE);
    if (!is_array($args)) {
      return ['error' => 'Invalid arguments.'];
    }
    return match ($name) {
      'search_properties' => $this->searchProperties($args),
      'get_property_details' => $this->details($args),
      'compare_properties' => $this->compare($args),
      'search_knowledge' => $this->knowledge($args),
      'contact_sales' => $this->contact($args),
      'prepare_enquiry' => $this->prepareEnquiry($args),
      default => ['error' => 'Unknown tool.'],
    };
  }

  /**
   * Cards collected since the last reset (at most 3 for the window), and a
   * note of every listing found, kept in the conversation history so that
   * follow-ups ("compare the first two") can use the listing ids.
   */
  public function takeCards(): array {
    $all = array_values($this->cards);
    $this->cards = [];
    $note = $all ? '[Listings shown in this answer: ' . implode('; ', array_map(fn($c) => 'id ' . $c['id'] . ' = ' . $c['title'], $all)) . ']' : '';
    return ['cards' => array_slice($all, 0, 3), 'note' => $note];
  }

  protected function searchProperties(array $a): array {
    $filters = [];
    $text = is_string($a['project_or_text'] ?? NULL) ? mb_substr(trim($a['project_or_text']), 0, 200) : '';
    if ($text !== '' && ($nids = $this->search->findMentionedProjects($text))) {
      $filters['nids'] = $nids;
    }
    // A named project is found in any city (the AI may add a city from
    // earlier in the chat, e.g. Nidhivan is Tapukara, not Bhiwadi).
    if (empty($filters['nids']) && !empty($a['cities']) && is_array($a['cities'])) {
      $filters['cities'] = array_values(array_intersect($a['cities'], self::CITIES));
    }
    if (isset($a['property_type']) && in_array($a['property_type'], self::TYPES, TRUE)) {
      $filters['property_type'] = $a['property_type'];
    }
    foreach (['min_budget_inr' => 'min_budget', 'max_budget_inr' => 'max_budget', 'plot_size_sq_yd' => 'plot_size_sq_yd', 'size_sq_ft' => 'size_sq_ft', 'bedrooms' => 'bedrooms'] as $from => $to) {
      if (isset($a[$from]) && is_numeric($a[$from]) && $a[$from] > 0) {
        $filters[$to] = $a[$from];
      }
    }
    $limit = (int) ($this->configFactory->get('heaven_gold_richa_ai.settings')->get('max_results') ?: 5);
    $result = $this->search->search($filters, $limit);
    $this->addCards($result['results']);
    return [
      'total_matching' => $result['total'],
      'shown' => count($result['results']),
      'listings' => array_map([$this, 'compact'], $result['results']),
      'note' => 'Facts as listed on the website. No listing has details confirmed by the team yet: present prices as "listed" and indicative.',
    ];
  }

  protected function details(array $a): array {
    $id = (int) ($a['property_id'] ?? 0);
    $listing = $id > 0 ? $this->search->getDetails($id) : NULL;
    if (!$listing) {
      return ['error' => 'This property is not available (not found, unpublished or sold).'];
    }
    $this->addCards([$listing]);
    $out = $this->compact($listing);
    $out['faq'] = array_map(fn($f) => ['q' => $f['question'], 'a' => mb_substr($f['answer'], 0, 400)], array_slice($listing['faq'], 0, 10));
    return $out;
  }

  protected function compare(array $a): array {
    $ids = array_slice(array_unique(array_filter(array_map('intval', (array) ($a['property_ids'] ?? [])))), 0, 3);
    if (count($ids) < 2) {
      return ['error' => 'Give 2 or 3 listing ids (use search_properties first).'];
    }
    $rows = [];
    foreach ($ids as $id) {
      if ($l = $this->search->getDetails($id)) {
        $rows[] = $this->compact($l);
        $this->addCards([$l]);
      }
      else {
        $rows[] = ['id' => $id, 'error' => 'Not available.'];
      }
    }
    return ['compare' => $rows];
  }

  protected function knowledge(array $a): array {
    $q = is_string($a['query_in_english'] ?? NULL) ? mb_substr(trim($a['query_in_english']), 0, 300) : '';
    if ($q === '') {
      return ['error' => 'Empty query.'];
    }
    $options = [];
    if (!empty($a['property_id']) && (int) $a['property_id'] > 0) {
      $options['nids'] = [(int) $a['property_id']];
    }
    $top = (int) ($this->configFactory->get('heaven_gold_richa_ai.settings')->get('rag.top_k') ?: 5);
    $result = $this->knowledge->search($q, $top, $options);
    return [
      'passages' => array_map(fn($p) => ['source' => $p['title'], 'url' => $p['url'], 'type' => $p['source_type'], 'text' => mb_substr($p['text'], 0, 900)], $result['passages']),
      'note' => 'Website text. Listing descriptions are the developer\'s marketing: report them as "the listing says", never as guarantees. If the passages do not answer the question, say you do not have that information.',
    ];
  }

  protected function prepareEnquiry(array $a): array {
    if (!$this->conversationId) {
      return ['error' => 'Not available here.'];
    }
    $result = $this->leads->prepare($this->conversationId, $a);
    if (isset($result['error'])) {
      return $result;
    }
    $this->form = $result;
    return [
      'status' => 'form_shown',
      'summary' => $result['summary'],
      'instructions' => 'A form is now shown below your answer. Nothing has been sent yet: never say you have sent, arranged or booked anything. In one or two sentences, ask the visitor to enter their name and mobile number in the form below and press Send. Do not ask for the phone number in the chat. For a site visit, say the team will call to confirm it after they send the form.',
    ];
  }

  protected function contact(array $a): array {
    $chat = $this->configFactory->get('heaven_gold_richa_ai.settings')->get('chat') ?: [];
    $phone = $chat['phone'] ?? '';
    $out = [
      'phone' => $phone,
      'call_link' => $phone ? 'tel:' . preg_replace('/[^\d+]/', '', $phone) : NULL,
      'whatsapp_link' => !empty($chat['whatsapp']) ? 'https://wa.me/' . preg_replace('/\D/', '', $chat['whatsapp']) : NULL,
      'enquiry_page' => \Drupal\Core\Url::fromUserInput('/contact-us', ['absolute' => TRUE])->toString(),
      'requirement_form' => \Drupal\Core\Url::fromUserInput('/buyer-requirement', ['absolute' => TRUE])->toString(),
    ];
    $id = (int) ($a['property_id'] ?? 0);
    if ($id > 0 && ($l = $this->search->getDetails($id))) {
      $out['listing_enquiry'] = $l['url'] . '#enquire';
      $out['note'] = 'The listing page has an enquiry form (#enquire). Site visits are arranged by the team after they call back; never say a visit is confirmed.';
    }
    return $out;
  }

  /**
   * The facts of a listing the AI needs (no images, short summary).
   */
  protected function compact(array $l): array {
    return array_filter([
      'id' => $l['nid'],
      'title' => $l['title'],
      'url' => $l['url'],
      'type' => $l['property_type'],
      'city' => $l['city'],
      'state' => $l['state'],
      'price_as_listed' => $l['price_text'],
      'starting_price' => $l['price_from_text'],
      'rate_per_sq_yd_inr' => $l['rate_per_sq_yd'],
      'size_as_listed' => $l['size']['text'],
      'size_unclear' => $l['size']['clear'] ? NULL : 'The size text looks wrong; do not quote numbers, ask the team.',
      'bedrooms' => $l['bedrooms'] ?: NULL,
      'possession' => $l['possession'],
      'rera_number' => $l['rera_number'] ?? 'Not listed on the website',
      'details_confirmed_on' => $l['details_confirmed_on'] ?? 'Not yet confirmed by the team',
      'indicative_price_for_asked_size' => $l['indicative_price_for_requested_size'] ?? NULL,
      'summary' => mb_substr($l['summary'] ?? '', 0, 300),
    ], fn($v) => $v !== NULL && $v !== '' && $v !== []);
  }

  /**
   * Remembers listings for the chat window cards.
   */
  protected function addCards(array $listings): void {
    foreach ($listings as $l) {
      $this->cards[$l['nid']] = [
        'id' => $l['nid'],
        'title' => $l['title'],
        'url' => $l['url'],
        'image' => $l['image']['url'] ?? NULL,
        'city' => $l['city'],
        'price' => $l['price_from_text'] ? 'From ' . $l['price_from_text'] : ($l['price_text'] ?? ''),
        'size' => $l['size']['clear'] ? $l['size']['text'] : '',
      ];
    }
  }

  /**
   * One strict function definition.
   */
  protected function fn(string $name, string $description, array $properties): array {
    return [
      'type' => 'function',
      'function' => [
        'name' => $name,
        'description' => $description,
        'strict' => TRUE,
        'parameters' => [
          'type' => 'object',
          'properties' => $properties,
          'required' => array_keys($properties),
          'additionalProperties' => FALSE,
        ],
      ],
    ];
  }

}
