<?php
namespace Drupal\amt_archiv;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeAccessControlHandler;

/** Die Drupal-Berechtigung „bypass node access“ schließt das Privatarchiv nicht ein. */
final class ArchivNodeAccess extends NodeAccessControlHandler {
  public function access(EntityInterface $entity, $operation, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    if (str_starts_with($entity->bundle(),'archiv_') && (int)($account ?? \Drupal::currentUser())->id()!==1) {
      return $return_as_object ? AccessResult::forbidden()->cachePerUser() : FALSE;
    }
    return parent::access($entity,$operation,$account,$return_as_object);
  }
}
