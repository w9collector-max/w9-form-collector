<?php
if (!defined('ABSPATH')) exit;

trait W9FC_Installations_Trait {
  private function reporting_owner(): string {
    // Local clone detection only. Never sent to the reporting endpoint.
    return hash('sha256', strtolower(preg_replace('#^https?://#i', '', rtrim(home_url('/'), '/'))) . '|' . get_current_blog_id());
  }

  private function reporting_state(?string $activation = null): array {
    // Background requests must not restore a preference changed in another request.
    wp_cache_delete('w9fc_installation_reporting', 'options');
    $state = get_option('w9fc_installation_reporting', []);
    $owner = $this->reporting_owner();
    if (!is_array($state) || empty($state['id']) || ($state['owner'] ?? '') !== $owner) {
      $fresh = [
        'id' => wp_generate_uuid4(), 'secret' => bin2hex(random_bytes(32)),
        'owner' => $owner, 'enabled' => false, 'activation_at' => $activation,
        'initial_status' => null, 'first_reported_at' => null, 'paid_recorded' => false,
        'attempts' => 0, 'offer' => $activation !== null,
      ];
      if (empty($state)) {
        add_option('w9fc_installation_reporting', $fresh, '', false);
      } else {
        // A different URL/blog is a new installation; cloned consent is not consent.
        wp_clear_scheduled_hook('w9fc_report_installation');
        update_option('w9fc_installation_reporting', $fresh, false);
      }
      $state = get_option('w9fc_installation_reporting', $fresh);
    }
    return $state;
  }

