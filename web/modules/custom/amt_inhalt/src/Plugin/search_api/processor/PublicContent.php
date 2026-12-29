<?php

declare(strict_types=1);

namespace Drupal\amt_inhalt\Plugin\search_api\processor;

use Drupal\amt_inhalt\Search\PublicSearchText;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api\Attribute\SearchApiProcessor;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\Processor\ProcessorProperty;

#[SearchApiProcessor(
  id: 'amt_oeffentlicher_inhalt',
  label: new TranslatableMarkup('Öffentliche Abschnitte, Kommentare und Dokumente'),
  stages: ['add_properties' => 0, 'alter_items' => 10],
)]
final class PublicContent extends ProcessorPluginBase {

  public function getPropertyDefinitions(?DatasourceInterface $datasource = NULL) {
    return $datasource ? [] : ['amt_oeffentlicher_inhalt' => new ProcessorProperty([
      'label' => $this->t('Öffentlicher Seiteninhalt'), 'type' => 'string',
      'processor_id' => $this->getPluginId(), 'is_list' => TRUE,
    ])];
  }

  public function alterIndexedItems(array &$items) {
    foreach ($items as $id => $item) {
      if (!PublicSearchText::eligible($item->getOriginalObject()->getValue())) {
        unset($items[$id]);
      }
    }
  }

  public function addFieldValues(ItemInterface $item) {
    $fields = $this->getFieldsHelper()->filterForPropertyPath($item->getFields(FALSE), NULL, 'amt_oeffentlicher_inhalt');
    if (!$fields) {
      return;
    }
    $node = $item->getOriginalObject()->getValue();
    $text = PublicSearchText::collect($node);
    foreach ($fields as $field) {
      foreach ($text->passages as $passage) {
        $field->addValue($passage);
      }
    }
    $dependencies = \Drupal::keyValue('amt_search_dependency');
    if ($dependencies->get((string) $node->id()) !== $text->dependencies) {
      $dependencies->set((string) $node->id(), $text->dependencies);
    }
  }

}
