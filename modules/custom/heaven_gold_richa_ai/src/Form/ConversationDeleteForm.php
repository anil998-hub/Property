<?php

namespace Drupal\heaven_gold_richa_ai\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Deletes one chat (e.g. when a visitor asks, as the privacy policy says).
 *
 * The lead it produced, if any, is a separate enquiry and is kept.
 */
class ConversationDeleteForm extends ConfirmFormBase {

  /**
   * The chat id.
   */
  protected int $id = 0;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'heaven_gold_richa_ai_conversation_delete';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Delete chat #@id?', ['@id' => $this->id]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('All messages of this chat are deleted. This cannot be undone. A lead sent from this chat is not deleted (it is on the Leads page).');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('heaven_gold_richa_ai.conversation', ['id' => $this->id]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Delete chat');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, int $id = 0) {
    $exists = \Drupal::database()->select('richa_conversation', 'c')->fields('c', ['id'])->condition('id', $id)->execute()->fetchField();
    if (!$exists) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    $this->id = $id;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $db = \Drupal::database();
    $db->delete('richa_message')->condition('conversation_id', $this->id)->execute();
    $db->delete('richa_conversation')->condition('id', $this->id)->execute();
    \Drupal::logger('heaven_gold_richa_ai')->notice('Chat #@id deleted by @user.', ['@id' => $this->id, '@user' => $this->currentUser()->getAccountName()]);
    $this->messenger()->addStatus($this->t('Chat #@id deleted.', ['@id' => $this->id]));
    $form_state->setRedirect('heaven_gold_richa_ai.conversations');
  }

}
