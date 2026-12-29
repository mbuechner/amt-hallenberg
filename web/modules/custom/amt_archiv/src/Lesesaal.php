<?php
namespace Drupal\amt_archiv;

use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Interne Lesereihenfolge. Auslieferung von Anhängen nur über Drupal private://. */
final class Lesesaal {
  private const HOME='/archiv';
  private const LABELS=['Privat','Eingeschränkt','Öffentlich'];
  private string $url;

  public function __construct(private NodeInterface $source) {
    if (!in_array($source->bundle(),Gliederung::SOURCES,TRUE) || !$source->access('view')) {
      throw new NotFoundHttpException();
    }
    $this->url=self::HOME.'/werk/'.$source->id();
  }

  private function add(string $type,array $params): string {
    return '/node/add/archiv_'.$type.'?'.http_build_query($params+['destination'=>$this->url]);
  }

  private function info(NodeInterface $n,array $fields=[]): array {
    if (!$n->access('view')) {
      throw new NotFoundHttpException();
    }
    $notes=[];
    foreach ($fields as $field) {
      $f=$n->get('field_ar_'.$field);
      if (!$f->isEmpty()) {
        $notes[(string)$f->getFieldDefinition()->getLabel()]=$f->value;
      }
    }
    return ['title'=>$n->label(),'id'=>$n->uuid(),'notes'=>$notes,
      'edit'=>'/node/'.$n->id().'/edit?destination='.rawurlencode($this->url)];
  }

  private static function level(NodeInterface $n,int $parent): int {
    return min($parent,Gliederung::LEVELS[$n->field_ar_sicht->value] ?? 0);
  }

  private function file($file): ?string {
    if (!$file) {
      return NULL;
    }
    if (!str_starts_with($file->getFileUri(),'private://archiv/')) {
      throw new NotFoundHttpException();
    }
    return \Drupal::service('file_url_generator')->generateString($file->getFileUri());
  }

  private function copy(NodeInterface $copy,int $parent): array {
    $info=$this->info($copy,['signatur','standort','zustand','herkunft','versand','stempel','handschrift']);
    $level=self::level($copy,$parent);
    $pdf=$this->file($copy->field_ar_pdf->entity);
    $pdfLevel=min($level,Gliederung::LEVELS[$copy->field_ar_pdfsicht->value] ?? 0);
    $parts=[];
    $next=1;
    foreach (Gliederung::children('bestandteil','exemplar',$copy->id(),'folge') as $part) {
      $id=$part->id();
      $pos=(int)$part->field_ar_folge->value;
      $next=max($next,$pos+1);
      $rank=self::level($part,$level);
      $pdfLevel=min($pdfLevel,$rank);
      $page=$part->field_ar_pdfseite->value;
      $media=$part->field_ar_aufnahme->entity;
      $reps=[];
      foreach (Gliederung::children('digitalisat','teil',$id) as $rep) {
        $kind=$rep->field_ar_darstellung->value;
        $repLevel=self::level($rep,$rank);
        if ($kind==='original') {
          $repLevel=0;
        }
        $reps[]=$this->info($rep)+['kind'=>Gliederung::FORMATS[$kind],
          'text'=>$rep->field_ar_inhalt->value,'file'=>$this->file($rep->field_ar_datei->entity),
          'level'=>self::LABELS[$repLevel],'download'=>$repLevel===2 && $rep->field_ar_angebot->value];
      }
      $spots=[];
      foreach (Gliederung::children('fundstelle','teil',$id) as $spot) {
        $spots[]=$this->info($spot)+['location'=>$spot->field_ar_stelle->value];
      }
      $parts[]=$this->info($part)+['number'=>$pos,'label'=>$part->field_ar_aufdruck->value,
        'type'=>Gliederung::PARTS[$part->field_ar_teilart->value],'level'=>self::LABELS[$rank],
        'page'=>$page,'pdf'=>$page && $pdf ? $pdf.'#page='.$page : NULL,
        'scan'=>$media ? $this->file($media->field_ar_scan->entity) : NULL,
        'representations'=>$reps,'spots'=>$spots,'newRep'=>$this->add('digitalisat',['teil'=>$id]),
        'newSpot'=>$this->add('fundstelle',['werk'=>$this->source->id(),'exemplar'=>$copy->id(),'teil'=>$id])];
    }
    return $info+['level'=>self::LABELS[$level],'catalog'=>$copy->field_ar_katalog->value,
      'parts'=>$parts,'pdf'=>$pdf,'pdfLevel'=>self::LABELS[$pdfLevel],
      'download'=>$pdfLevel===2 && $copy->field_ar_pdfdownload->value,
      'newPart'=>$this->add('bestandteil',['exemplar'=>$copy->id(),'folge'=>$next])];
  }

  public function build(): array {
    $id=$this->source->id();
    $level=$this->source->bundle()==='archiv_werk' ? self::level($this->source,2) : 0;
    $groups=[];
    foreach (Gliederung::children('ausgabe','werk',$id,'jahr') as $edition) {
      $key=$edition->id();
      $groups[$key]=$this->info($edition,['auflage','jahr','verlagstext','isbn'])+
        ['rank'=>self::level($edition,$level),'copies'=>[],
        'newCopy'=>$this->add('exemplar',['karte'=>$id,'ausgabe'=>$key])];
    }
    $groups[0]=['title'=>'Ohne separate Ausgabe','rank'=>$level,'copies'=>[],
      'newCopy'=>$this->add('exemplar',['karte'=>$id])];
    foreach (Gliederung::children('exemplar','karte',$id,'position') as $copy) {
      $edition=(int)$copy->field_ar_ausgabe->target_id;
      if (!isset($groups[$edition])) {
        throw new \RuntimeException('Falsche Ausgabe am Exemplar.');
      }
      $groups[$edition]['copies'][]=$this->copy($copy,$groups[$edition]['rank']);
    }
    $work=$this->source->bundle()==='archiv_werk';
    $chronik = NULL;
    if (in_array($this->source->uuid(), ['342b12a9-97ab-564a-8e1b-18b625050ad8', 'e9626945-3be4-5a92-9852-55e46ddf2a7a'], TRUE)) {
      $node = \Drupal::service('entity.repository')->loadEntityByUuid('node', '075a0857-055f-5102-bb8d-b1035f7387e4');
      if ($node && $node->access('view')) {
        $chronik = $node->toUrl()->toString();
      }
    }
    return ['chronik'=>$chronik, 'title'=>$this->source->label(),'groups'=>$groups,'newEdition'=>$this->add('ausgabe',['werk'=>$id]),
      'source'=>$work ? $this->info($this->source,['autor','kennung']) : NULL,'level'=>self::LABELS[$level]];
  }
}
