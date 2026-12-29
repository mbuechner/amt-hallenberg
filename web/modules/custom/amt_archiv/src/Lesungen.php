<?php
namespace Drupal\amt_archiv;

use Drupal\node\NodeInterface;

final class Lesungen {
  const LABELS=['entwurf'=>'Entwurf','geprueft'=>'Geprüft','ohne'=>'Keine Nachricht erkannt',
    'unklar'=>'Keine sichere Lesung','offen'=>'Noch zu lesen'];

  public static function texts(NodeInterface $part, ?array $texts = NULL): array {
    $out=[];
    foreach ($texts ?? Gliederung::children('digitalisat','teil',$part->id()) as $text) {
      if ($text->field_ar_darstellung->value!=='transkription' || !$text->access('view')) {
        continue;
      }
      $checked=$text->hasField('field_ar_lesestatus') && $text->field_ar_lesestatus->value==='geprueft';
      $out[]=['label'=>self::LABELS[$checked?'geprueft':'entwurf'],'body'=>$text->field_ar_inhalt->value,
        'fragment'=>substr_count($text->field_ar_inhalt->value,'[')>=4 || str_contains($text->field_ar_inhalt->value,'Zeilen unleserlich'),
        'edit'=>$text->access('update') ? $text->toUrl('edit-form',['query'=>\Drupal::destination()->getAsArray()])->toString() : NULL];
    }
    return $out;
  }

  public static function index(string $filter): array {
    $db=\Drupal::database();
    $states=$marked=[];
    if ($db->schema()->tableExists('node__field_ar_lesestatus')) {
      $query=$db->select('node__field_ar_teil','t');
      $query->join('node__field_ar_darstellung','d','d.entity_id=t.entity_id AND d.deleted=0');
      $query->leftJoin('node__field_ar_lesestatus','s','s.entity_id=t.entity_id AND s.deleted=0');
      $query->join('node__field_ar_inhalt','i','i.entity_id=t.entity_id AND i.deleted=0');
      $query->fields('t',['field_ar_teil_target_id'])->fields('s',['field_ar_lesestatus_value'])
        ->fields('i',['field_ar_inhalt_value'])
        ->condition('t.deleted',0)->condition('d.field_ar_darstellung_value','transkription')->orderBy('t.entity_id');
      foreach ($query->execute() as $item) {
        $id=$item->field_ar_teil_target_id;
        $states[$id]=$item->field_ar_lesestatus_value ?: 'entwurf';
        $marked[$id]=str_contains($item->field_ar_inhalt_value,'[');
      }
    }
    $labels=self::LABELS+['stellen'=>'Mit Markierungen','vorne'=>'Vorderseiten','vergleich'=>'Ähnliche Scans'];
    $counts=array_fill_keys(array_keys($labels),0);
    $cards = $db->select('node__field_ar_kennung', 'k')
      ->fields('k', ['field_ar_kennung_value', 'entity_id'])
      ->condition('deleted', 0)->execute()->fetchAllKeyed();
    $links=[];
    foreach (\Drupal::keyValue('amt_archiv.lesungen')->getAll() as $row) {
      $state=array_key_exists($row['part'],$states) ? ($states[$row['part']] ?: 'entwurf') :
        ($row['status']==='entwurf' ? 'offen' : $row['status']);
      $front=($row['side'] ?? 'hinten')==='vorne';
      $matches=[$state];
      if ($front) $matches[]='vorne';
      if (isset($row['vergleich'])) $matches[]='vergleich';
      if ($marked[$row['part']] ?? FALSE) $matches[]='stellen';
      foreach ($matches as $key) ++$counts[$key];
      if (in_array($filter,$matches,TRUE) || !isset($labels[$filter])) {
        $links[2*$row['n']+(int)!$front]=['code'=>$row['kennung'],'status'=>self::LABELS[$state],
          'side'=>$front?'Vorderseite':'Rückseite','number'=>$row['n'],
          'url'=>'/node/'.$cards[$row['kennung']].'#seite-'.$row['part']];
      }
    }
    ksort($links);
    return ['title'=>'Postkarten lesen','readings'=>$links,'counts'=>$counts,'labels'=>$labels,'filter'=>$filter];
  }
}
