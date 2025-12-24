<?php

namespace Drupal\views_mailer\Plugin\Action;

use Drupal\Core\Action\ActionBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Utility\Token;
use Drupal\Core\Mail\MailManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\user\UserInterface;
use Drupal\Core\Entity\EntityOwnerInterface;
use Drupal\node\NodeInterface;

/**
 * Sends a custom email to users, subscribers (nodes), or entity authors.
 *
 * @Action(
 * id = "views_mailer_send_custom_email",
 * label = @Translation("Send custom email (Views Mailer)"),
 * )
 */
class SendCustomEmail extends ActionBase implements ContainerFactoryPluginInterface, PluginFormInterface {

  protected $mailManager;
  protected $token;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, MailManagerInterface $mail_manager, Token $token) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->mailManager = $mail_manager;
    $this->token = $token;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('plugin.manager.mail'),
      $container->get('token')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function execute($entity = NULL) {
    $email = NULL;
    $langcode = \Drupal::languageManager()->getDefaultLanguage()->getId();
    $token_data = [];

    // 1. Check if entity is a User
    if ($entity instanceof UserInterface) {
      $email = $entity->getEmail();
      $langcode = $entity->getPreferredLangcode();
      $token_data['user'] = $entity;
    }
    // 2. Check if entity is a "Newsletter Subscriber" Node
    elseif ($entity instanceof NodeInterface && $entity->getType() === 'newsletter_subscriber') {
      if ($entity->hasField('field_mail') && !$entity->get('field_mail')->isEmpty()) {
        $email = $entity->get('field_mail')->value;
        $token_data['node'] = $entity;
      }
    }
    // 3. Fallback: Check if entity has an Owner (Author)
    elseif ($entity instanceof EntityOwnerInterface) {
      $user = $entity->getOwner();
      if ($user) {
        $email = $user->getEmail();
        $langcode = $user->getPreferredLangcode();
        $token_data['user'] = $user;
        $token_data[$entity->getEntityTypeId()] = $entity;
      }
    }

    if (empty($email)) {
      return;
    }

    // 4. Get Configuration
    $subject_raw = $this->configuration['subject'] ?? '';
    $body_raw = $this->configuration['message'] ?? '';

    // 5. Replace Tokens
    $subject = $this->token->replace($subject_raw, $token_data, ['clear' => TRUE]);
    $body = $this->token->replace($body_raw, $token_data, ['clear' => TRUE]);

    // 6. Convert newlines to HTML
    $body_html = nl2br($body);

    // 7. Send Mail
    $params = [
      'subject' => $subject,
      'message' => $body_html,
    ];

    $this->mailManager->mail('views_mailer', 'send_post', $email, $langcode, $params);
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = $object->access('view', $account, TRUE);
    return $return_as_object ? $result : $result->isAllowed();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#default_value' => $this->configuration['subject'] ?? '',
      '#required' => TRUE,
    ];

    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message Body'),
      '#default_value' => $this->configuration['message'] ?? '',
      '#required' => TRUE,
    ];
    
    if (\Drupal::moduleHandler()->moduleExists('token')) {
      $form['token_tree'] = [
        '#theme' => 'token_tree_link',
        '#token_types' => ['user', 'node'],
      ];
    }

    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {}

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['subject'] = $form_state->getValue('subject');
    $this->configuration['message'] = $form_state->getValue('message');
  }
}