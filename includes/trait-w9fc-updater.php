<?php
if (!defined('ABSPATH')) exit;

/**
 * Self-hosted updates from w9collector.com (added in 1.9.0).
 *
 * Uses the "Update URI: https://w9collector.com" plugin header, so WordPress asks the
 * update_plugins_w9collector.com filter for updates instead of WordPress.org.
 * Update metadata must carry the license server's RSA signature (same key as license checks),
 * and the downloaded ZIP must match the signed SHA-256 before WordPress installs it.
 * Only the plugin version and site URL are sent to the update server.
 */
trait W9FC_Updater_Trait {
  private function update_slug(): string {
    return 'w9-form-collector';
  }

  private function fetch_update_info(): ?array {
    $response = wp_remote_post('https://w9collector.com/wp-json/w9fc-license/v1/update-check', [
      'timeout' => 15,
      'headers' => ['Accept' => 'application/json', 'Cache-Control' => 'no-cache, no-store'],
      'body' => ['version' => self::VERSION, 'site_url' => home_url('/')],
    ]);
    if (is_wp_error($response)) return null;
    if ((int)wp_remote_retrieve_response_code($response) !== 200) return null;

    $body = (string)wp_remote_retrieve_body($response);
    $signature = base64_decode((string)wp_remote_retrieve_header($response, 'x-w9fc-signature-rsa'), true);
    if ($signature === false || openssl_verify($body, $signature, base64_decode(self::LICENSE_PUBLIC_KEY), OPENSSL_ALGO_SHA256) !== 1) return null;

    $data = json_decode($body, true);
    if (!is_array($data) || ($data['status'] ?? '') !== 'ok' || !isset($data['version']) || !is_string($data['version'])) return null;
    return $data;
  }

  private function get_update_info(bool $force = false): ?array {
    if (!$force) {
      $cached = get_site_transient('w9fc_update_info');
      if (is_array($cached)) return !empty($cached['ok']) && is_array($cached['data'] ?? null) ? $cached['data'] : null;
    }
    $data = $this->fetch_update_info();
    if ($data === null) {
      set_site_transient('w9fc_update_info', ['ok' => false, 'checked' => time()], HOUR_IN_SECONDS);
      return null;
    }
    $keep = [
      'version' => sanitize_text_field((string)$data['version']),
      'requires' => sanitize_text_field((string)($data['requires'] ?? '')),
      'requires_php' => sanitize_text_field((string)($data['requires_php'] ?? '')),
      'tested' => sanitize_text_field((string)($data['tested'] ?? '')),
      'changelog' => sanitize_textarea_field((string)($data['changelog'] ?? '')),
      'checked' => time(),
    ];
    set_site_transient('w9fc_update_info', ['ok' => true, 'data' => $keep], 12 * HOUR_IN_SECONDS);
    return $keep;
  }

  private function update_is_available(?array $info): bool {
    return is_array($info) && !empty($info['version']) && version_compare((string)$info['version'], self::VERSION, '>');
  }

  /** Filter: update_plugins_w9collector.com */
  public function filter_update_uri_plugins($update, array $plugin_data, string $plugin_file, array $locales = []) {
    if ($plugin_file !== plugin_basename(W9FC_PLUGIN_FILE)) return $update;
    $info = $this->get_update_info(false);
    if (!$this->update_is_available($info)) return $update;
    return [
      'id' => 'https://w9collector.com',
      'slug' => $this->update_slug(),
      'plugin' => $plugin_file,
      'version' => (string)$info['version'],
      'url' => 'https://w9collector.com',
      // Marker only: a fresh signed link is requested at download time (see filter_upgrader_pre_download).
      'package' => self::UPDATE_PACKAGE_MARKER,
      'tested' => (string)($info['tested'] ?? ''),
      'requires' => (string)($info['requires'] ?? ''),
      'requires_php' => (string)($info['requires_php'] ?? ''),
    ];
  }

  /** Filter: plugins_api (the "View details" popup). */
  public function filter_plugins_api($result, $action, $args) {
    if ($action !== 'plugin_information' || !is_object($args) || (string)($args->slug ?? '') !== $this->update_slug()) return $result;
    $info = $this->get_update_info(false);
    if (!is_array($info)) return $result;
    $changelog = trim((string)($info['changelog'] ?? ''));
    return (object)[
      'name' => 'W-9 Form Collector',
      'slug' => $this->update_slug(),
      'version' => (string)$info['version'],
      'author' => '<a href="https://w9collector.com">W9Collector.com</a>',
      'homepage' => 'https://w9collector.com',
      'requires' => (string)($info['requires'] ?? ''),
      'requires_php' => (string)($info['requires_php'] ?? ''),
      'tested' => (string)($info['tested'] ?? ''),
      'sections' => [
        'description' => '<p>W-9 and W-8 tax form collection with emailed requests and reminders, drawn signatures, and encrypted tax details.</p>',
        'changelog' => $changelog !== '' ? '<p>' . nl2br(esc_html($changelog)) . '</p>' : '<p>See w9collector.com for release notes.</p>',
      ],
    ];
  }

