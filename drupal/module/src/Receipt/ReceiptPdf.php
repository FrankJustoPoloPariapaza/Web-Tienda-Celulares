<?php
namespace Drupal\alezak_shop\Receipt;

/** Lightweight, dependency-free PDF 1.4 writer for the fixed receipt layout. */
final class ReceiptPdf {
  private array $pages = [];
  private string $stream = '';
  private int $page = 0;
  private float $y = 0;

  private function text(float $x, float $top, string $text, int $size=10, bool $bold=FALSE, string $color='0.09 0.16 0.24'): void {
    $text = preg_replace('/[\x00-\x1F\x7F]/u',' ', $text) ?? '';
    $bytes = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    $bytes = str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $bytes);
    $font = $bold ? 'F2' : 'F1';
    $baseline = 842-$top;
    $this->stream .= "$color rg BT /$font $size Tf 1 0 0 1 $x $baseline Tm ($bytes) Tj ET\n";
  }
  private function rule(float $top): void {
    $y=842-$top;
    $this->stream .= "0.82 0.87 0.90 RG 0.7 w 42 $y m 553 $y l S\n";
  }
  private function begin(array $r): void {
    if ($this->page) $this->finish();
    $this->page++;
    $this->stream = "0.05 0.15 0.23 rg 0 748 595 94 re f\n";
    $this->text(42,37,'ALEZAK CELULARES',18,TRUE,'1 1 1');
    $this->text(42,60,'RECIBO INTERNO',11,TRUE,'1 1 1');
    $this->text(385,38,$r['number'],14,TRUE,'1 1 1');
    $this->text(385,60,$r['date'].'  '.$r['time'],10,FALSE,'1 1 1');
    $this->text(42,83,'Sin cargo bancario · No es un comprobante SUNAT',9,FALSE,'0.91 0.96 0.97');
    $y=116;
    $this->text(42,$y,'EMISOR',10,TRUE);
    $y+=15;
    foreach ($this->lines($r['issuer']['name'],78) as $line) { $this->text(42,$y,$line,9); $y+=12; }
    $this->text(42,$y,'RUC: '.$r['issuer']['ruc'],10);
    $y+=22;
    $this->text(42,$y,'CLIENTE',10,TRUE);
    $y+=15;
    foreach ($this->lines($r['buyer']['first_name'].' '.$r['buyer']['last_name'],78) as $line) { $this->text(42,$y,$line,9); $y+=12; }
    $doc = 'DNI: '.$r['buyer']['dni'];
    if (!empty($r['buyer']['ruc'])) $doc .= '   |   RUC cliente: '.$r['buyer']['ruc'];
    $this->text(42,$y,$doc); $y+=15;
    foreach ($this->lines('Correo: '.$r['buyer']['email'],78) as $line) { $this->text(42,$y,$line,9); $y+=12; }
    $this->text(42,$y,'Entrega: '.($r['buyer']['delivery']==='delivery'?'Envío por coordinar':'Recojo por coordinar')); $y+=15;
    foreach ($this->lines('Dirección: '.($r['buyer']['address'] ?: '—'),78) as $line) { $this->text(42,$y,$line,9); $y+=12; }
    $y+=8;
    $this->text(42,$y,'Pedido: '.$r['order_number'].'   |   Pago: '.$r['method'].' (registro interno)',10,TRUE); $y+=16;
    $this->text(42,$y,'Referencia: '.$r['reference'],9); $y+=13;
    $this->rule($y); $y+=18;
    $this->text(42,$y,'Concepto / producto',10,TRUE);
    $this->text(330,$y,'Cant.',10,TRUE);
    $this->text(385,$y,'Unitario S/',10,TRUE);
    $this->text(480,$y,'Subtotal S/',10,TRUE);
    $this->rule($y+9);
    $this->y = $y+29;
  }
  private function finish(): void {
    $this->rule(799);
    $this->text(42,817,'Recibo interno. No acredita un pago real ni tiene validez tributaria.',9);
    $this->text(510,817,'Pág. '.$this->page,9);
    $this->pages[] = $this->stream;
  }
  private function lines(string $s, int $max): array {
    $out=[];
    while (mb_strlen($s)>$max) {
      $part=mb_substr($s,0,$max);
      $split=mb_strrpos($part,' ');
      $len=$split!==FALSE && $split>10?$split:$max;
      $out[]=mb_substr($s,0,$len);
      $s=ltrim(mb_substr($s,$len));
    }
    $out[]=$s;
    return $out;
  }
  public static function render(array $receipt): string {
    $p = new self();
    $p->begin($receipt);
    foreach ($receipt['items'] as $row) {
      $lines=$p->lines($row['concept'],32);
      $height=max(27,count($lines)*13+12);
      if ($p->y+$height>700) $p->begin($receipt);
      foreach ($lines as $i=>$line) $p->text(42,$p->y+13*$i,$line,10);
      $p->text(330,$p->y,$row['qty']);
      $p->text(385,$p->y,$row['unit']);
      $p->text(480,$p->y,$row['subtotal'],10,TRUE);
      $p->rule($p->y+$height-12);
      $p->y+=$height;
    }
    if ($p->y+100>780) $p->begin($receipt);
    $p->y+=15;
    $p->text(340,$p->y,'Subtotal',11);
    $p->text(470,$p->y,'S/ '.$receipt['subtotal'],11);
    $p->y+=20;
    $p->text(340,$p->y,'Ajustes',10);
    $p->text(470,$p->y,'S/ '.$receipt['adjustments'],10);
    $p->rule($p->y+12);
    $p->y+=32;
    $p->text(340,$p->y,'TOTAL',14,TRUE);
    $p->text(450,$p->y,'S/ '.$receipt['total'],16,TRUE);
    $p->finish();
    return $p->encode();
  }
  private function encode(): string {
    $objects = [
      1=>'<< /Type /Catalog /Pages 2 0 R >>',
      2=>'',
      3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
      4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
    ];
    $kids=[];
    foreach ($this->pages as $stream) {
      $id=count($objects)+1; $streamId=$id+1;
      $kids[]="$id 0 R";
      $objects[$id]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $streamId 0 R >>";
      $objects[$streamId]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream";
    }
    $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
    $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets=[0];
    foreach ($objects as $id=>$body) { $offsets[$id]=strlen($pdf); $pdf.="$id 0 obj\n$body\nendobj\n"; }
    $xref=strlen($pdf); $size=count($objects)+1;
    $pdf.="xref\n0 $size\n0000000000 65535 f \n";
    for($i=1;$i<$size;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
    return $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
  }
}
