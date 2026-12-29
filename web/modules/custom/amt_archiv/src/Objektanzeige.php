<?php

namespace Drupal\amt_archiv;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\node\NodeInterface;

/** Verknüpft die Drupal-Anzeigemodi mit den Seiten eines Exemplars. */
final class Objektanzeige {

  public static function build(array &$build, NodeInterface $node, bool $teaser): void {
    $style = $teaser ? 'archiv_klein' : 'archiv_lesen';
    $cache = CacheableMetadata::createFromRenderArray($build)
      ->addCacheContexts(['user', 'url.query_args', 'route'])
      ->addCacheableDependency(ImageStyle::load($style));
    $query = array_intersect_key(\Drupal::request()->query->all(),
      array_flip(['suche', 'art', 'motiv', 'sort_by', 'sort_order', 'page']));
    $code = $node->field_ar_kennung->value;
    $info = [
      'code' => $code,
      'title' => preg_match('/^Objekt #\d+$/D', $node->label()) ? '' : $node->label(),
      'detail' => $node->toUrl('canonical', ['query' => $query]),
      'back' => Url::fromRoute('view.archiv_objekte.page_1', [], ['query' => $query, 'fragment' => $code]),
      'edit' => $node->access('update') ? $node->toUrl('edit-form', ['query' => \Drupal::destination()->getAsArray()]) : NULL,
      'count' => $node->field_ar_bilder->count(),
    ];
    $media = $teaser ? array_filter([$node->field_ar_bilder->entity]) : $node->field_ar_bilder->referencedEntities();
    $photos = [];
    $files = array_filter(array_map(fn($image) => $image->field_ar_scan->target_id, $media));
    if (!$teaser && $files) {
      \Drupal::entityTypeManager()->getStorage('file')->loadMultiple($files);
    }
    $context = [];
    if (!$teaser) {
      foreach (['typ', 'ort', 'motiv'] as $name) {
        foreach ($node->get('field_ar_' . $name)->referencedEntities() as $term) {
          $cache->addCacheableDependency($term);
          if ($term->access('view')) {
            $context[] = $term->label();
          }
        }
      }
    }
    foreach ($media as $image) {
      $scan = $image->field_ar_scan;
      $file = $scan->entity;
      if (!$image->access('view') || !$file || !str_starts_with($file->getFileUri(), 'private://archiv/')) {
        continue;
      }
      $cache->addCacheableDependency($image)->addCacheableDependency($file);
      $photos[$image->id()] = [
        'image' => [
          '#theme' => 'image_style', '#style_name' => $style,
          '#uri' => $file->getFileUri(), '#width' => $scan->width, '#height' => $scan->height,
          // Beim Vorschaulink steht derselbe Kontext bereits im Linktext.
          '#alt' => $scan->alt ?: ($context ? 'Scan zum Objekt ' . implode(', ', $context) : ''),
          '#attributes' => ['loading' => 'lazy', 'decoding' => 'async'],
        ],
        'url' => \Drupal::service('file_url_generator')->generate($file->getFileUri()),
      ];
    }
    if ($teaser) {
      $info['preview'] = reset($photos)['image'] ?? NULL;
    }
    else {
      // Änderungen an Seiten, Texten und Exemplaren invalidieren die Gesamtansicht.
      $cache->addCacheTags(['node_list:archiv_exemplar', 'node_list:archiv_bestandteil', 'node_list:archiv_digitalisat']);
      [$info['copies'], $info['photos']] = Gliederung::copies($node->id(), $photos);
    }
    $cache->applyTo($build);
    $build['#archiv'] = $info;
  }
}
