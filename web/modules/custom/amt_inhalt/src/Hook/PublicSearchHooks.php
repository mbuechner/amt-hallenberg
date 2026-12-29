<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\amt_inhalt\Search\PublicSearch;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Form\FormStateInterface;

final class PublicSearchHooks {

  #[Hook('entity_insert')]
  #[Hook('entity_update')]
  public function changed(EntityInterface $entity): void {
    PublicSearch::changed($entity);
  }

  #[Hook('entity_delete')]
  public function deleted(EntityInterface $entity): void {
    PublicSearch::changed($entity, TRUE);
  }

  #[Hook('form_views_exposed_form_alter')]
  public function exposedForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->get('view')?->id() === 'typolight_suche' && isset($form['query_type'])) {
      $form['query_type']['#title'] = 'Mehrere Begriffe';
      $form['query_type']['#options'] = ['and' => 'Alle Wörter', 'or' => 'Mindestens eines der Wörter'];
    }
  }

}
