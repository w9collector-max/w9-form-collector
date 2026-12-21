<?php
if (!defined('ABSPATH')) exit;

/** Flattened vector IRS artwork with isolated, noninteractive page overlays (PDF incremental updates). */
final class W9FC_W8_PDF {
  public const SOURCE_HASHES = [
    'w9'=>'2d420cbb4123dcf1fb82595b2359cfbb5d81f00b9df9d359fcc7af361d093f53',
    'w8ben' => 'b821dc1172c91b348a65675529cc792782f11fc1ae8579df92d627113203f918',
    'w8bene' => 'd67fc5abae5af11df5d6168a60f7a7e7f27044efa63f660cb76c0e47a241ef6e',
  ];


  public static function matches_template(string $type, string $path): bool {
    return isset(self::SOURCE_HASHES[$type]) && is_readable($path) &&
      hash_equals(self::SOURCE_HASHES[$type], hash_file('sha256', $path));
  }


  public static function render(string $type, array $data, string $signature): string {
    $base = dirname(__DIR__).'/templates/f'.$type;
    if (!isset(self::SOURCE_HASHES[$type]) || !self::matches_template($type,$base.'.pdf')) throw new RuntimeException('template');
    if (($data['pdf_schema'] ?? null)!==1 || $data['form_revision']!==($type==='w9'?'March 2024':'October 2021')) throw new RuntimeException('revision');
    $hash = $data['signed_answers_hash'] ?? '';
    unset($data['signed_answers_hash']);
    if (!hash_equals(hash('sha256',wp_json_encode($data).'|'.$signature),$hash)) throw new RuntimeException('integrity');
    if ($type!=='w9') self::validate($type,$data);
    $sig = self::ink($signature);
    $meta=json_decode(file_get_contents($base.'.json'),true);
    $pdf=file_get_contents($base.'.base');
    if (!hash_equals($meta['hash'],hash('sha256',$pdf))) throw new RuntimeException('template');
    $index='';
    foreach ($meta['ids'] as $i=>$id) {
      $im=(object)['ops'=>"q 0 g 0 G 0.95 w\n"];
      self::annotate($im,$i+1,$type,$data,$sig);
      if ($i===($type==='w8bene'?7:0)) {
        self::text($im,'Electronically signed by '.$data['signer'].' | '.gmdate('Y-m-d H:i:s',strtotime($data['signed_at_utc'])).' UTC',[36,9,576,19]);
      }
      $stream=$im->ops."Q\n";
      $index.=$id." 1\n".sprintf("%010d 00000 n \n",strlen($pdf));
      $pdf.=$id." 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream\nendobj\n";
    }
    $start=strlen($pdf);
    return $pdf."xref\n".$index."trailer\n<< /Size ".$meta['size']." /Root ".$meta['root']." 0 R /Prev ".$meta['prev']." >>\nstartxref\n".$start."\n%%EOF\n";
  }

