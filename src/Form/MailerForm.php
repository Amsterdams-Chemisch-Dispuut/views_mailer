<?php

namespace Drupal\views_mailer\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\Entity\Node;
use Drupal\views\Views;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class MailerForm extends FormBase {

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $currentUser;

  /**
   * Constructs a new MailerForm.
   */
  public function __construct(AccountInterface $current_user) {
    $this->currentUser = $current_user;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('current_user')
    );
  }

  public function getFormId() {
    return 'views_mailer_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $node_types = \Drupal::entityTypeManager()->getStorage('node_type')->loadMultiple();
    $options = [];
    foreach ($node_types as $node_type) {
      $options[$node_type->id()] = $node_type->label();
    }

    $selected_type = $form_state->getValue('content_type') ?: key($options);

    $form['content_type'] = [
      '#type' => 'select',
      '#title' => $this->t('1. Select Content Type'),
      '#options' => $options,
      '#default_value' => $selected_type,
      '#ajax' => [
        'callback' => '::updateEntityAutocomplete',
        'wrapper' => 'entity-autocomplete-wrapper',
        'event' => 'change',
      ],
      '#required' => TRUE,
    ];

    $form['entity_wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'entity-autocomplete-wrapper'],
    ];

    $form['entity_wrapper']['node_id'] = [
      '#type' => 'entity_autocomplete',
      '#target_type' => 'node',
      '#selection_settings' => ['target_bundles' => [$selected_type]],
      '#title' => $this->t('2. Select the @type to send', ['@type' => $options[$selected_type]]),
      '#required' => TRUE,
    ];

    $views = Views::getEnabledViews();
    $view_options = [];
    foreach ($views as $view) {
       $view_options[$view->id()] = $view->label();
    }

    $form['view_id'] = [
      '#type' => 'select',
      '#title' => $this->t('3. Select Recipient View'),
      '#options' => $view_options,
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send Emails to All'),
      '#button_type' => 'primary',
    ];

    $form['actions']['test_email'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send Test to Myself'),
      '#limit_validation_errors' => [['content_type'], ['node_id']],
    ];

    return $form;
  }

  public function updateEntityAutocomplete(array &$form, FormStateInterface $form_state) {
    return $form['entity_wrapper'];
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement();
    $nid = $form_state->getValue('node_id');

    // 1. HANDLE TEST EMAIL
    if ($trigger['#parents'][0] === 'test_email') {
      $test_email = $this->currentUser->getEmail();
      $context = []; // Mock context
      
      self::sendBatchEmail($test_email, $nid, $context);
      
      $this->messenger()->addStatus($this->t('Test email sent to @email.', ['@email' => $test_email]));
      return;
    }

    // 2. HANDLE BATCH EMAILS
    $view_id = $form_state->getValue('view_id');
    $view = Views::getView($view_id);
    if (!$view) return;

    $view->execute();

    $operations = [];
    foreach ($view->result as $row) {
      $user = $row->_entity; 
      if ($user && method_exists($user, 'getEmail') && !empty($user->getEmail())) {
        $operations[] = [
          '\Drupal\views_mailer\Form\MailerForm::sendBatchEmail',
          [$user->getEmail(), $nid]
        ];
      }
    }

    if (empty($operations)) {
        $this->messenger()->addWarning($this->t('No recipients found.'));
        return;
    }

    batch_set([
      'title' => $this->t('Sending Emails...'),
      'operations' => $operations,
      'finished' => '\Drupal\views_mailer\Form\MailerForm::batchFinished',
    ]);
  }

  public static function sendBatchEmail($to, $nid, &$context) {
    $renderer = \Drupal::service('renderer');
    $mailManager = \Drupal::service('plugin.manager.mail');
    
    if (!isset($context['results']['processed'])) {
      $context['results']['processed'] = 0;
    }

    $node = Node::load($nid);
    if (!$node) return;

    $rendered_html = $renderer->executeInRenderContext(new RenderContext(), function () use ($node, $renderer) {
      $view_builder = \Drupal::entityTypeManager()->getViewBuilder('node');
      $build = $view_builder->view($node, 'full'); 
      return (string) $renderer->render($build);
    });

    $params = [
      'subject' => '[TEST] ' . $node->getTitle(),
      'message' => $rendered_html,
    ];

    $result = $mailManager->mail('views_mailer', 'send_post', $to, 'en', $params, NULL, TRUE);

    if ($result['result'] === TRUE) {
      $context['results']['processed']++;
    }
  }

  public static function batchFinished($success, $results, $operations) {
    if ($success) {
      \Drupal::messenger()->addMessage(t('Successfully sent @count emails.', ['@count' => $results['processed'] ?? 0]));
    }
  }
}