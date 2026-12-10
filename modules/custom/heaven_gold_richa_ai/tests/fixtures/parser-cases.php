<?php

/**
 * @file
 * Test cases for QueryParser and ListingTextParser.
 *
 * Shared by the PHPUnit tests (tests/src/Unit) and the drush runner
 * (tests/run-parser-tests.php), which works without PHPUnit installed.
 */

return [
  // Message => expected subset of QueryParser::parse().
  'query' => [
    'Mujhe Tapukara mein 100 gaj ka plot chahiye, budget 20 lakh hai.' => ['cities' => ['tapukara'], 'property_type' => 'plot', 'plot_size_sq_yd' => 100.0, 'max_budget' => 2000000, 'language' => 'hinglish'],
    'Mujhe Tapukara mein plot chahiye.' => ['cities' => ['tapukara'], 'property_type' => 'plot', 'language' => 'hinglish'],
    'Show properties under 30 lakh.' => ['max_budget' => 3000000, 'language' => 'en'],
    '100 gaj plot ka price kya hai?' => ['property_type' => 'plot', 'plot_size_sq_yd' => 100.0, 'language' => 'hinglish'],
    'Compare two properties in Bhiwadi.' => ['cities' => ['bhiwadi'], 'language' => 'en'],
    'I want to book a site visit.' => ['language' => 'en'],
    'Can I speak in English?' => ['language' => 'en'],
    'तपूकड़ा में प्लॉट चाहिए, बजट 20 लाख' => ['cities' => ['tapukara'], 'property_type' => 'plot', 'max_budget' => 2000000, 'language' => 'hi'],
    '2 BHK flat in Bhiwadi between 25 to 40 lakh' => ['cities' => ['bhiwadi'], 'property_type' => 'apartment', 'bedrooms' => 2, 'min_budget' => 2500000, 'max_budget' => 4000000],
    'villa above 1 crore in dharuhera' => ['cities' => ['dharuhera'], 'property_type' => 'villa', 'min_budget' => 10000000],
    'kothi chahiye 1.2 cr tak' => ['property_type' => 'villa', 'max_budget' => 12000000, 'language' => 'hinglish'],
    'plots in Rajasthan' => ['cities' => ['bhiwadi', 'tapukara'], 'property_type' => 'plot'],
    '900 sq ft plot' => ['property_type' => 'plot', 'size_sq_ft' => 900.0],
  ],
  // Message => keys that must NOT be set (nothing guessed).
  'query_absent' => [
    'Hello, who are you?' => ['cities', 'property_type', 'max_budget', 'min_budget', 'plot_size_sq_yd', 'bedrooms'],
    'Can I speak in English?' => ['cities', 'property_type', 'max_budget'],
  ],
  // [size text, is plot] => expected subset of parseSize().
  'size' => [
    ['50,100,150 sq Yard', TRUE, ['unit' => 'sq_yd', 'values' => [50, 100, 150], 'min' => 50, 'max' => 150, 'clear' => TRUE]],
    ['100, 120, 154 sq yd', TRUE, ['unit' => 'sq_yd', 'values' => [100, 120, 154], 'clear' => TRUE]],
    ['135- 179 SQ Yard', TRUE, ['unit' => 'sq_yd', 'values' => [135, 179]]],
    ['900 Sq. Ft.', TRUE, ['unit' => 'sq_ft', 'values' => [900], 'sq_yd' => [100]]],
    ['830 Sq. Ft. & 1,000 Sq. Ft. Super Area', FALSE, ['unit' => 'sq_ft', 'values' => [830, 1000], 'sq_yd' => [92, 111]]],
    ['1275 To 1320', FALSE, ['unit' => 'sq_ft', 'values' => [1275, 1320]]],
    ['2000', FALSE, ['unit' => 'sq_ft', 'values' => [2000]]],
    ['100-120', TRUE, ['unit' => 'sq_yd', 'values' => [100, 120]]],
    ['11300 - 1600', FALSE, ['clear' => FALSE]],
  ],
  // Price text => expected parsePrice().
  'price' => [
    '16K / Sq Yard' => ['rate_per_sq_yd' => 16000, 'min' => NULL, 'max' => NULL],
    '22k/square yard' => ['rate_per_sq_yd' => 22000],
    '67k/s yard' => ['rate_per_sq_yd' => 67000],
    '₹16,000 per sq yd' => ['rate_per_sq_yd' => 16000],
    '65 Lakh' => ['rate_per_sq_yd' => NULL, 'min' => 6500000, 'max' => 6500000],
    '69-72 Lakh' => ['min' => 6900000, 'max' => 7200000],
    '31.31 Lakh' => ['min' => 3131000, 'max' => 3131000],
    '1.20 Cr.' => ['min' => 12000000, 'max' => 12000000],
    'Price on request' => ['rate_per_sq_yd' => NULL, 'min' => NULL, 'max' => NULL],
  ],
  // [html, context] => expectations for ContentChunker.
  'chunk' => [
    ['<h2>Location</h2><p>Near Government Girls College.</p><ul><li>✅ Close to Nagar Palika</li></ul>', 'Nidhivan', ['count' => 1, 'contains' => 'Nidhivan – Location: Near Government Girls College. Close to Nagar Palika']],
    // 300 different words: 120-word passages overlapping by 25 give 3.
    ['<p>w' . implode(' w', range(1, 300)) . '</p>', '', ['count' => 3]],
    ['<script>alert(1)</script><p>Short.</p>', 'X', ['count' => 0]],
  ],
  // Text => retrieval tokens.
  'tokens' => [
    'Is there a school near the plots?' => ['school', 'near', 'plot'],
    'Nidhivan ka rate kya hai' => ['nidhivan', 'rate'],
  ],
  // Hindi (Devanagari) => Latin (Hinglish spelling), for retrieval.
  'translit' => [
    'निधिवन में कौन सी सुविधाएं हैं?' => 'nidhivan mein kaun si suvidhaen hain?',
    'होंडा प्लांट के पास घर' => 'honda plaant ke paas ghar',
    'तपूकड़ा में १०० गज' => 'tapukara mein 100 gaj',
    'Nidhivan plot' => 'Nidhivan plot',
  ],
  // Chat storage: contact details masked.
  'mask' => [
    'Call me on 98765 43210' => 'Call me on [phone]',
    '+91-9876543210 or 09876543210' => '[phone] or [phone]',
    'mail ravi.k@example.co.in' => 'mail [email]',
    'Plot 100 gaj, budget 2000000' => 'Plot 100 gaj, budget 2000000',
    'RERA RAJ/P/2024/3105' => 'RERA RAJ/P/2024/3105',
  ],
  // Message => does the visitor ask to be contacted or to visit (the chat
  // then requires the enquiry form)?
  'contact_intent' => [
    'Please ask the team to call me about Krish Icon' => TRUE,
    'team se call karwa do' => TRUE,
    'I want to visit Nidhivan on Sunday' => TRUE,
    'Nidhivan dekhne aana hai, visit book kar do' => TRUE,
    'मुझे कॉल करें' => TRUE,
    'साइट विजिट करनी है' => TRUE,
    'Show plots in Tapukara' => FALSE,
    'What is the price of Krish Icon?' => FALSE,
    'Is Nidhivan near a school?' => FALSE,
    'Should I visit your website later?' => FALSE,
  ],
];
