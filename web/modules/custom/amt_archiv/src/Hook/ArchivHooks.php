<?php

declare(strict_types=1);

namespace Drupal\amt_archiv\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\amt_archiv\Gliederung;

final class ArchivHooks {

  #[Hook('entity_access')]
  public function entityAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    $private = in_array($entity->getEntityTypeId(), ['node','taxonomy_term','media'], TRUE)
      && str_starts_with($entity->bundle(), 'archiv_');
    if ($entity instanceof \Drupal\file\FileInterface) {
      $private = str_starts_with((string) $entity->getFileUri(), 'private://archiv/');
    }
    if ($private) {
      return AccessResult::forbiddenIf((int) $account->id() !== 1)->cachePerUser();
    }
    return AccessResult::neutral();
  }

  #[Hook('file_download')]
  public function fileDownload($uri) {
    if (str_starts_with($uri, 'private://archiv/') || (str_starts_with($uri, 'private://styles/') && str_contains($uri, '/archiv/'))) {
      if ((int) \Drupal::currentUser()->id() !== 1) {
        return -1;
      }
      return ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
    }
  }

  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity) {
    if ($entity instanceof \Drupal\Core\Entity\ContentEntityInterface
      && $entity instanceof \Drupal\Core\Entity\EntityPublishedInterface
      && in_array($entity->getEntityTypeId(), ['node','taxonomy_term','media'], TRUE) && str_starts_with($entity->bundle(),'archiv_')) {
      if ($entity->isPublished() || ($entity->hasField('field_ar_zugang') && $entity->get('field_ar_zugang')->value !== 'privat')
          || ($entity->hasField('field_ar_download') && ($entity->get('field_ar_download')->value || $entity->get('field_ar_vorschau')->value))) {
        throw new \LogicException('Keine Veröffentlichung im Privatarchiv.');
      }
    }
  }

  #[Hook('node_presave')]
  public function nodePresave(\Drupal\node\NodeInterface $node) {
    Gliederung::validate($node);
    if ($node->bundle()==='archiv_werk' && $node->isNew()) {
      // Fortsetzung des nummerierten Quellenregisters. Reservierungen bleiben bei Löschung bestehen.
      $registry=\Drupal::keyValue('amt_archiv.kennungen');
      $last=(int)$registry->get('letzte',0);
      $labels=\Drupal::database()->select('node__field_ar_kennung','q')
        ->fields('q',['field_ar_kennung_value'])->execute()->fetchCol();
      foreach ($labels as $label) {
        if (preg_match('/^AH-([0-9]+)$/D',$label,$match)) {
          $last=max($last,(int)$match[1]);
        }
      }
      do {
        $code=sprintf('AH-%06d',++$last);
      } while (!$registry->setIfNotExists($code,$node->uuid()));
      $registry->set('letzte',$last);
      $node->field_ar_kennung=$code;
    }
    if ($node->bundle()==='archiv_exemplar') {
      if ($node->field_ar_exid->isEmpty()) {
        $node->field_ar_exid='ex:'.$node->uuid();
      }
      $source=$node->field_ar_karte->entity;
      $used=[];
      $storage=\Drupal::entityTypeManager()->getStorage('node');
      $query=$storage->getQuery()->accessCheck(FALSE)->condition('type','archiv_exemplar');
      $any=$query->orConditionGroup()->condition('field_ar_exid',$node->field_ar_exid->value);
      foreach (['vorne','hinten','detail'] as $name) {
        foreach ($node->get('field_ar_'.$name) as $scan) {
          $id = $scan->get('target_id')->getValue();
          if (!$source instanceof \Drupal\node\NodeInterface || !$source->hasField('field_ar_bilder') || isset($used[$id]) || !in_array($id,array_column($source->field_ar_bilder->getValue(),'target_id'))) {
            throw new \LogicException('Aufnahme doppelt oder fremder Postkarte zugeordnet.');
          }
          $used[$id]=$id;
        }
      }
      if ($used) {
        foreach (['vorne','hinten','detail'] as $name) {
          $any->condition('field_ar_'.$name,array_values($used),'IN');
        }
      }
      if (!$node->isNew()) {
        $query->condition('nid',$node->id(),'<>');
        if ($node->getOriginal()?->field_ar_exid->value!==$node->field_ar_exid->value) {
          throw new \LogicException('Exemplar-ID ist unveränderlich.');
        }
      }
      if ($query->condition($any)->range(0,1)->execute()) {
        throw new \LogicException('Die Kennung oder eine Aufnahme ist bereits einem Exemplar zugeordnet.');
      }
    }
    if ($node->bundle()==='archiv_fundstelle') {
      $source=$node->field_ar_werk->entity;
      $scan=$node->field_ar_aufnahme->target_id;
      if (!$node->field_ar_exemplar->isEmpty()) {
        $ex=$node->field_ar_exemplar->entity;
        if (!$ex instanceof \Drupal\node\NodeInterface || $ex->bundle()!=='archiv_exemplar' || $ex->field_ar_karte->target_id!=$source?->id()
            || ($scan && !in_array($scan,array_column(array_merge($ex->field_ar_vorne->getValue(),
               $ex->field_ar_hinten->getValue(),$ex->field_ar_detail->getValue()),'target_id')))) {
          throw new \LogicException('Exemplar, Quelle und Aufnahme müssen zusammengehören.');
        }
      }
      if (!$source instanceof \Drupal\node\NodeInterface || !in_array($source->bundle(),Gliederung::SOURCES,TRUE)
          || trim((string)$node->field_ar_stelle->value)===''
          || ($scan && (!$source->hasField('field_ar_bilder') ||
            !in_array($scan,array_column($source->field_ar_bilder->getValue(),'target_id'))))) {
        throw new \LogicException('Eine Fundstelle braucht eine Quelle und eine genaue Stelle. Die Aufnahme muss zu dieser Quelle gehören.');
      }
    }
    if ($node->bundle()==='archiv_aussage') {
      foreach (['beleg','subjekt','praedikat','wortlaut','sicherheit'] as $name) {
        if ($node->get('field_ar_'.$name)->isEmpty()) {
          throw new \LogicException('Unvollständige Forschungsaussage.');
        }
      }
      foreach ($node->field_ar_beleg as $beleg) {
        if ($beleg->get('entity')->getValue()?->bundle()!=='archiv_fundstelle') {
          throw new \LogicException('Fundstelle fehlt.');
        }
      }
    }
  }

  /** Beim Anlegen aus dem Bestand nur die passenden Beziehungen vorbelegen. */
  #[Hook('node_create')]
  public function nodeCreate(\Drupal\node\NodeInterface $node) {
    if (PHP_SAPI==='cli' || (int)\Drupal::currentUser()->id()!==1) {
      return;
    }
    $fields=match($node->bundle()) {
      'archiv_ausgabe'=>['werk'],
      'archiv_exemplar'=>['karte','ausgabe'],
      'archiv_bestandteil'=>['exemplar','folge'],
      'archiv_digitalisat'=>['teil'],
      'archiv_fundstelle'=>['werk','exemplar','teil','fassung'],
      default=>[],
    };
    foreach ($fields as $field) {
      $id=\Drupal::request()->query->getInt($field);
      if ($id>0 && $node->hasField('field_ar_'.$field) && $node->get('field_ar_'.$field)->isEmpty()) {
        $node->set('field_ar_'.$field,$id);
      }
    }
  }

  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(&$form,\Drupal\Core\Form\FormStateInterface $state) {
    $object = $state->getFormObject();
    if (!$object instanceof \Drupal\Core\Entity\EntityFormInterface) {
      return;
    }
    $node = $object->getEntity();
    if (!$node instanceof \Drupal\node\NodeInterface || !str_starts_with($node->bundle(),'archiv_')) {
      return;
    }
    foreach (['status','promote','sticky','path','uid','created'] as $name) {
      if (isset($form[$name])) {
        $form[$name]['#access']=FALSE;
      }
    }
    $form['archiv_info']=['#type'=>'item','#weight'=>-20,
      '#plain_text'=>'Privates Archiv. Angaben zu Sichtbarkeit und Downloads bewirken keine Freigabe.'];
    if ($node->bundle() === 'archiv_item' && isset($form['field_ar_motiv']['widget']['#options'])) {
      $widget = &$form['field_ar_motiv']['widget'];
      $this->motivoptionen($widget['#options']);
      $widget['#size'] = 10;
      $widget['#description'] = t('Für mehrere Motive beim Auswählen die Strg-Taste oder auf dem Mac die Befehlstaste gedrückt halten.');
    }
    if ($node->hasField('field_ar_teilid') && !$node->field_ar_teilid->isEmpty()) {
      foreach (['teilart','folge','exemplar'] as $field) {
        $form['field_ar_'.$field]['#access']=FALSE;
      }
    }
    if ($node->bundle()==='archiv_digitalisat' && !$node->isNew() &&
        $node->field_ar_darstellung->value==='transkription' && (int) \Drupal::currentUser()->id()===1) {
      $part=$node->field_ar_teil->entity;
      $key = $part instanceof \Drupal\node\NodeInterface ? $part->field_ar_teilid->value : NULL;
      $record=$key ? \Drupal::keyValue('amt_archiv.lesungen')->get($key) : NULL;
      if ($record && ($record['nid'] ?? NULL)==$node->id() && $part->access('view')) {
        foreach (['teil','darstellung','datei','sicht','angebot'] as $field) {
          $form['field_ar_'.$field]['#access']=FALSE;
        }
        $form['lesevorlage']=['#type'=>'container','#weight'=>3,'#cache'=>['max-age'=>0]];
        $media = $part->field_ar_aufnahme->entity;
        if ($media instanceof \Drupal\media\MediaInterface && $media->hasField('field_ar_scan')
          && $media->access('view') && ($scan = $media->field_ar_scan->entity) instanceof \Drupal\file\FileInterface
          && $scan->access('download')) {
          $form['lesevorlage']['bild'] = [
            '#theme' => 'image',
            '#uri' => $scan->getFileUri(),
            '#alt' => $part->label(),
            '#attributes' => ['style' => 'max-width:100%;height:auto'],
          ];
        }
        $form['lesevorlage']['hinweis']=['#plain_text'=>'Nachricht mit Datum, Anrede und Unterschrift. Unsichere Wörter in eckigen Klammern lassen.'];
        $form['revision']['#default_value']=TRUE;
      }
    }
    $form['#validate'][] = [self::class, 'formCheck'];
  }

  public static function formCheck(array &$form, \Drupal\Core\Form\FormStateInterface $state) {
    if ($state->hasAnyErrors() || $state->getLimitValidationErrors()!==FALSE) {
      return;
    }
    try {
      Gliederung::validate($state->getFormObject()->buildEntity($form,$state));
    }
    catch (\LogicException $e) {
      $state->setErrorByName('title',$e->getMessage());
    }
  }

  /** Auch in Views, Autovervollständigungen und Trefferzahlen die privaten Einträge auslassen. */
  #[Hook('query_alter')]
  public function queryAlter(\Drupal\Core\Database\Query\AlterableInterface $query) {
    if ((int) \Drupal::currentUser()->id()===1 ||
        !($query instanceof \Drupal\Core\Database\Query\SelectInterface)) {
      return;
    }
    $types=['node'=>['node_field_data','type'],'taxonomy_term'=>['taxonomy_term_field_data','vid'],
      'media'=>['media_field_data','bundle'],'file'=>['file_managed','uri']];
    foreach ($types as $type=>[$table,$column]) {
      if (!$query->hasTag($type.'_access') && !$query->hasTag('views')) {
        continue;
      }
      foreach ($query->getTables() as $alias=>$info) {
        if (!in_array($info['table'],[$table,$type==='taxonomy_term'?'taxonomy_term_data':$type],TRUE)) {
          continue;
        }
        $prefix=$type==='file'?'private://archiv/':'archiv_';
        $query->condition("$alias.$column",\Drupal::database()->escapeLike($prefix).'%','NOT LIKE');
        break;
      }
    }
  }

  #[Hook('entity_create_access')]
  public function entityCreateAccess(AccountInterface $account,array $context,$bundle) {
    if (is_string($bundle) && str_starts_with($bundle,'archiv_')) {
      return AccessResult::forbiddenIf((int)$account->id()!==1)->cachePerUser();
    }
    return AccessResult::neutral();
  }

  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$types) {
    if ($types['node']->getHandlerClass('access')===\Drupal\node\NodeAccessControlHandler::class) {
      $types['node']->setHandlerClass('access',\Drupal\amt_archiv\ArchivNodeAccess::class);
    }
  }

  /** Auch andere Search-API-Verbraucher dürfen den privaten Index nicht abfragen. */
  #[Hook('search_api_query_alter')]
  public function searchApiQueryAlter(\Drupal\search_api\Query\QueryInterface $query) {
    if ($query->getIndex()->id() === 'archiv_objekte' && (int) \Drupal::currentUser()->id() !== 1) {
      $query->abort();
    }
  }

  /** Ergänzt die konfigurierten Felder um die gruppierten Seiten des Objekts. */
  #[Hook('node_view')]
  public function nodeView(array &$build, \Drupal\node\NodeInterface $node, \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display, $view_mode) {
    if ($node->bundle() === 'archiv_item' && !$node->isNew() && in_array($view_mode, ['teaser', 'full'], TRUE)
        && (int) \Drupal::currentUser()->id() === 1) {
      \Drupal\amt_archiv\Objektanzeige::build($build, $node, $view_mode === 'teaser');
    }
  }

  /** Je Trefferseite nur die ersten Medien und Dateien gebündelt laden. */
  #[Hook('views_pre_render')]
  public function viewsPreRender(\Drupal\views\ViewExecutable $view) {
    if ($view->id() !== 'archiv_objekte' || (int) \Drupal::currentUser()->id() !== 1) {
      return;
    }
    $ids = [];
    foreach ($view->result as $row) {
      $id = ($row->_object ?? NULL)?->getValue()?->field_ar_bilder->target_id;
      if ($id) {
        $ids[$id] = $id;
      }
    }
    if ($ids) {
      $media = \Drupal::entityTypeManager()->getStorage('media')->loadMultiple($ids);
      $files = array_filter(array_map(fn($image) => $image->field_ar_scan->target_id, $media));
      \Drupal::entityTypeManager()->getStorage('file')->loadMultiple($files);
    }
  }

  /** Themen als native Optionsgruppen. Später angelegte Begriffe bleiben wählbar. */
  private function motivoptionen(array &$options): void {
    $config = \Drupal::state()->get('amt_archiv.motivfilter');
    if (!$config) {
      return;
    }
    $grouped = [];
    foreach ($config['gruppen'] as $label => $ids) {
      $members = array_intersect_key($options, array_flip($ids));
      if ($members) {
        $grouped[$label] = $members;
        $options = array_diff_key($options, $members);
      }
    }
    $options = array_diff_key($options, array_flip($config['archiviert'])) + $grouped;
  }

  /** Gleiche Motivliste in der Objektsuche und im Bearbeitungsformular. */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(&$form, \Drupal\Core\Form\FormStateInterface $state): void {
    if ($state->get('view')?->id() === 'archiv_objekte' && isset($form['motiv']['#options'])) {
      $this->motivoptionen($form['motiv']['#options']);
    }
  }

}