  private static function validate(string $type, array $d): void {
    foreach (['beneficial_owner','country','permanent_address','permanent_city','permanent_country','signer','signed_date'] as $key) {
      if (trim((string)($d[$key] ?? '')) === '') throw new RuntimeException('Required field missing.');
    }
    if (($d['pdf_scenario_confirm'] ?? 0) !== 1 || ($d['certified'] ?? 0) !== 1 || ($d['capacity'] ?? 0) !== 1) throw new RuntimeException('Certification missing.');
    if (($type==='w8bene'||!empty($d['financial_account'])) && ($d['foreign_tin'] ?? '') === '' && empty($d['ftin_not_required'])) throw new RuntimeException('Foreign TIN disposition missing.');
    if (($d['foreign_tin'] ?? '') !== '' && !empty($d['ftin_not_required'])) throw new RuntimeException('Conflicting foreign TIN disposition.');
    if ($type==='w8bene') foreach (['treaty_country','treaty_article','treaty_rate','treaty_income','treaty_conditions'] as $key) if (($d[$key] ?? '') !== '') throw new RuntimeException('Treaty claims are not supported by this PDF workflow.');
    if (($d['mailing_address'] ?? '') !== '' && (($d['mailing_city'] ?? '') === '' || ($d['mailing_country'] ?? '') === '')) throw new RuntimeException('Mailing address incomplete.');
    if (($d['mailing_address'] ?? '') === '' && (($d['mailing_city'] ?? '') !== '' || ($d['mailing_country'] ?? '') !== '')) throw new RuntimeException('Mailing address incomplete.');
    self::date((string)$d['signed_date']);
    if ($type === 'w8ben') {
      if (!empty($d['financial_account']) && ($d['date_of_birth'] ?? '') === '') throw new RuntimeException('Date of birth required.');
    } else {
      if (($d['chapter3_status'] ?? '') !== 'Corporation' || !in_array(($d['chapter4_status'] ?? ''), ['Active NFFE','Passive NFFE'], true)) throw new RuntimeException('Unsupported entity status.');
      foreach (['disregarded_entity','branch_status','branch_address','branch_giin','giin','lob','status_details','us_owners'] as $key) if (($d[$key] ?? '') !== '') throw new RuntimeException('Unsupported entity detail.');
      if (($d['chapter4_status'] ?? '') === 'Passive NFFE' && (empty($d['no_us_owners']) || ($d['us_owners'] ?? '') !== '')) throw new RuntimeException('Passive NFFE owner disclosure is unsupported.');
      if (($d['chapter4_status'] ?? '') === 'Active NFFE' && empty($d['active_nffe_cert'])) throw new RuntimeException('Active NFFE certification missing.');
      if (($d['chapter4_status'] ?? '') === 'Passive NFFE' && empty($d['passive_nffe_cert'])) throw new RuntimeException('Passive NFFE certification missing.');
    }
  }

