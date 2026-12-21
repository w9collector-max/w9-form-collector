<?php
/**
 * Plugin Name: W9Collector – W-9 and W-8 Forms for WordPress
 * Plugin URI: https://w9collector.com
 * Update URI: https://w9collector.com
 * Description: W-9 and W-8 tax form collection with emailed requests and reminders, optional login, drawn signatures, encrypted tax details, secure administrator downloads, and receipt notices.
 * Version: 1.12.1
 * Author: W9Collector.com
 * Author URI: https://w9collector.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * Shortcode: [w9_form]
 *
 */

if (!defined('ABSPATH')) exit;
if (!defined('W9FC_PLUGIN_FILE')) define('W9FC_PLUGIN_FILE', __FILE__);
require_once __DIR__ . '/includes/trait-w9fc-w8.php';
require_once __DIR__ . '/includes/class-w9fc-w8-pdf.php';
require_once __DIR__ . '/includes/trait-w9fc-requests.php';
require_once __DIR__ . '/includes/trait-w9fc-updater.php';
require_once __DIR__ . '/includes/trait-w9fc-installations.php';

require_once __DIR__.'/includes/trait-w9fc-record.php';
final class W9FC_Plugin {
  use W9FC_Record;
  private const W9_CERT='Under penalties of perjury, I certify that: The number shown on this form is my correct taxpayer identification number (or I am waiting for a number to be issued to me); and I am not subject to backup withholding because (a) I am exempt from backup withholding, or (b) I have not been notified by the Internal Revenue Service (IRS) that I am subject to backup withholding as a result of a failure to report all interest or dividends, or (c) the IRS has notified me that I am no longer subject to backup withholding; and I am a U.S. citizen or other U.S. person (defined in the instructions); and The FATCA code(s) entered on this form (if any) indicating that I am exempt from FATCA reporting is correct.';
  use W9FC_W8_Trait;
  use W9FC_Requests_Trait;
  use W9FC_Updater_Trait;
  use W9FC_Installations_Trait;
  public const SETUP_REDIRECT_OPTION = 'w9fc_do_setup_redirect';
  public const DEFAULT_FORM_PAGE_SLUG = 'w-9-submission';
  public const FREE_SUBMISSION_LIMIT = 5;
  public const USAGE_OPTION = 'w9fc_lifetime_submission_count';
  public const VERSION = '1.12.1';
  public const UPDATE_PACKAGE_MARKER = 'https://w9collector.com/?w9fc_package=latest';
  private const LICENSE_PUBLIC_KEY = 'LS0tLS1CRUdJTiBQVUJMSUMgS0VZLS0tLS0KTUlJQklqQU5CZ2txaGtpRzl3MEJBUUVGQUFPQ0FROEFNSUlCQ2dLQ0FRRUE2a2FDcE05S21oNWZ1UHBNbG9acAp3WjBKVmdQVzNYa2JMQ1JFRTE2ZiszcjMwV1B4NEpyZ1ZWWCtlOWJ4eU9TSzc3akMwVFFWZEh1MU5DM28yQlVzCnYzS3ByaE1ENnN1bE9HRy9sTUtNM3RMdUMyUmwrNHRySGp3aThmSGpjRGZKUlNQbzVXN0U0Ni9aNFhUT0JEOU0KaWNtMzdaQUEyUWJFZXo4SVRTRjB5cWJsdldRclNQZ3YzczE0NFptZk1mQ2ZCT3hGeGZIRjRwQnJFYVZ5Q1BBTApvWHlhS1ZTNEFBNUY4aXdKNEFGcU0zR0EydVVhNk8vU2pyMUFaVzJuYlBQYjhXdDIvZFdwWWpIUnpXOWg3OExqCnVNT0MyU3pGY3FQSmNvanJ1SXdOT3RPOHdIaVZZTFNvSjM2WEg2QnhlR2FranlXUzlsVVFnMjMwZUcrcGhmd3oKK3dJREFRQUIKLS0tLS1FTkQgUFVCTElDIEtFWS0tLS0tCg==';
  public const TABLE = 'w9_entries';
  public const OPT_KEY = 'w9fc_settings';
  public const CRON_HOOK_LICENSE_CHECK = 'w9fc_daily_license_check';
  public const CRON_HOOK_REQUEST_REMINDERS = 'w9fc_daily_request_reminders';

  private static ?self $instance = null;
  private bool $writing_license_state = false;

  public static function instance(): self {
    if (!self::$instance) self::$instance = new self();
    return self::$instance;
  }

  private function __construct() {
    register_activation_hook(__FILE__, [$this, 'activate_with_reporting']);
    register_deactivation_hook(__FILE__, [$this, 'deactivate']);

    add_action('init', [$this, 'reporting_init'], 20);
    add_action('w9fc_report_installation', [$this, 'report_installation_background']);
    add_action('admin_notices', [$this, 'reporting_prompt']);
    add_action('admin_post_w9fc_reporting_consent', [$this, 'handle_reporting_consent']);
    add_action('init', [$this, 'register_shortcodes']);
    add_action('init', [$this, 'initialize_submission_usage']);
    add_action('init', [$this, 'maybe_upgrade_database']);
    add_action('template_redirect', [$this, 'protect_form_cache']);
    add_action('wp_enqueue_scripts', [$this, 'register_front_assets']);

    add_action('admin_menu', [$this, 'admin_menu']);
    add_action('admin_init', [$this, 'maybe_do_setup_redirect']);
    add_action('admin_init', [$this, 'register_settings']);
    add_action('admin_enqueue_scripts', [$this, 'admin_enqueue']);

    add_action('admin_post_nopriv_w9_submit', [$this, 'handle_submit']);
    add_action('admin_post_w9_submit', [$this, 'handle_submit']);

    add_action('admin_post_w9_download', [$this, 'handle_download']);
    add_action('admin_post_w9_delete', [$this, 'handle_delete']);
    add_action('admin_post_w9_bulk', [$this, 'handle_bulk']);
    add_action('admin_post_w9_mark_status', [$this, 'handle_mark_status']);
    add_action('admin_post_w9_export_csv', [$this, 'handle_export_csv']);
    add_action('admin_post_w9_reveal_tin', [$this, 'handle_reveal_tin']);
    add_action('admin_post_w9fc_download_w8_pdf', [$this, 'handle_download_w8_pdf']);

    add_action('admin_post_w9fc_license_activate', [$this, 'handle_license_activate']);
    add_action('admin_post_w9fc_license_check', [$this, 'handle_license_check']);
    add_action('admin_post_w9fc_license_deactivate', [$this, 'handle_license_deactivate']);
    add_action('admin_post_w9fc_create_w8_pages', [$this, 'handle_create_w8_pages']);
    add_action('admin_post_w9fc_create_form_page', [$this, 'handle_create_form_page']);
    add_action('admin_post_w9fc_w8_submit', [$this, 'handle_w8_submit']);
    add_action('admin_post_nopriv_w9fc_w8_submit', [$this, 'handle_w8_submit']);

    add_action('admin_post_w9fc_send_requests', [$this, 'handle_send_requests']);
    add_action('admin_post_w9fc_request_remind', [$this, 'handle_request_remind']);
    add_action('admin_post_w9fc_request_cancel', [$this, 'handle_request_cancel']);

    add_filter('update_plugins_w9collector.com', [$this, 'filter_update_uri_plugins'], 10, 4);
    add_filter('plugins_api', [$this, 'filter_plugins_api'], 20, 3);
    add_filter('upgrader_pre_download', [$this, 'filter_upgrader_pre_download'], 10, 4);
    add_action('upgrader_process_complete', [$this, 'after_plugin_upgrade'], 10, 2);
    add_action('admin_post_w9fc_check_updates', [$this, 'handle_check_updates']);

    add_action(self::CRON_HOOK_LICENSE_CHECK, [$this, 'cron_license_check']);
    add_action(self::CRON_HOOK_REQUEST_REMINDERS, [$this, 'cron_request_reminders']);
  }

  // ---------------------------
  // Activation / DB
  // ---------------------------
  public function activate(): void {
    global $wpdb;

    $table = $this->table_name();
    $safe_table = str_replace('`', '', $table);
    $charset = $wpdb->get_charset_collate();

    $create_sql = "CREATE TABLE IF NOT EXISTS `{$safe_table}` (
      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      `name_legal` VARCHAR(255) NOT NULL,
      `form_type` VARCHAR(12) NOT NULL DEFAULT 'w9',
      `w8_payload_enc` LONGTEXT NULL,
      `w8_pdf_enc` LONGTEXT NULL,
      `business_name` VARCHAR(255) NULL,
      `tax_classification` VARCHAR(120) NOT NULL,
      `llc_classification` VARCHAR(1) NULL,
      `foreign_partners_3b` TINYINT(1) NOT NULL DEFAULT 0,
      `backup_withholding_struck` TINYINT(1) NOT NULL DEFAULT 0,
      `exempt_payee_code` VARCHAR(50) NULL,
      `fatca_code` VARCHAR(50) NULL,
      `address_line` VARCHAR(255) NOT NULL,
      `city` VARCHAR(120) NOT NULL,
      `state` VARCHAR(50) NOT NULL,
      `zip` VARCHAR(20) NOT NULL,
      `requester_name_address` VARCHAR(255) NULL,
      `account_numbers` VARCHAR(255) NULL,
      `tin_type` VARCHAR(40) NOT NULL,
      `tin_value` VARCHAR(60) NULL,
      `tin_value_enc` LONGTEXT NULL,
      `tin_last4` VARCHAR(4) NULL,
      `submitter_email` VARCHAR(254) NULL,
      `signature_data` LONGTEXT NOT NULL,
      `signed_date` DATE NOT NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'new',
      `reviewed_at` DATETIME NULL,
      `submitted_by_user_id` BIGINT UNSIGNED NULL,
      `user_ip` VARCHAR(64) NULL,
      `user_agent` VARCHAR(255) NULL,
      `created_at` DATETIME NOT NULL,
      PRIMARY KEY (`id`),
      KEY `created_at` (`created_at`),
      KEY `status` (`status`),
      KEY `tin_last4` (`tin_last4`)
    ) {$charset};";

    $wpdb->query($create_sql);

    $columns = [
      'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
      'name_legal' => 'VARCHAR(255) NOT NULL',
      'form_type' => "VARCHAR(12) NOT NULL DEFAULT 'w9'",
      'w8_payload_enc' => 'LONGTEXT NULL',
      'w8_pdf_enc' => 'LONGTEXT NULL',
      'business_name' => 'VARCHAR(255) NULL',
      'tax_classification' => 'VARCHAR(120) NOT NULL',
      'llc_classification' => 'VARCHAR(1) NULL',
      'foreign_partners_3b' => 'TINYINT(1) NOT NULL DEFAULT 0',
      'backup_withholding_struck' => 'TINYINT(1) NOT NULL DEFAULT 0',
      'exempt_payee_code' => 'VARCHAR(50) NULL',
      'fatca_code' => 'VARCHAR(50) NULL',
      'address_line' => 'VARCHAR(255) NOT NULL',
      'city' => 'VARCHAR(120) NOT NULL',
      'state' => 'VARCHAR(50) NOT NULL',
      'zip' => 'VARCHAR(20) NOT NULL',
      'requester_name_address' => 'VARCHAR(255) NULL',
      'account_numbers' => 'VARCHAR(255) NULL',
      'tin_type' => 'VARCHAR(40) NOT NULL',
      'tin_value' => 'VARCHAR(60) NULL',
      'tin_value_enc' => 'LONGTEXT NULL',
      'tin_last4' => 'VARCHAR(4) NULL',
      'submitter_email' => 'VARCHAR(254) NULL',
      'signature_data' => 'LONGTEXT NOT NULL',
      'signed_date' => 'DATE NOT NULL',
      'status' => "VARCHAR(20) NOT NULL DEFAULT 'new'",
      'reviewed_at' => 'DATETIME NULL',
      'submitted_by_user_id' => 'BIGINT UNSIGNED NULL',
      'user_ip' => 'VARCHAR(64) NULL',
      'user_agent' => 'VARCHAR(255) NULL',
      'created_at' => 'DATETIME NOT NULL',
    ];

