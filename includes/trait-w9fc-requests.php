<?php
if (!defined('ABSPATH')) exit;

/**
 * Emailed form requests with tracking and automatic reminders (added in 1.8.0).
 *
 * - Admin enters email addresses, picks a form, and the plugin emails each person a link.
 * - Each link carries a one-time-style tracking token (w9fc_req).
 * - Only the request token links a submission to an invitation.
 * - Licensed sites can have a daily cron send reminders to people who have not responded.
 * No taxpayer data is ever placed in these emails.
 */
trait W9FC_Requests_Trait {
  private function requests_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'w9_requests';
  }

  private function request_types(): array {
    return ['w9' => 'W-9', 'w8ben' => 'W-8BEN', 'w8bene' => 'W-8BEN-E'];
  }

  private function ensure_requests_table(): void {
    global $wpdb;
    $table = str_replace('`', '', $this->requests_table());
    $charset = $wpdb->get_charset_collate();
    $wpdb->query("CREATE TABLE IF NOT EXISTS `{$table}` (
      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      `token` VARCHAR(32) NOT NULL,
      `email` VARCHAR(254) NOT NULL,
      `recipient_name` VARCHAR(190) NULL,
      `form_type` VARCHAR(12) NOT NULL DEFAULT 'w9',
      `status` VARCHAR(12) NOT NULL DEFAULT 'pending',
      `created_at` DATETIME NOT NULL,
      `last_sent_at` DATETIME NOT NULL,
      `reminder_count` INT UNSIGNED NOT NULL DEFAULT 0,
      `fulfilled_entry_id` BIGINT UNSIGNED NULL,
      `fulfilled_at` DATETIME NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `token` (`token`),
      KEY `status_sent` (`status`, `last_sent_at`),
      KEY `email_type` (`email`(100), `form_type`)
    ) {$charset}");
  }

  private function request_form_url(string $type, string $token): string {
    $s = $this->settings();
    $page_id = (int)($s[$type === 'w9' ? 'form_page_id' : $type . '_page_id'] ?? 0);
    $page = $page_id > 0 ? get_post($page_id) : null;
    if (!($page instanceof WP_Post) || $page->post_type !== 'page' || $page->post_status === 'trash') {
      $page_id = $type === 'w9' ? $this->ensure_form_page_exists() : $this->ensure_w8_page_exists($type, $s);
    }
    $url = $page_id > 0 ? get_permalink($page_id) : '';
    if (!$url) return '';
    return add_query_arg('w9fc_req', $token, $url);
  }

  private function parse_request_recipients(string $raw): array {
    $out = [];
    $lines = preg_split('/[\r\n;]+/', $raw);
    foreach ((array)$lines as $line) {
      $line = trim((string)$line);
      if ($line === '') continue;
      $name = '';
      $email = '';
      if (preg_match('/^(.*?)<\s*([^>]+?)\s*>$/', $line, $m)) {
        $name = trim($m[1], " \t\"'");
        $email = $m[2];
      } elseif (strpos($line, ',') !== false) {
        foreach (array_map('trim', explode(',', $line)) as $part) {
          if ($part === '') continue;
          if (is_email($part)) {
            if ($email === '') $email = $part;
          } elseif ($name === '') {
            $name = $part;
          }
        }
      } else {
        $email = $line;
      }
      $email = sanitize_email($email);
      if (!is_email($email)) continue;
      $key = strtolower($email);
      if (isset($out[$key])) continue;
      $out[$key] = ['email' => $email, 'name' => sanitize_text_field($name)];
    }
    return array_values($out);
  }

  private function send_request_email(array $row, bool $is_reminder): bool {
    $type = (string)($row['form_type'] ?? 'w9');
    $types = $this->request_types();
    if (!isset($types[$type])) return false;
    $email = (string)($row['email'] ?? '');
    if (!is_email($email)) return false;
    $url = $this->request_form_url($type, (string)($row['token'] ?? ''));
    if ($url === '') return false;

    $s = $this->settings();
    $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $label = $types[$type];
    $name = trim((string)($row['recipient_name'] ?? ''));

    $lines = [$name !== '' ? 'Hello ' . $name . ',' : 'Hello,', ''];
    if ($is_reminder) {
      $lines[] = 'This is a friendly reminder that we still need your completed ' . $label . ' form.';
    } else {
      $lines[] = $site . ' is requesting a completed ' . $label . ' form for our records.';
    }
    $lines[] = '';
    $lines[] = 'Please complete and sign it here:';
    $lines[] = $url;
    $lines[] = '';
    if (!empty($s['require_login_for_tax_forms'])) {
      $lines[] = 'You may be asked to log in or register first.';
      $lines[] = '';
    }
    $lines[] = 'For your security, never reply to this email with your tax ID number or other tax details. Enter them only on the secure form above.';
    $lines[] = '';
    $lines[] = 'Thank you,';
    $lines[] = $site;

    $subject = ($is_reminder ? 'Reminder: ' : '') . $site . ' needs your ' . $label . ' form';
    $headers = ['Content-Type: text/plain; charset=UTF-8'];

    $from_name = trim((string)($s['from_name'] ?? ''));
    $name_filter = null;
    if ($from_name !== '') {
      $name_filter = static function () use ($from_name) {
        return wp_specialchars_decode($from_name, ENT_QUOTES);
      };
      add_filter('wp_mail_from_name', $name_filter);
    }
    $sent = (bool)wp_mail($email, $subject, implode("\n", $lines), $headers);
    if ($name_filter !== null) remove_filter('wp_mail_from_name', $name_filter);
    return $sent;
  }

  private function request_admin_redirect(string $type, string $message): void {
    $url = add_query_arg([
      'page' => 'w9fc_requests',
      'w9fc_req_notice' => $type,
      'w9fc_req_msg' => rawurlencode($message),
    ], admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
  }

  public function handle_send_requests(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    check_admin_referer('w9fc_send_requests');

    $type = isset($_POST['request_form_type']) && is_string($_POST['request_form_type']) ? sanitize_key(wp_unslash($_POST['request_form_type'])) : 'w9';
    if (!isset($this->request_types()[$type])) $type = 'w9';

    $raw = isset($_POST['request_recipients']) && is_string($_POST['request_recipients']) ? substr((string)wp_unslash($_POST['request_recipients']), 0, 20000) : '';
    $recipients = $this->parse_request_recipients($raw);
    if (!$recipients) $this->request_admin_redirect('error', 'No valid email addresses were found. Enter one per line.');

    $truncated = count($recipients) > 50;
    $recipients = array_slice($recipients, 0, 50);

    global $wpdb;
    $table = $this->requests_table();
    $sent = 0;
    $skipped = 0;
    $failed = 0;
    foreach ($recipients as $r) {
      $existing = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE LOWER(email) = %s AND form_type = %s AND status = 'pending' LIMIT 1",
        strtolower($r['email']),
        $type
      ));
      if ($existing > 0) { $skipped++; continue; }

      $now = current_time('mysql', true);
      $row = [
        'token' => bin2hex(random_bytes(16)),
        'email' => $r['email'],
        'recipient_name' => $r['name'],
        'form_type' => $type,
        'status' => 'pending',
        'created_at' => $now,
        'last_sent_at' => $now,
        'reminder_count' => 0,
      ];
      if (!$wpdb->insert($table, $row)) { $failed++; continue; }
      if ($this->send_request_email($row, false)) $sent++; else $failed++;
    }

    $msg = 'Sent ' . $sent . ' request' . ($sent === 1 ? '' : 's') . '.';
    if ($skipped) $msg .= ' Skipped ' . $skipped . ' (a request is already pending for that email).';
    if ($failed) $msg .= ' ' . $failed . ' could not be sent; check your site email settings.';
    if ($truncated) $msg .= ' Only the first 50 addresses were processed.';
    $this->request_admin_redirect($failed && !$sent ? 'error' : 'success', $msg);
  }

  public function handle_request_remind(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    $id = isset($_POST['request_id']) ? absint($_POST['request_id']) : 0;
    check_admin_referer('w9fc_request_remind_' . $id);
    global $wpdb;
    $table = $this->requests_table();
    $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND status = 'pending'", $id), ARRAY_A) : null;
    if (!$row) $this->request_admin_redirect('error', 'That request is no longer pending.');
    if ($this->send_request_email($row, true)) {
      $wpdb->update($table, [
        'last_sent_at' => current_time('mysql', true),
        'reminder_count' => (int)$row['reminder_count'] + 1,
      ], ['id' => $id]);
      $this->request_admin_redirect('success', 'Reminder sent.');
    }
    $this->request_admin_redirect('error', 'The reminder could not be sent; check your site email settings.');
  }

  public function handle_request_cancel(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    $id = isset($_POST['request_id']) ? absint($_POST['request_id']) : 0;
    check_admin_referer('w9fc_request_cancel_' . $id);
    global $wpdb;
    if ($id) $wpdb->update($this->requests_table(), ['status' => 'cancelled'], ['id' => $id, 'status' => 'pending']);
    $this->request_admin_redirect('success', 'Request cancelled.');
  }

  public function cron_request_reminders(): void {
    $s = $this->settings();
    if (empty($s['request_reminders_enabled']) || !$this->is_premium_active()) return;
    $days = max(1, (int)($s['request_reminder_days'] ?? 7));
    $max = max(1, (int)($s['request_reminder_max'] ?? 3));
    global $wpdb;
    $table = $this->requests_table();
    $cutoff = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
    $rows = $wpdb->get_results($wpdb->prepare(
      "SELECT * FROM {$table} WHERE status = 'pending' AND reminder_count < %d AND last_sent_at <= %s ORDER BY last_sent_at ASC LIMIT 50",
      $max,
      $cutoff
    ), ARRAY_A);
    foreach ((array)$rows as $row) {
      if ($this->send_request_email($row, true)) {
        $wpdb->update($table, [
          'last_sent_at' => current_time('mysql', true),
          'reminder_count' => (int)$row['reminder_count'] + 1,
        ], ['id' => (int)$row['id']]);
      }
    }
  }

  private function request_token_from_page(): string {
    $token = isset($_GET['w9fc_req']) && is_string($_GET['w9fc_req']) ? sanitize_text_field(wp_unslash($_GET['w9fc_req'])) : '';
    return preg_match('/^[a-f0-9]{32}$/D', $token) ? $token : '';
  }

  private function mark_request_fulfilled(int $entry_id, string $form_type): void {
    if (!isset($this->request_types()[$form_type])) return;
    global $wpdb;
    $table = $this->requests_table();

    // A hidden value survives a changed/missing HTTP referrer; accept only the
    // unambiguous request token for the submitted form type.
    $token = isset($_POST['w9fc_req']) && is_string($_POST['w9fc_req']) ? sanitize_text_field(wp_unslash($_POST['w9fc_req'])) : '';
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
      $token = '';
      $ref = wp_get_referer();
      $query = is_string($ref) ? wp_parse_url($ref, PHP_URL_QUERY) : null;
      if (is_string($query)) {
        parse_str($query, $args);
        if (isset($args['w9fc_req']) && is_string($args['w9fc_req']) && preg_match('/^[a-f0-9]{32}$/D', $args['w9fc_req'])) $token = $args['w9fc_req'];
      }
    }
    if ($token !== '') {
      $id = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE token = %s AND form_type = %s AND status = 'pending' LIMIT 1",
        $token,
        $form_type
      ));
      if ($id > 0) {
        $wpdb->update($table, [
          'status' => 'fulfilled',
          'fulfilled_entry_id' => $entry_id,
          'fulfilled_at' => current_time('mysql', true),
        ], ['id' => $id, 'status' => 'pending']);
      }
    }
  }

  private function verified_request_entry_id(int $request_id): int {
    if ($request_id <= 0) return 0;
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT status, form_type, fulfilled_entry_id FROM {$this->requests_table()} WHERE id = %d",
      $request_id
    ), ARRAY_A);
    if (!is_array($row) || $row['status'] !== 'fulfilled' || (int)$row['fulfilled_entry_id'] <= 0) return 0;
    $entry = $this->get_entry((int)$row['fulfilled_entry_id']);
    if (!$entry || (string)($entry['form_type'] ?: 'w9') !== (string)$row['form_type']) return 0;
    return (int)$entry['id'];
  }

  public function render_admin_requests(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    global $wpdb;
    $table = $this->requests_table();
    $s = $this->settings();
    $types = $this->request_types();

    echo '<div class="wrap"><h1>Tax Form Requests</h1>';

    if (isset($_GET['w9fc_req_notice'])) {
      $nt = sanitize_key(wp_unslash($_GET['w9fc_req_notice']));
      $nm = isset($_GET['w9fc_req_msg']) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['w9fc_req_msg']))) : '';
      $cls = 'notice notice-' . ($nt === 'success' ? 'success' : 'error');
      echo '<div class="' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html($nm !== '' ? $nm : 'Done.') . '</p></div>';
    }

    echo '<p>Email people a secure link to your form. Requests are tracked and marked <strong>fulfilled</strong> automatically when the form is submitted. Emails never contain tax details.</p>';

    echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
    echo '<h2 style="margin-top:0;">Send requests</h2>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9fc_send_requests" />';
    wp_nonce_field('w9fc_send_requests');
    echo '<p><label for="w9fc_request_form_type"><strong>Form</strong></label><br />';
    echo '<select id="w9fc_request_form_type" name="request_form_type">';
    foreach ($types as $key => $label) echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
    echo '</select></p>';
    echo '<p><label for="w9fc_request_recipients"><strong>Recipients</strong></label><br />';
    echo '<textarea id="w9fc_request_recipients" name="request_recipients" rows="6" class="large-text" placeholder="jane@example.com&#10;Acme Landscaping &lt;billing@acme.example&gt;"></textarea></p>';
    echo '<p class="description">One per line, up to 50 at a time. Use <code>Name &lt;email&gt;</code> to personalize the greeting.</p>';
    submit_button('Send requests', 'primary', 'submit', false);
    echo '</form></div>';

    $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 200", ARRAY_A);
    $rows = is_array($rows) ? $rows : [];

    $counts = ['pending' => 0, 'fulfilled' => 0, 'cancelled' => 0];
    foreach ($rows as $r) {
      $st = (string)$r['status'];
      if (isset($counts[$st])) $counts[$st]++;
    }
    echo '<h2 style="margin-top:24px;">Recent requests</h2>';
    echo '<p>' . (int)$counts['pending'] . ' pending · ' . (int)$counts['fulfilled'] . ' fulfilled · ' . (int)$counts['cancelled'] . ' cancelled (latest 200)</p>';

    $premium = $this->is_premium_active();
    if (!empty($s['request_reminders_enabled']) && $premium) {
      echo '<p class="description">Automatic reminders are on: every ' . (int)$s['request_reminder_days'] . ' days, up to ' . (int)$s['request_reminder_max'] . ' times.</p>';
    } elseif (!$premium) {
      echo '<p class="description">Automatic reminders require an active license. You can still send reminders manually below.</p>';
    }

    echo '<div class="w9fc-table-scroll"><table class="widefat striped"><thead><tr><th>Recipient</th><th>Form</th><th>Status</th><th>Last sent</th><th>Reminders</th><th>Actions</th></tr></thead><tbody>';
    if (!$rows) {
      echo '<tr><td colspan="6">No requests yet.</td></tr>';
    }
    foreach ($rows as $r) {
      $id = (int)$r['id'];
      $label = $types[(string)$r['form_type']] ?? (string)$r['form_type'];
      $display = trim((string)$r['recipient_name']) !== '' ? $r['recipient_name'] . ' <' . $r['email'] . '>' : $r['email'];
      echo '<tr>';
      echo '<td>' . esc_html($display) . '</td>';
      echo '<td>' . esc_html($label) . '</td>';
      echo '<td>' . esc_html(ucfirst((string)$r['status'])) . '</td>';
      echo '<td>' . esc_html(get_date_from_gmt((string)$r['last_sent_at'], 'Y-m-d H:i')) . '</td>';
      echo '<td>' . (int)$r['reminder_count'] . '</td>';
      echo '<td>';
      if ($r['status'] === 'pending') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:6px;">';
        echo '<input type="hidden" name="action" value="w9fc_request_remind" /><input type="hidden" name="request_id" value="' . esc_attr((string)$id) . '" />';
        wp_nonce_field('w9fc_request_remind_' . $id);
        echo '<button class="button button-small" type="submit">Remind now</button></form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;">';
        echo '<input type="hidden" name="action" value="w9fc_request_cancel" /><input type="hidden" name="request_id" value="' . esc_attr((string)$id) . '" />';
        wp_nonce_field('w9fc_request_cancel_' . $id);
        echo '<button class="button button-small w9fc-destructive" type="submit">Cancel</button></form>';
      } elseif ($r['status'] === 'fulfilled') {
        $view = add_query_arg(['page' => 'w9fc_entries', 'w9fc_request_id' => $id], admin_url('admin.php'));
        echo '<a href="' . esc_url($view) . '">View entries</a>';
      } else {
        echo '—';
      }
      echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';
  }
}