  private static function annotate($im, int $page, string $type, array $d, $sig): void {
    if ($type==='w9') {
      if ($page!==1) return;
      $d['city_state_zip']=$d['city'].', '.$d['state'].' '.$d['zip'];
      self::fields($im,[
        ['name_legal',[59,660,576,674]],['business_name',[59,636,576,650]],
        ['llc_classification',[418,589,446,600]],['other_class',[163,552,446,564]],
        ['exempt_payee_code',[544,588,576,600]],['fatca_code',[501,552,576,564]],
        ['address_line',[59,492,388,506]],['city_state_zip',[59,468,388,482]],
        ['account_numbers',[59,444,576,458]]
      ],$d);
      self::wrap($im,$d['requester_name_address'],390,492,576,3);
      self::check($im,self::CLASSES[$d['tax_classification']]);
      if ($d['foreign_partners_3b']) self::check($im,[440.6,521,448.6,529]);
      if ($d['backup_withholding_struck']) $im->ops.="0.7 w 36 306 m 574 306 l 44 296.4 m 574 296.4 l 44 286.8 m 207 286.8 l S\n";
      $ein=$d['tin_type']==='EIN';
      if ($d['tin_type']==='AWAITING') self::text($im,'Applied For',[418,400,576,415]);
      else foreach(str_split(preg_replace('/[^0-9]/','',$d['tin_value'])) as $j=>$digit) {
        $x=419+14.4*($j+($ein?(int)($j>=2):((int)($j>=3)+(int)($j>=5))));
        $y=$ein?354:402;
        self::text($im,$digit,[$x,$y,$x+13,$y+13]);
      }
      self::signature($im,$sig,[130,194,376,215]);
      self::text($im,self::date($d['signed_date']),[413,195,575,209]);
    } elseif ($type === 'w8ben') {
      self::wrap($im,$d['treaty_conditions']??'',65,276,576,1);
      $fields = [
        ['treaty_country',[238,348,439,360]],['treaty_article',[65,312,176,324]],
        ['treaty_rate',[352,312,375,324]],['treaty_income',[65,300,569,312]],
        ['beneficial_owner',[36,540,374,554]], ['country',[376,540,576,554]],
        ['permanent_address',[36,516,576,530]], ['permanent_city',[36,492,439,506]], ['permanent_country',[441,492,576,506]],
        ['mailing_address',[36,468,576,482]], ['mailing_city',[36,444,439,458]], ['mailing_country',[441,444,576,458]],
        ['us_tin',[64,420,576,432]], ['foreign_tin',[36,396,288,408]], ['reference',[36,372,288,384]],
        ['date_of_birth',[288,372,576,384]], ['signer',[108,48,424,60]],
      ];
      self::fields($im,$fields,$d);
      if (!empty($d['ftin_not_required'])) self::check($im,[563.6,410,571.6,418]);
      self::check($im,[110,98,118,106]);
      self::signature($im,$sig,[108,72,424.8,84]);
      self::text($im,self::date((string)$d['signed_date']),[432,72,576,84]);
    } elseif ($page === 1) {
      self::fields($im,[
        ['beneficial_owner',[36,552,374,565]], ['country',[375.4,552,576,565]],
        ['permanent_address',[36,168,576,181]], ['permanent_city',[36,144,439.2,157]], ['permanent_country',[439.2,144,576,157]],
        ['mailing_address',[36,120,576,133]], ['mailing_city',[36,96,439.2,109]], ['mailing_country',[439.2,96,576,109]],
      ],$d);
      self::check($im,[290,518,298,526]); // Line 4 Corporation
      self::check($im,($d['chapter4_status'] === 'Active NFFE') ? [326,254,334,262] : [326,242,334,250]); // Line 5
    } elseif ($page === 2) {
      self::fields($im,[['us_tin',[36,708,576,720]],['giin',[36,684,201.6,696]],['foreign_tin',[201.6,684,338.4,696]],['reference',[58,660,576,672.5]]],$d);
      if (!empty($d['ftin_not_required'])) self::check($im,[560.2,691.5,568.2,699.5]);
    } elseif ($page === 7) {
      if ($d['chapter4_status'] === 'Active NFFE') self::check($im,[66.8,206,74.8,214]); // Line 39
      else { self::check($im,[66.8,122,74.8,130]); self::check($im,[66.8,74,74.8,82]); } // 40a/40b
    } elseif ($page === 8) {
      self::check($im,[38,134,46,142]);
      self::signature($im,$sig,[100.8,108,324,132]);
      self::text($im,(string)$d['signer'],[331.2,108,489.6,120]);
      self::text($im,self::date((string)$d['signed_date']),[496.8,108,576,120]);
    }
  }
  private static function fields($im,array $fields,array $data):void {
    foreach ($fields as [$key,$rect]) {
      $value = (string)($data[$key] ?? '');
      if ($key === 'date_of_birth' && $value !== '') $value = self::date($value);
      if ($value !== '') self::text($im,$value,$rect);
    }
  }
  private static function date(string $iso):string {
    $time = DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    if (!$time || $time->format('Y-m-d') !== $iso) throw new RuntimeException('Invalid date.');
    return $time->format('m-d-Y');
  }
  public const CLASSES=[
    'Individual/sole proprietor or single-member LLC'=>[73,603.7],
    'C Corporation'=>[180,603.7],'S Corporation'=>[252,603.7],
    'Partnership'=>[324,603.7],'Trust/estate'=>[388.8,603.7],
    'Limited liability company (LLC)'=>[73,590.5],'Other'=>[73,554]
  ];

  private static function wrap($im,string $value,$x,$y,$right,$lines):void {
    if ($value==='') return;
    $parts=explode("\n",wordwrap($value,$lines===1?130:36,"\n",true));
    if(count($parts)>$lines) throw new RuntimeException('fit');
    foreach ($parts as $i=>$part) self::text($im,$part,[$x,$y-12*$i,$right,$y+12-12*$i]);
  }

  private static function text($im,string $value,array $rect):void {
    static $widths;
    if (!$widths) $widths=json_decode(file_get_contents(dirname(__DIR__).'/templates/widths.json'),true);
    $value=trim(preg_replace('/[\x00-\x1f\x7f]/u',' ',$value));
    if ($value==='') return;
    $bytes=preg_match('/^[ -~]+$/D',$value)?$value:(function_exists('iconv')?@iconv('UTF-8','Windows-1252',$value):false);
    if ($bytes===false) throw new RuntimeException('fit');
    [$x,$y,$right,$top]=$rect;
    $width=0;
    foreach(str_split($bytes) as $char) $width+=$widths[ord($char)];
    $size=min(10,$top-$y-2,($right-$x-4)*1000/max(1,$width));
    if($size<7) throw new RuntimeException('fit');
    $im->ops.=sprintf("BT /helv %.2F Tf %.2F %.2F Td <%s> Tj ET\n",$size,$x+2,$y+2.25,bin2hex($bytes));
  }

