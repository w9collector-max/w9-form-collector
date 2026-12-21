<?php
if (!defined('ABSPATH')) exit;

trait W9FC_Record {
  private function mapping_ready($type,$id):bool {
    $path=$id?get_attached_file($id):dirname(__DIR__).'/templates/f'.$type.'.pdf';
    return (!$id||$this->valid_pdf_attachment($id)) && is_string($path) && W9FC_W8_PDF::matches_template($type,$path);
  }

  private function pdf_configuration_error(string $type):string {
    if (!defined('AUTH_SALT') || !defined('SECURE_AUTH_SALT') || strlen(AUTH_SALT)<24 || strlen(SECURE_AUTH_SALT)<24 ||
        AUTH_SALT===SECURE_AUTH_SALT || AUTH_SALT==='put your unique phrase here' || SECURE_AUTH_SALT==='put your unique phrase here') return '<p role="alert">'.esc_html($this->friendly_error('salts')).'</p>';
    if (!function_exists('gzuncompress') || !function_exists('gzcompress') || !function_exists('openssl_encrypt')) {
      return '<p role="alert">Ask the site administrator to enable PHP zlib and OpenSSL before signing.</p>';
    }
    return $this->mapping_ready($type,(int)$this->settings()[$type.'_template_attachment_id'])?'':'<p role="alert">'.esc_html($this->friendly_error('template')).'</p>';
  }

  private function signing_evidence_rows(array $data):void {
    if (empty($data['audit'])) return;
    $this->admin_row('Signing session',$data['audit']['access_id']);
    $this->admin_row('Opened / signed (UTC)',$data['audit']['opened_utc'].' / '.$data['signed_at_utc']);
    $this->admin_row('Signing consent',$data['audit']['intent']);
    $this->admin_row('IRS revision',$data['form_revision']);
    $this->admin_row('PDF SHA-256',$data['pdf_sha256']);
  }

  private function signing_control($type):void {
    $ticket=$type.':'.get_current_user_id().':'.time().':'.wp_generate_uuid4().':'.self::VERSION;
    echo '<input type="hidden" name="sign_access" value="'.esc_attr($ticket.':'.wp_hash($ticket)).'">';
    echo '<label class="w9fc-check"><input type="checkbox" name="esign" value="1" required> '.esc_html(self::INTENT).'</label>';
  }

  private const INTENT='I am the named signer and authorized to sign. I have reviewed my answers and the applicable certifications above, subject to any indicated strikeout. Under penalties of perjury, I adopt my drawn signature and electronically sign this form by selecting Sign and submit.';

  private function seal_record($type,$data,$signature):array {
    $ticket=is_string($_POST['sign_access']??null)?wp_unslash($_POST['sign_access']):'';
    $parts=explode(':',$ticket);
    if(count($parts)!==6 || $parts[0]!==$type || (int)$parts[1]!==get_current_user_id() ||
       $parts[4]!==self::VERSION || !hash_equals(wp_hash(implode(':',array_slice($parts,0,5))),$parts[5]) ||
       time()-(int)$parts[2]>DAY_IN_SECONDS || ($_POST['esign']??'')!=='1' ||
       empty($data['signer']) || $data['signed_date']!==gmdate('Y-m-d')) $this->redirect_with_error('attest');
    if(!$this->mapping_ready($type,(int)$this->settings()[$type.'_template_attachment_id'])) $this->redirect_with_error('template');
    unset($data['signature_data']);
    if (!defined('AUTH_SALT') || !defined('SECURE_AUTH_SALT') || strlen(AUTH_SALT)<24 || strlen(SECURE_AUTH_SALT)<24 ||
        AUTH_SALT===SECURE_AUTH_SALT || AUTH_SALT==='put your unique phrase here' || SECURE_AUTH_SALT==='put your unique phrase here') $this->redirect_with_error('salts');
    $data['pdf_schema']=1;
    $data['form_revision']=$type==='w9'?'March 2024':'October 2021';
    $data['signed_at_utc']=gmdate('c');
    $data['audit']=[
      'access_id'=>$parts[3],'opened_utc'=>gmdate('c',(int)$parts[2]),'version'=>self::VERSION,
      'wp_user'=>get_current_user_id(),'ip'=>$this->client_ip(),
      'user_agent'=>substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']??'')),0,255),
      'intent'=>self::INTENT,'form'=>$type,'template_sha256'=>W9FC_W8_PDF::SOURCE_HASHES[$type]
    ];
    $data['signed_answers_hash']=hash('sha256',wp_json_encode($data).'|'.$signature);
    try {
      $pdf=W9FC_W8_PDF::render($type,$data,$signature);
    } catch(Throwable $e) {
      $this->redirect_with_error(in_array($e->getMessage(),['fit','signature','template'],true)?$e->getMessage():'pdf_failed');
    }
    $data['pdf_sha256']=hash('sha256',$pdf);
    $fields=['w8_payload_enc'=>$this->encrypt_string(wp_json_encode($data)),
      'w8_pdf_enc'=>$this->encrypt_string($pdf),'signature_data'=>$this->encrypt_string($signature)];
    if(in_array(null,$fields,true)) $this->redirect_with_error('encrypt');
    $fields['signature_data']='sealed:'.$fields['signature_data'];
    return $fields;
  }

  private function serve_record(array $entry):void {
    $id=(int)$entry['id'];
    $type=$entry['form_type']?:'w9';
    $data=$this->w8_payload($entry);
    $pdf=null;
    if(!empty($entry['w8_pdf_enc'])){
      $pdf=$this->decrypt_string($entry['w8_pdf_enc']);
      if(!is_string($pdf)||strncmp($pdf,'%PDF-',5)!==0 ||
         (isset($data['pdf_sha256'])&&!hash_equals($data['pdf_sha256'],hash('sha256',$pdf))))
        wp_die('Cannot authenticate the saved PDF. Restore the original site URL, encryption salts and database backup.','',['response'=>422]);
    } elseif(in_array($type,['w8ben','w8bene'],true)&&!empty($data['signed_at_utc'])&&!empty($data['certification_text'])&&empty($data['pdf_sha256'])){
      try { $pdf=W9FC_W8_PDF::render($type,$data,$entry['signature_data']); }
      catch(Throwable $e){ $pdf=null; }
    }
    if(!$pdf) wp_die('No verifiable signed PDF. The original revision, signer, certification evidence, complete mapped answers or signature is missing or incompatible. Review the original entry and request a new signed form.','',['response'=>422]);
    $this->log_audit('download_pdf',$id);
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="'.sanitize_file_name($type.'-'.$id.'.pdf').'"');
    header('Content-Length: '.strlen($pdf));
    echo $pdf;
    exit;
  }
}
