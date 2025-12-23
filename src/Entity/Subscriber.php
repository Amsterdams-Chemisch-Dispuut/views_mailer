<?php

namespace Drupal\views_mailer\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Defines the Subscriber entity.
 *
 * @ContentEntityType(
 * id = "views_mailer_subscriber",
 * label = @Translation("Subscriber"),
 * base_table = "views_mailer_subscriber",
 * admin_permission = "administer site configuration",
 * entity_keys = {
 * "id" = "id",
 * "label" = "email",
 * "uuid" = "uuid",
 * },
 * handlers = {
 * "views_data" = "Drupal\views\EntityViewsData",
 * "form" = {
 * "default" = "Drupal\Core\Entity\ContentEntityForm",
 * "add" = "Drupal\Core\Entity\ContentEntityForm",
 * "edit" = "Drupal\Core\Entity\ContentEntityForm",
 * "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 * },
 * "route_provider" = {
 * "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 * },
 * },
 * links = {
 * "canonical" = "/admin/content/subscriber/{views_mailer_subscriber}",
 * "add-form" = "/admin/content/subscriber/add",
 * "edit-form" = "/admin/content/subscriber/{views_mailer_subscriber}/edit",
 * "delete-form" = "/admin/content/subscriber/{views_mailer_subscriber}/delete",
 * "collection" = "/admin/content/subscriber",
 * }
 * )
 */
class Subscriber extends ContentEntityBase implements ContentEntityInterface {

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email'))
      ->setDescription(t('The email of the subscriber.'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['weight' => 1]);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setDescription(t('The name of the subscriber (optional).'))
      ->setSettings(['max_length' => 255])
      ->setDefaultValue('')
      ->setDisplayOptions('form', ['weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', ['weight' => 2]);
      
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    return $fields;
  }
}