  private function reporting_patch(string $id, array $patch): void {
    global $wpdb;
    for ($attempt = 0; $attempt < 3; $attempt++) {
      $state = $this->reporting_state();
      if ($state['id'] !== $id) return;
      $next = array_merge($state, $patch);
      if ($next === $state) return;
      // Compare-and-swap prevents a background acknowledgement from undoing opt-out.
      $changed = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
        maybe_serialize($next), 'w9fc_installation_reporting', maybe_serialize($state)
      ));
      wp_cache_delete('w9fc_installation_reporting', 'options');
      if ($changed === false || $changed > 0) return;
    }
  }

  public function activate_with_reporting($network_wide = false): void {
    if ($network_wide && is_multisite()) {
      // Each subsite has its own options, consent, allowance, and installation ID.
      foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog_id) {
        switch_to_blog((int)$blog_id);
        $this->activate_with_reporting(false);
        restore_current_blog();
      }
      return;
    }
    // Existing settings mean we cannot infer the original activation date.
    $known = get_option(self::OPT_KEY, false) === false ? gmdate('Y-m-d H:i:s') : null;
    $this->reporting_state($known);
    $this->activate();
    $this->reporting_queue();
  }

  public function reporting_init(): void {
    $this->reporting_state(); // Upgrades/lazy multisite initialization: date unknown.
    $this->reporting_queue();
  }

  private function reporting_queue(int $delay = 60): void {
    $state = $this->reporting_state();
    if (empty($state['enabled'])) return;
    $weekly = !empty($state['weekly']);
    $due = (int)($state['sent'] ?? 0) + WEEK_IN_SECONDS;
    $needs = empty($state['first_reported_at']) ||
      (empty($state['paid_recorded']) && (empty($state['weekly']) || $this->is_premium_active()) && trim((string)$this->settings()['license_key']) !== '');
    if ($weekly && !$needs) {
      $needs = true;
      $delay = max($delay, $due - time());
    }
    if ($needs && !wp_next_scheduled('w9fc_report_installation')) {
      wp_schedule_single_event(time() + $delay, 'w9fc_report_installation');
    }
  }

  private function reporting_credentials(): array {
    $state = $this->reporting_state();
    return !empty($state['enabled']) ? ['installation_id' => $state['id'], 'installation_secret' => $state['secret']] : [];
  }

  public function handle_reporting_consent(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
    check_admin_referer('w9fc_reporting_consent');
    $state = $this->reporting_state();
    $choice = $_POST['choice'] ?? '';
    if (!in_array($choice, ['yes','no','save'], true)) wp_die('Invalid preference.');
    if ($choice !== 'save' && (empty($state['offer']) || !empty($state['enabled']))) {
      wp_die('This setup choice has already been saved. Use Tax Forms Settings to change it.');
    }
    $enabled = $choice === 'yes' || ($choice === 'save' && ($_POST['installation_reporting'] ?? '') === '1');
    $patch = ['enabled' => $enabled, 'weekly' => $enabled, 'offer' => false,
      'decision_at' => gmdate('Y-m-d H:i:s'), 'notice_version' => 2, 'attempts' => 0];
    if ($enabled && empty($state['initial_status'])) {
      $patch['initial_status'] = $this->is_premium_active() ? 'paid' : 'free';
    }
    if ($enabled && empty($state['weekly'])) $patch['sent'] = 0;
    $this->reporting_patch($state['id'], $patch);
    $saved = $this->reporting_state();
    if ($saved['id'] !== $state['id'] || array_diff_assoc($patch, array_intersect_key($saved, $patch))) {
      wp_die('Could not confirm your reporting choice. Please check Settings.');
    }
    wp_clear_scheduled_hook('w9fc_report_installation');
    if ($enabled) $this->reporting_queue(5);
    $page = ($_POST['origin'] ?? '') === 'w9fc_setup' ? 'w9fc_setup' : 'w9fc_settings';
    wp_safe_redirect(add_query_arg(['page'=>$page, 'report_saved'=>1], admin_url('admin.php')));
    exit;
  }

  private function reporting_disclosure(): void {
    echo '<p>Help W9Collector measure active sites, versions and upgrades. If you agree, this site sends W9Collector.com a random site ID, authentication token, first and current free/licensed status, activation date if known and plugin version now and about weekly via WP-Cron. We record receipt times and can link the ID to a verified license during paid licensing.</p>';
    echo '<p>No tax forms, documents, signatures, taxpayer IDs, contractor details, admin email or site URL in activity reports. Separate paid checks send the key and site URL. Update checks send site URL and version. Servers see the connection IP. A temporary keyed IP hash limits abuse.</p>';
    echo '<p>Optional. All five free lifetime submissions and paid features work the same either way. You can stop future reports and ID linkage in Tax Forms &rarr; Settings. Latest activity expires after 90 days without a report at scheduled cleanup. We keep the original installation record and first license milestone for historical comparisons until deletion on review or verified request. This history has no automatic expiry. <a href="https://w9collector.com/contact/" target="_blank" rel="noopener noreferrer">Contact W9Collector about your data</a>.</p>';
  }

  public function reporting_prompt(): void {
    $page = $_GET['page'] ?? '';
    if (!in_array($page, ['w9fc_setup','w9fc_entries','w9fc_settings','w9fc_requests'], true) ||
        !current_user_can('manage_options') || is_network_admin()) return;
    $state = $this->reporting_state();
    if (isset($_GET['report_saved'])) {
      echo '<div class="notice notice-success"><p>Reporting preference saved. Weekly reporting is ' .
        (!empty($state['weekly']) && !empty($state['enabled']) ? 'on' : 'off') . '.</p></div>';
    }
    if ($page === 'w9fc_settings' || empty($state['offer']) || !empty($state['enabled'])) return;
    echo '<div class="notice notice-info"><h2>Share weekly installation reports?</h2>';
    $this->reporting_disclosure();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('w9fc_reporting_consent');
    echo '<input type="hidden" name="action" value="w9fc_reporting_consent"><input type="hidden" name="origin" value="' . esc_attr($page) . '">';
    echo '<p><button class="button" name="choice" value="yes">Share weekly reports</button> <button class="button" name="choice" value="no">Keep reporting off</button></p></form></div>';
  }

  public function render_reporting_settings(): void {
    $state = $this->reporting_state();
    echo '<div class="card"><h2>Optional installation reporting</h2>';
    $this->reporting_disclosure();
    $legacy = !empty($state['enabled']) && empty($state['weekly']);
    if ($legacy) echo '<p><strong>Original reporting is still on.</strong> Your existing one-time report and license linkage continue without weekly reports. Leave this section unchanged to keep that choice. Save unchecked to stop all reporting or check below to expand it.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('w9fc_reporting_consent');
    echo '<input type="hidden" name="action" value="w9fc_reporting_consent"><input type="hidden" name="choice" value="save">';
    echo '<label><input type="checkbox" name="installation_reporting" value="1" ' . checked(!empty($state['enabled']) && !empty($state['weekly']), true, false) . '> Share weekly reports and license linkage</label>';
    echo '<p>Installation ID for privacy requests: <code>' . esc_html($state['id']) . '</code><br>Original activation (UTC): ' . esc_html($state['activation_at'] ?: 'Unknown') . '<br>First report (UTC): ' . esc_html($state['first_reported_at'] ?: 'None') . '<br>Latest activity accepted (UTC): ' . esc_html(!empty($state['sent']) ? gmdate('Y-m-d H:i:s', $state['sent']) : 'None') . '<br>Next scheduled attempt (UTC): ' . esc_html(($next = wp_next_scheduled('w9fc_report_installation')) ? gmdate('Y-m-d H:i:s', $next) : 'None') . '</p>';
    submit_button('Save reporting preference', 'secondary');
    echo '</form></div>';
  }

  public function report_installation_background(): void {
    $state = $this->reporting_state();
    if (empty($state['enabled']) || empty($state['initial_status'])) return;
    $base = 'https://w9collector.com/wp-json/w9fc-license/v1';
    $credentials = ['installation_id' => $state['id'], 'installation_secret' => $state['secret']];
    $extra = !empty($state['weekly']) ? [
      'plugin_version' => self::VERSION, 'current_status' => $this->is_premium_active() ? 'paid' : 'free'
    ] : [];
    $response = wp_remote_post($base . '/installations/report', [
      'timeout' => 8, 'redirection' => 0,
      // Override WordPress's default User-Agent, which otherwise includes the site URL.
      'user-agent' => 'W9Collector-Installation-Reporter',
      'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
      'body' => wp_json_encode(array_merge($credentials, $extra, [
        'initial_status' => $state['initial_status'], 'activation_at' => $state['activation_at'],
      ])),
    ]);
    $data = !is_wp_error($response) ? json_decode(wp_remote_retrieve_body($response), true) : null;
    $ok = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 &&
      is_array($data) && ($data['installation_id'] ?? '') === $state['id'] && !empty($data['first_reported_at']) && (!$extra || !empty($data['activity_recorded']));
    if ($ok) {
      $this->reporting_patch($state['id'], ['first_reported_at' => $data['first_reported_at']] + ($extra ? ['sent'=>time()] : []));
      // Recheck consent after I/O. Never change local license status from analytics.
      $current = $this->reporting_state();
      if (empty($current['enabled']) || $current['id'] !== $state['id']) return;
      $key = trim((string)$this->settings()['license_key']);
      if ($key !== '' && empty($current['paid_recorded']) && (empty($current['weekly']) || $this->is_premium_active())) {
        $verified = wp_remote_post($base . '/check', [
          'timeout' => 8, 'redirection' => 0,
          'body' => array_merge(['license_key' => $key, 'site_url' => home_url('/')], $credentials),
        ]);
        $body = !is_wp_error($verified) ? json_decode(wp_remote_retrieve_body($verified), true) : null;
        $ok = !is_wp_error($verified) && wp_remote_retrieve_response_code($verified) === 200 && !empty($body['installation_recorded']);
        if ($ok) $this->reporting_patch($state['id'], ['paid_recorded' => true]);
      }
    }
    if ($ok) {
      $this->reporting_patch($state['id'], ['attempts'=>0]);
      $this->reporting_queue();
    } else {
      $attempts = min(10, (int)$state['attempts'] + 1);
      $this->reporting_patch($state['id'], ['attempts' => $attempts]);
      $this->reporting_queue(min(DAY_IN_SECONDS, 300 * (2 ** ($attempts - 1))));
    }
  }
}
