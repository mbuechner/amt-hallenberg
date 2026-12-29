<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\views\Views;

/** Rebuilds the literature lists and news archive at their historical positions. */
final class PublicationViews {

  public function __construct(private readonly EntityRepositoryInterface $entities) {}

  #[Hook('preprocess_node')]
  public function attributeNews(array &$variables): void {
    $node = $variables['elements']['#node'];
    if ($node->bundle() === 'article' && $node->hasField('field_autor') && !$node->field_autor->isEmpty()) {
      // The named historical author and date are available as editable fields.
      // The Drupal owner is the administrative import account.
      $variables['display_submitted'] = FALSE;
    }
  }

  #[Hook('paragraph_view')]
  public function embedPublications(array &$build, ParagraphInterface $section): void {
    if ($section->bundle() !== 'funktion' || !$section->isPublished()) {
      return;
    }
    $target = $section->get('field_funktionsziel')->value;
    if ($target === 'tl_module:53') {
      $build['nachrichten'] = Views::getView('typolight_nachrichten')->buildRenderable('embed_1');
    }
    elseif (preg_match('/^tl_module:\d+;tl_literature_category:(\d+)$/D', $target ?? '', $match)) {
      $term = $this->entities->loadEntityByUuid('taxonomy_term', \Drupal::state()->get('amt_inhalt.kategorien')[$match[1]]);
      if ($term) {
        $build['literatur'] = Views::getView('typolight_literatur')->buildRenderable('embed_1', [$term->id()]);
        CacheableMetadata::createFromRenderArray($build)->addCacheableDependency($term)->applyTo($build);
      }
    }
  }

}
