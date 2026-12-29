<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Search;

use Drupal\Core\Entity\EntityInterface;
use Drupal\comment\CommentInterface;
use Drupal\node\NodeInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Utility\Utility;

/** Maintains the public index and its referenced content after editorial changes. */
final class PublicSearch {

  public const INDEX = 'amt_oeffentlich';

  public static function changed(EntityInterface $entity, bool $deleted = FALSE): void {
    $type = $entity->getEntityTypeId();
    if (!in_array($type, ['node', 'comment', 'paragraph', 'media', 'file', 'taxonomy_term'], TRUE)
      || !\Drupal::state()->get('amt_search_ready', FALSE)) {
      return;
    }
    $dependencies = \Drupal::keyValue('amt_search_dependency');
    if ($entity instanceof NodeInterface) {
      if ($deleted) {
        $dependencies->delete((string) $entity->id());
        return;
      }
      if (!in_array($entity->bundle(), ['page', 'article', 'literaturnachweis'], TRUE)) {
        return;
      }
      $ids = [$entity->id()];
    }
    elseif ($entity instanceof CommentInterface) {
      // Moderating a parent also changes the access result for each reply.
      \Drupal::entityTypeManager()->getAccessControlHandler('comment')->resetCache();
      if ($entity->getCommentedEntityTypeId() !== 'node') {
        return;
      }
      $ids = [$entity->getCommentedEntityId()];
      if ($original = $entity->getOriginal()) {
        $ids[] = $original->getCommentedEntityId();
      }
    }
    else {
      $key = "$type:" . $entity->id();
      $ids = array_keys(array_filter($dependencies->getAll(), static fn ($refs) => isset($refs[$key])));
    }
    if (!$ids) {
      return;
    }
    $index = Index::load(self::INDEX);
    if (!$index || !$index->status()) {
      return;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    foreach (array_unique($ids) as $nid) {
      $node = $storage->loadUnchanged($nid);
      if (!$node) {
        continue;
      }
      foreach ($node->getTranslationLanguages() as $language => $unused) {
        $translation = $node->getTranslation($language);
        $object = $translation->getTypedData();
        $id = $index->getDatasource('entity:node')->getItemId($object);
        if ($id === NULL) {
          continue;
        }
        // Remove stale words immediately, even when re-indexing later fails.
        $combined = Utility::createCombinedId('entity:node', $id);
        $index->getServerInstance()->deleteItems($index, [$combined]);
        $index->trackItemsUpdated('entity:node', [$id]);
        if (!in_array($combined, $index->indexSpecificItems([$combined => $object]), TRUE)) {
          throw new \RuntimeException('Der öffentliche Suchindex konnte nicht aktualisiert werden.');
        }
      }
    }
  }

}
