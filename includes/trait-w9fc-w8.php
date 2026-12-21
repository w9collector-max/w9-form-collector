<?php
if (!defined('ABSPATH')) exit;

trait W9FC_W8_Trait {
  private function entry_form_label(array $entry): string {
    $type = (string)($entry['form_type'] ?? 'w9');
    return $type === 'w8ben' ? 'W-8BEN' : ($type === 'w8bene' ? 'W-8BEN-E' : 'W-9');
  }
  private function w8_page_config(string $type): array {
    return $type === 'w8bene'
      ? ['title' => 'Form W-8BEN-E — Foreign Entities', 'slug' => 'w-8ben-e-submission', 'shortcode' => '[w9collector_w8bene]']
      : ['title' => 'Form W-8BEN — Foreign Individuals', 'slug' => 'w-8ben-submission', 'shortcode' => '[w9collector_w8ben]'];
  }

  private function ensure_w8_page_exists(string $type, array $settings): int {
    $cfg = $this->w8_page_config($type);
    $linked = (int)($settings[$type . '_page_id'] ?? 0);
    if ($linked && ($page = get_post($linked)) instanceof WP_Post && $page->post_type === 'page' && $page->post_status !== 'trash') return $linked;
    $linked_pages = get_posts(['post_type' => 'page', 'post_status' => ['publish','draft','private','pending','future'], 'meta_key' => '_w9fc_form_type', 'meta_value' => $type, 'posts_per_page' => 1]);
    if ($linked_pages) return (int)$linked_pages[0]->ID;
    $pages = get_posts(['post_type' => 'page', 'post_status' => ['publish','draft','private','pending','future'], 'posts_per_page' => -1]);
    foreach ($pages as $page) {
      if (has_shortcode((string)$page->post_content, substr($cfg['shortcode'], 1, -1))) {
        update_post_meta($page->ID, '_w9fc_form_type', $type);
        return (int)$page->ID;
      }
    }
    $existing = get_page_by_path($cfg['slug'], OBJECT, 'page');
    if ($existing instanceof WP_Post && has_shortcode((string)$existing->post_content, substr($cfg['shortcode'], 1, -1))) {
      update_post_meta($existing->ID, '_w9fc_form_type', $type);
      return (int)$existing->ID;
    }
    $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $cfg['title'], 'post_name' => $cfg['slug'], 'post_content' => $cfg['shortcode'], 'comment_status' => 'closed', 'ping_status' => 'closed'], true);
    if (is_wp_error($id) || !$id) return 0;
    update_post_meta($id, '_w9fc_form_type', $type);
    return (int)$id;
  }

  public function handle_create_w8_pages(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    check_admin_referer('w9fc_create_w8_pages');
    $settings = $this->settings();
    foreach (['w8ben', 'w8bene'] as $type) $settings[$type . '_page_id'] = $this->ensure_w8_page_exists($type, $settings);
    $this->update_license_settings($settings);
    wp_safe_redirect(admin_url('admin.php?page=w9fc_settings'));
    exit;
  }

  private function render_w8_page_settings(array $settings): void {
    echo '<section class="card w9fc-admin-card"><h2>Tax form pages</h2><div class="w9fc-page-list">';
    foreach (['w9', 'w8ben', 'w8bene'] as $type) {
      $cfg = $type === 'w9' ? ['title' => 'Form W-9', 'shortcode' => '[w9_form]'] : $this->w8_page_config($type);
      $id = (int)($settings[$type === 'w9' ? 'form_page_id' : $type . '_page_id'] ?? 0);
      $page = $id ? get_post($id) : null;
      echo '<div class="w9fc-page-item"><div><strong>' . esc_html($cfg['title']) . '</strong><br><code>' . esc_html($cfg['shortcode']) . '</code></div><div class="w9fc-action-row">';
      if ($page instanceof WP_Post && $page->post_type === 'page' && $page->post_status !== 'trash') {
        echo '<a class="button" href="' . esc_url(get_permalink($id)) . '" target="_blank" rel="noopener">View page</a><a class="button" href="' . esc_url(get_edit_post_link($id, '')) . '">Edit page</a>';
      } else {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr($type === 'w9' ? 'w9fc_create_form_page' : 'w9fc_create_w8_pages') . '">';
        wp_nonce_field($type === 'w9' ? 'w9fc_create_form_page' : 'w9fc_create_w8_pages');
        submit_button($type === 'w9' ? 'Create W-9 page' : 'Create missing W-8 pages', 'secondary', 'submit', false);
        echo '</form>';
      }
      echo '</div>';
      if ($page instanceof WP_Post && $page->post_type === 'page' && $page->post_status !== 'trash' && !has_shortcode((string)$page->post_content, substr($cfg['shortcode'], 1, -1))) echo '<p class="description w9fc-page-warning">This edited page does not contain its form shortcode. Add it in the page editor; your content was preserved.</p>';
      echo '</div>';
    }
    echo '</div></section>';
  }

  private function w8_fields(string $type): array {
    $common = [
      'permanent_address' => 'Permanent residence address (street and number; no P.O. box)',
      'permanent_city' => 'City or town, region, and postal code',
      'permanent_country' => 'Permanent residence country',
      'mailing_address' => 'Mailing address (if different)',
      'mailing_city' => 'Mailing city, region, and postal code',
      'mailing_country' => 'Mailing country (if different)',
      'us_tin' => 'U.S. taxpayer identification number (if required)',
      'foreign_tin' => 'Foreign tax identifying number (if applicable)',
      'reference' => 'Reference number(s) (if applicable)',
    ];
    if ($type === 'w8ben') return array_merge(
      ['beneficial_owner' => 'Name of individual beneficial owner', 'country' => 'Country of citizenship'],
      $common,
      ['date_of_birth' => 'Date of birth (if required)', 'treaty_country' => 'Treaty country (if claiming benefits)',
       'treaty_article' => 'Treaty article and paragraph (special rate only)', 'treaty_rate' => 'Claimed withholding rate % (special rate only)',
       'treaty_income' => 'Type of income (special rate only)', 'treaty_conditions' => 'Additional treaty conditions (special rate only)']
    );
    return array_merge(
      ['beneficial_owner' => 'Name of organization beneficial owner', 'country' => 'Country of incorporation or organization',
       'disregarded_entity' => 'Disregarded entity receiving payment (if applicable)',
       'chapter3_status' => 'Chapter 3 status (entity type)', 'chapter4_status' => 'Chapter 4 / FATCA status'],
      $common,
      ['giin' => 'GIIN (if applicable)', 'branch_status' => 'Disregarded entity or branch status (Part II, if applicable)',
       'branch_address' => 'Disregarded entity or branch address (if applicable)', 'branch_giin' => 'Branch GIIN (if applicable)',
       'treaty_country' => 'Treaty country (if claiming benefits)', 'lob' => 'Limitation on benefits provision (if claiming treaty benefits)',
       'treaty_article' => 'Treaty article and paragraph (special rate only)', 'treaty_rate' => 'Claimed withholding rate % (special rate only)',
       'treaty_income' => 'Type of income (special rate only)', 'treaty_conditions' => 'Additional treaty conditions (special rate only)',
       'status_details' => 'Applicable Chapter 4 certification details', 'us_owners' => 'Substantial U.S. owners / controlling U.S. persons (Part XXIX, if applicable)']
    );
  }

  private function w8_chapter3_options(): array {
    return ['Corporation', 'Partnership', 'Simple trust', 'Tax-exempt organization', 'Complex trust',
      'Foreign Government - Controlled Entity', 'Central Bank of Issue', 'Private foundation', 'Estate',
      'Foreign Government - Integral Part', 'Grantor trust', 'Disregarded entity', 'International organization'];
  }

  private function w8_chapter4_options(): array {
    return ['Nonparticipating FFI', 'Participating FFI', 'Reporting Model 1 FFI', 'Reporting Model 2 FFI',
      'Registered deemed-compliant FFI', 'Sponsored FFI', 'Certified deemed-compliant nonregistering local bank',
      'Certified deemed-compliant FFI with only low-value accounts', 'Certified deemed-compliant sponsored closely held investment vehicle',
      'Certified deemed-compliant limited life debt investment entity', 'Certain investment entities that do not maintain financial accounts',
      'Owner-documented FFI', 'Restricted distributor', 'Nonreporting IGA FFI', 'Foreign government or central bank',
      'International organization', 'Exempt retirement plans', 'Entity wholly owned by exempt beneficial owners',
      'Territory financial institution', 'Excepted nonfinancial group entity', 'Excepted nonfinancial start-up company',
      'Excepted nonfinancial entity in liquidation or bankruptcy', '501(c) organization', 'Nonprofit organization',
      'Publicly traded NFFE or affiliate', 'Excepted territory NFFE', 'Active NFFE', 'Passive NFFE',
      'Excepted inter-affiliate FFI', 'Direct reporting NFFE', 'Sponsored direct reporting NFFE',
      'Account that is not a financial account'];
  }

  private function w8_status_requires_details(string $status): bool {
    return !in_array($status, ['Nonparticipating FFI', 'Participating FFI', 'Reporting Model 1 FFI',
      'Reporting Model 2 FFI', 'Registered deemed-compliant FFI', 'Direct reporting NFFE',
      'Account that is not a financial account'], true);
  }

  private function w8_certification_text(string $type): string {
    return $type==='w8ben'?'Under penalties of perjury, I declare that I have examined the information on this form and to the best of my knowledge and belief it is true, correct, and complete. I further certify under penalties of perjury that: • I am the individual that is the beneficial owner (or am authorized to sign for the individual that is the beneficial owner) of all the income or proceeds to which this form relates or am using this form to document myself for chapter 4 purposes; • The person named on line 1 of this form is not a U.S. person; • This form relates to: (a) income not effectively connected with the conduct of a trade or business in the United States; (b) income effectively connected with the conduct of a trade or business in the United States but is not subject to tax under an applicable income tax treaty; (c) the partner’s share of a partnership’s effectively connected taxable income; or (d) the partner’s amount realized from the transfer of a partnership interest subject to withholding under section 1446(f); • The person named on line 1 of this form is a resident of the treaty country listed on line 9 of the form (if any) within the meaning of the income tax treaty between the United States and that country; and • For broker transactions or barter exchanges, the beneficial owner is an exempt foreign person as defined in the instructions. Furthermore, I authorize this form to be provided to any withholding agent that has control, receipt, or custody of the income of which I am the beneficial owner or any withholding agent that can disburse or make payments of the income of which I am the beneficial owner. I agree that I will submit a new form within 30 days if any certification made on this form becomes incorrect.':'Under penalties of perjury, I declare that I have examined the information on this form and to the best of my knowledge and belief it is true, correct, and complete. I further certify under penalties of perjury that: • The entity identified on line 1 of this form is the beneficial owner of all the income or proceeds to which this form relates, is using this form to certify its status for chapter 4 purposes, or is submitting this form for purposes of section 6050W or 6050Y; • The entity identified on line 1 of this form is not a U.S. person; • This form relates to: (a) income not effectively connected with the conduct of a trade or business in the United States, (b) income effectively connected with the conduct of a trade or business in the United States but is not subject to tax under an income tax treaty, (c) the partner’s share of a partnership’s effectively connected taxable income, or (d) the partner’s amount realized from the transfer of a partnership interest subject to withholding under section 1446(f); and • For broker transactions or barter exchanges, the beneficial owner is an exempt foreign person as defined in the instructions. Furthermore, I authorize this form to be provided to any withholding agent that has control, receipt, or custody of the income of which the entity on line 1 is the beneficial owner or any withholding agent that can disburse or make payments of the income of which the entity on line 1 is the beneficial owner. I agree that I will submit a new form within 30 days if any certification on this form becomes incorrect. I certify that I have the capacity to sign for the entity identified on line 1 of this form.';
  }

  public function render_w8ben_shortcode($atts = []): string { return $this->render_w8_shortcode('w8ben'); }
  public function render_w8bene_shortcode($atts = []): string { return $this->render_w8_shortcode('w8bene'); }

  private function render_w8_shortcode(string $type): string {
    $this->disable_form_cache();
    $name = $type === 'w8ben' ? 'W-8BEN' : 'W-8BEN-E';
    if ($this->requires_form_login() && !is_user_logged_in()) return '<div class="w9fc-login-required"><p>Please log in to access Form ' . esc_html($name) . '. <a href="' . esc_url($this->form_login_url($this->form_return_url())) . '">Log in</a></p></div>';
    wp_enqueue_style('w9fc');
    wp_enqueue_script('w9fc');
    $settings = $this->settings();
    if ($error=$this->pdf_configuration_error($type)) return $error;
    ob_start();
    include __DIR__ . '/w8-form.php';
    return (string)ob_get_clean();
  }

  public function handle_w8_submit(): void {
    $this->disable_form_cache();
    if ($this->requires_form_login() && !is_user_logged_in()) wp_die('Please log in to submit this form.', 'Login required', ['response' => 403]);
    $type = isset($_POST['w8_type']) && is_string($_POST['w8_type']) ? sanitize_key(wp_unslash($_POST['w8_type'])) : '';
    if (!in_array($type, ['w8ben', 'w8bene'], true)) wp_die('Invalid form type.', '', ['response' => 400]);
    $nonce = isset($_POST['w8_nonce']) && is_string($_POST['w8_nonce']) ? sanitize_text_field(wp_unslash($_POST['w8_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'w9fc_submit_' . $type)) $this->redirect_with_error('nonce');
    $settings = $this->settings();
    if (!$this->is_premium_active()) {
      global $wpdb;
      $lock = 'w9fc_free_' . md5($wpdb->prefix . DB_NAME);
      if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) wp_die('Please try again in a moment.', '', ['response' => 503]);
      register_shutdown_function(static function () use ($wpdb, $lock) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); });
      wp_cache_delete(self::USAGE_OPTION, 'options');
    }
    if ($this->submission_limit_reached()) $this->redirect_with_error('upgrade_limit');
    if (!$this->rate_limit_check_and_increment((int)$settings['rate_limit_max'], (int)$settings['rate_limit_window_minutes'])) $this->redirect_with_error('rate_limited');
    $secret = trim((string)$settings['recaptcha_secret_key']);
    if ($secret !== '') {
      $token = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';
      if (!$token || !$this->verify_recaptcha_v2($token, $secret)) $this->redirect_with_error('recaptcha');
    }
    $input = isset($_POST['w8']) && is_array($_POST['w8']) ? wp_unslash($_POST['w8']) : [];
    $data = [];
    foreach ($this->w8_fields($type) as $key => $label) {
      $value = $input[$key] ?? '';
      $data[$key] = is_scalar($value) ? ($key === 'status_details' || $key === 'us_owners' || $key === 'treaty_conditions' ? sanitize_textarea_field((string)$value) : sanitize_text_field((string)$value)) : '';
    }
    $data['ftin_not_required'] = !empty($input['ftin_not_required']) ? 1 : 0;
    $data['financial_account'] = !empty($input['financial_account']) ? 1 : 0;
    foreach (['beneficial_owner','country','permanent_address','permanent_city','permanent_country'] as $key) if ($data[$key] === '') $this->redirect_with_error('w8_fields');
    if ($type==='w8ben' && !$data['financial_account'] && $data['ftin_not_required']) $this->redirect_with_error('w8_account');
    if (($type==='w8bene'||$data['financial_account']) && $data['foreign_tin'] === '' && !$data['ftin_not_required']) $this->redirect_with_error('w8_ftin');
    if ($data['foreign_tin'] !== '' && $data['ftin_not_required']) $this->redirect_with_error('w8_conflict');
    if ($data['mailing_address'] !== '' && ($data['mailing_city'] === '' || $data['mailing_country'] === '')) $this->redirect_with_error('w8_fields');
    if ($data['mailing_address'] === '' && ($data['mailing_city'] !== '' || $data['mailing_country'] !== '')) $this->redirect_with_error('w8_fields');
    if (empty($_POST['w8_pdf_scope'])) $this->redirect_with_error('w8_confirm');
    if ($data['us_tin']!=='' && !preg_match('/^(?:[0-9]{9}|[0-9]{3}-[0-9]{2}-[0-9]{4}|[0-9]{2}-[0-9]{7})$/D',$data['us_tin'])) $this->redirect_with_error('tin_value');
    if ($type==='w8ben' && $data['date_of_birth']>gmdate('Y-m-d')) $this->redirect_with_error('w8_fields');
    if ($type==='w8ben' && $data['treaty_country']!=='' && (($data['us_tin']==='' && $data['foreign_tin']==='') || empty($_POST['resident']))) $this->redirect_with_error('w8_treaty');
    if ($type==='w8bene' && ($data['treaty_country'] !== '' || $data['treaty_article'] !== '' || $data['treaty_rate'] !== '' || $data['treaty_income'] !== '' || $data['treaty_conditions'] !== '')) $this->redirect_with_error('w8_entity_treaty');
    if ($type === 'w8bene') {
      if (!in_array($data['chapter3_status'], $this->w8_chapter3_options(), true) ||
          !in_array($data['chapter4_status'], $this->w8_chapter4_options(), true)) $this->redirect_with_error('w8_status');
      if ($data['chapter3_status'] !== 'Corporation' || !in_array($data['chapter4_status'], ['Active NFFE','Passive NFFE'], true)) $this->redirect_with_error('w8_entity');
      if ($data['disregarded_entity'] !== '' || $data['branch_status'] !== '' || $data['branch_address'] !== '' || $data['branch_giin'] !== '' || $data['giin'] !== '' || $data['lob'] !== '' || $data['status_details'] !== '' || $data['us_owners'] !== '') $this->redirect_with_error('w8_details');
      if (($data['chapter4_status']==='Active NFFE' && !empty($_POST['w8_passive_cert'])) ||
          ($data['chapter4_status']==='Passive NFFE' && !empty($_POST['w8_active_cert']))) $this->redirect_with_error('w8_status');
      if ($data['chapter4_status'] === 'Passive NFFE' && ($data['us_owners'] !== '' || empty($input['no_us_owners']) || empty($_POST['w8_passive_cert']))) $this->redirect_with_error('w8_status');
      if ($data['chapter4_status'] === 'Active NFFE' && (empty($_POST['w8_active_cert']) || !empty($input['no_us_owners']))) $this->redirect_with_error('w8_status');
      if ($data['us_owners'] !== '' && !empty($input['no_us_owners'])) $this->redirect_with_error('w8_status');
      $data['no_us_owners'] = !empty($input['no_us_owners']) ? 1 : 0;
      $data['active_nffe_cert'] = !empty($_POST['w8_active_cert']) ? 1 : 0;
      $data['passive_nffe_cert'] = !empty($_POST['w8_passive_cert']) ? 1 : 0;
    }
    if ($data['treaty_country'] !== '' && $type === 'w8bene' && $data['lob'] === '') $this->redirect_with_error('w8_treaty');
    if ($type === 'w8ben' && $data['date_of_birth'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date_of_birth']) || !checkdate((int)substr($data['date_of_birth'],5,2), (int)substr($data['date_of_birth'],8,2), (int)substr($data['date_of_birth'],0,4)))) $this->redirect_with_error('w8_fields');
    if ($type === 'w8ben' && $data['financial_account'] && $data['date_of_birth'] === '') $this->redirect_with_error('w8_fields');
    if ($data['treaty_article'] !== '' || $data['treaty_rate'] !== '' || $data['treaty_income'] !== '' || $data['treaty_conditions'] !== '') {
      if ($data['treaty_country'] === '' || $data['treaty_article'] === '' || $data['treaty_rate'] === '' || $data['treaty_income'] === '' || $data['treaty_conditions'] === '' ||
          !preg_match('/^[0-9]{1,3}(?:[.][0-9]{1,2})?$/D',$data['treaty_rate']) || (float)$data['treaty_rate'] < 0 || (float)$data['treaty_rate'] > 100) $this->redirect_with_error('w8_treaty');
    }
    $signer = isset($_POST['w8_signer']) && is_string($_POST['w8_signer']) ? sanitize_text_field(wp_unslash($_POST['w8_signer'])) : '';
    $date = isset($_POST['w8_signed_date']) && is_string($_POST['w8_signed_date']) ? sanitize_text_field(wp_unslash($_POST['w8_signed_date'])) : '';
    if (!$signer || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date,5,2), (int)substr($date,8,2), (int)substr($date,0,4)) || empty($_POST['w8_capacity']) || empty($_POST['w8_certify'])) $this->redirect_with_error('w8_fields');
    $signature = isset($_POST['signature_data']) && is_string($_POST['signature_data']) ? $this->sanitize_signature_data_url((string)wp_unslash($_POST['signature_data'])) : '';
    if ($signature === '') $this->redirect_with_error('signature');
    $signature_bytes = base64_decode(substr($signature, strlen('data:image/png;base64,')), true);
    $signature_size = is_string($signature_bytes) ? @getimagesizefromstring($signature_bytes) : false;
    if (!$signature_size || $signature_size[0] < 100 || $signature_size[1] < 50 || $signature_size[2] !== IMAGETYPE_PNG) $this->redirect_with_error('signature');
    if ($type==='w8ben' && !empty($_POST['resident']) && $data['treaty_country']==='') $this->redirect_with_error('w8_treaty');
    $data['signer'] = $signer;
    $data['signed_date'] = $date;
    $data['certified'] = 1;
    $data['capacity'] = 1;
    $data['certification_text'] = $this->w8_certification_text($type);
    $data['form_revision'] = 'October 2021';
    $data['pdf_schema'] = 1;
    $data['pdf_scenario_confirm'] = 1;
    $data['resident_attested']=$data['treaty_country']!=='';
    $sealed=$this->seal_record($type,$data,$signature);
    $email = isset($_POST['w8_email']) && is_string($_POST['w8_email']) ? sanitize_email(wp_unslash($_POST['w8_email'])) : '';
    if (!is_email($email)) $email = '';
    global $wpdb;
    $ok = $wpdb->insert($this->table_name(), $sealed + [
      'form_type' => $type, 
      'name_legal' => $data['beneficial_owner'], 'business_name' => $type === 'w8bene' ? $data['beneficial_owner'] : '',
      'tax_classification' => $type === 'w8bene' ? 'Foreign entity' : 'Foreign individual',
      'address_line' => $data['permanent_address'], 'city' => '', 'state' => '', 'zip' => '',
      'tin_type' => $data['us_tin'] === '' ? '' : 'US TIN', 'tin_value' => '', 'tin_last4' => $this->tin_last4($data['us_tin']),
      'signed_date' => $date, 'submitter_email' => $email,
      'status' => 'new', 'submitted_by_user_id' => get_current_user_id(), 'user_ip' => $this->client_ip(),
      'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '',
      'created_at' => current_time('mysql'),
    ]);
    if (!$ok) $this->redirect_with_error('db');
    $id = (int)$wpdb->insert_id;
    $this->log_audit('submit', $id);
    $this->record_submission_usage();
    $this->mark_request_fulfilled($id, $type);
    $entry = $this->get_entry($id);
    if ($entry) $this->send_emails_for_entry($entry);
    if (($_POST['w8_inline']??'')==='1') wp_send_json_success($id);
    $return = wp_get_referer() ?: get_permalink((int)$settings[$type . '_page_id']);
    wp_safe_redirect(add_query_arg('w9_success', (string)$id, remove_query_arg('w9_error', $return ?: home_url('/'))));
    exit;
  }

  private function w8_payload(array $entry): array {
    $json = $this->decrypt_string((string)($entry['w8_payload_enc'] ?? ''));
    $data = $json ? json_decode($json, true) : null;
    return is_array($data) ? $data : [];
  }

  private function w8_mask_tin(string $value, string $last_four = ''): string {
    if ($value === '' && $last_four === '') return '(not supplied)';
    $suffix = $last_four !== '' ? $last_four : substr($value, -4);
    return '••••' . $suffix;
  }

  private function render_w8_revealed_tins(array $entry): void {
    $id = (int)$entry['id'];
    $data = $this->w8_payload($entry);
    $us_tin = trim((string)($data['us_tin'] ?? ''));
    $foreign_tin = trim((string)($data['foreign_tin'] ?? ''));
    nocache_headers();
    $this->log_audit('reveal_tin', $id);
    echo '<div class="wrap"><h1>Reveal tax IDs for Form ' . esc_html($this->entry_form_label($entry)) . ' Entry #' . esc_html((string)$id) . '</h1>';
    if ($us_tin === '' && $foreign_tin === '') echo '<p>No U.S. or foreign TIN was submitted in the stored form fields. Older signed PDFs may contain additional information.</p>';
    if ($us_tin !== '') echo '<p><strong>U.S. TIN:</strong> ' . esc_html($us_tin) . '</p>';
    if ($foreign_tin !== '') echo '<p><strong>Foreign TIN:</strong> ' . esc_html($foreign_tin) . '</p>';
    echo '<p><a class="button" href="' . esc_url($this->admin_view_url($id)) . '">Back</a></p></div>';
    exit;
  }

  private function render_w8_admin_view(array $entry): void {
    $id = (int)$entry['id'];
    $type = (string)$entry['form_type'];
    $data = $this->w8_payload($entry);
    echo '<div class="wrap"><h1>Form ' . esc_html($this->entry_form_label($entry)) . ' submission #' . esc_html((string)$id) . '</h1>';
    echo '<p><a class="button button-primary" href="' . esc_url($this->download_url($id)) . '">Download signed IRS PDF</a> ';
    echo '<a class="button" href="' . esc_url($this->reveal_tin_url($id)) . '">Reveal TIN</a> <a class="button" href="' . esc_url(admin_url('admin.php?page=w9fc_entries')) . '">Back to entries</a></p>';
    echo '<table class="widefat striped" style="max-width:980px">';
    $this->admin_row('Form', $this->entry_form_label($entry));
    $this->admin_row('Status', $entry['status']);
    $this->admin_row('Submitted', $entry['created_at']);
    $this->admin_row('WordPress user ID', $entry['submitted_by_user_id']);
    foreach ($this->w8_fields($type) as $key => $label) {
      if (in_array($key, ['us_tin','foreign_tin'], true)) continue;
      $this->admin_row($label, $data[$key] ?? '');
    }
    $this->admin_row('U.S. TIN', $this->w8_mask_tin((string)($data['us_tin'] ?? ''), (string)($entry['tin_last4'] ?? '')));
    $this->admin_row('Foreign TIN', $this->w8_mask_tin((string)($data['foreign_tin'] ?? '')));
    $this->signing_evidence_rows($data);
    $this->admin_row('Printed signer', $data['signer'] ?? '');
    $this->admin_row('Certification affirmed', $data['certification_text'] ?? 'See signed PDF');
    $this->admin_row('Signed date', $entry['signed_date']);
    echo '</table>';
    if (strpos((string)$entry['signature_data'], 'data:image/png;base64,') === 0) echo '<p><strong>Signature:</strong><br><img alt="Signature" style="max-width:520px;width:100%;border:1px solid #ccc" src="' . esc_attr((string)$entry['signature_data']) . '"></p>';
    echo '<p>Review the status, applicable certifications, and treaty claim against the IRS instructions before relying on this record.</p></div>';
  }

  public function handle_download_w8_pdf(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    check_admin_referer('w9fc_download_w8_pdf');
    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    $entry = $id ? $this->get_entry($id) : null;
    if (!$entry || !in_array((string)($entry['form_type'] ?? ''), ['w8ben','w8bene'], true)) wp_die('Entry not found.', '', ['response' => 404]);
    $this->serve_record($entry);
  }
}
