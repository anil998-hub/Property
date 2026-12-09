<?php

namespace Drupal\heaven_gold_richa_ai\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Site\Settings;

/**
 * Richa AI settings (Configuration » Heaven Gold » Richa AI).
 *
 * The AI provider key is never stored in configuration (config/sync is in a
 * public repository). It is read from settings.php / settings.local.php
 * ($settings['richa_ai_openai_api_key']) or the OPENAI_API_KEY environment
 * variable; this form only shows whether it is set.
 */
class RichaSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'heaven_gold_richa_ai_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['heaven_gold_richa_ai.settings'];
  }

  /**
   * Whether the AI provider key is available to the server.
   */
  public static function apiKeyIsSet(): bool {
    return (string) (Settings::get('richa_ai_openai_api_key') ?: getenv('OPENAI_API_KEY')) !== '';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('heaven_gold_richa_ai.settings');

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Richa is switched on'),
      '#description' => $this->t('Off: visitors do not see Richa and her API answers "Access denied". Administrators can still test the property search.'),
      '#default_value' => $config->get('enabled'),
    ];

    $form['provider'] = [
      '#type' => 'details',
      '#title' => $this->t('AI provider'),
      '#open' => TRUE,
    ];
    $form['provider']['provider_name'] = [
      '#type' => 'select',
      '#title' => $this->t('Provider'),
      '#options' => ['openai' => 'OpenAI'],
      '#default_value' => $config->get('provider') ?: 'openai',
    ];
    $form['provider']['model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Model'),
      '#description' => $this->t('The chat model name from your OpenAI account, e.g. gpt-4.1-mini. The chat does not answer while this is empty.'),
      '#default_value' => $config->get('model'),
      '#maxlength' => 64,
    ];
    $chat = $config->get('chat') ?: [];
    $form['provider']['reasoning_effort'] = [
      '#type' => 'select',
      '#title' => $this->t('Reasoning effort'),
      '#description' => $this->t('Only for reasoning models (e.g. the gpt-5 family). Leave "Not sent" for other models, or the request fails.'),
      '#options' => ['' => $this->t('Not sent'), 'minimal' => 'minimal', 'low' => 'low', 'medium' => 'medium'],
      '#default_value' => $chat['reasoning_effort'] ?? '',
    ];
    $form['provider']['max_output_tokens'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum answer tokens'),
      '#min' => 200,
      '#max' => 8000,
      '#default_value' => $chat['max_output_tokens'] ?? 1500,
    ];

    $form['chat'] = [
      '#type' => 'details',
      '#title' => $this->t('Chat'),
      '#open' => TRUE,
    ];
    $form['chat']['system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Richa\'s instructions'),
      '#description' => $this->t('Leave empty to use the built-in instructions (shown as the placeholder). They contain the rules that keep Richa honest: facts only from the listings, prices as listed, no promised returns, never confirm a visit.'),
      '#default_value' => $chat['system_prompt'] ?? '',
      '#placeholder' => \Drupal\heaven_gold_richa_ai\Service\ChatService::DEFAULT_SYSTEM_PROMPT,
      '#rows' => 8,
    ];
    $form['chat']['phone'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sales phone'),
      '#default_value' => $chat['phone'] ?? '',
      '#maxlength' => 30,
    ];
    $form['chat']['whatsapp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sales WhatsApp number (with country code, digits only)'),
      '#default_value' => $chat['whatsapp'] ?? '',
      '#maxlength' => 20,
    ];
    $form['chat']['per_ip_per_hour'] = [
      '#type' => 'number',
      '#title' => $this->t('Messages per visitor per hour'),
      '#min' => 5,
      '#max' => 500,
      '#default_value' => $chat['per_ip_per_hour'] ?? 40,
    ];
    $form['chat']['max_messages_per_chat'] = [
      '#type' => 'number',
      '#title' => $this->t('Messages per chat'),
      '#min' => 5,
      '#max' => 200,
      '#default_value' => $chat['max_messages_per_chat'] ?? 40,
    ];
    $form['chat']['daily_cap'] = [
      '#type' => 'number',
      '#title' => $this->t('AI answers per day, whole site (cost guard)'),
      '#min' => 10,
      '#max' => 100000,
      '#default_value' => $chat['daily_cap'] ?? 1500,
    ];
    $form['chat']['retention_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Keep chats for (days)'),
      '#description' => $this->t('Shown to visitors in the chat notice. Mention it in the privacy policy.'),
      '#min' => 1,
      '#max' => 730,
      '#default_value' => $chat['retention_days'] ?? 90,
    ];
    $form['provider']['key_status'] = [
      '#type' => 'item',
      '#title' => $this->t('API key'),
      '#markup' => self::apiKeyIsSet()
        ? $this->t('Set on the server.')
        : $this->t('<strong>Not set.</strong> Add <code>$settings[\'richa_ai_openai_api_key\'] = \'…\';</code> to sites/default/settings.local.php (gitignored, on your computer and on the server). Never to settings.production.php (it is in the public repository), configuration or git.'),
    ];

    $form['messages'] = [
      '#type' => 'details',
      '#title' => $this->t('Messages and languages'),
      '#open' => TRUE,
    ];
    $form['messages']['welcome_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Welcome message'),
      '#default_value' => $config->get('welcome_message'),
      '#rows' => 2,
      '#maxlength' => 500,
    ];
    $languages = ['en' => $this->t('English'), 'hi' => $this->t('Hindi'), 'hinglish' => $this->t('Hinglish')];
    $form['messages']['default_language'] = [
      '#type' => 'select',
      '#title' => $this->t('Default language'),
      '#options' => $languages,
      '#default_value' => $config->get('default_language') ?: 'en',
    ];
    $form['messages']['supported_languages'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Languages Richa answers in'),
      '#options' => $languages,
      '#default_value' => $config->get('supported_languages') ?: ['en', 'hi', 'hinglish'],
    ];
    // Retrieval (RAG): knowledge from listing texts, FAQs, pages and guides.
    $stats = \Drupal::service('heaven_gold_richa_ai.knowledge_indexer')->stats();
    $form['rag'] = [
      '#type' => 'details',
      '#title' => $this->t('Knowledge (RAG)'),
      '#open' => TRUE,
      '#description' => $this->t('Richa answers questions about projects (nearby places, facilities, FAQs, company and privacy) from passages of the published listings, pages and guides. Prices and availability always come from the listing fields, never from these passages.'),
    ];
    $form['rag']['rag_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use the knowledge index'),
      '#default_value' => $config->get('rag.enabled') ?? TRUE,
    ];
    $form['rag']['embedding_model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Embedding model'),
      '#description' => $this->t('For meaning-based search (needed for Hindi questions). Changing it re-embeds all passages on the next cron run.'),
      '#default_value' => $config->get('rag.embedding_model') ?: 'text-embedding-3-small',
      '#maxlength' => 64,
    ];
    $form['rag']['top_k'] = [
      '#type' => 'number',
      '#title' => $this->t('Passages per question'),
      '#min' => 1,
      '#max' => 10,
      '#default_value' => $config->get('rag.top_k') ?: 5,
    ];
    $form['rag']['status'] = [
      '#type' => 'item',
      '#title' => $this->t('Index'),
      '#markup' => $this->t('@p passages from @n pages; @e with embeddings (@mode).', [
        '@p' => $stats['passages'],
        '@n' => $stats['nodes'],
        '@e' => $stats['embedded'],
        '@mode' => $stats['passages'] && $stats['embedded'] === $stats['passages'] ? $this->t('keyword + meaning search') : $this->t('keyword search only until the AI key is set and cron has run'),
      ]),
    ];
    $form['rag']['rebuild'] = [
      '#type' => 'submit',
      '#value' => $this->t('Rebuild index now'),
      '#submit' => ['::rebuildIndex'],
      '#limit_validation_errors' => [],
    ];

    $form['max_results'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum listings per search'),
      '#min' => 1,
      '#max' => 10,
      '#default_value' => $config->get('max_results') ?: 5,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('heaven_gold_richa_ai.settings')
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('provider', $form_state->getValue('provider_name'))
      ->set('model', trim((string) $form_state->getValue('model')))
      ->set('welcome_message', trim((string) $form_state->getValue('welcome_message')))
      ->set('default_language', $form_state->getValue('default_language'))
      ->set('supported_languages', array_values(array_filter($form_state->getValue('supported_languages'))))
      ->set('max_results', (int) $form_state->getValue('max_results'))
      ->set('rag.enabled', (bool) $form_state->getValue('rag_enabled'))
      ->set('rag.embedding_model', trim((string) $form_state->getValue('embedding_model')) ?: 'text-embedding-3-small')
      ->set('rag.top_k', (int) $form_state->getValue('top_k'))
      ->set('chat.reasoning_effort', (string) $form_state->getValue('reasoning_effort'))
      ->set('chat.max_output_tokens', (int) $form_state->getValue('max_output_tokens'))
      ->set('chat.system_prompt', trim((string) $form_state->getValue('system_prompt')))
      ->set('chat.phone', trim((string) $form_state->getValue('phone')))
      ->set('chat.whatsapp', preg_replace('/\D/', '', (string) $form_state->getValue('whatsapp')))
      ->set('chat.per_ip_per_hour', (int) $form_state->getValue('per_ip_per_hour'))
      ->set('chat.max_messages_per_chat', (int) $form_state->getValue('max_messages_per_chat'))
      ->set('chat.daily_cap', (int) $form_state->getValue('daily_cap'))
      ->set('chat.retention_days', (int) $form_state->getValue('retention_days'))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Submit handler: rebuilds the knowledge index, embeds if possible.
   */
  public function rebuildIndex(array &$form, FormStateInterface $form_state) {
    $indexer = \Drupal::service('heaven_gold_richa_ai.knowledge_indexer');
    $counts = $indexer->rebuild();
    $embedded = $indexer->embedPending(500);
    $this->messenger()->addStatus($this->t('Index rebuilt: @p passages from @n pages. @e', [
      '@p' => $counts['passages'],
      '@n' => $counts['nodes'],
      '@e' => $embedded === NULL ? $this->t('Embeddings skipped (no AI key, or the provider failed: see Recent log messages).') : $this->t('@x passages embedded.', ['@x' => $embedded]),
    ]));
  }

}
