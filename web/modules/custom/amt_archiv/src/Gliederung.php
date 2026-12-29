<?php
namespace Drupal\amt_archiv;

use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Beziehungen und Sichtbarkeit im privaten Bestand. */
final class Gliederung {
  const SOURCES=['archiv_item','katalogpublikation','literaturnachweis','archiv_werk'];
  const PARTS=['vorne'=>'Vorderseite','hinten'=>'Rückseite','einband'=>'Einband','umschlag'=>'Umschlag',
    'titel'=>'Titelblatt','vorwort'=>'Vorwort','verzeichnis'=>'Inhaltsverzeichnis','seite'=>'Seite',
    'blatt'=>'Blatt','beilage'=>'Beilage','karte'=>'Faltkarte','deckel'=>'Rückdeckel','detail'=>'Detail','sonstiges'=>'Sonstiges'];
  const FORMATS=['original'=>'Originalscan','web'=>'Webansicht','vorschau'=>'Vorschau','detail'=>'Detailaufnahme',
    'ocr'=>'OCR-Text','transkription'=>'Transkription'];
  const LEVELS=['privat'=>0,'eingeschraenkt'=>1,'oeffentlich'=>2];

  public static function children(string $type,string $field,int $id,?string $sort=NULL): array {
    $storage=\Drupal::entityTypeManager()->getStorage('node');
    $query=$storage->getQuery()->accessCheck(FALSE)->condition('type','archiv_'.$type)->condition('field_ar_'.$field,$id);
    if ($sort) {
      $query->sort('field_ar_'.$sort);
    }
    return $storage->loadMultiple($query->sort('nid')->execute());
  }

