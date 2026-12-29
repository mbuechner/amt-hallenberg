<?php

declare(strict_types=1);

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Field\FieldPurger;
use Drupal\Core\Utility\UpdateException;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;

/**
 * Migrate body fields with unused summaries to long formatted text.
 */
function amt_inhalt_post_update_body_text_long(): void {
  $storage = FieldStorageConfig::load('node.body');
  if (!$storage || $storage->getType() !== 'text_with_summary') {
    return;
  }

  // Preserve all language versions and revision IDs without resaving nodes.
  $db = \Drupal::database();
  $tables = ['node__body', 'node_revision__body'];
  $read = static function (string $table) use ($db): array {
    $rows = $db->select($table, 'b')->fields('b')->execute()->fetchAll(FetchAs::Associative);
    foreach ($rows as &$row) {
      if (($row['body_summary'] ?? '') !== '') {
        throw new UpdateException('Separate summaries must be migrated before replacing node.body.');
      }
      unset($row['body_summary']);
      ksort($row);
    }
    sort($rows);
    return $rows;
  };

  $values = array_map($read, $tables);
  $definition = $storage->toArray();
  $fields = $displays = [];
  $manager = \Drupal::entityTypeManager();
  foreach ($storage->getBundles() as $bundle) {
    $fields[] = FieldConfig::load("node.$bundle.body")->toArray();
    foreach (['entity_form_display', 'entity_view_display'] as $type) {
      $items = $manager->getStorage($type)->loadByProperties([
        'targetEntityType' => 'node',
        'bundle' => $bundle,
      ]);
      foreach ($items as $item) {
        $displays[$type][$item->id()] = $item->getComponent('body');
      }
    }
  }

  // Field storage types are immutable. Keep a recovery copy across SQL DDL.
  $recovery = \Drupal::keyValue('amt_inhalt.updates');
  if (!$recovery->setIfNotExists('node.body', compact('definition', 'fields', 'displays', 'values'))) {
    throw new UpdateException('Check the existing node.body migration backup.');
  }
  $id = $storage->getUniqueStorageIdentifier();
  $storage->delete();
  \Drupal::service(FieldPurger::class)->purgeBatch(count($values[1]) + 1, $id);
  $definition['type'] = 'text_long';
  $definition['module'] = 'text';
  FieldStorageConfig::create($definition)->save();
  foreach ($fields as $field) {
    $field['field_type'] = 'text_long';
    unset($field['settings']['display_summary'], $field['settings']['required_summary']);
    FieldConfig::create($field)->save();
  }
  foreach ($tables as $i => $table) {
    foreach ($values[$i] as $row) {
      $db->insert($table)->fields($row)->execute();
    }
    if ($read($table) !== $values[$i]) {
      throw new UpdateException("Data mismatch in $table.");
    }
  }
  foreach ($displays as $type => $components) {
    foreach ($components as $name => $component) {
      $display = $manager->getStorage($type)->load($name);
      if ($component === NULL) {
        $display->removeComponent('body');
      }
      else {
        $component['type'] = match ($component['type']) {
          'text_textarea_with_summary' => 'text_textarea',
          'text_summary_or_trimmed' => 'text_trimmed',
          default => $component['type'],
        };
        unset($component['settings']['summary_rows'], $component['settings']['show_summary']);
        $display->setComponent('body', $component);
      }
      $display->save();
    }
  }
  $recovery->delete('node.body');
}
