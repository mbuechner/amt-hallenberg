<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Plugin\views\row;

use Drupal\amt_inhalt\Search\PublicSearchText;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\Attribute\ViewsRow;
use Drupal\views\Plugin\views\row\RowPluginBase;

#[ViewsRow(id: 'amt_suchergebnis', title: new TranslatableMarkup('Seite mit Treffertext und PDF-Verweisen'),
  display_types: ['normal'], base: ['search_api_index_amt_oeffentlich'], register_theme: FALSE)]
final class SearchResult extends RowPluginBase {

  public function render($row) {
    if (!$row instanceof \Drupal\search_api\Plugin\views\ResultRow) {
      return [];
    }
    $node = $row->_item->getOriginalObject()->getValue();
    if (!PublicSearchText::eligible($node)) {
      return [];
    }
    $build = [
      '#cache' => ['tags' => ['search_api_list:amt_oeffentlich'], 'contexts' => ['url.query_args']],
      'title' => $node->toLink()->toRenderable(),
    ];
    $excerpt = $row->_item->getExcerpt();
    if ($excerpt) {
      $build['excerpt'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $excerpt,
        '#allowed_tags' => ['strong']];
    }
    $keywords = $this->view->getExposedInput()['keywords'] ?? '';
    $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($keywords), -1, PREG_SPLIT_NO_EMPTY);
    $urls = \Drupal::service('file_url_generator');
    foreach (PublicSearchText::collect($node)->documents as $doc) {
      foreach ($terms as $term) {
        if (mb_strlen($term) >= 2 && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/iu', $doc['text'])) {
          $build['documents']['#theme'] = 'item_list';
          $build['documents']['#items'][] = ['#type' => 'link', '#title' => $doc['label'], '#url' => $urls->generate($doc['uri'])];
          break;
        }
      }
    }
    return $build;
  }

}