  public static function copies(int $card, array $photos): array {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type','archiv_exemplar')
      ->condition('field_ar_karte',$card)->sort('field_ar_position')->sort('nid')->execute();
    // Pro Ebene gemeinsam laden, auch bei Karten mit vielen Exemplaren.
    $parts = $texts = $keys = $copies = [];
    if ($ids) {
      $partIds = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'archiv_bestandteil')
        ->condition('field_ar_exemplar', array_values($ids), 'IN')->sort('field_ar_folge')->sort('nid')->execute();
      foreach ($storage->loadMultiple($partIds) as $part) {
        $parts[$part->field_ar_exemplar->target_id][] = $part;
        $keys[] = $part->field_ar_teilid->value;
      }
      if ($partIds) {
        $textIds = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'archiv_digitalisat')
          ->condition('field_ar_teil', array_values($partIds), 'IN')
          ->condition('field_ar_darstellung', 'transkription')->sort('nid')->execute();
        foreach ($storage->loadMultiple($textIds) as $text) {
          $texts[$text->field_ar_teil->target_id][] = $text;
        }
      }
    }
    $logs = array_filter($keys) ? \Drupal::keyValue('amt_archiv.lesungen')->getMultiple(array_filter($keys)) : [];
    foreach ($storage->loadMultiple($ids) as $copy) {
      if (!$copy->access('view')) {
        throw new NotFoundHttpException();
      }
      $images = [];
      foreach ($parts[$copy->id()] ?? [] as $part) {
        $id=$part->field_ar_aufnahme->target_id;
        if (!$id) {
          continue;
        }
        if (!$part->access('view') || !isset($photos[$id])) {
          throw new NotFoundHttpException();
        }
        $log=$logs[$part->field_ar_teilid->value] ?? NULL;
        $images[]=['side'=>Gliederung::PARTS[$part->field_ar_teilart->value],
          'part'=>$part->id(),'texts'=>Lesungen::texts($part, $texts[$part->id()] ?? []),'number'=>$log['n'] ?? NULL,'compare'=>$log['vergleich'] ?? NULL,
          'note'=>$log && empty($log['nid']) ? Lesungen::LABELS[$log['status']] : NULL]+$photos[$id];
        unset($photos[$id]);
      }
      $notes = [];
      foreach (['signatur','stempel','versand','standort','zustand','herkunft','handschrift'] as $name) {
        $field = $copy->get('field_ar_'.$name);
        if (!$field->isEmpty()) {
          $notes[(string) $field->getFieldDefinition()->getLabel()] = $field->value;
        }
      }
      $copies[] = ['edit'=>$copy->access('update') ? $copy->toUrl('edit-form',['query'=>\Drupal::destination()->getAsArray()]) : NULL,
        'id'=>$copy->uuid(), 'title'=>$copy->label(), 'photos'=>$images,
        'notes'=>$notes, 'check'=>$copy->field_ar_mehrfach->value,
        'inferred'=>$copy->field_ar_seitenbeleg->value==='scanregel'];
    }
    return [$copies,$photos];
  }

  private static function check(bool $ok,string $message): void {
    if (!$ok) {
      throw new \LogicException($message);
    }
  }

  private static function parent(NodeInterface $n,string $field,array $types): NodeInterface {
    $p=$n->get('field_ar_'.$field)->entity;
    self::check($p && in_array($p->bundle(),$types,TRUE),'Übergeordneter Eintrag fehlt oder hat den falschen Typ.');
    return $p;
  }

  public static function validate(NodeInterface $n): void {
    $type=$n->bundle();
    if (!in_array($type,['archiv_werk','archiv_ausgabe','archiv_exemplar','archiv_bestandteil','archiv_digitalisat','archiv_fundstelle'],TRUE)) {
      return;
    }
    if (!$n->isNew() && ($old=$n->getOriginal())) {
      foreach (['karte','werk','ausgabe','teil','exemplar','aufnahme','teilid','exid','kennung'] as $name) {
        $key='field_ar_'.$name;
        if ($type!=='archiv_fundstelle' && $n->hasField($key) && !$old->get($key)->isEmpty()) {
          self::check($n->get($key)->equals($old->get($key)),'Bestehende Zuordnung und Kennung beibehalten.');
        }
      }
    }
    if ($type==='archiv_ausgabe') {
      self::parent($n,'werk',self::SOURCES);
    }
    if ($type==='archiv_exemplar') {
      $source=self::parent($n,'karte',self::SOURCES);
      if (!$n->field_ar_ausgabe->isEmpty()) {
        $edition=self::parent($n,'ausgabe',['archiv_ausgabe']);
        self::check($edition->field_ar_werk->target_id==$source->id(),'Diese Ausgabe gehört zu einem anderen Werk.');
      }
      $url=$n->field_ar_katalog->value;
      self::check(!$url || (filter_var($url,FILTER_VALIDATE_URL) && str_starts_with($url,'https://')),'Bitte einen vollständigen HTTPS-Link verwenden.');
      $pdf=$n->field_ar_pdf->entity;
      self::check($n->field_ar_pdf->isEmpty() || ($pdf instanceof \Drupal\file\FileInterface && $pdf->getMimeType()==='application/pdf' &&
        str_starts_with($pdf->getFileUri(),'private://archiv/werke/')),'Nur ein privates Gesamt-PDF ist zulässig.');
      self::check(!$n->field_ar_pdfdownload->value || ($pdf && $n->field_ar_pdfsicht->value==='oeffentlich'),'Ein Download braucht ein öffentlich vorgesehenes PDF.');
      if (isset($old) && !$old->field_ar_pdf->isEmpty() && !$old->field_ar_pdf->equals($n->field_ar_pdf)) {
        foreach (self::children('bestandteil','exemplar',$n->id()) as $part) {
          self::check($part->field_ar_pdfseite->isEmpty(),'Vor dem PDF-Wechsel die Seitenverweise prüfen und lösen.');
        }
      }
    }
    if ($type==='archiv_bestandteil') {
      $copy=self::parent($n,'exemplar',['archiv_exemplar']);
      $pos=(int)$n->field_ar_folge->value;
      self::check($pos>0 && isset(self::PARTS[$n->field_ar_teilart->value]),'Art und positive Reihenfolge angeben.');
      $q=\Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type',$type)
        ->condition('field_ar_exemplar',$copy->id())->condition('field_ar_folge',$pos);
      if (!$n->isNew()) {
        $q->condition('nid',$n->id(),'<>');
      }
      self::check(!$q->range(0,1)->execute(),'Diese Position ist im Exemplar bereits belegt.');
      if (!$n->field_ar_pdfseite->isEmpty()) {
        self::check($copy->field_ar_pdf->entity && (int)$n->field_ar_pdfseite->value>0,'Eine PDF-Seite erfordert das Gesamt-PDF dieses Exemplars und eine positive Seitenposition.');
      }
      if (!$n->field_ar_aufnahme->isEmpty()) {
        $side=$n->field_ar_teilart->value;
        self::check(in_array($side,['vorne','hinten','detail'],TRUE) &&
          in_array($n->field_ar_aufnahme->target_id,array_column($copy->get('field_ar_'.$side)->getValue(),'target_id')),
          'Der übernommene Scan gehört zu einer anderen Seite oder einem anderen Exemplar.');
      }
    }
    if ($type==='archiv_digitalisat') {
      self::parent($n,'teil',['archiv_bestandteil']);
      $kind=$n->field_ar_darstellung->value;
      $text=trim((string)$n->field_ar_inhalt->value)!=='';
      $file=$n->field_ar_datei->entity;
      self::check(isset(self::FORMATS[$kind]) && (in_array($kind,['ocr','transkription'],TRUE)
        ? ($text && $n->field_ar_datei->isEmpty())
        : (!$text && $file instanceof \Drupal\file\FileInterface && str_starts_with($file->getFileUri(),'private://archiv/werke/'))),
        'Für OCR und Transkription bitte Text eingeben. Für eine Bildansicht eine private Datei wählen.');
      self::check(!$n->field_ar_angebot->value || ($file && $n->field_ar_sicht->value==='oeffentlich' && in_array($kind,['web','detail'],TRUE)),
        'Ein Download ist nur für eine öffentlich vorgesehene Ansichtskopie möglich.');
    }
    if ($type==='archiv_fundstelle') {
      $source=self::parent($n,'werk',self::SOURCES);
      $copy=$n->field_ar_exemplar->entity;
      $part=$n->field_ar_teil->entity;
      if (!$n->field_ar_exemplar->isEmpty()) {
        self::check($copy instanceof NodeInterface && $copy->bundle()==='archiv_exemplar' && $copy->field_ar_karte->target_id==$source->id(),'Exemplar und Quelle müssen zusammengehören.');
      }
      if (!$n->field_ar_teil->isEmpty()) {
        self::check($part instanceof NodeInterface && $part->bundle()==='archiv_bestandteil' && $part->field_ar_exemplar->target_id==$copy?->id(),'Bestandteil und Exemplar müssen zusammengehören.');
        self::check($n->field_ar_aufnahme->isEmpty() || ($part instanceof NodeInterface && $part->field_ar_aufnahme->target_id==$n->field_ar_aufnahme->target_id),'Die Aufnahme gehört zu einem anderen Bestandteil.');
      }
      if (!$n->field_ar_fassung->isEmpty()) {
        $digital=self::parent($n,'fassung',['archiv_digitalisat']);
        self::check($digital->field_ar_teil->target_id==$part?->id(),'Die Darstellung gehört zu einem anderen Bestandteil.');
      }
    }
  }
}