  private static function check($im,array $rect):void {
    $x=$rect[0]+1; $y=$rect[1]+1;
    $im->ops.=sprintf("q 1 0 0 1 %.2F %.2F cm 0 0 m 6 6 l 0 6 m 6 0 l S Q\n",$x,$y);
  }

  // Decode only bounded non-interlaced 8-bit browser RGB(A) canvas PNGs.
  private static function ink(string $signature):array {
    $bad=new RuntimeException('signature');
    $png=base64_decode(substr($signature,22),true);
    if (!$png || strlen($png)<45 || substr($png,0,8)!=="\x89PNG\r\n\x1a\n") throw $bad;
    $packed='';
    for($p=8;$p+12<=strlen($png);$p+=12+$len){
      $len=unpack('N',substr($png,$p,4))[1];
      if($p+12+$len>strlen($png)) throw $bad;
      $tag=substr($png,$p+4,4);$chunk=substr($png,$p+8,$len);
      if(hash('crc32b',$tag.$chunk,true)!==substr($png,$p+8+$len,4)) throw $bad;
      if($tag==='IHDR' && $len===13){
        [$w,$h,$depth,$color]=array_values(unpack('Nw/Nh/Cdepth/Ccolor',$chunk));
        if($w>1200||$w<100||$h>400||$h<50||$depth!==8||!in_array($color,[2,6],true)||substr($chunk,-3)!=="\0\0\0") throw $bad;
        $bpp=$color===6?4:3;
      }
      if($tag==='IDAT') $packed.=$chunk;
      if($tag==='IEND') break;
    }
    if(!isset($bpp)||$tag!=='IEND') throw $bad;
    $stride=$w*$bpp;
    $pixels=@gzuncompress($packed,($stride+1)*$h);
    if(!$pixels||strlen($pixels)!==($stride+1)*$h) throw $bad;
    $prev=str_repeat("\0",$stride);
    $p=0;$left=$w;$right=0;$top=$h;$bottom=0;$marks=0;$bitmap='';
    for($y=0;$y<$h;$y++){
      $mode=ord($pixels[$p++]);if($mode>4) throw $bad;
      $row=substr($pixels,$p,$stride);$p+=$stride;$bits=0;
      for($i=0;$i<$stride;$i++){
        $a=$i<$bpp?0:ord($row[$i-$bpp]);$b=ord($prev[$i]);$c=$i<$bpp?0:ord($prev[$i-$bpp]);
        if($mode===4){
          $pa=abs($b-$c);$pb=abs($a-$c);$pc=abs($a+$b-2*$c);
          $offset=$pa<=$pb&&$pa<=$pc?$a:($pb<=$pc?$b:$c);
        }else $offset=$mode===0?0:($mode===1?$a:($mode===2?$b:intdiv($a+$b,2)));
        $row[$i]=chr((ord($row[$i])+$offset)&255);
      }
      for($x=0;$x<$w;$x++){
        $i=$x*$bpp;
        if(($bpp===3||ord($row[$i+3])>36)&&ord($row[$i])+ord($row[$i+1])+ord($row[$i+2])<600){
          $marks++;$left=min($left,$x);$right=max($right,$x);$top=min($y,$top);$bottom=$y;
          $bits|=128>>($x%8);
        }
        if($x%8===7||$x===$w-1){$bitmap.=chr($bits);$bits=0;}
      }
      $prev=$row;
    }
    if($marks<35||$right-$left<12||$bottom-$top<4) throw $bad;
    return [$w,$h,$left,$top,$right,$bottom,bin2hex(gzcompress($bitmap))];
  }

  private static function signature($im,$ink,array $rect):void {
    [$w,$h,$left,$top,$right,$bottom,$hex]=$ink;
    [$x,$y,$r,$t]=$rect;
    $scale=min(($r-$x-4)/($right-$left+1),($t-$y-1)/($bottom-$top+1));
    $im->ops.=sprintf("q %.3F 0 0 %.3F %.3F %.3F cm BI /W %d /H %d /IM true /BPC 1 /D [1 0] /F [/AHx /Fl] ID\n%s>\nEI Q\n",
      $w*$scale,$h*$scale,$x+2-$left*$scale,$y+0.5-($h-$bottom-1)*$scale,$w,$h,$hex);
  }
}