    foreach ($columns as $column => $definition) {
      $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$safe_table}` LIKE %s", $column));
      if (!$exists) {
        $wpdb->query("ALTER TABLE `{$safe_table}` ADD `{$column}` {$definition}");
      }
    }

    $indexes = [
      'created_at' => '`created_at`',
      'status' => '`status`',
      'tin_last4' => '`tin_last4`',
    ];

    foreach ($indexes as $index_name => $index_columns) {
      $exists = $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM `{$safe_table}` WHERE Key_name = %s", $index_name));
      if (!$exists) {
        $wpdb->query("ALTER TABLE `{$safe_table}` ADD INDEX `{$index_name}` ({$index_columns})");
      }
    }

    $this->ensure_requests_table();

    $settings = get_option(self::OPT_KEY, []);
    if (!is_array($settings)) {
      $settings = [];
    }
    $settings = array_merge($this->default_settings(), $settings);

    $page_id = $this->ensure_form_page_exists();
    if ($page_id > 0) {
      $settings['form_page_id'] = $page_id;
    }
    foreach (['w8ben', 'w8bene'] as $form_type) {
      $settings[$form_type . '_page_id'] = $this->ensure_w8_page_exists($form_type, $settings);
    }

    update_option(self::OPT_KEY, $settings);
    update_option(self::SETUP_REDIRECT_OPTION, 1);

    if (!wp_next_scheduled(self::CRON_HOOK_LICENSE_CHECK)) {
      wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK_LICENSE_CHECK);
    }
    if (!wp_next_scheduled(self::CRON_HOOK_REQUEST_REMINDERS)) {
      wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', self::CRON_HOOK_REQUEST_REMINDERS);
    }
  }

  public function maybe_upgrade_database(): void {
    if (get_option('w9fc_schema_version') === self::VERSION) return;
    $had_redirect = (int)get_option(self::SETUP_REDIRECT_OPTION, 0);
    $this->activate();
    if (!$had_redirect && get_option('w9fc_schema_version') !== false) delete_option(self::SETUP_REDIRECT_OPTION);
    update_option('w9fc_schema_version', self::VERSION, false);
  }

  public function deactivate($network_wide = false): void {
    if ($network_wide && is_multisite()) {
      foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog_id) {
        switch_to_blog((int)$blog_id);
        $this->deactivate(false);
        restore_current_blog();
      }
      return;
    }
    wp_clear_scheduled_hook('w9fc_report_installation');
    wp_clear_scheduled_hook(self::CRON_HOOK_LICENSE_CHECK);
    wp_clear_scheduled_hook(self::CRON_HOOK_REQUEST_REMINDERS);
  }

  
private function ensure_form_page_exists(): int {
  $s = get_option(self::OPT_KEY, []);
  $existing_id = is_array($s) ? (int)($s['form_page_id'] ?? 0) : 0;

  if ($existing_id > 0) {
    $post = get_post($existing_id);
    if ($post instanceof WP_Post && $post->post_type === 'page' && $post->post_status !== 'trash') {
      return (int)$post->ID;
    }
  }

  $linked = get_posts(['post_type' => 'page', 'post_status' => ['publish','draft','private','pending','future'], 'meta_key' => '_w9fc_form_type', 'meta_value' => 'w9', 'posts_per_page' => 1]);
  if ($linked) return (int)$linked[0]->ID;
  $pages = get_posts(['post_type' => 'page', 'post_status' => ['publish','draft','private','pending','future'], 'posts_per_page' => -1]);
  foreach ($pages as $page) {
    if (has_shortcode((string)$page->post_content, 'w9_form')) {
      update_post_meta($page->ID, '_w9fc_form_type', 'w9');
      return (int)$page->ID;
    }
  }

  $existing = get_page_by_path(self::DEFAULT_FORM_PAGE_SLUG, OBJECT, 'page');
  if ($existing instanceof WP_Post && $existing->post_status !== 'trash' && has_shortcode((string)$existing->post_content, 'w9_form')) {
    return (int)$existing->ID;
  }

  $page_id = wp_insert_post([
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'W-9 Submission',
    'post_name' => self::DEFAULT_FORM_PAGE_SLUG,
    'post_content' => '[w9_form]',
    'comment_status' => 'closed',
    'ping_status' => 'closed',
  ], true);

  if (is_wp_error($page_id) || !$page_id) {
    return 0;
  }

  update_post_meta($page_id, '_w9fc_form_type', 'w9');

  return (int)$page_id;
}

public function handle_create_form_page(): void {
  if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
  check_admin_referer('w9fc_create_form_page');
  $settings = $this->settings();
  $settings['form_page_id'] = $this->ensure_form_page_exists();
  $this->update_license_settings($settings);
  wp_safe_redirect(admin_url('admin.php?page=w9fc_settings'));
  exit;
}

public function maybe_do_setup_redirect(): void {
  if (!current_user_can('manage_options')) return;
  if ((int)get_option(self::SETUP_REDIRECT_OPTION, 0) !== 1) return;

  delete_option(self::SETUP_REDIRECT_OPTION);

  if (!is_admin() || wp_doing_ajax() || isset($_GET['activate-multi'])) {
    return;
  }

  wp_safe_redirect(admin_url('admin.php?page=w9fc_setup'));
  exit;
}

public function render_setup_wizard(): void {
  if (!current_user_can('manage_options')) wp_die('Unauthorized');

  $s = $this->settings();
  $page_id = (int)($s['form_page_id'] ?? 0);
  $page_url = $page_id ? get_permalink($page_id) : '';
  $page_edit = $page_id ? get_edit_post_link($page_id, '') : '';
  $settings_url = admin_url('admin.php?page=w9fc_settings');

  echo '<div class="wrap"><h1>Welcome to W9 Form Collector Free</h1>';
  echo '<p>Your W-9 page has been set up. Review the form, notification settings, and anti-spam options before going live.</p>';

  echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
  echo '<h2 style="margin-top:0;">Step 1 — Form page</h2>';
  if ($page_id > 0) {
    echo '<p>Your form page has been created automatically with the original shortcode already added.</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($page_url) . '" target="_blank">View Form Page</a> ';
    echo '<a class="button" href="' . esc_url($page_edit) . '">Edit Page</a></p>';
    echo '<p><code>[w9_form]</code></p>';
  } else {
    echo '<p>We could not create the page automatically. Create a page manually and add:</p>';
    echo '<p><code>[w9_form]</code></p>';
  }
  echo '</div>';

  echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
  echo '<h2 style="margin-top:0;">Step 2 — Settings</h2>';
  echo '<p>Set notification recipients, reCAPTCHA, and the bundled PDF templates in Settings.</p>';
  echo '<p><a class="button" href="' . esc_url($settings_url) . '">Open Settings</a></p>';
  echo '</div>';

  echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
  echo '<h2 style="margin-top:0;">Step 3 — Who can submit?</h2>';
  echo '<p>By default visitors must log in before submitting. To let contractors and vendors submit with just a link, uncheck <strong>Require users to log in</strong> in Settings (keep reCAPTCHA and rate limiting on).</p>';
  echo '<p><a class="button" href="' . esc_url($settings_url) . '">Review form access</a></p>';
  echo '</div>';

  echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
  echo '<h2 style="margin-top:0;">Step 4 — Request forms by email</h2>';
  echo '<p>Send people a secure link to the W-9, W-8BEN, or W-8BEN-E form, track who has completed it, and send reminders.</p>';
  echo '<p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=w9fc_requests')) . '">Send requests</a></p>';
  echo '</div>';

  echo '<div class="card" style="max-width:900px;padding:18px;margin-top:12px;">';
  echo '<h2 style="margin-top:0;">Free plan</h2>';
  echo '<p>The free plugin keeps the original full W-9 form. Premium upgrades unlock higher usage tiers and SaaS features.</p>';
  echo '</div>';

  echo '</div>';
}

private function table_name(): string {
    global $wpdb;
    return $wpdb->prefix . self::TABLE;
  }

  private function default_settings(): array {
    return [
      'admin_recipients' => (string) get_option('admin_email', ''),
      'email_subject_admin' => 'New W-9 submission #{id}',
      'email_subject_submitter' => 'Your W-9 submission #{id}',
      'from_name' => get_bloginfo('name'),

      'w9_template_attachment_id' => 0,
      'w8ben_template_attachment_id' => 0,
      'w8bene_template_attachment_id' => 0,

      'recaptcha_site_key' => '',
      'recaptcha_secret_key' => '',

      'rate_limit_max' => 10,
      'rate_limit_window_minutes' => 60,

      'encrypt_tin' => 1,
      'require_login_for_tax_forms' => 1,
      'form_page_id' => 0,
      'w8ben_page_id' => 0,
      'w8bene_page_id' => 0,
      'free_submission_limit' => self::FREE_SUBMISSION_LIMIT,
      'upgrade_url' => 'https://w9collector.com/pricing',
      'trust_proxy_headers' => 0,
      'request_reminders_enabled' => 1,
      'request_reminder_days' => 7,
      'request_reminder_max' => 3,
      'license_server_url' => 'https://w9collector.com',
      'license_hmac_secret' => '',
      'license_key' => '',
      'license_revision' => '',
      'license_status' => 'inactive',
      'premium_active' => 0,
      'license_plan_label' => '',
      'license_plan_key' => '',
      'license_expires_at' => '',
      'license_grace_until' => '',
      'license_billing_status' => '',
      'license_allowed_sites' => '',
      'license_monthly_submission_limit' => 0,
      'license_checked_at' => '',
      'license_message' => '',
    ];
  }

  private function settings(): array {
    $opt = get_option(self::OPT_KEY, []);
    return array_merge($this->default_settings(), is_array($opt) ? $opt : []);
  }

  private function requires_form_login(): bool {
    return (int)$this->settings()['require_login_for_tax_forms'] === 1;
  }

  
public function initialize_submission_usage(): void {
  global $wpdb;
  // Seed once from existing records on upgrade; deleting records never restores slots.
  if (get_option(self::USAGE_OPTION, false) === false) {
    $count = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name()}");
    add_option(self::USAGE_OPTION, $count, '', false);
  }
}

private function current_submission_count(): int {
  $this->initialize_submission_usage();
  return max(0, (int)get_option(self::USAGE_OPTION, 0));
}

private function record_submission_usage(): void {
  global $wpdb;
  $this->initialize_submission_usage();
  $wpdb->query($wpdb->prepare(
    "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s",
    self::USAGE_OPTION
  ));
  wp_cache_delete(self::USAGE_OPTION, 'options');
}

private function current_month_submission_count(): int {
  global $wpdb;
  $start = gmdate('Y-m-01 00:00:00', current_time('timestamp'));
  $end = gmdate('Y-m-d H:i:s', strtotime('+1 month', strtotime($start)));
  return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table_name()} WHERE created_at >= %s AND created_at < %s", $start, $end));
}

private function is_license_status_active(string $status): bool {
  return in_array($status, ['active', 'valid', 'grace'], true);
}

private function is_premium_active(): bool {
  $s = $this->settings();
  // Ignore the legacy manual premium checkbox; the server-issued status controls access.
  return $this->is_license_status_active((string)($s['license_status'] ?? ''));
}

private function free_submission_limit(): int {
  return self::FREE_SUBMISSION_LIMIT;
}

private function monthly_submission_limit(): int {
  $s = $this->settings();
  return max(0, (int)($s['license_monthly_submission_limit'] ?? 0));
}

private function submission_limit_reached(): bool {
  if (!$this->is_premium_active()) {
    return $this->current_submission_count() >= $this->free_submission_limit();
  }

  $monthly_limit = $this->monthly_submission_limit();
  if ($monthly_limit <= 0) {
    return false;
  }

  return $this->current_month_submission_count() >= $monthly_limit;
}

private function upgrade_url(): string {
  $s = $this->settings();
  $url = trim((string)($s['upgrade_url'] ?? ''));
  return $url !== '' ? $url : 'https://w9collector.com/pricing';
}

private function upgrade_notice_html(string $context = 'front'): string {
  $url = esc_url($this->upgrade_url());
  $premium = $this->is_premium_active();
  $title = $premium ? 'Monthly submission limit reached' : ($context === 'admin' ? 'Free submission limit reached' : 'Upgrade to continue collecting W-9s');
  $body = $premium
    ? 'This licensed site has reached its monthly submission limit. Upgrade the plan or wait until the next billing month.'
    : ($context === 'admin'
      ? 'The free plugin submission cap has been reached. Upgrade this site to unlock more submissions and premium features.'
      : 'You have reached the free submission limit for this site. Upgrade to unlock more submissions and premium features.');

  return '<div class="w9fc-alert w9fc-alert--error"><strong>' . esc_html($title) . '</strong><div class="w9fc-note" style="margin-top:6px;">' . esc_html($body) . '</div><div class="w9fc-actions" style="margin-top:10px;"><a class="w9fc-btn w9fc-btn--primary" href="' . $url . '" target="_blank" rel="noopener noreferrer">Upgrade Now</a></div></div>';
}


private function license_rest_base_url(): string {
  $s = $this->settings();
  $base = trim((string)($s['license_server_url'] ?? ''));
  if ($base === '') {
    $base = home_url('/');
  }
  $base = untrailingslashit($base);
  if (strpos($base, '/wp-json/w9fc-license/v1') !== false) {
    return $base;
  }
  return $base . '/wp-json/w9fc-license/v1';
}

private function license_endpoint_url(string $action): string {
  return $this->license_rest_base_url() . '/' . ltrim($action, '/');
}

private function update_license_settings(array $updates): void {
  $settings = $this->settings();
  foreach ($updates as $key => $value) {
    $settings[$key] = $value;
  }
  $this->writing_license_state = true;
  try { update_option(self::OPT_KEY, $settings, false); }
  finally { $this->writing_license_state = false; }
}

private function reset_license_state(string $key, string $message = ''): void {
  $defaults = $this->default_settings();
  $updates = [];
  foreach ($defaults as $name => $value) {
    if (strpos($name, 'license_') === 0 && !in_array($name, ['license_server_url', 'license_hmac_secret'], true)) {
      $updates[$name] = $value;
    }
  }
  $updates['license_key'] = $key;
  $updates['premium_active'] = 0;
  $updates['license_message'] = $message;
  $updates['license_revision'] = wp_generate_uuid4();
  $this->update_license_settings($updates);
}

private function license_request(string $action, ?array $context = null): array {
  // Deactivation uses an explicit old-key snapshot and never stores its response.
  $persist = $action !== 'deactivate';
  if ($persist) {
    $saved = $this->settings();
    // Keep the last verified entitlement through transport/server outages.
    // New/replaced keys are already reset by handle_license_activate.
    $this->update_license_settings(['license_revision' => wp_generate_uuid4(), 'license_message' => 'Checking license...']);
  }
  $s = $context ?? $this->settings();
  $key = trim((string)($s['license_key'] ?? ''));
  $result = ['ok' => false, 'message' => 'Enter a license key first.'];
  $data = null;
  if ($key !== '') {
    $base = 'https://w9collector.com';
    if (strpos($base, '/wp-json/w9fc-license/v1') === false) $base .= '/wp-json/w9fc-license/v1';
    $response = wp_remote_post($base . '/' . $action, [
      'timeout' => 20, 'redirection' => 0,
      'headers' => ['Accept' => 'application/json', 'Cache-Control' => 'no-cache, no-store'],
      'body' => array_merge(['license_key' => $key, 'site_url' => home_url('/')], $action === 'deactivate' ? [] : $this->reporting_credentials()),
    ]);
    if (is_wp_error($response)) {
      $result['message'] = 'License server connection failed: ' . $response->get_error_message();
    } else {
      $body = (string)wp_remote_retrieve_body($response);
      $code = (int)wp_remote_retrieve_response_code($response);
      $decoded = json_decode($body, true);
      $signature = base64_decode((string)wp_remote_retrieve_header($response, 'x-w9fc-signature-rsa'), true);
      if ($signature === false || openssl_verify($body, $signature, base64_decode(self::LICENSE_PUBLIC_KEY), OPENSSL_ALGO_SHA256) !== 1) {
        $result['message'] = 'License server signature verification failed.';
      } elseif ($code < 200 || $code >= 300) {
        $result['message'] = 'License server request failed (HTTP ' . $code . ').';
      } elseif (!is_array($decoded) || !isset($decoded['status']) || !is_string($decoded['status'])) {
        $result['message'] = 'Invalid license server response.';
      } else {
        $data = $decoded;
        $status = sanitize_key($data['status']);
        $ok = $persist ? $this->is_license_status_active($status) : (($data['message'] ?? '') === 'Deactivated.');
        $result = ['ok' => $ok, 'data' => $data, 'message' => $ok
          ? ($action === 'activate' ? 'License activated.' : ($persist ? 'License status refreshed.' : 'Website activation released.'))
          : 'License not active (' . $status . '). ' . sanitize_text_field((string)($data['message'] ?? ''))];
      }
    }
  }
  if ($persist) {
    // Reject a response from a request started before removal or replacement.
    wp_cache_delete(self::OPT_KEY, 'options');
    wp_cache_delete('alloptions', 'options');
    $current = $this->settings();
    if ($current['license_key'] !== $s['license_key'] || $current['license_revision'] !== $s['license_revision']) {
      return ['ok' => false, 'message' => 'License changed while checking. This response was discarded.'];
    }
    if ($data !== null) $this->store_license_response($data);
    $this->update_license_settings([
      'license_checked_at' => current_time('mysql'),
      'license_message' => $result['message'],
    ]);
  }
  if (!empty($result['ok']) && $persist) $this->reporting_queue();
  return $result;
}

private function store_license_response(array $data): void {
  $status = isset($data['status']) ? sanitize_key((string)$data['status']) : 'inactive';
  $updates = [
    'license_status' => $status,
    'premium_active' => $this->is_license_status_active($status) ? 1 : 0,
    'license_plan_key' => isset($data['plan_key']) ? sanitize_key((string)$data['plan_key']) : '',
    'license_plan_label' => isset($data['plan_key']) ? ucwords(str_replace(['-', '_'], ' ', sanitize_text_field((string)$data['plan_key']))) : '',
    'license_expires_at' => isset($data['expires_at']) ? sanitize_text_field((string)$data['expires_at']) : '',
    'license_grace_until' => isset($data['grace_until']) ? sanitize_text_field((string)$data['grace_until']) : '',
    'license_billing_status' => isset($data['billing_status']) ? sanitize_key((string)$data['billing_status']) : '',
    'license_allowed_sites' => isset($data['allowed_sites']) ? sanitize_text_field((string)$data['allowed_sites']) : '',
    'license_monthly_submission_limit' => isset($data['monthly_submission_limit']) ? max(0, absint($data['monthly_submission_limit'])) : 0,
    'license_checked_at' => current_time('mysql'),
    'license_message' => isset($data['message']) ? sanitize_text_field((string)$data['message']) : '',
  ];
  $this->update_license_settings($updates);
}

private function license_admin_redirect(array $result): void {
  $args = [
    'page' => 'w9fc_settings',
    'w9fc_license_notice' => $result['notice'] ?? (!empty($result['ok']) ? 'success' : 'error'),
    'w9fc_license_message' => (string)($result['message'] ?? ''),
  ];
  wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
  exit;
}

public function handle_license_activate(): void {
  if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
  check_admin_referer('w9fc_license_activate');
  $key = isset($_POST['w9fc_new_license_key']) ? trim(sanitize_text_field(wp_unslash($_POST['w9fc_new_license_key']))) : '';
  if ($key === '') {
    $this->license_admin_redirect(['ok' => false, 'message' => 'Enter a replacement key, or use Remove License Key.']);
    return;
  }
  $old = $this->settings();
  $this->reset_license_state($key);
  $release = null;
  if ($old['license_key'] !== '' && $old['license_key'] !== $key) {
    $release = $this->license_request('deactivate', $old);
  }
  // Another administrator may have removed/replaced the key during deactivation.
  wp_cache_delete(self::OPT_KEY, 'options');
  wp_cache_delete('alloptions', 'options');
  if ($this->settings()['license_key'] !== $key) {
    $this->license_admin_redirect(['ok' => false, 'message' => 'License changed during replacement. Please reload.']);
    return;
  }
  $result = $this->license_request('activate');
  if ($release && empty($release['ok'])) {
    $result['message'] .= ' Previous website activation could not be released: ' . $release['message'];
    $result['notice'] = !empty($result['ok']) ? 'warning' : 'error';
  }
  $this->license_admin_redirect($result);
}

public function handle_license_check(): void {
  if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
  check_admin_referer('w9fc_license_check');
  $this->license_admin_redirect($this->license_request('check'));
}

public function handle_license_deactivate(): void {
  if (!current_user_can('manage_options')) wp_die('Unauthorized', '', ['response' => 403]);
  check_admin_referer('w9fc_license_deactivate');
  $old = $this->settings();
  // Clear locally first, even if the server times out or is unavailable.
  $this->reset_license_state('');
  $result = $old['license_key'] === '' ? ['ok' => true] : $this->license_request('deactivate', $old);
  $this->license_admin_redirect([
    'ok' => true,
    'notice' => !empty($result['ok']) ? 'success' : 'warning',
    'message' => !empty($result['ok']) ? 'License key removed. This website is disconnected.'
      : 'License key removed locally. Server deactivation is incomplete: ' . $result['message'] . ' Release this website through the license server when it is available.',
  ]);
}

public function cron_license_check(): void {
  if (trim((string)$this->settings()['license_key']) !== '') $this->license_request('check');
}

private function license_status_summary_html(): string {
  $s = $this->settings();
  $status = sanitize_key((string)($s['license_status'] ?? 'inactive'));
  $is_active = $this->is_license_status_active($status);
  $plan_key = sanitize_key((string)($s['license_plan_key'] ?? ''));
  $plan_label = trim((string)($s['license_plan_label'] ?? ''));
  if ($plan_label === '' && $plan_key !== '') {
    $plan_label = ucwords(str_replace(['-', '_'], ' ', $plan_key));
  }

  $monthly_limit = (int)($s['license_monthly_submission_limit'] ?? 0);
  $monthly_used = $this->current_month_submission_count();
  $free_limit = $this->free_submission_limit();
  $total_used = $this->current_submission_count();

  if ($is_active) {
    $limit_label = $monthly_limit > 0 ? $monthly_used . ' / ' . $monthly_limit . ' this month' : 'Unlimited licensed submissions';
    $remaining_label = $monthly_limit > 0 ? max(0, $monthly_limit - $monthly_used) . ' remaining this month' : 'Unlimited';
    $percent = $monthly_limit > 0 ? min(100, (int)round(($monthly_used / max(1, $monthly_limit)) * 100)) : 100;
  } else {
    $limit_label = $total_used . ' / ' . $free_limit . ' lifetime free submissions';
    $remaining_label = max(0, $free_limit - $total_used) . ' free submissions remaining';
    $percent = min(100, (int)round(($total_used / max(1, $free_limit)) * 100));
  }

  $badge_bg = $is_active ? '#d1e7dd' : '#f8d7da';
  $badge_text = $is_active ? '#0f5132' : '#842029';

  $rows = [
    'Status' => $status ?: 'inactive',
    'Plan' => $plan_label,
    'Billing' => (string)($s['license_billing_status'] ?? ''),
    'Monthly limit' => $is_active ? ($monthly_limit > 0 ? (string)$monthly_limit : 'Unlimited') : 'Free lifetime limit: ' . $free_limit,
    'Usage' => $limit_label,
    'Remaining' => $remaining_label,
    'Allowed sites' => (string)($s['license_allowed_sites'] ?? ''),
    'Expires' => (string)($s['license_expires_at'] ?? ''),
    'Grace until' => (string)($s['license_grace_until'] ?? ''),
    'Last checked' => (string)($s['license_checked_at'] ?? ''),
    'Message' => (string)($s['license_message'] ?? ''),
  ];

  $html = '<div style="max-width:760px;margin-top:12px;">';
  $html .= '<div style="display:flex;align-items:center;gap:10px;margin:0 0 10px;">';
  $html .= '<strong>License summary</strong>';
  $html .= '<span style="display:inline-block;border-radius:999px;padding:3px 10px;background:' . esc_attr($badge_bg) . ';color:' . esc_attr($badge_text) . ';font-weight:600;">' . esc_html(ucfirst($status ?: 'inactive')) . '</span>';
  $html .= '</div>';
  $html .= '<div style="height:12px;background:#e5e5e5;border-radius:999px;overflow:hidden;margin:6px 0 12px;">';
  $html .= '<div style="height:12px;width:' . esc_attr((string)$percent) . '%;background:#2271b1;"></div>';
  $html .= '</div>';
  $html .= '<table class="widefat striped"><tbody>';

  foreach ($rows as $label => $value) {
    if ($value === '') {
      $value = '—';
    }
    $html .= '<tr><th style="width:190px;">' . esc_html($label) . '</th><td>' . esc_html((string)$value) . '</td></tr>';
  }

  $html .= '</tbody></table>';
  $html .= '</div>';

  return $html;
}


// ---------------------------
  // Assets
  // ---------------------------
  public function register_front_assets(): void {
    wp_register_style('w9fc', false, [], self::VERSION);
    wp_add_inline_style('w9fc', $this->front_css());
    // Shortcodes are normally rendered after wp_head; enqueue the scoped style early.
    wp_enqueue_style('w9fc');

    wp_register_script('w9fc', false, [], self::VERSION, true);
    wp_add_inline_script('w9fc', $this->front_js());
  }

  public function admin_enqueue(string $hook): void {
    if (!current_user_can('manage_options')) return;
    if (strpos($hook, 'w9fc_') === false) return;
    wp_enqueue_style('w9fc-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', [], self::VERSION);
    if (strpos($hook, 'w9fc_settings') !== false) {
      wp_enqueue_media();
      wp_enqueue_script('w9fc-admin-settings', plugin_dir_url(__FILE__) . 'assets/admin-settings.js', ['media-views'], self::VERSION, true);
    }
  }

  // ---------------------------
  // Shortcode
  // ---------------------------
  public function register_shortcodes(): void {
    add_shortcode('w9_form', [$this, 'render_form_shortcode']);
    add_shortcode('w9collector_w8ben', [$this, 'render_w8ben_shortcode']);
    add_shortcode('w9collector_w8bene', [$this, 'render_w8bene_shortcode']);
  }

  public function protect_form_cache(): void {
    $post = get_post();
    if ($post && (has_shortcode((string)$post->post_content, 'w9_form') || has_shortcode((string)$post->post_content, 'w9collector_w8ben') || has_shortcode((string)$post->post_content, 'w9collector_w8bene'))) {
      $this->disable_form_cache();
    }
  }

  private function disable_form_cache(): void {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    if (!headers_sent()) nocache_headers();
  }

  private function form_return_url(): string {
    $url = get_permalink(get_queried_object_id());
    if (!$url) {
      $url = get_permalink((int)$this->settings()['form_page_id']);
    }
    $req = isset($_GET['w9fc_req']) && is_string($_GET['w9fc_req']) ? sanitize_text_field(wp_unslash($_GET['w9fc_req'])) : '';
    if ($url && preg_match('/^[a-f0-9]{32}$/', $req)) {
      $url = add_query_arg('w9fc_req', $req, $url);
    }
    return wp_validate_redirect((string)$url, home_url('/'));
  }

  private function form_login_url(string $return_url): string {
    // wp_login_url honors existing theme/membership login_url filters.
    $url = wp_login_url($return_url);
    if (function_exists('pms_get_page')) {
      $pms_login = pms_get_page('login', true);
      if (is_string($pms_login) && $pms_login !== '') {
        $url = add_query_arg('redirect_to', $return_url, $pms_login);
      }
    }
    return (string)apply_filters('w9fc_form_login_url', $url, $return_url);
  }

  public function render_form_shortcode($atts = []): string {
    $this->disable_form_cache();
    if ($this->requires_form_login() && !is_user_logged_in()) {
      return '<div class="w9fc-login-required"><p>Please log in to access the W-9 form. <a href="' .
        esc_url($this->form_login_url($this->form_return_url())) . '">Log in</a></p></div>';
    }
    wp_enqueue_style('w9fc');
    wp_enqueue_script('w9fc');

    $settings = $this->settings();
    if ($error=$this->pdf_configuration_error('w9')) return $error;
    $recaptcha_site_key = trim((string)$settings['recaptcha_site_key']);

    $action_url = esc_url(admin_url('admin-post.php'));
    $nonce = wp_create_nonce('w9fc_submit');

    $success_id = isset($_GET['w9_success']) ? absint($_GET['w9_success']) : 0;
    $error = isset($_GET['w9_error']) ? sanitize_text_field(wp_unslash($_GET['w9_error'])) : '';

    ob_start(); ?>
    <div class="w9fc-wrap">
      <div class="w9fc-header">
        <h2>Free W-9 Form Generator</h2>
        <p>Fill out the form below to submit your W-9 securely. Entries are stored in your WordPress dashboard.</p>
      </div>

      <?php if ($error): ?>
        <div class="w9fc-alert w9fc-alert--error"><?php echo esc_html($this->friendly_error($error)); ?></div>
      <?php endif; ?>

      <?php
        $submission_count = $this->current_submission_count();
        $free_limit = $this->free_submission_limit();
        $is_premium = $this->is_premium_active();
        $monthly_limit = $this->monthly_submission_limit();
        $monthly_count = $this->current_month_submission_count();
        if ($this->submission_limit_reached()) {
          echo $this->upgrade_notice_html('front'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } elseif (!$is_premium) {
          echo '<div class="w9fc-alert"><strong>Free plan:</strong> ' . esc_html((string)max(0, $free_limit - $submission_count)) . ' of ' . esc_html((string)$free_limit) . ' submissions remaining.</div>';
        } else {
          $usage_label = $monthly_limit > 0 ? max(0, $monthly_limit - $monthly_count) . ' of ' . $monthly_limit . ' monthly submissions remaining.' : 'Unlimited licensed submissions.';
          echo '<div class="w9fc-alert"><strong>Licensed plan:</strong> ' . esc_html($usage_label) . '</div>';
          $plan_label = trim((string)($settings['license_plan_label'] ?? 'Premium'));
          echo '<div class="w9fc-alert w9fc-alert--success"><strong>' . esc_html($plan_label) . ' active:</strong> premium features are unlocked for this site.</div>';
        }
      ?>

      <?php if ($success_id): ?>
        <div class="w9fc-alert w9fc-alert--success">
          <strong>Your W-9 has been submitted successfully.</strong>
          <div class="w9fc-note">The site administrator can review the submission in WordPress. If you entered an email address, a confirmation notice may also be sent there.</div>
        </div>
      <?php endif; ?>

      <?php if (!$this->submission_limit_reached()): ?>
      <form class="w9fc-form" method="post" action="<?php echo $action_url; ?>">
        <input type="hidden" name="w9fc_req" value="<?php echo esc_attr($this->request_token_from_page()); ?>" />
        <input type="hidden" name="action" value="w9_submit"/>
        <input type="hidden" name="w9fc_nonce" value="<?php echo esc_attr($nonce); ?>"/>
        <input type="hidden" name="signature_data" id="w9fc_signature_data" value=""/>

        <div class="w9fc-card">
          <div class="w9fc-card__title">1. Name and Business Information</div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="name_legal">Name (as shown on your tax return) <span class="w9fc-req">*</span></label>
              <input id="name_legal" name="name_legal" type="text" placeholder="Full legal name" required>
            </div>
            <div class="w9fc-field">
              <label for="business_name">Business name/disregarded entity name</label>
              <input id="business_name" name="business_name" type="text" placeholder="Business/DBA name (optional)">
            </div>
          </div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="tax_classification">Federal tax classification <span class="w9fc-req">*</span></label>
              <select id="tax_classification" name="tax_classification" required>
                <option value="">Select One…</option>
                <option value="Individual/sole proprietor or single-member LLC">Individual/sole proprietor</option>
                <option>C Corporation</option>
                <option>S Corporation</option>
                <option>Partnership</option>
                <option>Trust/estate</option>
                <option>Limited liability company (LLC)</option>
                <option>Other</option>
              </select>
            </div>
            <div class="w9fc-field">
              <label for="exempt_payee_code">Exempt payee code (if any)</label>
              <input id="exempt_payee_code" name="exempt_payee_code" type="text" placeholder="e.g., 01">
            </div>
          </div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="fatca_code">Exemption from FATCA reporting code (if any)</label>
              <input id="fatca_code" name="fatca_code" type="text" placeholder="e.g., A">
            </div>
            <div class="w9fc-field"></div>
          </div>
          <div class="w9fc-field"><label>Line 3a — specify if Other<input name="other_class" maxlength="65"></label>
            <p>For a disregarded LLC, enter the owner on line 1, the entity on line 2 and the owner’s classification. <a href="<?php echo esc_url(plugins_url('templates/fw9.pdf',W9FC_PLUGIN_FILE)); ?>" target="_blank" rel="noopener">Review W-9 and instructions</a>.</p>
            <label for="llc_classification">If LLC, tax classification (C, S, or P)</label>
            <select id="llc_classification" name="llc_classification"><option value="">Select if LLC</option><option value="C">C corporation</option><option value="S">S corporation</option><option value="P">Partnership</option></select></div>
          <div class="w9fc-field"><label><input type="checkbox" name="foreign_partners_3b" value="1"> Line 3b: I am a partnership, trust, or estate with foreign partners, owners, or beneficiaries and am providing this form to a partnership, trust, or estate in which I have an ownership interest.</label></div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="submitter_email">Email (optional, for a submission receipt without W-9 details)</label>
              <input id="submitter_email" name="submitter_email" type="email" placeholder="name@example.com">
            </div>
            <div class="w9fc-field"></div>
          </div>
        </div>

        <div class="w9fc-card">
          <div class="w9fc-card__title">2. Address Information</div>

          <div class="w9fc-field">
            <label for="address_line">Address (number, street, and apt. or suite no.) <span class="w9fc-req">*</span></label>
            <input id="address_line" name="address_line" type="text" placeholder="123 Main St, Apt 4B" required>
          </div>

          <div class="w9fc-grid w9fc-grid--3">
            <div class="w9fc-field">
              <label for="city">City <span class="w9fc-req">*</span></label>
              <input id="city" name="city" type="text" placeholder="City" required>
            </div>
            <div class="w9fc-field">
              <label for="state">State <span class="w9fc-req">*</span></label>
              <input id="state" name="state" type="text" placeholder="State (e.g., CA)" required>
            </div>
            <div class="w9fc-field">
              <label for="zip">ZIP code <span class="w9fc-req">*</span></label>
              <input id="zip" name="zip" type="text" placeholder="ZIP (e.g., 12345 or 12345-6789)" required>
            </div>
          </div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="requester_name_address">Requester name and address (optional)</label>
              <input id="requester_name_address" name="requester_name_address" type="text" placeholder="Requester name and address">
            </div>
            <div class="w9fc-field">
              <label for="account_numbers">Account number(s) (optional)</label>
              <input id="account_numbers" name="account_numbers" type="text" placeholder="Account number(s)">
            </div>
          </div>
        </div>

        <div class="w9fc-card">
          <div class="w9fc-card__title">3. Taxpayer Identification Number (TIN)</div>

          <div class="w9fc-grid w9fc-grid--2">
            <div class="w9fc-field">
              <label for="tin_type">TIN Type <span class="w9fc-req">*</span></label>
              <select id="tin_type" name="tin_type" required>
                <option value="">Select One…</option>
                <option value="SSN">SSN</option>
                <option value="EIN">EIN</option>
                <option value="ITIN">ITIN</option>
                <option value="AWAITING">Awaiting issuance of a TIN</option>
              </select>
            </div>
            <div class="w9fc-field">
              <label for="tin_value">Taxpayer Identification Number <span class="w9fc-req">*</span></label>
              <input id="tin_value" name="tin_value" type="text" placeholder="Enter nine-digit TIN, or select awaiting issuance">
            </div>
          </div>
        </div>

        <div class="w9fc-card">
          <div class="w9fc-card__title">4. Certification and Signature</div>

          <div class="w9fc-cert">
            <div>Under penalties of perjury, I certify that:</div>
            <ol>
              <li>The number shown on this form is my correct taxpayer identification number (or I am waiting for a number to be issued to me); and</li>
              <li id="w9-item-two">I am not subject to backup withholding because (a) I am exempt from backup withholding, or (b) I have not been notified by the Internal Revenue Service (IRS) that I am subject to backup withholding as a result of a failure to report all interest or dividends, or (c) the IRS has notified me that I am no longer subject to backup withholding; and</li>
              <li>I am a U.S. citizen or other U.S. person (defined in the instructions); and</li>
              <li>The FATCA code(s) entered on this form (if any) indicating that I am exempt from FATCA reporting is correct.</li>
            </ol>
            <label><input type="checkbox" name="backup_withholding_struck" value="1"> Strike certification item 2: I have been notified by the IRS that I am currently subject to backup withholding because I failed to report all interest and dividends on my tax return.</label>
          </div>

          <div class="w9fc-field">
            <label>Signature <span class="w9fc-req">*</span></label>
            <div class="w9fc-sign">
              <canvas id="w9fc_signature_canvas" width="900" height="240" aria-label="Signature pad"></canvas>
              <div class="w9fc-sign__tools">
                <button type="button" class="w9fc-btn" id="w9fc_clear_sig">Clear Signature</button>
                <div class="w9fc-sign__hint">Draw your signature above (mouse or touch).</div>
              </div>
            </div>
          </div>

          <div class="w9fc-field w9fc-field--small">
            <label for="signed_date">Date (UTC) <span class="w9fc-req">*</span></label>
            <input id="signed_date" readonly name="signed_date" type="date" required value="<?php echo esc_attr(gmdate('Y-m-d')); ?>">
          </div>

          <?php if ($recaptcha_site_key): ?>
            <div class="w9fc-field">
              <label>Verification <span class="w9fc-req">*</span></label>
              <div class="g-recaptcha" data-sitekey="<?php echo esc_attr($recaptcha_site_key); ?>"></div>
            </div>
            <script src="https://www.google.com/recaptcha/api.js" async defer></script>
          <?php endif; ?>
        </div>

        <div class="w9fc-footer">
          <label>Printed signer name <input required name="signer" maxlength="110"></label>
          <?php $this->signing_control('w9'); ?>
          <button class="w9fc-btn w9fc-btn--primary" type="submit">Sign and submit W-9</button>
        </div>
      </form>
      <?php endif; ?>
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          var form = document.querySelector('.w9fc-form');
          if (!form) return;
          var strike = form.querySelector('[name="backup_withholding_struck"]');
          if (strike) strike.addEventListener('change',function(){
            form.querySelector('#w9-item-two').style.textDecoration = this.checked ? 'line-through' : 'none';
          });
          form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (!btn) return;
            btn.disabled = true;
            btn.setAttribute('aria-disabled', 'true');
            btn.textContent = 'Submitting W-9...';
          });
        });
      </script>
    </div>
    <?php
    return (string) ob_get_clean();
  }

  // ---------------------------
  // Admin menu & settings
  // ---------------------------
  public function admin_menu(): void {
    add_menu_page(
      'Tax Form Entries',
      'Tax Forms',
      'manage_options',
      'w9fc_entries',
      [$this, 'render_admin_entries'],
      'dashicons-clipboard',
      26
    );

    add_submenu_page(
      'w9fc_entries',
      'Requests',
      'Requests',
      'manage_options',
      'w9fc_requests',
      [$this, 'render_admin_requests']
    );

    add_submenu_page(
      'w9fc_entries',
      'Settings',
      'Settings',
      'manage_options',
      'w9fc_settings',
      [$this, 'render_admin_settings']
    );

    add_submenu_page(
      'w9fc_entries',
      'Export CSV',
      'Export CSV',
      'manage_options',
      'w9fc_export',
      [$this, 'render_admin_export']
    );

    add_submenu_page(
      null,
      'W9 Form Collector Setup',
      'Setup',
      'manage_options',
      'w9fc_setup',
      [$this, 'render_setup_wizard']
    );
  }

  public function register_settings(): void {
    register_setting('w9fc_settings_group', self::OPT_KEY, [
      'type' => 'array',
      'sanitize_callback' => [$this, 'sanitize_settings'],
      'default' => $this->default_settings(),
    ]);
  }

  private function valid_pdf_attachment(int $id): bool {
    if (get_post_type($id) !== 'attachment' || get_post_mime_type($id) !== 'application/pdf') return false;
    $path = get_attached_file($id);
    if (!is_string($path) || !is_readable($path)) return false;
    $handle = @fopen($path, 'rb');
    if (!$handle) return false;
    $magic = fread($handle, 5);
    $size = filesize($path);
    if ($size !== false && $size > 5) fseek($handle, -min(2048, $size), SEEK_END);
    $tail = stream_get_contents($handle);
    fclose($handle);
    return $magic === '%PDF-' && is_string($tail) && strpos($tail, '%%EOF') !== false;
  }

  private function render_pdf_template_controls(array $settings): void {
    foreach (['w9' => 'W-9', 'w8ben' => 'W-8BEN', 'w8bene' => 'W-8BEN-E'] as $type => $label) {
      $key = $type . '_template_attachment_id';
      $id = (int)($settings[$key] ?? 0);
      $filename = $id ? (basename((string)get_attached_file($id)) ?: 'Missing attachment #'.$id) : 'f'.$type.'.pdf (bundled)';
      echo '<tr><th scope="row">' . esc_html($label) . ' PDF template</th><td>';
      echo '<div class="w9fc-template-control" data-form="' . esc_attr($label) . '">';
      echo '<input type="hidden" class="w9fc-template-id" name="' . esc_attr(self::OPT_KEY) . '[' . esc_attr($key) . ']" value="' . esc_attr((string)$id) . '">';
      echo '<div class="w9fc-action-row"><button type="button" class="button w9fc-pick-template">Choose PDF from Media</button><button type="button" class="button w9fc-clear-template">Restore bundled template</button></div>';
      echo '<p class="description w9fc-template-name" aria-live="polite">' . ($filename ? 'Selected: <strong>' . esc_html($filename) . '</strong>' : 'No PDF selected.') . '</p>';
      $rev=$type==='w9'?'March 2024':'October 2021';
      echo '<p class="description">'.esc_html($this->mapping_ready($type,$id)
        ? 'IRS revision: '.$rev.' · Mapping: verified for supported fields. Media replacements must be identical copies.'
        : 'Unknown revision · Incompatible mapping. New submissions paused. Restore bundled template ('.$rev.') and save.').'</p>';
      echo '</div></td></tr>';
    }
  }

  public function sanitize_settings($raw): array {
    if ($this->writing_license_state) return $raw;
    $raw = is_array($raw) ? $raw : [];
    $d = $this->default_settings();
    $current = $this->settings();

    $out = [];
    $out['admin_recipients'] = isset($raw['admin_recipients']) ? sanitize_text_field(wp_unslash($raw['admin_recipients'])) : $d['admin_recipients'];
    $out['email_subject_admin'] = isset($raw['email_subject_admin']) ? sanitize_text_field(wp_unslash($raw['email_subject_admin'])) : $d['email_subject_admin'];
    $out['email_subject_submitter'] = isset($raw['email_subject_submitter']) ? sanitize_text_field(wp_unslash($raw['email_subject_submitter'])) : $d['email_subject_submitter'];
    $out['from_name'] = isset($raw['from_name']) ? sanitize_text_field(wp_unslash($raw['from_name'])) : $d['from_name'];

    foreach (['w9','w8ben','w8bene'] as $form_type) {
      $key = $form_type . '_template_attachment_id';
      $id = isset($raw[$key]) ? absint($raw[$key]) : (int)($current[$key] ?? 0);
      if ($id && !$this->mapping_ready($form_type,$id)) {
        add_settings_error(self::OPT_KEY, $key, 'Restore the bundled template or select an exact copy of the supported IRS PDF for ' . strtoupper($form_type) . '.', 'error');
        $id = (int)($current[$key] ?? 0);
      }
      $out[$key] = $id;
    }

    $out['recaptcha_site_key'] = isset($raw['recaptcha_site_key']) ? sanitize_text_field(wp_unslash($raw['recaptcha_site_key'])) : '';
    $out['recaptcha_secret_key'] = isset($raw['recaptcha_secret_key']) ? sanitize_text_field(wp_unslash($raw['recaptcha_secret_key'])) : '';

    $out['rate_limit_max'] = isset($raw['rate_limit_max']) ? max(1, absint($raw['rate_limit_max'])) : $d['rate_limit_max'];
    $out['rate_limit_window_minutes'] = isset($raw['rate_limit_window_minutes']) ? max(1, absint($raw['rate_limit_window_minutes'])) : $d['rate_limit_window_minutes'];

    $out['encrypt_tin'] = 1;
    $out['trust_proxy_headers'] = !empty($raw['trust_proxy_headers']) ? 1 : 0;
    $out['request_reminders_enabled'] = !empty($raw['request_reminders_enabled']) ? 1 : 0;
    $out['request_reminder_days'] = isset($raw['request_reminder_days']) ? min(90, max(1, absint($raw['request_reminder_days']))) : $d['request_reminder_days'];
    $out['request_reminder_max'] = isset($raw['request_reminder_max']) ? min(10, max(1, absint($raw['request_reminder_max']))) : $d['request_reminder_max'];
    $out['require_login_for_tax_forms'] = !empty($raw['require_login_for_tax_forms']) ? 1 : 0;
    $out['form_page_id'] = isset($raw['form_page_id']) ? absint($raw['form_page_id']) : $d['form_page_id'];
    $out['w8ben_page_id'] = (int)($current['w8ben_page_id'] ?? 0);
    $out['w8bene_page_id'] = (int)($current['w8bene_page_id'] ?? 0);
    $out['free_submission_limit'] = $d['free_submission_limit'];
    $out['upgrade_url'] = isset($raw['upgrade_url']) ? esc_url_raw(wp_unslash($raw['upgrade_url'])) : $d['upgrade_url'];
    $out['license_server_url'] = 'https://w9collector.com';
    $out['license_hmac_secret'] = '';
    // Only the dedicated nonce-protected license actions may change the key.
    $out['license_key'] = $current['license_key'];
    $out['license_revision'] = $current['license_revision'];

    foreach ([
      'license_status',
      'premium_active',
      'license_plan_label',
      'license_plan_key',
      'license_expires_at',
      'license_grace_until',
      'license_billing_status',
      'license_allowed_sites',
      'license_monthly_submission_limit',
      'license_checked_at',
      'license_message',
    ] as $key) {
      $out[$key] = $current[$key] ?? $d[$key] ?? '';
    }

    if ($out['license_hmac_secret'] !== $current['license_hmac_secret']) {
      foreach ($out as $key => $value) {
        if ((strpos($key, 'license_') === 0 && !in_array($key, ['license_key', 'license_server_url', 'license_hmac_secret'], true)) || $key === 'premium_active') $out[$key] = $d[$key] ?? '';
      }
      $out['license_revision'] = wp_generate_uuid4();
    }
    return $out;
  }

  public function render_admin_settings(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $s = $this->settings();

    echo '<div class="wrap w9fc-admin-settings"><h1>Tax Forms Settings</h1>';
    if (isset($_GET['w9fc_license_notice'])) {
      $notice_type = sanitize_key(wp_unslash($_GET['w9fc_license_notice']));
      $notice_message = isset($_GET['w9fc_license_message']) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['w9fc_license_message']))) : '';
      $class = 'notice notice-' . (in_array($notice_type, ['success', 'warning'], true) ? $notice_type : 'error');
      echo '<div class="' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($notice_message ?: 'License action finished.') . '</p></div>';
    }
    $this->render_reporting_settings();
    echo '<form method="post" action="options.php">';
    settings_fields('w9fc_settings_group');

    echo '<table class="form-table" role="presentation">';

    echo '<tr><th scope="row">Form access</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr(self::OPT_KEY) . '[require_login_for_tax_forms]" value="1" ' . checked(1, (int)$s['require_login_for_tax_forms'], false) . '> Require users to log in before submitting tax forms.</label>';
    echo '<p class="description">Applies to W-9, W-8BEN, and W-8BEN-E. Visitors return to the form page after logging in. Uncheck to let anyone with the link submit without an account (recommended for contractors and vendors; keep reCAPTCHA and rate limiting on).</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label>Admin recipients</label></th><td>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[admin_recipients]" type="text" value="' . esc_attr((string)$s['admin_recipients']) . '"/>';
    echo '<p class="description">Comma-separated emails that receive every submission.</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label>From name</label></th><td>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[from_name]" type="text" value="' . esc_attr((string)$s['from_name']) . '"/>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label>Admin email subject</label></th><td>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[email_subject_admin]" type="text" value="' . esc_attr((string)$s['email_subject_admin']) . '"/>';
    echo '<p class="description">Supports placeholder: {id}</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row"><label>Submitter email subject</label></th><td>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[email_subject_submitter]" type="text" value="' . esc_attr((string)$s['email_subject_submitter']) . '"/>';
    echo '<p class="description">Supports placeholder: {id}</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row">Free / Premium access</th><td>';
    echo '<p><strong>Free submission limit:</strong> 5 lifetime submissions.</p>';
    echo '<p><label>Upgrade URL</label><br /><input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[upgrade_url]" type="url" value="' . esc_attr((string)$s['upgrade_url']) . '"/></p>';
    echo '<p>License verification: https://w9collector.com (signed response required).</p>';

    echo $this->license_status_summary_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '<p class="description">Licensed sites use the monthly submission limit returned by the license server. A monthly limit of 0 means unlimited.</p>';
    echo '</td></tr>';

    $this->render_pdf_template_controls($s);
    echo '<tr><th>Signed records</th><td>PDFs are encrypted in the entries database. Keep the site URL and signing salts backed up securely. Deletion is on hold by default. Verify signer identity and signing authority independently, especially for guest forms. See readme.txt for retention and release.</td></tr>';

    echo '<tr><th scope="row">reCAPTCHA v2</th><td>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[recaptcha_site_key]" type="text" value="' . esc_attr((string)$s['recaptcha_site_key']) . '" placeholder="Site key"/><br/><br/>';
    echo '<input class="regular-text" name="' . esc_attr(self::OPT_KEY) . '[recaptcha_secret_key]" type="text" value="' . esc_attr((string)$s['recaptcha_secret_key']) . '" placeholder="Secret key"/>';
    echo '</td></tr>';

    echo '<tr><th scope="row">Rate limiting</th><td>';
    echo '<label>Max submissions per IP <input style="width:90px" name="' . esc_attr(self::OPT_KEY) . '[rate_limit_max]" type="number" min="1" value="' . esc_attr((string)$s['rate_limit_max']) . '"/></label><br/><br/>';
    echo '<label>Window minutes <input style="width:90px" name="' . esc_attr(self::OPT_KEY) . '[rate_limit_window_minutes]" type="number" min="1" value="' . esc_attr((string)$s['rate_limit_window_minutes']) . '"/></label>';
    echo '</td></tr>';

    echo '<tr><th scope="row">Proxy / CDN</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr(self::OPT_KEY) . '[trust_proxy_headers]" value="1" ' . checked(1, (int)$s['trust_proxy_headers'], false) . '> My site is behind Cloudflare or another proxy/CDN.</label>';
    echo '<p class="description">Uses the visitor IP forwarded by your proxy so rate limiting counts each visitor separately. Leave off if your site is not behind a proxy, since forwarded headers can be faked.</p>';
    if (empty($s['trust_proxy_headers']) && (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_X_FORWARDED_FOR']))) {
      echo '<p><strong>Proxy headers were detected on this request.</strong> Without this option, all visitors may share one IP and hit the rate limit together.</p>';
    }
    echo '</td></tr>';

    echo '<tr><th scope="row">Request reminders</th><td>';
    echo '<label><input type="checkbox" name="' . esc_attr(self::OPT_KEY) . '[request_reminders_enabled]" value="1" ' . checked(1, (int)$s['request_reminders_enabled'], false) . '> Automatically remind people who have not completed a requested form (licensed sites).</label><br/><br/>';
    echo '<label>Days between reminders <input style="width:70px" name="' . esc_attr(self::OPT_KEY) . '[request_reminder_days]" type="number" min="1" max="90" value="' . esc_attr((string)$s['request_reminder_days']) . '"/></label> ';
    echo '<label style="margin-left:12px;">Maximum reminders <input style="width:70px" name="' . esc_attr(self::OPT_KEY) . '[request_reminder_max]" type="number" min="1" max="10" value="' . esc_attr((string)$s['request_reminder_max']) . '"/></label>';
    echo '<p class="description">Manage requests under Tax Forms &gt; Requests. Manual reminders work on every site.</p>';
    echo '</td></tr>';

    echo '<tr><th scope="row">Encrypt TIN in database</th><td>';
    echo '<p>Always enabled for new submissions.</p>';
    echo '</td></tr>';

    echo '</table>';
    submit_button('Save Settings');
    echo '</form>';

    $this->render_w8_page_settings($s);

    $this->render_update_card();

    echo '<div class="card w9fc-admin-card w9fc-license-card">';
    echo '<h2>License actions</h2>';
    echo '<p>Save server connection settings above first. Enter a key below to save and activate it.</p>'; 
    echo '<div class="w9fc-license-actions">';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9fc_license_activate" />';
    wp_nonce_field('w9fc_license_activate');
    echo '<label>New license key<br /><input class="regular-text" name="w9fc_new_license_key" type="password" value="" autocomplete="new-password" placeholder="Enter a new key" /></label>';
    submit_button('Save & Activate New Key', 'primary', 'submit', false);
    echo '</form>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9fc_license_check" />';
    wp_nonce_field('w9fc_license_check');
    submit_button('Refresh License Status', 'secondary', 'submit', false);
    echo '</form>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9fc_license_deactivate" />';
    wp_nonce_field('w9fc_license_deactivate');
    submit_button('Remove License Key', 'delete', 'submit', false);
    echo '</form>';
    echo '</div></div>';

    echo '</div>';
  }

  public function render_admin_export(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $url = wp_nonce_url(admin_url('admin-post.php?action=w9_export_csv'), 'w9fc_export_csv');
    echo '<div class="wrap"><h1>Export CSV</h1>';
    echo '<p>Export respects current list filters/search. You can also export directly from the list page.</p>';
    echo '<a class="button button-primary" href="' . esc_url($url) . '">Download CSV</a>';
    echo '</div>';
  }

  public function render_admin_entries(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

    $list = new W9FC_List_Table($this);
    $list->prepare_items();

    $export_url = $this->export_url_with_current_filters();

    echo '<div class="wrap">';
    echo '<h1 class="wp-heading-inline">Tax Form Entries</h1>';
    echo '<a class="page-title-action" href="' . esc_url($export_url) . '">Export CSV</a>';
    echo '<hr class="wp-header-end" />';
    if (isset($_GET['w9fc_request_id'])) {
      $request_id = absint($_GET['w9fc_request_id']);
      $linked_id = $this->verified_request_entry_id($request_id);
      if ($linked_id) echo '<div class="notice notice-info"><p>Showing the submission linked to request #' . esc_html((string)$request_id) . '. <a href="' . esc_url(admin_url('admin.php?page=w9fc_entries')) . '">Show all entries</a></p></div>';
      else echo '<div class="notice notice-warning"><p>The specific submission for this request could not be located or verified. Showing all tax form entries. <a href="' . esc_url(admin_url('admin.php?page=w9fc_entries')) . '">Clear request link</a></p></div>';
    }
    if ($this->submission_limit_reached()) {
      echo $this->upgrade_notice_html('admin'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    echo '<form method="get" style="margin:10px 0 6px;">';
    echo '<input type="hidden" name="page" value="w9fc_entries" />';
    $list->views();
    $list->search_box('Search', 'w9fc_search');
    echo '</form>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="w9_bulk" />';
    wp_nonce_field('w9fc_bulk', '_wpnonce_w9fc_bulk');

    $this->render_filters_bar();
    $list->display();
    echo '</form>';

    echo '</div>';
  }

  private function render_filters_bar(): void {
    $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
    $from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
    $to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';

    echo '<div style="display:flex;gap:10px;align-items:center;margin:10px 0;flex-wrap:wrap;">';
    echo '<label>Status ';
    echo '<select name="status" onchange="this.form.method=\'get\';this.form.action=\'' . esc_js(admin_url('admin.php')) . '\';this.form.submit();" style="min-width:140px;">';
    echo '<option value=""' . selected($status, '', false) . '>All</option>';
    echo '<option value="new"' . selected($status, 'new', false) . '>New</option>';
    echo '<option value="reviewed"' . selected($status, 'reviewed', false) . '>Reviewed</option>';
    echo '</select></label>';

    $form_type = isset($_GET['form_type']) ? sanitize_key(wp_unslash($_GET['form_type'])) : '';
    echo '<label>Form <select name="form_type">';
    foreach (['' => 'All forms', 'w9' => 'W-9', 'w8ben' => 'W-8BEN', 'w8bene' => 'W-8BEN-E'] as $key => $label) {
      echo '<option value="' . esc_attr($key) . '"' . selected($form_type, $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></label>';

    echo '<input type="hidden" name="page" value="w9fc_entries" />';
    echo '<label>From <input type="date" name="from" value="' . esc_attr($from) . '" /></label>';
    echo '<label>To <input type="date" name="to" value="' . esc_attr($to) . '" /></label>';

    echo '<button class="button" type="submit" formaction="' . esc_url(admin_url('admin.php')) . '" formmethod="get" name="filter" value="1">Apply</button>';
    echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=w9fc_entries')) . '">Reset</a>';
    echo '</div>';
  }

  // ---------------------------
  // Submit handler
  // ---------------------------
  public function handle_submit(): void {
    $this->disable_form_cache();
    if ($this->requires_form_login() && !is_user_logged_in()) {
      wp_die('Please log in to access the W-9 form.', 'Login required', ['response' => 403]);
      return;
    }
    if (!isset($_POST['w9fc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['w9fc_nonce'])), 'w9fc_submit')) {
      $this->redirect_with_error('nonce');
    }

    $s = $this->settings();

    // Serialize free submissions so concurrent requests cannot both take the last slot.
    if (!$this->is_premium_active()) {
      global $wpdb;
      $lock = 'w9fc_free_' . md5($wpdb->prefix . DB_NAME);
      if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
        wp_die('Please try submitting again in a moment.', 'Submission busy', ['response' => 503]);
        return;
      }
      register_shutdown_function(static function () use ($wpdb, $lock) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
      });
      wp_cache_delete(self::USAGE_OPTION, 'options');
    }

    if ($this->submission_limit_reached()) {
      $this->redirect_with_error('upgrade_limit');
    }

    if (!$this->rate_limit_check_and_increment((int)$s['rate_limit_max'], (int)$s['rate_limit_window_minutes'])) {
      $this->redirect_with_error('rate_limited');
    }

    $recaptcha_secret = trim((string)$s['recaptcha_secret_key']);
    if ($recaptcha_secret !== '') {
      $token = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';
      if ($token === '' || !$this->verify_recaptcha_v2($token, $recaptcha_secret)) {
        $this->redirect_with_error('recaptcha');
      }
    }

    $data = $this->sanitize_submission($_POST);
    $missing = $this->validate_required($data);
    if ($missing) $this->redirect_with_error($missing);

    $class=$data['tax_classification'];
    if (!isset(W9FC_W8_PDF::CLASSES[$class]) ||
        (($class==='Other')!==($data['other_class']!=='')) ||
        ($class!=='Limited liability company (LLC)' && $data['llc_classification']!=='') ||
        ($data['foreign_partners_3b'] && $data['llc_classification']!=='P' && !in_array($class,['Trust/estate','Partnership'],true)) ||
        !preg_match('/^(?:0?[1-9]|1[0-3])?$/D',$data['exempt_payee_code']) ||
        !preg_match('/^[A-M]?$/iD',$data['fatca_code'])) $this->redirect_with_error('w9_class');
    $data['certification_text']=self::W9_CERT;
    $sealed=$this->seal_record('w9',$data,$data['signature_data']);
    $tin_plain = $data['tin_value'];
    $tin_last4 = $this->tin_last4($tin_plain);
    $tin_enc = null;

    if ($data['tin_type'] !== 'AWAITING') {
      $tin_enc = $this->encrypt_string($tin_plain);
      if ($tin_enc === null) $this->redirect_with_error('encrypt');
    }
    $data['tin_value'] = '';

    global $wpdb;
    $ok = $wpdb->insert($this->table_name(), $sealed + [
      'form_type' => 'w9',
      'name_legal' => $data['name_legal'],
      'business_name' => $data['business_name'],
      'tax_classification' => $data['tax_classification'],
      'llc_classification' => $data['llc_classification'],
      'foreign_partners_3b' => $data['foreign_partners_3b'],
      'backup_withholding_struck' => $data['backup_withholding_struck'],
      'exempt_payee_code' => $data['exempt_payee_code'],
      'fatca_code' => $data['fatca_code'],

      'address_line' => $data['address_line'],
      'city' => $data['city'],
      'state' => $data['state'],
      'zip' => $data['zip'],
      'requester_name_address' => $data['requester_name_address'],
      'account_numbers' => $data['account_numbers'],

      'tin_type' => $data['tin_type'],
      'tin_value' => $data['tin_value'],
      'tin_value_enc' => $tin_enc,
      'tin_last4' => $tin_last4,

      'submitter_email' => $data['submitter_email'],


      'signed_date' => $data['signed_date'],

      'status' => 'new',
      'reviewed_at' => null,
      'submitted_by_user_id' => get_current_user_id(),

      'user_ip' => $this->client_ip(),
      'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '',
      'created_at' => current_time('mysql'),
    ]);

    if (!$ok) $this->redirect_with_error('db');

    $id = (int)$wpdb->insert_id;
    $this->log_audit('submit', $id);
    $this->record_submission_usage();
    $this->mark_request_fulfilled($id, 'w9');

    $entry = $this->get_entry($id);
    if ($entry) $this->send_emails_for_entry($entry);

    $ref = wp_get_referer() ?: home_url('/');
    $ref = remove_query_arg(['w9_error'], $ref);
    wp_safe_redirect(add_query_arg('w9_success', (string)$id, $ref));
    exit;
  }

  private function redirect_with_error(string $code): void {
    if (($_POST['w8_inline']??'')==='1' && isset($_POST['w8_type'])) wp_send_json_error($this->friendly_error($code),422);
    $ref = wp_get_referer() ?: home_url('/');
    wp_safe_redirect(add_query_arg('w9_error', $code, $ref));
    exit;
  }

  // ---------------------------
  // Download handlers
  // ---------------------------
  public function handle_download(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    check_admin_referer('w9fc_pdf_'.$id);
    $entry = $this->get_entry($id);
    if (!$entry) wp_die('Entry not found');
    $this->serve_record($entry);
  }

  // ---------------------------
  // Admin actions
  // ---------------------------
  public function handle_delete(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('w9fc_delete');

    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    if ($id) {
      $row=$this->get_entry($id);
      if ($row && !apply_filters('w9fc_retention_release',false,$id,$row['created_at'])) wp_die('Retention hold: confirm the applicable retention period has ended and release this entry using w9fc_retention_release.');
      $this->log_audit('delete', $id);
      global $wpdb;
      $wpdb->delete($this->table_name(), ['id' => $id], ['%d']);
    }
    wp_safe_redirect(admin_url('admin.php?page=w9fc_entries'));
    exit;
  }

  public function handle_mark_status(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('w9fc_mark_status');

    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
    if (!$id || !in_array($status, ['new', 'reviewed'], true)) {
      wp_safe_redirect(admin_url('admin.php?page=w9fc_entries'));
      exit;
    }

    global $wpdb;
    if ($status === 'reviewed') {
      $wpdb->update($this->table_name(), ['status' => 'reviewed', 'reviewed_at' => current_time('mysql')], ['id' => $id], ['%s', '%s'], ['%d']);
    } else {
      $wpdb->update($this->table_name(), ['status' => 'new', 'reviewed_at' => null], ['id' => $id], ['%s', '%s'], ['%d']);
    }

    wp_safe_redirect(admin_url('admin.php?page=w9fc_entries'));
    exit;
  }

  public function handle_bulk(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    if (!isset($_POST['_wpnonce_w9fc_bulk']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce_w9fc_bulk'])), 'w9fc_bulk')) {
      wp_die('Invalid nonce');
    }

    $action = isset($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '';
    $ids = isset($_POST['id']) && is_array($_POST['id']) ? array_map('absint', wp_unslash($_POST['id'])) : [];
    if (!$ids) {
      wp_safe_redirect(admin_url('admin.php?page=w9fc_entries'));
      exit;
    }

    global $wpdb;
    $table = $this->table_name();
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));

    if ($action === 'bulk-review') {
      $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='reviewed', reviewed_at=%s WHERE id IN ({$placeholders})", current_time('mysql'), ...$ids));
    } elseif ($action === 'bulk-unreview') {
      $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='new', reviewed_at=NULL WHERE id IN ({$placeholders})", ...$ids));
    }

    wp_safe_redirect(admin_url('admin.php?page=w9fc_entries'));
    exit;
  }

  public function handle_export_csv(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('w9fc_export_csv');

    global $wpdb;
    [$where, $params] = $this->build_filters_where_sql();
    $sql = "SELECT id,form_type,status,reviewed_at,created_at,name_legal,business_name,tax_classification,exempt_payee_code,fatca_code,address_line,city,state,zip,requester_name_address,account_numbers,tin_type,tin_last4,submitter_email,signed_date,user_ip,user_agent FROM {$this->table_name()} {$where} ORDER BY created_at DESC";
    $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="w9-entries.csv"');

    $out = fopen('php://output', 'w');
    if ($out === false) wp_die('Cannot open output stream');

    $headers = [
      'id','form_type','status','reviewed_at','created_at',
      'name_legal','business_name','tax_classification','exempt_payee_code','fatca_code',
      'address_line','city','state','zip','requester_name_address','account_numbers',
      'tin_type','tin_last4',
      'submitter_email',
      'signed_date',
      'user_ip','user_agent',
    ];
    fputcsv($out, $headers);

    foreach ($rows as $r) {
      $line = [];
      foreach ($headers as $h) $line[] = $r[$h] ?? '';
      fputcsv($out, $line);
    }
    fclose($out);
    exit;
  }

  public function handle_reveal_tin(): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    check_admin_referer('w9fc_reveal_tin');

    $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
    if (!$id) wp_die('Missing id');

    $entry = $this->get_entry($id);
    if (!$entry) wp_die('Entry not found');

    if (in_array((string)($entry['form_type'] ?? 'w9'), ['w8ben', 'w8bene'], true)) {
      $this->render_w8_revealed_tins($entry);
      return;
    }

    $tin = $this->get_tin_plaintext($entry);
    if ($tin === null) wp_die('TIN unavailable.');
    $this->log_audit('reveal_tin', $id);

    echo '<div class="wrap"><h1>Reveal TIN for Entry #' . esc_html((string)$id) . '</h1>';
    echo '<p><strong>TIN:</strong> ' . esc_html($tin) . '</p>';
    echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=w9fc_entries&action=view&id=' . $id)) . '">Back</a></p></div>';
    exit;
  }

  // ---------------------------
  // Admin view renderer
  // ---------------------------
  public function render_admin_view(int $id): void {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    $entry = $this->get_entry($id);
    if (!$entry) {
      echo '<div class="wrap"><h1>Entry not found</h1></div>';
      return;
    }
    if (in_array((string)($entry['form_type'] ?? 'w9'), ['w8ben', 'w8bene'], true)) {
      $this->render_w8_admin_view($entry);
      return;
    }

    $badge = $entry['status'] === 'reviewed'
      ? '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#dcfce7;border:1px solid #86efac;color:#14532d;font-size:12px;">Reviewed</span>'
      : '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;font-size:12px;">New</span>';

    $tin_last4 = (string)($entry['tin_last4'] ?? '');
    $tin_display = $tin_last4 ? '***-**-' . esc_html($tin_last4) : '(not available)';

    echo '<div class="wrap">';
    echo '<h1>W-9 Entry #' . esc_html((string)$id) . ' ' . $badge . '</h1>';

    echo '<p>';
    echo '<a class="button button-primary" href="' . esc_url($this->download_url($id)) . '">Download PDF</a> ';
    echo '<a class="button" href="' . esc_url($this->reveal_tin_url($id)) . '">Reveal TIN</a> ';
    if ($entry['status'] !== 'reviewed') {
      echo '<a class="button" href="' . esc_url($this->mark_status_url($id, 'reviewed')) . '">Mark Reviewed</a> ';
    } else {
      echo '<a class="button" href="' . esc_url($this->mark_status_url($id, 'new')) . '">Mark New</a> ';
    }
    echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=w9fc_entries')) . '">Back to list</a>';
    echo '</p>';

    echo '<table class="widefat striped" style="max-width:980px;">';
    $this->admin_row('Status', $entry['status']);
    $this->admin_row('Reviewed at', $entry['reviewed_at']);
    $this->admin_row('Created', $entry['created_at']);
    $this->admin_row('Name (legal)', $entry['name_legal']);
    $this->admin_row('Business name', $entry['business_name']);
    $this->admin_row('Tax classification', $entry['tax_classification']);
    $this->admin_row('Exempt payee code', $entry['exempt_payee_code']);
    $this->admin_row('FATCA code', $entry['fatca_code']);
    $this->admin_row('Address', $entry['address_line']);
    $this->admin_row('City', $entry['city']);
    $this->admin_row('State', $entry['state']);
    $this->admin_row('ZIP', $entry['zip']);
    $this->admin_row('Requester', $entry['requester_name_address']);
    $this->admin_row('Account numbers', $entry['account_numbers']);
    $this->admin_row('TIN Type', $entry['tin_type']);
    $this->admin_row('TIN', $tin_display);
    $this->admin_row('Submitter email', $entry['submitter_email']);
    $audit=$this->w8_payload($entry);
    $this->signing_evidence_rows($audit);
    $this->admin_row('Printed signer',$audit['signer']??'Not recorded');
    $this->admin_row('Other classification',$audit['other_class']??'');
    $this->admin_row('Electronic signature (UTC)',$audit['signed_at_utc']??'Legacy entry: no verified signed PDF');
    $this->admin_row('Signed date', $entry['signed_date']);
    echo '<tr><th>Signature</th><td><img alt="Signature" style="max-width:520px;height:auto;border:1px solid #ccc;background:#fff" src="' . esc_attr((string)$entry['signature_data']) . '"/></td></tr>';
    echo '</table></div>';
  }

  private function admin_row(string $label, $value): void {
    echo '<tr><th style="width:260px;">' . esc_html($label) . '</th><td>' . esc_html((string)$value) . '</td></tr>';
  }

  // ---------------------------
  // URL helpers
  // ---------------------------
  public function admin_view_url(int $id): string {
    return admin_url('admin.php?page=w9fc_entries&action=view&id=' . $id);
  }

  public function download_url(int $id): string {
    return add_query_arg('_wpnonce',wp_create_nonce('w9fc_pdf_'.$id),admin_url('admin-post.php?action=w9_download&id=' . $id));
  }

  public function delete_url(int $id): string {
    return wp_nonce_url(admin_url('admin-post.php?action=w9_delete&id=' . $id), 'w9fc_delete');
  }

  public function mark_status_url(int $id, string $status): string {
    return wp_nonce_url(admin_url('admin-post.php?action=w9_mark_status&id=' . $id . '&status=' . $status), 'w9fc_mark_status');
  }

  public function reveal_tin_url(int $id): string {
    return wp_nonce_url(admin_url('admin-post.php?action=w9_reveal_tin&id=' . $id), 'w9fc_reveal_tin');
  }

  private function export_url_with_current_filters(): string {
    $base = admin_url('admin-post.php?action=w9_export_csv');
    $params = [];
    foreach ($_GET as $k => $v) {
      if ($k === '_wpnonce' || $k === 'action') continue;
      $params[$k] = is_array($v) ? array_map('sanitize_text_field', wp_unslash($v)) : sanitize_text_field(wp_unslash($v));
    }
    $url = add_query_arg($params, $base);
    return wp_nonce_url($url, 'w9fc_export_csv');
  }

  // ---------------------------
  // DB fetch
  // ---------------------------
  private function log_audit(string $action, int $entry_id): void {
    $events = get_option('w9fc_audit_events', []);
    if (!is_array($events)) $events = [];
    $events[] = ['action' => $action, 'entry_id' => $entry_id, 'user_id' => get_current_user_id(), 'at' => current_time('mysql', true)];
    update_option('w9fc_audit_events', array_slice($events, -1000), false);
  }

  public function get_entry(int $id): ?array {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table_name()} WHERE id=%d", $id), ARRAY_A);
    if ($row && strpos($row['signature_data'],'sealed:')===0) $row['signature_data']=$this->decrypt_string(substr($row['signature_data'],7))??'';
    return $row ?: null;
  }

  // ---------------------------
  // Filters (admin list + export)
  // ---------------------------
  public function build_filters_where_sql(): array {
    if (isset($_GET['w9fc_request_id'])) {
      $linked_id = $this->verified_request_entry_id(absint($_GET['w9fc_request_id']));
      if ($linked_id) return ['WHERE id = %d', [$linked_id]];
      // A broken legacy/deleted link is a notice and the full entries list.
      return ['WHERE 1=1', []];
    }
    $where = 'WHERE 1=1';
    $params = [];

    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    if ($search !== '') {
      global $wpdb;
      $like = '%' . $wpdb->esc_like($search) . '%';
      $where .= ' AND (name_legal LIKE %s OR business_name LIKE %s OR city LIKE %s OR state LIKE %s OR zip LIKE %s OR submitter_email LIKE %s OR tin_last4 LIKE %s)';
      $params = array_merge($params, [$like,$like,$like,$like,$like,$like,$like]);
    }

    $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
    if (in_array($status, ['new','reviewed'], true)) {
      $where .= ' AND status = %s';
      $params[] = $status;
    }
    $form_type = isset($_GET['form_type']) ? sanitize_key(wp_unslash($_GET['form_type'])) : '';
    if (in_array($form_type, ['w9','w8ben','w8bene'], true)) {
      $where .= ' AND form_type = %s';
      $params[] = $form_type;
    }

    $from = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '';
    $to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '';

    if ($from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
      $where .= ' AND DATE(created_at) >= %s';
      $params[] = $from;
    }
    if ($to && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
      $where .= ' AND DATE(created_at) <= %s';
      $params[] = $to;
    }

    return [$where, $params];
  }

  // ---------------------------
  // Sanitization / validation
  // ---------------------------
  private function sanitize_submission(array $post): array {
    $get = static function(string $k) use ($post): string {
      return isset($post[$k]) ? sanitize_text_field(wp_unslash($post[$k])) : '';
    };

    $signature = isset($post['signature_data']) ? wp_unslash($post['signature_data']) : '';
    $signature = is_string($signature) ? trim($signature) : '';

    $signed_date = $get('signed_date');
    $signed_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $signed_date) ? $signed_date : '';

    $email = isset($post['submitter_email']) ? sanitize_email(wp_unslash($post['submitter_email'])) : '';
    if ($email && !is_email($email)) $email = '';

    return [
      'name_legal' => $get('name_legal'),
      'other_class'=>$get('other_class'),'signer'=>$get('signer'),
      'business_name' => $get('business_name'),
      'tax_classification' => $get('tax_classification'),
      'llc_classification' => $get('llc_classification'),
      'foreign_partners_3b' => !empty($post['foreign_partners_3b']) ? 1 : 0,
      'backup_withholding_struck' => !empty($post['backup_withholding_struck']) ? 1 : 0,
      'exempt_payee_code' => $get('exempt_payee_code'),
      'fatca_code' => $get('fatca_code'),

      'address_line' => $get('address_line'),
      'city' => $get('city'),
      'state' => $get('state'),
      'zip' => $get('zip'),
      'requester_name_address' => $get('requester_name_address'),
      'account_numbers' => $get('account_numbers'),

      'tin_type' => $get('tin_type'),
      'tin_value' => $get('tin_value'),

      'submitter_email' => $email,

      'signature_data' => $this->sanitize_signature_data_url((string)$signature),
      'signed_date' => $signed_date,
    ];
  }

  private function sanitize_signature_data_url(string $data): string {
    if ($data === '') return '';
    if (strlen($data) > 350000) return '';
    if (!preg_match('#^data:image/png;base64,[A-Za-z0-9+/=\s]+$#', $data)) return '';
    return preg_replace('/\s+/', '', $data);
  }

  private function validate_required(array $data): string {
    $required = [
      'name_legal' => 'name',
      'tax_classification' => 'classification',
      'address_line' => 'address',
      'city' => 'city',
      'state' => 'state',
      'zip' => 'zip',
      'tin_type' => 'tin_type',
      'signature_data' => 'signature',
      'signed_date' => 'date',
    ];
    foreach ($required as $k => $code) {
      if (empty($data[$k])) return $code;
    }
    if ($data['tax_classification'] === 'Limited liability company (LLC)' && !in_array($data['llc_classification'], ['C', 'S', 'P'], true)) return 'classification';
    if (!in_array($data['tin_type'], ['SSN', 'EIN', 'ITIN', 'AWAITING'], true)) return 'tin_type';
    if ($data['tin_type'] === 'AWAITING' && $data['tin_value'] !== '') return 'tin_value';
    if ($data['tin_type'] !== 'AWAITING' && (!preg_match('/^[0-9 -]+$/', $data['tin_value']) || strlen(preg_replace('/\D/', '', $data['tin_value'])) !== 9)) return 'tin_value';
    return '';
  }

  private function friendly_error(string $code): string {
    $map = [
      'salts'=>'Ask the administrator to configure distinct, strong WordPress AUTH_SALT and SECURE_AUTH_SALT values before collection. Back up existing keys and migrate encrypted records before any key change.',
      'template'=>'The selected IRS PDF is unavailable or incompatible. Ask the administrator to restore the bundled template in Tax Forms → Settings and save.',
      'fit'=>'A value is too long or uses unsupported characters. Use shorter, accurate Western Latin text or give the completed IRS form directly to the payer.',
      'pdf_failed'=>'Cannot generate a signed PDF. Ask the administrator to restore the plugin files and check PHP zlib and OpenSSL. Nothing was saved.',
      'attest'=>'Refresh the form, verify today’s UTC date, enter the signer name and authorize electronic signing.',
      'w9_class'=>'Check line 3a, LLC type or Other detail, applicable line 3b and exemption codes (1–13 or FATCA A–M).',
      'nonce' => 'Security check failed. Please refresh and try again.',
      'db' => 'Could not save your entry. Please try again.',
      'rate_limited' => 'Too many submissions. Please try again later.',
      'recaptcha' => 'Verification failed. Please try again.',
      'encrypt' => 'Could not secure your submission. Please try again.',
      'upgrade_limit' => 'The free submission limit has been reached. Upgrade to continue.',

      'name' => 'Name is required.',
      'classification' => 'Tax classification is required.',
      'address' => 'Address is required.',
      'city' => 'City is required.',
      'state' => 'State is required.',
      'zip' => 'ZIP is required.',
      'tin_type' => 'TIN type is required.',
      'tin_value' => 'Enter a nine-digit TIN (or select awaiting issuance and leave this blank).',
      'signature' => 'Signature is required.',
      'date' => 'Date is required.',
      'w8_fields' => 'Complete the required identifying fields, signer, date, and capacity confirmation.',
      'w8_status' => 'Select valid entity statuses and complete the applicable FATCA certification details (and Passive NFFE owners declaration).',
      'w8_treaty' => 'For W-8BEN treaty benefits, affirm residence and enter a treaty country and TIN. For a special rate also enter article, percentage, income and conditions.',
      'w8_ftin'=>'Enter the foreign TIN or confirm that obtaining one is not legally required, if applicable.',
      'w8_conflict'=>'A foreign TIN and the exemption box cannot both be supplied. Check the tax identification section.',
      'w8_account'=>'Line 6b is for qualifying account holders. Check the account information and date of birth.',
      'w8_confirm'=>'Review and confirm the form suitability statement before signing.',
      'w8_entity'=>'This workflow supports only corporations classified as Active NFFE or Passive NFFE without reportable U.S. owners. Use the appropriate official form for other classifications.',
      'w8_details'=>'Branch, disregarded entity, GIIN, additional status or owner disclosures require separate manual completion.',
      'w8_entity_treaty'=>'Entity treaty claims require manual completion of the applicable official form.',
      'w8_pdf_scope'=>'Check the foreign TIN and exemption choices, form suitability confirmation and applicable status certification. Reopen the form to see current validation guidance.',
    ];
    return $map[$code] ?? 'Please check the form and try again.';
  }

  // ---------------------------
  // Security: rate limit + recaptcha
  // ---------------------------
  private function rate_limit_check_and_increment(int $max, int $window_minutes): bool {
    $ip = $this->client_ip();
    if ($ip === '') $ip = 'unknown';
    $key = 'w9fc_rl_' . md5($ip);
    $count = (int)get_transient($key);
    if ($count >= $max) return false;
    set_transient($key, $count + 1, $window_minutes * MINUTE_IN_SECONDS);
    return true;
  }

  private function verify_recaptcha_v2(string $token, string $secret): bool {
    $resp = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
      'timeout' => 10,
      'body' => [
        'secret' => $secret,
        'response' => $token,
        'remoteip' => $this->client_ip(),
      ],
    ]);
    if (is_wp_error($resp)) return false;
    if ((int)wp_remote_retrieve_response_code($resp) !== 200) return false;
    $json = json_decode((string)wp_remote_retrieve_body($resp), true);
    return is_array($json) && !empty($json['success']);
  }

  private function client_ip(): string {
    if ((int)($this->settings()['trust_proxy_headers'] ?? 0) === 1) {
      foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $k) {
        if (empty($_SERVER[$k])) continue;
        $raw = sanitize_text_field(wp_unslash($_SERVER[$k]));
        foreach (explode(',', $raw) as $part) {
          $ip = trim($part);
          if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
      }
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
      $raw = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
      $parts = explode(',', $raw);
      return trim($parts[0]);
    }
    return '';
  }

  // ---------------------------
  // Encryption (AES-256-GCM)
  // ---------------------------
  private function encryption_key(): string {
    $material = (string)(defined('AUTH_SALT') ? AUTH_SALT : '') . '|' . (defined('SECURE_AUTH_SALT') ? SECURE_AUTH_SALT : '') . '|' . get_site_url();
    return hash('sha256', $material, true);
  }

  private function encrypt_string(string $plaintext): ?string {
    if ($plaintext === '' || !function_exists('openssl_encrypt')) return null;
    $key = $this->encryption_key();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) return null;
    return base64_encode($iv . $tag . $ciphertext);
  }

  private function decrypt_string(string $encoded): ?string {
    if ($encoded === '' || !function_exists('openssl_decrypt')) return null;
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) return null;
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $ciphertext = substr($raw, 28);
    $pt = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->encryption_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $pt === false ? null : $pt;
  }

  private function tin_last4(string $tin): string {
    $digits = preg_replace('/\D+/', '', $tin);
    if (!$digits) return '';
    return substr($digits, -4);
  }

  private function get_tin_plaintext(array $entry): ?string {
    $enc = (string)($entry['tin_value_enc'] ?? '');
    if ($enc !== '') return $this->decrypt_string($enc);
    $legacy = (string)($entry['tin_value'] ?? '');
    return $legacy !== '' ? $legacy : null;
  }

  // ---------------------------
  // Email with attachment
  // ---------------------------
  private function send_emails_for_entry(array $entry): void {
    $s = $this->settings();
    $admins = $this->parse_recipients((string)$s['admin_recipients']);

    $submitter = (string)($entry['submitter_email'] ?? '');
    $submitter = is_email($submitter) ? $submitter : '';

    if (!$admins && !$submitter) return;

    // W-9s can contain full taxpayer IDs; never place them in outgoing email.
    $attachment_name = '';

    $headers = ['Content-Type: text/html; charset=UTF-8'];
    $from_name = trim((string)$s['from_name']);
    $from_email = (string)get_option('admin_email', '');
    if ($from_name !== '' && is_email($from_email)) {
      $headers[] = 'From: ' . wp_specialchars_decode($from_name, ENT_QUOTES) . ' <' . $from_email . '>';
    }

    $id = (int)$entry['id'];
    $form_label = $this->entry_form_label($entry);

    if ($admins) {
      $subject = str_replace('{id}', (string)$id, (string)$s['email_subject_admin']);
      if ($form_label !== 'W-9') $subject = str_replace('W-9', $form_label, $subject);
      $body = $this->email_body_admin($entry, $attachment_name);
      wp_mail($admins, $subject, $body, $headers);
    }

    if ($submitter) {
      $subject = str_replace('{id}', (string)$id, (string)$s['email_subject_submitter']);
      if ($form_label !== 'W-9') $subject = str_replace('W-9', $form_label, $subject);
      $body = $this->email_body_submitter($entry, $attachment_name);
      wp_mail([$submitter], $subject, $body, $headers);
    }

  }

  private function parse_recipients(string $raw): array {
    $raw = trim($raw);
    if ($raw === '') return [];
    $parts = array_map('trim', explode(',', $raw));
    $parts = array_filter($parts, static fn($e) => is_email($e));
    return array_values(array_unique($parts));
  }

  private function email_body_admin(array $e, string $attachment_name): string {
    $id = (int)$e['id'];
    $view = esc_url($this->admin_view_url($id));
    $download = $view;
    return implode("\n", [
      '<h2>New ' . esc_html($this->entry_form_label($e)) . ' submission #' . esc_html((string)$id) . '</h2>',
      '<p><strong>Name:</strong> ' . esc_html((string)$e['name_legal']) . '</p>',
      '<p><strong>Business:</strong> ' . esc_html((string)$e['business_name']) . '</p>',
      '<p><strong>Status:</strong> ' . esc_html((string)$e['status']) . '</p>',
      '<p><a href="' . $view . '">View in Dashboard</a> • <a href="' . $download . '">Download in dashboard</a></p>',
    ]);
  }

  private function email_body_submitter(array $e, string $attachment_name): string {
    $id = (int)$e['id'];
    return implode("\n", [
      '<h2>Your ' . esc_html($this->entry_form_label($e)) . ' submission #' . esc_html((string)$id) . '</h2>',
      '<p>Your submission was received. Contact the site administrator if you need a copy.</p>',
      '<p>If you did not submit this form, you can ignore this email.</p>',
    ]);
  }

  private function front_css(): string {
    return '
      .w9fc-wrap{max-width:980px;margin:18px auto;padding:0 14px}
      .w9fc-header h2{font-size:40px;line-height:1.1;margin:0 0 8px}
      .w9fc-header p{color:#555;margin:0 0 18px}

      .w9fc-alert{border-radius:14px;padding:14px 16px;margin:14px 0}
      .w9fc-alert--error{background:#fff1f1;border:1px solid #ffd0d0;color:#7a1b1b}
      .w9fc-alert--success{background:#f0fff4;border:1px solid #c8f0d2;color:#175a2b}
      .w9fc-actions{margin-top:10px;display:flex;gap:10px;flex-wrap:wrap}
      .w9fc-note{margin-top:8px;color:#14532d;font-size:12px}

      .w9fc-form{display:flex;flex-direction:column;gap:14px}
      .w9fc-card{background:#fff;border:1px solid #e8e8e8;border-radius:18px;padding:16px;box-shadow:0 8px 18px rgba(0,0,0,.05)}
      .w9fc-card__title{font-size:18px;font-weight:700;margin:0 0 10px}

      .w9fc-grid{display:grid;gap:12px}
      .w9fc-grid--2{grid-template-columns:1fr 1fr}
      .w9fc-grid--3{grid-template-columns:1fr 1fr 1fr}
      @media (max-width:820px){ .w9fc-grid--2,.w9fc-grid--3{grid-template-columns:1fr} }

      .w9fc-field label{display:block;font-weight:600;margin:0 0 6px}
      .w9fc-req{color:#b42318}
      .w9fc-field input,.w9fc-field select{
        width:100%;
        padding:11px 12px;
        border:1px solid #d8d8d8;
        border-radius:12px;
        background:#fff;
        outline:none;
      }
      .w9fc-field textarea{width:100%;padding:11px 12px;border:1px solid #d8d8d8;border-radius:12px;background:#fff;box-sizing:border-box}
      .w9fc-field input:focus,.w9fc-field select:focus,.w9fc-field textarea:focus{border-color:#7aa7ff;box-shadow:0 0 0 3px rgba(122,167,255,.2)}
      .w9fc-field--small{max-width:320px}
      .w9fc-w8 .w9fc-field .w9fc-check,.w9fc-w8 .w9fc-cert .w9fc-check{display:inline-flex;align-items:flex-start;gap:8px;font-weight:400}
      .w9fc-w8 .w9fc-check input{width:auto;flex:none;margin:4px 0 0}
      .w9fc-w8 .w9fc-hint{color:#555;font-size:14px}
      .w9fc-sign-error{color:#b42318;font-weight:600}

      .w9fc-cert{background:#f7f8fb;border:1px solid #e5e7ef;border-radius:14px;padding:12px 14px;color:#333}
      .w9fc-cert ol{margin:8px 0 0 20px}

      .w9fc-sign{border:1px solid #e5e5e5;border-radius:14px;overflow:hidden;background:#fff}
      #w9fc_signature_canvas{display:block;width:100%;height:auto;background:#fff;touch-action:none}
      .w9fc-sign__tools{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px;border-top:1px solid #eee;background:#fafafa}
      .w9fc-sign__hint{color:#666;font-size:12px}

      .w9fc-footer{display:flex;justify-content:flex-start}

      .w9fc-btn{
        display:inline-flex;align-items:center;justify-content:center;
        padding:10px 14px;border-radius:12px;border:1px solid #d0d0d0;
        background:#fff;color:#111;text-decoration:none;cursor:pointer;font-weight:700;
      }
      .w9fc-btn--primary{background:#2563eb;border-color:#2563eb;color:#fff}
    ';
  }

  private function front_js(): string {
    return '
      (function(){
        function qs(sel){return document.querySelector(sel);}
        var canvas = qs("#w9fc_signature_canvas");
        var hidden = qs("#w9fc_signature_data");
        var clearBtn = qs("#w9fc_clear_sig");
        if(!canvas || !hidden) return;

        var ctx = canvas.getContext("2d");
        ctx.lineWidth = 2.5;
        ctx.lineCap = "round";
        ctx.lineJoin = "round";

        var drawing = false;
        var last = null;

        function getPos(e){
          var rect = canvas.getBoundingClientRect();
          var clientX, clientY;
          if(e.touches && e.touches[0]){
            clientX = e.touches[0].clientX;
            clientY = e.touches[0].clientY;
          } else {
            clientX = e.clientX;
            clientY = e.clientY;
          }
          return { x: (clientX - rect.left) * (canvas.width / rect.width),
                   y: (clientY - rect.top) * (canvas.height / rect.height) };
        }

        function start(e){ drawing = true; last = getPos(e); e.preventDefault(); }
        function move(e){
          if(!drawing) return;
          var p = getPos(e);
          ctx.beginPath();
          ctx.moveTo(last.x, last.y);
          ctx.lineTo(p.x, p.y);
          ctx.stroke();
          last = p;
          e.preventDefault();
        }
        function end(){ drawing = false; last = null; sync(); }

        function clear(){
          ctx.clearRect(0,0,canvas.width,canvas.height);
          hidden.value = "";
        }

        function isBlank(){
          var pixels = ctx.getImageData(0,0,canvas.width,canvas.height).data;
          for(var i=3;i<pixels.length;i+=4){
            if(pixels[i] !== 0) return false;
          }
          return true;
        }

        function sync(){
          if(isBlank()){ hidden.value = ""; return; }
          hidden.value = canvas.toDataURL("image/png");
        }

        canvas.addEventListener("mousedown", start);
        canvas.addEventListener("mousemove", move);
        window.addEventListener("mouseup", end);

        canvas.addEventListener("touchstart", start, {passive:false});
        canvas.addEventListener("touchmove", move, {passive:false});
        window.addEventListener("touchend", end);

        if(clearBtn){ clearBtn.addEventListener("click", clear); }

        var form = canvas.closest("form");
        if(form){ form.addEventListener("submit", function(){ sync(); }); }
      })();
    ';
  }
}

if (!class_exists('WP_List_Table')) {
  require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class W9FC_List_Table extends WP_List_Table {
  private W9FC_Plugin $plugin;

  public function __construct(W9FC_Plugin $plugin) {
    $this->plugin = $plugin;
    parent::__construct([
      'singular' => 'w9_entry',
      'plural' => 'w9_entries',
      'ajax' => false,
    ]);
  }

  public function get_columns(): array {
    return [
      'cb' => '<input type="checkbox" />',
      'id' => 'ID',
      'form_type' => 'Form',
      'status' => 'Status',
      'created_at' => 'Created',
      'name_legal' => 'Name',
      'business_name' => 'Business',
      'city' => 'City',
      'state' => 'State',
      'zip' => 'ZIP',
      'tin_type' => 'TIN Type',
      'tin_last4' => 'TIN (last4)',
      'submitter_email' => 'Email',
    ];
  }

  public function get_sortable_columns(): array {
    return [
      'id' => ['id', false],
      'status' => ['status', false],
      'created_at' => ['created_at', true],
      'name_legal' => ['name_legal', false],
      'business_name' => ['business_name', false],
      'city' => ['city', false],
      'state' => ['state', false],
      'zip' => ['zip', false],
      'tin_last4' => ['tin_last4', false],
    ];
  }

  protected function get_bulk_actions(): array {
    return [

      'bulk-review' => 'Mark Reviewed',
      'bulk-unreview' => 'Mark New',
    ];
  }

  public function column_cb($item): string {
    return '<input type="checkbox" name="id[]" value="' . esc_attr((string)$item['id']) . '" />';
  }

  public function column_status($item): string {
    $status = (string)($item['status'] ?? 'new');
    if ($status === 'reviewed') {
      return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#dcfce7;border:1px solid #86efac;color:#14532d;font-size:12px;">Reviewed</span>';
    }
    return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;font-size:12px;">New</span>';
  }

  public function column_id($item): string {
    $id = (int)$item['id'];

    $view_url = esc_url(admin_url('admin.php?page=w9fc_entries&action=view&id=' . $id));
    $download_url = esc_url($this->plugin->download_url($id));
    $delete_url = esc_url($this->plugin->delete_url($id));

    $mark = $item['status'] === 'reviewed'
      ? '<a href="' . esc_url($this->plugin->mark_status_url($id, 'new')) . '">Mark New</a>'
      : '<a href="' . esc_url($this->plugin->mark_status_url($id, 'reviewed')) . '">Mark Reviewed</a>';

    $actions = [
      'view' => '<a href="' . $view_url . '">View</a>',
      'download' => '<a href="' . $download_url . '">Download PDF</a>',
      'mark' => $mark,
      'delete' => '<a href="' . $delete_url . '" onclick="return confirm(\'Delete this entry?\')">Delete</a>',
    ];

    if (!apply_filters('w9fc_retention_release',false,$id,$item['created_at'])) unset($actions['delete']);
    return (string)$id . $this->row_actions($actions);
  }

  public function column_default($item, $column_name): string {
    $val = $item[$column_name] ?? '';
    if ($column_name === 'form_type') {
      $labels = ['w9' => 'W-9', 'w8ben' => 'W-8BEN', 'w8bene' => 'W-8BEN-E'];
      return esc_html($labels[(string)$val] ?? 'W-9');
    }
    return esc_html((string)$val);
  }

  public function prepare_items(): void {
    if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'view') {
      $this->plugin->render_admin_view(absint($_GET['id']));
      exit;
    }

    global $wpdb;

    $per_page = 20;
    $current_page = $this->get_pagenum();

    $orderby = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'created_at';
    $order = isset($_GET['order']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) : 'DESC';
    $order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

    $allowed = array_keys($this->get_sortable_columns());
    if (!in_array($orderby, $allowed, true)) $orderby = 'created_at';

    [$where_sql, $params] = $this->plugin->build_filters_where_sql();

    $table = $wpdb->prefix . W9FC_Plugin::TABLE;

    $count_sql = "SELECT COUNT(*) FROM {$table} {$where_sql}";
    $total_items = (int)($params ? $wpdb->get_var($wpdb->prepare($count_sql, ...$params)) : $wpdb->get_var($count_sql));

    $offset = ($current_page - 1) * $per_page;
    $data_sql = "SELECT id,form_type,status,created_at,name_legal,business_name,city,state,zip,tin_type,tin_last4,submitter_email,signed_date,submitted_by_user_id FROM {$table} {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
    $params_data = array_merge($params, [$per_page, $offset]);

    $this->items = $wpdb->get_results($wpdb->prepare($data_sql, ...$params_data), ARRAY_A);

    $this->set_pagination_args([
      'total_items' => $total_items,
      'per_page' => $per_page,
    ]);

    $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
  }
}

W9FC_Plugin::instance();