  /** Filter: upgrader_pre_download. Fetches a fresh signed package link and verifies its SHA-256. */
  public function filter_upgrader_pre_download($reply, $package, $upgrader = null, $hook_extra = []) {
    if ($package !== self::UPDATE_PACKAGE_MARKER) return $reply;

    $data = $this->fetch_update_info();
    if (!$data) return new WP_Error('w9fc_update_unavailable', 'Could not get a verified update from w9collector.com. Try again later.');

    $issued = (int)($data['issued_at'] ?? 0);
    if ($issued <= 0 || abs(time() - $issued) > DAY_IN_SECONDS) {
      return new WP_Error('w9fc_update_stale', 'The update response was too old to trust. Try again.');
    }
    if (empty($data['update_available']) || version_compare((string)$data['version'], self::VERSION, '<=')) {
      return new WP_Error('w9fc_update_none', 'No newer version is available.');
    }
    $sha = strtolower((string)($data['sha256'] ?? ''));
    $url = (string)($data['package'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $sha) || strpos($url, 'https://w9collector.com/') !== 0) {
      return new WP_Error('w9fc_update_bad_package', 'The update package details were not valid.');
    }

    if (!function_exists('download_url')) require_once ABSPATH . 'wp-admin/includes/file.php';
    $tmp = download_url($url, 300);
    if (is_wp_error($tmp)) return $tmp;

    $hash = hash_file('sha256', $tmp);
    if (!is_string($hash) || !hash_equals($sha, $hash)) {
      @unlink($tmp);
      return new WP_Error('w9fc_update_hash', 'The downloaded update failed integrity verification and was not installed.');
    }
    return $tmp;
  }

  /** Clear cached update info once this plugin has been updated. */
  public function after_plugin_upgrade($upgrader, $options): void {
    if (!is_array($options) || ($options['action'] ?? '') !== 'update' || ($options['type'] ?? '') !== 'plugin') return;
    $plugins = isset($options['plugins']) && is_array($options['plugins']) ? $options['plugins'] : [];
    if (in_array(plugin_basename(W9FC_PLUGIN_FILE), $plugins, true)) delete_site_transient('w9fc_update_info');
  }

  public function handle_check_updates(): void {
    if (!current_user_can('update_plugins')) wp_die('Unauthorized', '', ['response' => 403]);
    check_admin_referer('w9fc_check_updates');
    delete_site_transient('w9fc_update_info');
    delete_site_transient('update_plugins');
    $info = $this->get_update_info(true);
    if ($info === null) {
      $type = 'warning';
      $msg = 'Could not reach the update server or verify its response. Try again later.';
    } elseif ($this->update_is_available($info)) {
      $type = 'success';
      $msg = 'Version ' . $info['version'] . ' is available. Install it from Dashboard > Updates or the Plugins page.';
    } else {
      $type = 'success';
      $msg = 'You are running the latest version (' . self::VERSION . ').';
    }
    wp_safe_redirect(add_query_arg([
      'page' => 'w9fc_settings',
      'w9fc_license_notice' => $type,
      'w9fc_license_message' => rawurlencode($msg),
    ], admin_url('admin.php')));
    exit;
  }

  private function render_update_card(): void {
    $cached = get_site_transient('w9fc_update_info');
    $latest = is_array($cached) && !empty($cached['ok']) && is_array($cached['data'] ?? null) ? (string)($cached['data']['version'] ?? '') : '';
    echo '<div class="card" style="max-width:900px;padding:18px;margin-top:16px;">';
    echo '<h2 style="margin-top:0;">Updates</h2>';
    echo '<p>Installed version: <strong>' . esc_html(self::VERSION) . '</strong>';
    if ($latest !== '') echo ' · Latest known: <strong>' . esc_html($latest) . '</strong>';
    echo '</p>';
    echo '<p class="description">Updates come from w9collector.com and appear in the normal WordPress Updates screen. Update checks send only this plugin version and your site URL; packages are verified by signature and checksum before install.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9fc_check_updates" />';
    wp_nonce_field('w9fc_check_updates');
    submit_button('Check for updates now', 'secondary', 'submit', false);
    echo '</form></div>';
  }
}
